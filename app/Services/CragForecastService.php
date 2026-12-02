<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * 5-day climbing-conditions forecast for the outdoor areas, used by the
 * "Crag for today" picker. One Open-Meteo request (free, no key) for all
 * areas: hourly data for the last 3 days + the next 5, Tbilisi time.
 *
 * Rain decides the score. The rock's condition is simulated hour by hour
 * over the whole 8 days:
 *  - surface water: liquid rain wets it, snowmelt adds to it; it dries with
 *    the forecast evaporation (ET0: sun, warmth, wind, dry air), faster on
 *    sunny sectors, slower on shady ones, almost not at all when frozen;
 *  - seepage: part of every rain soaks in and drains for days, so a wet week
 *    leaves damp streaks after the surface is dry;
 *  - lying snow, and dew / fog dampness (air at its dew point).
 * Every daylight hour of each day is classed rain / snow / wet / damp /
 * risky / ok; climbable hours give 65 of the 100 points, temperature, wind
 * and humidity only adjust. Each area also gets a 5-day outlook (best day,
 * good days, dry spell).
 * docs/FUNCTIONS_DOCS/guide/crag_forecast.md
 */
class CragForecastService
{
    const API = 'https://api.open-meteo.com/v1/forecast';
    const CACHE_KEY = 'outdoor_area_forecast';
    const DAYS = 5;
    const PAST_DAYS = 3;
    const TZ = 'Asia/Tbilisi';
    // climbing window: from 09:00 (or sunrise) to 19:00 (or sunset)
    const WINDOW_FROM = 9;
    const WINDOW_TO = 18;

    // surface water on the rock (mm) above which it counts as wet / its cap
    const WET_AT = 0.3;
    const WET_CAP = 3.0;
    // seepage store (mm) above which damp streaks remain
    const SEEP_AT = 3.0;

    // how much each hour status counts towards climbable hours
    const HOUR_WEIGHT = ['ok' => 1, 'risk' => 0.7, 'damp' => 0.55, 'wet' => 0.2, 'snow' => 0.1, 'rain' => 0];

    /**
     * @param iterable $profiles get_area_profiles() rows (article_id, sun, shade…)
     * @param array    $coords   [article_id => [lat, lng]]
     */
    public static function forecast($profiles, array $coords): array
    {
        $cached = Cache::get(self::CACHE_KEY);
        if ($cached !== null) return $cached;

        $weather = self::fetch($coords);
        if ($weather === null) {
            $result = ['available' => false, 'days' => [], 'areas' => (object) [], 'outlook' => (object) []];
            Cache::put(self::CACHE_KEY, $result, 600); // API down: retry in 10 minutes
            return $result;
        }

        $by_id = collect($profiles)->keyBy('article_id');
        $areas = [];
        $outlook = [];
        foreach ($weather as $article_id => $data) {
            $days = self::score_area($data, $by_id->get($article_id, []));
            $areas[$article_id] = $days;
            $outlook[$article_id] = self::outlook($days);
        }

        $today = Carbon::now(self::TZ)->startOfDay();
        $result = [
            'available'  => true,
            'updated_at' => Carbon::now(self::TZ)->toIso8601String(),
            'days'       => array_map(fn ($i) => $today->copy()->addDays($i)->toDateString(), range(0, self::DAYS - 1)),
            'areas'      => (object) $areas,
            'outlook'    => (object) $outlook,
        ];
        Cache::put(self::CACHE_KEY, $result, 3600);
        return $result;
    }

    /** [article_id => ['hourly' => …, 'daily' => …]] or null when the API fails */
    private static function fetch(array $coords): ?array
    {
        if (!$coords) return [];
        $ids = array_keys($coords);
        try {
            $response = Http::timeout(10)->get(self::API, [
                'latitude'  => implode(',', array_map(fn ($c) => round($c[0], 4), $coords)),
                'longitude' => implode(',', array_map(fn ($c) => round($c[1], 4), $coords)),
                'hourly'    => 'temperature_2m,dew_point_2m,rain,showers,snowfall,snow_depth,precipitation_probability,wind_gusts_10m,relative_humidity_2m,weather_code,cloud_cover,et0_fao_evapotranspiration,sunshine_duration',
                'daily'     => 'sunrise,sunset',
                'timezone'  => self::TZ,
                'past_days' => self::PAST_DAYS,
                'forecast_days' => self::DAYS,
            ]);
            if (!$response->successful()) {
                Log::warning('Crag forecast: Open-Meteo HTTP ' . $response->status());
                return null;
            }
            $json = $response->json();
            // one location → a single object, several → a list
            if (isset($json['hourly'])) $json = [$json];
            if (!is_array($json) || count($json) !== count($ids)) return null;

            $out = [];
            foreach ($ids as $i => $id) {
                if (empty($json[$i]['hourly']['time'])) continue;
                $out[$id] = ['hourly' => $json[$i]['hourly'], 'daily' => $json[$i]['daily'] ?? []];
            }
            return $out;
        } catch (\Throwable $e) {
            Log::warning('Crag forecast: ' . $e->getMessage());
            return null;
        }
    }

    private static function score_area(array $data, $profile): array
    {
        $profile = (array) $profile;
        $sunny = !empty($profile['sun']);
        $shady = !empty($profile['shade']);
        $h = $data['hourly'];

        // daylight per date: first / last full climbing hour
        $light = [];
        foreach ($data['daily']['time'] ?? [] as $i => $date) {
            $rise = self::hour_of($data['daily']['sunrise'][$i] ?? null, 7.5);
            $set = self::hour_of($data['daily']['sunset'][$i] ?? null, 19.5);
            $light[$date] = [max(self::WINDOW_FROM, (int) ceil($rise)), min(self::WINDOW_TO, (int) floor($set) - 1)];
        }

        $v = fn ($k, $i, $d = 0) => isset($h[$k][$i]) && $h[$k][$i] !== null ? (float) $h[$k][$i] : $d;
        $rows = [];
        foreach ($h['time'] as $i => $time) {
            $rows[] = [
                'date'  => substr($time, 0, 10),
                'hour'  => (int) substr($time, 11, 2),
                't'     => $v('temperature_2m', $i, 10),
                'dew'   => $v('dew_point_2m', $i, 0),
                'liquid'=> $v('rain', $i) + $v('showers', $i),
                'snowfall' => $v('snowfall', $i),          // cm
                'snow_depth' => $v('snow_depth', $i),      // m
                'prob'  => (int) $v('precipitation_probability', $i),
                'gust'  => $v('wind_gusts_10m', $i),
                'hum'   => $v('relative_humidity_2m', $i, 70),
                'code'  => (int) $v('weather_code', $i),
                'cloud' => $v('cloud_cover', $i, 50),
                'et0'   => $v('et0_fao_evapotranspiration', $i),
                'sun'   => $v('sunshine_duration', $i) / 3600, // 0…1 of the hour
            ];
        }

        // ---- rock condition, hour by hour over the whole series ----
        $wet = 0.0;
        $seep = 0.0;
        $prev_depth = null;
        foreach ($rows as $i => $r) {
            $r['night'] = $r['hour'] < 8 || $r['hour'] > 18;
            // snowmelt: the snow depth dropping above 0 °C (1 cm of snow ≈ 1 mm of water)
            $melt = $prev_depth !== null && $r['t'] > 0 ? max(0, $prev_depth - $r['snow_depth']) * 100 : 0;
            $prev_depth = $r['snow_depth'];
            $water = $r['liquid'] + $melt;

            if ($water >= 0.1) {
                $wet = min(self::WET_CAP, $wet + $water);
                $seep = min(12, $seep + $water * 0.25);
            } else {
                $wet = max(0, $wet - self::drying_rate($r, $sunny, $shady));
            }
            // the soaked-in water drains slowly (≈ 2–3 days after a wet spell)
            $seep = max(0, $seep - (0.02 + 0.3 * $r['et0']));

            $rows[$i]['wet'] = $wet;
            $rows[$i]['seep'] = $seep;
        }

        $by_date = [];
        foreach ($rows as $i => $r) $by_date[$r['date']][] = $i;

        $today = Carbon::now(self::TZ)->startOfDay();
        $days = [];
        for ($d = 0; $d < self::DAYS; $d++) {
            $key = $today->copy()->addDays($d)->toDateString();
            [$from, $to] = $light[$key] ?? [self::WINDOW_FROM, self::WINDOW_TO];
            $idx = array_values(array_filter($by_date[$key] ?? [], fn ($i) => $rows[$i]['hour'] >= $from && $rows[$i]['hour'] <= $to));
            if (!$idx) continue;

            // rain + snow (as water) in the 72 hours before the window opens
            $first = $idx[0];
            $before = 0.0;
            for ($i = max(0, $first - 72); $i < $first; $i++) $before += $rows[$i]['liquid'] + $rows[$i]['snowfall'] * 0.7;

            $day = self::score_day($key, array_map(fn ($i) => $rows[$i], $idx), $before, $sunny, $shady);
            $day['confidence'] = $d <= 1 ? 'high' : ($d === 2 ? 'medium' : 'low');
            $days[] = $day;
        }
        return $days;
    }

    private static function hour_of(?string $iso, float $default): float
    {
        if (!$iso || strlen($iso) < 16) return $default;
        return (int) substr($iso, 11, 2) + (int) substr($iso, 14, 2) / 60;
    }

    /** mm of surface water an hour without rain takes off the rock */
    private static function drying_rate(array $r, bool $sunny, bool $shady): float
    {
        // evaporation (ET0) already folds in sun, warmth, wind and humidity
        $rate = ($r['night'] ? 0.04 : 0.1) + 2.0 * $r['et0'];
        $rate *= 1 + min(40, $r['gust']) / 80;
        if (!$r['night'] && $r['sun'] >= 0.5) $rate *= $sunny ? 1.4 : 1.1; // sun on the wall
        if ($shady && !$sunny) $rate *= 0.7;
        if ($r['t'] < 0) $rate *= 0.3;                  // frozen: ice, hardly dries
        if ($r['hum'] >= 95) $rate *= 0.3;              // fog / saturated air
        return $rate;
    }

    private static function hour_status(array $r): string
    {
        if ($r['liquid'] >= 0.1 || $r['snowfall'] >= 0.1 || $r['code'] >= 95) return 'rain';
        if ($r['snow_depth'] >= 0.05) return 'snow';
        if ($r['wet'] >= self::WET_AT) return 'wet';
        // damp: seepage streaks, or dew / fog (air at its dew point)
        if ($r['seep'] >= self::SEEP_AT || $r['hum'] >= 97 || $r['t'] - $r['dew'] <= 1) return 'damp';
        if ($r['prob'] >= 50) return 'risk';
        return 'ok';
    }

    private static function score_day(string $date, array $w, float $rain_before, bool $sunny, bool $shady): array
    {
        $n = count($w);
        $temps = array_column($w, 't');
        $t_min = min($temps);
        $t_max = max($temps);
        $t_avg = array_sum($temps) / $n;
        $rain = array_sum(array_column($w, 'liquid')) + array_sum(array_column($w, 'snowfall')) * 0.7;
        $prob = max(array_column($w, 'prob'));
        $gust = max(array_column($w, 'gust'));
        $hum = array_sum(array_column($w, 'hum')) / $n;
        $cloud = array_sum(array_column($w, 'cloud')) / $n;
        $sun_frac = array_sum(array_column($w, 'sun')) / $n;
        $storm = (bool) array_filter($w, fn ($r) => $r['code'] >= 95);
        $snowing = array_sum(array_column($w, 'snowfall')) >= 0.3;
        $snow_lying = max(array_column($w, 'snow_depth')) >= 0.05;

        // ---- rain analysis: every daylight hour ----
        $hours = [];
        $climb = 0.0;
        foreach ($w as $r) {
            $s = self::hour_status($r);
            // rain almost certain (≥ 80 %) counts less than a 50 % chance
            $weight = $s === 'risk' && $r['prob'] >= 80 ? 0.5 : self::HOUR_WEIGHT[$s];
            $hours[] = ['h' => $r['hour'], 's' => $s];
            $climb += $weight;
        }
        $statuses = array_column($hours, 's');
        $is = fn ($s) => array_keys(array_filter($statuses, fn ($x) => $x === $s));
        $rain_hours = $is('rain');
        $wet_hours = $is('wet');
        $damp_hours = $is('damp');
        $climb_hours = count(array_filter($statuses, fn ($s) => in_array($s, ['ok', 'risk', 'damp'], true)));
        // short winter days: 70 % of the daylight window is a full day
        $target = max(4, round($n * 0.7));

        $reasons = [['key' => 'climb_hours', 'n' => $climb_hours, 'of' => $n]];
        if ($rain_hours) {
            $first = $hours[min($rain_hours)]['h'];
            $last = $hours[max($rain_hours)]['h'];
            $rest = array_slice($statuses, max($rain_hours) + 1);
            if ($snowing) $reasons[] = ['key' => 'snow'];
            elseif ($storm) $reasons[] = ['key' => 'storm'];
            elseif ($first >= 12 && min($rain_hours) >= 3) $reasons[] = ['key' => 'rain_later', 'n' => $first];
            elseif (count($rest) >= 3 && $last < 15) $reasons[] = ['key' => 'rain_until', 'n' => $last + 1];
            else $reasons[] = ['key' => 'rain', 'n' => round($rain, 1)];
        } elseif ($prob >= 40) {
            $reasons[] = ['key' => 'showers', 'n' => $prob];
        }
        if ($snow_lying && !$snowing) $reasons[] = ['key' => 'snow_lying'];
        if ($wet_hours) {
            $last_wet = max($wet_hours);
            $dries = $last_wet < $n - 1 && !in_array('wet', array_slice($statuses, $last_wet + 1), true) && !$rain_hours;
            $icy = $t_max <= 0;
            $reasons[] = $dries ? ['key' => 'dries_by', 'n' => $hours[$last_wet]['h'] + 1] : ['key' => $icy ? 'icy' : 'wet_rock'];
        }
        if (count($damp_hours) >= 2) {
            $seepy = (bool) array_filter($w, fn ($r) => $r['seep'] >= self::SEEP_AT);
            $reasons[] = ['key' => $seepy ? 'seepage' : 'dew'];
        }
        if (!$rain_hours && !$wet_hours && !$damp_hours && $prob < 40) {
            $reasons[] = $rain_before < 0.5 ? ['key' => 'dry_days'] : ['key' => 'dry'];
        }

        $score = min(1, $climb / $target) * 65;

        // ---- temperature (20), wind (10), humidity (5): adjust only ----
        $feel = $t_avg;
        $temp_pts = 20;
        if ($t_avg < 12 && $sunny && $sun_frac >= 0.3) { $feel += 7 * $sun_frac; $reasons[] = ['key' => 'sun_warms']; }
        if ($t_avg > 22 && $shady) { $feel -= 5; $reasons[] = ['key' => 'shade_cools']; }
        if ($feel < 10) {
            $temp_pts = max(0, 20 - (10 - $feel) * 1.5);
            $reasons[] = ['key' => 'cold', 'n' => (int) round($t_max)];
        } elseif ($feel > 24) {
            $temp_pts = max(0, 20 - ($feel - 24) * 1.5);
            $reasons[] = ['key' => 'hot', 'n' => (int) round($t_max)];
        } else {
            $reasons[] = ['key' => 'good_temp', 'n' => (int) round($t_max)];
        }
        $score += $temp_pts;
        $score += $gust > 35 ? max(0, 10 - ($gust - 35) * 0.4) : 10;
        if ($gust > 35) $reasons[] = ['key' => 'windy', 'n' => (int) round($gust)];
        $score += $hum > 80 ? max(0, 5 - ($hum - 80) * 0.25) : 5;
        if ($hum > 88 && !$rain_hours) $reasons[] = ['key' => 'humid'];

        if ($snowing) $score -= 20;
        if ($t_max <= 3) $score -= 10; // freezing: ice and numb fingers

        $score = (int) round(max(0, min(100, $score)));

        return [
            'date'        => $date,
            'score'       => $score,
            'label'       => self::label($score),
            'icon'        => $storm ? 'storm' : ($snowing ? 'snow' : ($rain_hours ? 'rain' : ($cloud > 70 ? 'cloud' : ($cloud > 30 ? 'partly' : 'sun')))),
            't_min'       => (int) round($t_min),
            't_max'       => (int) round($t_max),
            'rain_mm'     => round($rain, 1),
            'rain_prob'   => (int) $prob,
            'rain_before' => round($rain_before, 1),
            'climb_hours' => $climb_hours,
            'window'      => [$w[0]['hour'], $w[$n - 1]['hour'] + 1],
            'gust'        => (int) round($gust),
            'wet_rock'    => (bool) $wet_hours,
            'hours'       => $hours,
            'reasons'     => $reasons,
        ];
    }

    private static function label(int $score): string
    {
        return $score >= 75 ? 'great' : ($score >= 55 ? 'good' : ($score >= 35 ? 'fair' : 'poor'));
    }

    /**
     * 5-day summary: best day (a sure day beats a slightly better far one),
     * good days (score ≥ 55) and the longest run of them.
     */
    private static function outlook(array $days): array
    {
        if (!$days) return ['best_date' => null, 'best_score' => 0, 'good_days' => 0, 'streak' => null];
        $penalty = ['high' => 0, 'medium' => 3, 'low' => 6];
        $best = null;
        foreach ($days as $d) {
            if ($best === null || $d['score'] - $penalty[$d['confidence']] > $best['score'] - $penalty[$best['confidence']]) $best = $d;
        }
        $good = 0; $run = 0; $streak = null; $start = null;
        foreach ($days as $d) {
            if ($d['score'] >= 55) {
                $good++; $run++;
                if ($run === 1) $start = $d['date'];
                if ($run >= 2 && (!$streak || $run > $streak['days'])) $streak = ['from' => $start, 'to' => $d['date'], 'days' => $run];
            } else {
                $run = 0;
            }
        }
        return ['best_date' => $best['date'], 'best_score' => $best['score'], 'good_days' => $good, 'streak' => $streak];
    }
}
