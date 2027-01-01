<?php

namespace App\Services;

use App\Models\Guide\Article;
use App\Models\Guide\Article_weather_day;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Weather history + forecast of the ice climbing areas. Ice depends on the weeks before,
 * not on today, so every day is kept in article_weather_days.
 *
 * sync() is the only part that calls Open-Meteo: app:ice-weather every 3 hours, and
 * refresh_if_needed() when a page finds no weather or an old one. The page reads our own table.
 *
 * The ice trend is an estimate from air temperature only — never a safety statement.
 * docs/FUNCTIONS_DOCS/guide/ice_weather.md
 */
class IceWeatherService
{
    const TZ = 'Asia/Tbilisi';
    const FORECAST_DAYS = 7;       // today + 6
    const FIRST_DAYS = 92;         // a new or moved pin: the most the forecast API gives back
    const REFRESH_DAYS = 3;        // the last days are read again: the weather model corrects them
    const SHOWN_DAYS = 90;         // history sent to the page
    const PERIODS = [14, 30, 90];  // statistics periods (finished days)
    const MAX_PERIOD = 366;        // longest period a visitor can choose
    // Comparison with earlier years. Only the "historical forecast" API: the same models as our own
    // days. The climate archive (ERA5) is 1–2° colder in the mountains and would compare wrong.
    const HISTORY_FROM = '2022-01-01';

    const OLD_HOURS = 7;           // two scheduled updates missed
    const RETRY_MINUTES = 10;      // page visits start at most one update in this time
    const RETRY_KEY = 'ice_weather_refresh';

    // ice trend, in frost degrees (daily mean below 0 °C, added up)
    const LITTLE_FROST = 10;
    const TREND_CHANGE = 5;

    public static function articles()
    {
        return Article::where('category', 'ice')->whereIn('published', [1, 2])->whereNotNull('latitude')->whereNotNull('longitude');
    }

    /** Read the weather of every ice area. @return array{articles: int, days: int, failed: int} */
    public static function sync(): array
    {
        $today = Carbon::now(self::TZ)->toDateString();
        $done = ['articles' => 0, 'days' => 0, 'failed' => 0];

        $groups = self::articles()->get(['id', 'latitude', 'longitude'])->groupBy(fn ($a) => self::days_to_read($a, $today));
        foreach ($groups as $past_days => $articles) {
            $weather = self::fetch($articles->values(), ['past_days' => (int) $past_days, 'forecast_days' => self::FORECAST_DAYS]);
            if ($weather === null) {
                $done['failed'] += $articles->count();
                continue;
            }
            foreach ($weather as $article_id => $rows) {
                $done['articles']++;
                $done['days'] += self::save($article_id, $rows, $today);
            }
        }
        return $done;
    }

    /**
     * Works without cron too: no weather yet (first deploy, new pin) → read it now, the visitor
     * sees it at once; old weather → read it after the answer was sent.
     */
    public static function refresh_if_needed(Article $article): void
    {
        $updated = Article_weather_day::where('article_id', $article->id)->where('is_forecast', 1)->max('updated_at');
        $fresh = $updated && Carbon::parse($updated)->gt(now()->subHours(self::OLD_HOURS));
        $complete = self::oldest_day($article) <= self::HISTORY_FROM;
        if ($fresh && $complete) return;
        if (!Cache::add(self::RETRY_KEY, 1, now()->addMinutes(self::RETRY_MINUTES))) return;

        if (!$updated) self::sync();
        elseif (!$fresh) app()->terminating(fn () => self::sync());
        // earlier years take a minute or two: in the queue
        if (!$complete) Artisan::queue('app:ice-weather');
    }

    /** First day read for the area's present pin ('9999…' = none). */
    private static function oldest_day(Article $article): string
    {
        return Article_weather_day::where('article_id', $article->id)
            ->where('latitude', round($article->latitude, 4))->where('longitude', round($article->longitude, 4))->min('date') ?? '9999-12-31';
    }

    /**
     * Read earlier years, newest first, one year of the areas per call, until HISTORY_FROM.
     * @return array{days: int, failed: int}
     */
    public static function backfill(): array
    {
        $done = ['days' => 0, 'failed' => 0];
        $stuck = [];
        while (true) {
            $groups = self::articles()->whereNotIn('id', $stuck)->get(['id', 'latitude', 'longitude'])->groupBy(fn ($a) => self::oldest_day($a))
                ->reject(fn ($g, $oldest) => $oldest <= self::HISTORY_FROM || $oldest === '9999-12-31');
            if ($groups->isEmpty()) return $done;

            $articles = $groups->first();
            $end = Carbon::parse($groups->keys()->first())->subDay();
            $start = max(self::HISTORY_FROM, $end->copy()->subYear()->addDay()->toDateString());
            $weather = self::fetch($articles->values(), ['start_date' => $start, 'end_date' => $end->toDateString()], 'historical-forecast-api', 90);
            if ($weather === null) {
                $done['failed'] += $articles->count();
                return $done;   // the next run goes on from here
            }
            foreach ($articles as $a) {
                $rows = $weather[$a->id] ?? [];
                if (!$rows) $stuck[] = $a->id;   // no data that far back: don't ask for ever
                $done['days'] += self::save($a->id, $rows, false);
            }
        }
    }

    private static function save(int $article_id, array $rows, $is_forecast): int
    {
        $rows = array_map(fn ($r) => $r + ['article_id' => $article_id, 'is_forecast' => $is_forecast && $r['date'] >= $is_forecast], $rows);
        // upsert sets created_at / updated_at itself
        foreach (array_chunk($rows, 500) as $part) Article_weather_day::upsert($part, ['article_id', 'date']);
        return count($rows);
    }

    /** How many past days this area needs: all for a new / moved pin, else since the last good update. */
    private static function days_to_read($article, string $today): int
    {
        $last = Article_weather_day::where('article_id', $article->id)->orderByDesc('date')->first();
        if (!$last || abs($last->latitude - $article->latitude) > 0.0001 || abs($last->longitude - $article->longitude) > 0.0001) {
            return self::FIRST_DAYS;
        }
        // oldest day still holding a forecast, or the day after the last row when the gap is longer
        $from = Article_weather_day::where('article_id', $article->id)->where('date', '<', $today)->where('is_forecast', 1)->min('date')
            ?? min($last->date, $today);
        $gap = (int) Carbon::parse($from)->diffInDays(Carbon::parse($today));
        return max(self::REFRESH_DAYS, min(self::FIRST_DAYS, $gap));
    }

    /** [article_id => rows] or null when the API fails */
    private static function fetch(Collection $articles, array $period, string $api = 'api', int $timeout = 15): ?array
    {
        $key = config('services.open_meteo.key');   // paid plan: other host + key
        try {
            $response = Http::connectTimeout(5)->timeout($timeout)->get('https://' . ($key ? 'customer-' : '') . $api . '.open-meteo.com/v1/forecast', $period + [
                'latitude'  => $articles->map(fn ($a) => round($a->latitude, 4))->implode(','),
                'longitude' => $articles->map(fn ($a) => round($a->longitude, 4))->implode(','),
                'daily'     => 'temperature_2m_min,temperature_2m_max,temperature_2m_mean,snowfall_sum,rain_sum,showers_sum',
                'timezone'  => self::TZ,
            ] + ($key ? ['apikey' => $key] : []));
            if (!$response->successful()) {
                Log::warning('Ice weather: Open-Meteo HTTP ' . $response->status());
                return null;
            }
            $json = $response->json();
            if (isset($json['daily'])) $json = [$json];   // one place → a single object
            if (!is_array($json) || count($json) !== $articles->count()) {
                Log::warning('Ice weather: unexpected Open-Meteo answer');
                return null;
            }
        } catch (\Throwable $e) {
            // the message of a connection error holds the URL, and the key with it
            Log::warning('Ice weather: ' . ($key ? str_replace($key, '***', $e->getMessage()) : $e->getMessage()));
            return null;
        }

        $out = [];
        foreach ($articles as $i => $a) {
            $d = $json[$i]['daily'] ?? [];
            $rows = [];
            foreach ($d['time'] ?? [] as $n => $date) {
                if (!isset($d['temperature_2m_min'][$n], $d['temperature_2m_max'][$n], $d['temperature_2m_mean'][$n])) continue;
                $rows[] = [
                    'date' => $date,
                    't_min' => round($d['temperature_2m_min'][$n], 1),
                    't_max' => round($d['temperature_2m_max'][$n], 1),
                    't_mean' => round($d['temperature_2m_mean'][$n], 1),
                    'snow_cm' => round($d['snowfall_sum'][$n] ?? 0, 1),
                    'rain_mm' => round(($d['rain_sum'][$n] ?? 0) + ($d['showers_sum'][$n] ?? 0), 1),
                    'latitude' => round($a->latitude, 4),
                    'longitude' => round($a->longitude, 4),
                ];
            }
            if ($rows) $out[$a->id] = $rows;
        }
        return $out;
    }

    /** What the ice page shows: the last 90 days, the forecast, totals, ice trend and notes. */
    public static function for_article(Article $article): array
    {
        $now = Carbon::now(self::TZ);
        $today = $now->toDateString();
        $yesterday = $now->copy()->subDay()->toDateString();

        $from = $now->copy()->subDays(self::SHOWN_DAYS)->toDateString();
        $rows = self::rows($article, $from, '9999-12-31');
        if ($rows->isEmpty()) return ['available' => false];

        $others = self::other_years($article, $from, $rows->last()->date, $yesterday);
        $by_date = $rows->keyBy('date');
        $statistics = [];
        foreach (self::PERIODS as $n) {
            $statistics[$n] = self::statistics($by_date, $others, $now->copy()->subDays($n)->toDateString(), $yesterday);
        }

        return [
            'available'  => true,
            'today'      => $today,
            'first_day'  => max(self::HISTORY_FROM, Article_weather_day::where('article_id', $article->id)->min('date')),
            'updated_at' => $rows->max('updated_at')->toIso8601String(),
            'days'       => self::public_days($rows, $others, $yesterday),
            'statistics' => $statistics,
            'trend'      => self::trend($rows, $today),
            'notes'      => self::notes($by_date, $today),
        ];
    }

    /** A period the visitor chose (both days included; starts before today): {days, statistics}. */
    public static function for_period(Article $article, string $from, string $to): array
    {
        $yesterday = Carbon::now(self::TZ)->subDay()->toDateString();
        $last = min($to, $yesterday);   // totals count finished days only
        $rows = self::rows($article, $from, $to);
        $others = self::other_years($article, $from, $to, $last);

        return [
            'available'  => $rows->isNotEmpty(),
            'days'       => self::public_days($rows, $others, $last),
            'statistics' => self::statistics($rows->keyBy('date'), $others, $from, $last),
        ];
    }

    private static function rows(Article $article, string $from, string $to): Collection
    {
        $today = Carbon::now(self::TZ)->toDateString();
        return Article_weather_day::where('article_id', $article->id)->whereBetween('date', [$from, $to])
            ->orderBy('date')->get()->toBase()   // Eloquent's only() picks by id, not by date
            // a past day that is still a forecast was never confirmed: not history
            ->reject(fn ($r) => $r->date < $today && $r->is_forecast)->values();
    }

    private static function public_days(Collection $rows, Collection $others, string $last): Collection
    {
        $last_year = $others->get((int) substr($last, 0, 4) - 1);
        return $rows->map(fn ($r) => $r->only(['date', 't_min', 't_max', 't_mean', 'snow_cm', 'rain_mm']) + [
            'last_year' => $last_year?->get($r->date)?->t_mean,
            'average'   => self::usual_mean($others, $r->date),
        ]);
    }

    /**
     * The same days of all other years: [year => [the period's own date => row]]. A winter stays in
     * one piece: its year is the year of its last finished day ($last).
     */
    private static function other_years(Article $article, string $from, string $to, string $last): Collection
    {
        $today = Carbon::now(self::TZ);
        $year = (int) substr($last, 0, 4);
        $start = Carbon::parse($from)->subDays(3);   // usual_mean looks 3 days around a day
        $end = Carbon::parse($to)->addDays(3);

        $years = collect();
        for ($y = (int) substr(self::HISTORY_FROM, 0, 4); $y <= $today->year + 1; $y++) {
            $back = $year - $y;
            if ($back === 0) continue;
            $then = [$start->copy()->subYearsNoOverflow($back)->toDateString(), $end->copy()->subYearsNoOverflow($back)->toDateString()];
            if ($then[1] < self::HISTORY_FROM || $then[0] >= $today->toDateString()) continue;
            $by_date = Article_weather_day::where('article_id', $article->id)->where('is_forecast', 0)->whereBetween('date', $then)->get()->toBase()
                // 29 February has no day in other years and is left out
                ->reject(fn ($r) => str_ends_with($r->date, '-02-29'))
                ->keyBy(fn ($r) => ((int) substr($r->date, 0, 4) + $back) . substr($r->date, 4));
            if ($by_date->isNotEmpty()) $years[$y] = $by_date;
        }
        return $years;
    }

    /** Usual mean temperature of a day: all other years, 3 days before … 3 after (one day alone jumps too much). */
    private static function usual_mean(Collection $others, string $date): ?float
    {
        if ($others->count() < 2) return null;
        $day = Carbon::parse($date);
        $around = array_map(fn ($i) => $day->copy()->addDays($i)->toDateString(), range(-3, 3));
        $means = $others->flatMap(fn ($rows) => $rows->only($around)->pluck('t_mean'));
        return $means->isEmpty() ? null : round($means->avg(), 1);
    }

    /**
     * Totals of a period, of the same days one year earlier, and the average of all other years:
     * {now, last_year, average, years}. null = not enough days.
     */
    private static function statistics(Collection $by_date, Collection $others, string $from, string $last): array
    {
        $dates = [];
        for ($d = Carbon::parse($from); $d->toDateString() <= $last; $d->addDay()) $dates[] = $d->toDateString();
        $n = count($dates);

        $years = $others->map(fn ($rows) => self::totals($rows->only($dates), $n))->filter();
        $average = null;
        if ($years->count() >= 2) {
            $average = ['days' => $n];
            foreach (['frost', 'thaw', 't_mean', 't_min', 't_max', 'snow', 'rain'] as $k) $average[$k] = round($years->avg($k), 1);
        }
        return [
            'now'       => self::totals($by_date->only($dates), $n),
            'last_year' => $years->get((int) substr($last, 0, 4) - 1),
            'average'   => $average,
            'years'     => $average ? [$years->keys()->min(), $years->keys()->max()] : null,
        ];
    }

    /** Frost / thaw day = daily mean below / above 0 °C. More than 10 % of the days missing (one is always fine) → null. */
    private static function totals(Collection $rows, int $n): ?array
    {
        if ($rows->isEmpty() || $rows->count() < $n - max(1, floor($n * 0.1))) return null;
        return [
            'days'   => $rows->count(),
            'frost'  => $rows->where('t_mean', '<', 0)->count(),
            'thaw'   => $rows->where('t_mean', '>', 0)->count(),
            't_mean' => round($rows->avg('t_mean'), 1),
            't_min'  => $rows->min('t_min'),
            't_max'  => $rows->max('t_max'),
            'snow'   => round($rows->sum('snow_cm'), 1),
            'rain'   => round($rows->sum('rain_mm'), 1),
        ];
    }

    /**
     * Frost left in the ice: every day below 0 °C adds its degrees, every day above takes them
     * away, never below 0. {now, next} = growing | stable | melting | little; null without enough days.
     */
    public static function trend(Collection $rows, string $today): ?array
    {
        $week_ago = Carbon::parse($today)->subDays(7)->toDateString();
        if ($rows->where('date', '>', $week_ago)->where('date', '<=', $today)->count() < 7) return null;

        $left = 0.0;
        $at = ['week_ago' => 0.0, 'now' => 0.0];
        foreach ($rows as $r) {
            $left = max(0, $left - $r->t_mean);
            if ($r->date <= $week_ago) $at['week_ago'] = $left;
            if ($r->date <= $today) $at['now'] = $left;
        }
        $name = fn ($from, $to) => $to < self::LITTLE_FROST && $from < self::LITTLE_FROST + self::TREND_CHANGE ? 'little'
            : ($to - $from >= self::TREND_CHANGE ? 'growing' : ($to - $from <= -self::TREND_CHANGE ? 'melting' : 'stable'));

        return [
            'now'   => $name($at['week_ago'], $at['now']),
            'next'  => $rows->where('date', '>', $today)->count() >= 3 ? $name($at['now'], $left) : null,
            'frost' => (int) round($at['now']),
        ];
    }

    /** Facts worth knowing before going: [{key, n?, date?}]. */
    public static function notes(Collection $by_date, string $today): array
    {
        $day = fn (int $i) => $by_date->get(Carbon::parse($today)->addDays($i)->toDateString());
        $days = fn (int $from, int $to) => collect(range($from, $to))->map($day)->filter();
        $notes = [];

        $thaw = $days(-6, 0)->filter(fn ($r) => $r->t_mean > 0)->count();
        if ($thaw >= 2) $notes[] = ['key' => 'thaw', 'n' => $thaw];

        $rain = round($days(-2, 0)->sum('rain_mm'), 1);
        if ($rain >= 2) $notes[] = ['key' => 'rain', 'n' => $rain];

        $snow = (int) round($days(-2, 0)->sum('snow_cm'));
        if ($snow >= 10) $notes[] = ['key' => 'snow', 'n' => $snow];

        // sudden hard frost: ice turns brittle
        $drop = $day(0) ? round($days(-3, -1)->max('t_mean') - $day(0)->t_mean) : 0;
        if ($day(0) && $days(-3, -1)->isNotEmpty() && $day(0)->t_mean <= -5 && $drop >= 6) $notes[] = ['key' => 'brittle', 'n' => (int) $drop];

        $warm = $day(0) && $day(0)->t_mean <= 0 ? $days(1, self::FORECAST_DAYS - 1)->first(fn ($r) => $r->t_mean > 0) : null;
        if ($warm) $notes[] = ['key' => 'thaw_coming', 'date' => $warm->date];

        return $notes;
    }
}
