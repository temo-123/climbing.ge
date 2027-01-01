<?php

namespace App\Services;

use App\Models\Guide\Article;
use App\Models\Guide\Article_weather_day;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Weather history + forecast of the ice climbing areas. Ice depends on the weeks before,
 * not on today, so every day is kept in article_weather_days.
 *
 * sync() (app:ice-weather, every 3 hours) is the only part that calls Open-Meteo;
 * the page reads our own table.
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
            $weather = self::fetch($articles->values(), (int) $past_days);
            if ($weather === null) {
                $done['failed'] += $articles->count();
                continue;
            }
            foreach ($weather as $article_id => $rows) {
                $rows = array_map(fn ($r) => $r + ['article_id' => $article_id, 'is_forecast' => $r['date'] >= $today], $rows);
                // upsert sets created_at / updated_at itself
                Article_weather_day::upsert($rows, ['article_id', 'date']);
                $done['articles']++;
                $done['days'] += count($rows);
            }
        }
        return $done;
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
    private static function fetch(Collection $articles, int $past_days): ?array
    {
        $key = config('services.open_meteo.key');   // paid plan: other host + key
        try {
            $response = Http::timeout(20)->get($key ? 'https://customer-api.open-meteo.com/v1/forecast' : 'https://api.open-meteo.com/v1/forecast', [
                'latitude'  => $articles->map(fn ($a) => round($a->latitude, 4))->implode(','),
                'longitude' => $articles->map(fn ($a) => round($a->longitude, 4))->implode(','),
                'daily'     => 'temperature_2m_min,temperature_2m_max,temperature_2m_mean,snowfall_sum,rain_sum,showers_sum',
                'timezone'  => self::TZ,
                'past_days' => $past_days,
                'forecast_days' => self::FORECAST_DAYS,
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

    /** What the ice page shows. */
    public static function for_article(Article $article): array
    {
        $now = Carbon::now(self::TZ);
        $today = $now->toDateString();

        $rows = Article_weather_day::where('article_id', $article->id)
            ->where('date', '>=', $now->copy()->subDays(self::SHOWN_DAYS)->toDateString())
            ->orderBy('date')->get()
            // a past day that is still a forecast was never confirmed: not history
            ->reject(fn ($r) => $r->date < $today && $r->is_forecast)->values();

        if ($rows->isEmpty()) return ['available' => false];

        return [
            'available'  => true,
            'today'      => $today,
            'updated_at' => $rows->max('updated_at')->toIso8601String(),
            'days'       => $rows->map(fn ($r) => $r->only(['date', 't_min', 't_max', 't_mean', 'snow_cm', 'rain_mm'])),
            'trend'      => self::trend($rows, $today),
            'notes'      => self::notes($rows->keyBy('date'), $today),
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
