<?php

namespace App\Services\Training;

use Carbon\CarbonImmutable;

/**
 * Deterministic, rule-based next-session planner for the training app.
 *
 * NO AI / ML / external calls: fixed formulas, thresholds and if/else rules
 * only — the same state always gives the same result, and every decision
 * carries a reason code. Every function here is pure (arrays in, arrays out);
 * the database side is PlannerStateLoader + TrainingFeedbackService.
 *
 * To tune: change the constants below and bump ALGORITHM_VERSION.
 * Spec + rule tables: docs/FUNCTIONS_DOCS/training/adaptive_planner.md
 */
final class NextSessionPlanner
{
    public const ALGORITHM_VERSION = 'adaptive-1';

    public const DEFAULT_TZ = 'Asia/Tbilisi';

    public const PAIN_AREAS = ['fingers', 'wrist', 'elbow', 'shoulder', 'back', 'skin'];

    public const TYPES = ['fingerboard', 'campus', 'flexibility', 'strength', 'endurance'];

    // §4.2 defaults when a training's own metadata is NULL
    public const TYPE_DEFAULTS = [
        //               intensity, stress areas,                       rest h (RPE ≥ 8), rest h (else), min experience
        'fingerboard' => ['intensity' => 4, 'stress' => ['fingers', 'wrist', 'elbow'],    'rest_hard' => 48, 'rest' => 36, 'min_exp' => 1.0],
        'campus'      => ['intensity' => 5, 'stress' => ['fingers', 'elbow', 'shoulder'], 'rest_hard' => 72, 'rest' => 48, 'min_exp' => 2.0],
        'strength'    => ['intensity' => 3, 'stress' => ['shoulder', 'elbow', 'back'],    'rest_hard' => 48, 'rest' => 24, 'min_exp' => 0.0],
        'endurance'   => ['intensity' => 3, 'stress' => ['fingers', 'elbow'],             'rest_hard' => 24, 'rest' => 12, 'min_exp' => 0.0],
        'flexibility' => ['intensity' => 1, 'stress' => [],                               'rest_hard' => 0,  'rest' => 0,  'min_exp' => 0.0],
    ];

    public const DIFFICULTY_INTENSITY = ['easy' => 2, 'medium' => 3, 'hard' => 4];

    public const HARD_RPE = 8;                 // RPE ≥ this uses the "hard" recovery window

    public const TYPE_EQUIPMENT = ['fingerboard' => 'fingerboard', 'campus' => 'campus_board'];

    public const UNKNOWN_EXPERIENCE_YEARS = 0.5;

    // §4.4 progression
    public const LEVEL_MIN = -5;
    public const LEVEL_MAX = 12;
    public const COLD_START_FEEDBACKS = 3;     // fewer than this in total = cold start
    public const COLD_START_MAX_LEVEL = 1;

    // Each +1 level applies the next action of the type's cycle; −1 levels walk the reversed cycle.
    public const LADDERS = [
        'fingerboard' => ['reps', 'hangTime', 'sets'],
        'campus'      => ['reps', 'sets'],
        'strength'    => ['reps', 'sets'],
        'endurance'   => ['reps', 'sets', 'restTime'],
        'flexibility' => ['hold'],
    ];
    public const FINGERBOARD_LADDER_EXTRA = 2;  // fingerboard ladder: reps / sets at most base + 2
    public const DEFAULT_CAP_HANG_EXTRA = 5;    // hangTime ≤ base + 5 …
    public const FINGERBOARD_HANG_MAX = 15;     // … and ≤ 15 s on fingerboard (never below the authored base)
    public const DEFAULT_CAP_REPS_EXTRA = 4;
    public const DEFAULT_CAP_SETS_EXTRA = 3;
    public const DEFAULT_MIN_REST = 2;
    public const FLOOR_REPS = 1;
    public const FLOOR_SETS = 1;
    public const FLOOR_HANG = 3;
    public const FLEX_HOLD_STEP = 5;            // flexibility: +5 s hold per level
    public const ENDURANCE_REST_FACTOR = 0.9;   // endurance: −10 % rest per step

    // Step-mode trainings
    public const STEP_SCALE_PER_LEVEL = 0.05;
    public const STEP_SCALE_MIN = 0.75;
    public const STEP_SCALE_MAX = 1.5;
    public const STEP_WORK_MIN = 3;
    public const STEP_REST_MIN = 2;

    // §4.3 readiness
    public const READINESS_BASE = 70;
    public const ACWR_SPIKE = 1.5;
    public const ACWR_HIGH = 1.3;
    public const ACWR_LOW = 0.8;
    // ACWR needs a chronic base: with every session inside the last 7 days the rolling
    // ratio is always ~4, so it is only computed once a session ≥ 21 days old exists.
    public const ACWR_MIN_HISTORY_DAYS = 21;
    public const MONOTONY_MAX = 2.0;
    public const MONOTONY_CAP = 10.0;           // reported value when the 7 daily loads are identical and > 0

    // §4.6 scoring
    public const TARGET_GAP_DAYS = ['fingerboard' => 3, 'campus' => 4, 'strength' => 3, 'endurance' => 2, 'flexibility' => 2];
    public const W_NEED = 1.0;
    public const W_FIT = 0.8;
    public const W_ENJOY = 0.3;
    public const VARIETY_PENALTY = -0.6;
    public const SUCCESS_BONUS = 0.3;

    public const ACTIONS = ['progress', 'repeat', 'deload', 'rest', 'switch_type', 'recover'];

    // ───────────────────────── training metadata ─────────────────────────

    /**
     * Normalises one training (DB row as array) into what the planner needs.
     *
     * @param array $row slug, type, difficulty, intensity, stress_areas, min_rest_hours, progression,
     *                   min_experience_years, hang_time, rest_time, reps, sets, recover_time,
     *                   category_group_id, product_ids[], steps[] (phase, duration_seconds, …)
     */
    public static function trainingMeta(array $row): array
    {
        $type = in_array($row['type'] ?? null, self::TYPES, true) ? $row['type'] : 'strength';
        $d = self::TYPE_DEFAULTS[$type];

        $stress = $row['stress_areas'] ?? null;
        $stress = is_array($stress) ? array_values(array_intersect(self::PAIN_AREAS, $stress)) : $d['stress'];

        $intensity = $row['intensity'] ?? null;
        if ($intensity === null || $intensity === '') {
            $intensity = self::DIFFICULTY_INTENSITY[$row['difficulty'] ?? ''] ?? $d['intensity'];
        }

        return [
            'id'                => (string) $row['slug'],
            'type'              => $type,
            // warmup | cooldown | both = only a warm-up / cool-down: allowed() keeps it out of sessions
            'role'              => (string) ($row['role'] ?? 'workout'),
            'intensity'         => max(1, min(5, (int) $intensity)),
            'stress_areas'      => $stress,
            'min_rest_hours'    => isset($row['min_rest_hours']) && $row['min_rest_hours'] !== '' ? (int) $row['min_rest_hours'] : null,
            'min_experience'    => isset($row['min_experience_years']) && $row['min_experience_years'] !== '' ? (float) $row['min_experience_years'] : $d['min_exp'],
            'caps'              => is_array($row['progression'] ?? null) ? $row['progression'] : [],
            'base'              => [
                'hangTime'    => (int) ($row['hang_time'] ?? 7),
                'restTime'    => (int) ($row['rest_time'] ?? 3),
                'reps'        => (int) ($row['reps'] ?? 6),
                'sets'        => (int) ($row['sets'] ?? 4),
                'recoverTime' => (int) ($row['recover_time'] ?? 180),
            ],
            'steps'             => array_values($row['steps'] ?? []),
            'category_group_id' => isset($row['category_group_id']) ? (int) $row['category_group_id'] : null,
            // any one of these opens it; older rows only carry the single id
            'category_group_ids' => array_values(array_map('intval', $row['category_group_ids']
                ?? (isset($row['category_group_id']) ? [$row['category_group_id']] : []))),
            'product_ids'       => array_values(array_map('intval', $row['product_ids'] ?? [])),
        ];
    }

    /** Recovery window (hours) a finished session imposes on areas it stressed. */
    public static function recoveryHours(?array $meta, string $type, int $rpe): int
    {
        if ($meta && $meta['min_rest_hours'] !== null) return $meta['min_rest_hours'];
        $d = self::TYPE_DEFAULTS[$type] ?? self::TYPE_DEFAULTS['strength'];
        return $rpe >= self::HARD_RPE ? $d['rest_hard'] : $d['rest'];
    }

    // ───────────────────────── §4.1 load ─────────────────────────

    /**
     * Minutes of work for the load. duration 0 (skipped through) → estimate from params.
     * @param array $fb duration_seconds, params{hangTime,restTime,reps,sets,recoverTime}
     */
    public static function effectiveMinutes(array $fb): float
    {
        $sec = (int) ($fb['duration_seconds'] ?? 0);
        if ($sec <= 0) {
            $p = $fb['params'] ?? [];
            $sets = max(1, (int) ($p['sets'] ?? 1));
            $reps = max(1, (int) ($p['reps'] ?? 1));
            $sec = 12 + $sets * ($reps * (int) ($p['hangTime'] ?? 0) + ($reps - 1) * (int) ($p['restTime'] ?? 0))
                + ($sets - 1) * (int) ($p['recoverTime'] ?? 0);
        }
        return min(120.0, max(1.0, $sec / 60));
    }

    /**
     * Share of the planned work done, for stopped sessions (0.2 .. 1).
     * Step mode: steps_completed / steps_total. Otherwise sets_completed = finished
     * sets and reps_completed = reps finished in the set that was in progress.
     */
    public static function completion(array $fb): float
    {
        if (($fb['status'] ?? 'completed') !== 'stopped') return 1.0;

        if (!empty($fb['steps_total'])) {
            $c = (int) ($fb['steps_completed'] ?? 0) / (int) $fb['steps_total'];
        } else {
            $p = $fb['params'] ?? [];
            $reps = max(1, (int) ($p['reps'] ?? 1));
            $planned = max(1, (int) ($p['sets'] ?? 1)) * $reps;
            $done = (int) ($fb['sets_completed'] ?? 0) * $reps + min($reps - 1, (int) ($fb['reps_completed'] ?? 0));
            $c = $done / $planned;
        }
        return min(1.0, max(0.2, $c));
    }

    /** Foster session-RPE load: rpe × effective minutes (× completion when stopped). */
    public static function sessionLoad(array $fb): int
    {
        return (int) round((int) $fb['rpe'] * self::effectiveMinutes($fb) * self::completion($fb));
    }

    // ───────────────────────── §4.4 progression ─────────────────────────

    /**
     * New progression state after one feedback on that training.
     *
     * @param array $prog  ['level' => int, 'consecutive_ok' => int]
     * @param array $fb    pain_level, status, stop_reason, difficulty, rpe
     * @return array{level:int, consecutive_ok:int, change:int, rule:string}
     */
    public static function updateProgression(array $prog, array $fb, bool $coldStart = false): array
    {
        $level = (int) ($prog['level'] ?? 0);
        $ok = (int) ($prog['consecutive_ok'] ?? 0);
        $before = $level;
        $rpe = (int) $fb['rpe'];
        $stopped = ($fb['status'] ?? '') === 'stopped';

        if (($fb['pain_level'] ?? 'none') === 'sharp') {
            $level -= 2; $ok = 0; $rule = 'pain_sharp';
        } elseif ($stopped && in_array($fb['stop_reason'] ?? null, ['too_hard', 'pain'], true)) {
            $level -= 1; $ok = 0; $rule = 'too_hard';
        } elseif ($stopped) {
            $rule = 'hold';                         // no_time / equipment / other: not a fitness signal
        } elseif ($fb['difficulty'] === 'too_hard' || $rpe >= 9) {
            $level -= 1; $ok = 0; $rule = 'too_hard';
        } elseif ($fb['difficulty'] === 'too_easy' && $rpe <= 6) {
            $level += 1; $ok = 0; $rule = 'too_easy';
        } elseif ($fb['difficulty'] === 'just_right' && $rpe <= 7) {
            $ok += 1;
            if ($ok >= 2) { $level += 1; $ok = 0; $rule = 'progress_streak'; } else { $rule = 'repeat_consolidate'; }
        } else {
            $rule = 'hold';                         // just_right at RPE 8, or too_easy at RPE ≥ 7
        }

        $max = $coldStart ? min(self::LEVEL_MAX, max($before, self::COLD_START_MAX_LEVEL)) : self::LEVEL_MAX;
        $level = max(self::LEVEL_MIN, min($max, $level));

        return ['level' => $level, 'consecutive_ok' => min(255, $ok), 'change' => $level <=> $before, 'rule' => $rule];
    }

    /** Effective caps for a training: trainings.progression overrides, else defaults from its base. */
    public static function caps(array $meta): array
    {
        $b = $meta['base'];
        $c = $meta['caps'];
        $hangMax = $b['hangTime'] + self::DEFAULT_CAP_HANG_EXTRA;
        if ($meta['type'] === 'fingerboard') $hangMax = max($b['hangTime'], min($hangMax, self::FINGERBOARD_HANG_MAX));

        return [
            'maxHangTime' => isset($c['maxHangTime']) ? max(self::FLOOR_HANG, (int) $c['maxHangTime']) : $hangMax,
            'maxReps'     => isset($c['maxReps']) ? max(self::FLOOR_REPS, (int) $c['maxReps']) : $b['reps'] + self::DEFAULT_CAP_REPS_EXTRA,
            'maxSets'     => isset($c['maxSets']) ? max(self::FLOOR_SETS, (int) $c['maxSets']) : $b['sets'] + self::DEFAULT_CAP_SETS_EXTRA,
            'minRestTime' => isset($c['minRestTime']) ? max(0, (int) $c['minRestTime']) : self::DEFAULT_MIN_REST,
        ];
    }

    /** Personal legacy params for a level: the type's ladder applied step by step from the base. */
    public static function paramsForLevel(array $meta, int $level): array
    {
        $p = $meta['base'];
        if ($level === 0) return $p;

        $b = $meta['base'];
        $caps = self::caps($meta);
        $fb = $meta['type'] === 'fingerboard';
        $up = $level > 0;
        $cycle = self::LADDERS[$meta['type']] ?? ['reps', 'sets'];
        if (!$up) $cycle = array_reverse($cycle);

        $apply = function (string $a, array $p) use ($up, $b, $caps, $fb): ?array {
            switch ($a) {
                case 'reps':
                    $max = $fb ? min($caps['maxReps'], $b['reps'] + self::FINGERBOARD_LADDER_EXTRA) : $caps['maxReps'];
                    if ($up ? $p['reps'] >= $max : $p['reps'] <= self::FLOOR_REPS) return null;
                    $p['reps'] += $up ? 1 : -1;
                    return $p;
                case 'sets':
                    $max = $fb ? min($caps['maxSets'], $b['sets'] + self::FINGERBOARD_LADDER_EXTRA) : $caps['maxSets'];
                    if ($up ? $p['sets'] >= $max : $p['sets'] <= self::FLOOR_SETS) return null;
                    $p['sets'] += $up ? 1 : -1;
                    return $p;
                case 'hangTime':
                    if ($up ? $p['hangTime'] >= $caps['maxHangTime'] : $p['hangTime'] <= self::FLOOR_HANG) return null;
                    $p['hangTime'] += $up ? 1 : -1;
                    return $p;
                case 'hold':
                    $n = $p['hangTime'] + ($up ? self::FLEX_HOLD_STEP : -self::FLEX_HOLD_STEP);
                    $n = $up ? min($caps['maxHangTime'], $n) : max(self::FLOOR_HANG, $n);
                    if ($n === $p['hangTime']) return null;
                    $p['hangTime'] = $n;
                    return $p;
                case 'restTime':
                    $n = $up ? (int) round($p['restTime'] * self::ENDURANCE_REST_FACTOR) : (int) round($p['restTime'] / self::ENDURANCE_REST_FACTOR);
                    if ($up) {
                        $n = max($caps['minRestTime'], min($p['restTime'] - 1, $n));
                        if ($n >= $p['restTime']) return null;
                    } else {
                        $n = max($p['restTime'] + 1, $n);
                    }
                    $p['restTime'] = $n;
                    return $p;
            }
            return null;
        };

        $steps = abs($level);
        $applied = 0;
        $stuck = 0;
        for ($i = 0; $applied < $steps && $stuck < count($cycle); $i++) {
            $next = $apply($cycle[$i % count($cycle)], $p);
            if ($next === null) { $stuck++; continue; }
            $p = $next; $applied++; $stuck = 0;
        }
        return $p;
    }

    public static function stepScale(int $level): float
    {
        return round(max(self::STEP_SCALE_MIN, min(self::STEP_SCALE_MAX, 1 + self::STEP_SCALE_PER_LEVEL * $level)), 2);
    }

    /**
     * Scales step durations: hang/work × scale, rest/recover × (2 − scale); prepare/stretch untouched.
     * A 0-second step is untimed (campus hangs: the climber taps Done) and stays 0.
     */
    public static function scaleSteps(array $steps, float $scale): array
    {
        return array_map(function ($s) use ($scale) {
            $d = (int) ($s['duration_seconds'] ?? $s['durationSeconds'] ?? 0);
            $phase = $s['phase'] ?? '';
            if ($d <= 0) {
                $d = 0;
            } elseif (in_array($phase, ['hang', 'work'], true)) {
                $d = max(self::STEP_WORK_MIN, (int) round($d * $scale));
            } elseif (in_array($phase, ['rest', 'recover'], true)) {
                $d = max(self::STEP_REST_MIN, (int) round($d * (2 - $scale)));
            }
            $s['duration_seconds'] = $d;
            return $s;
        }, $steps);
    }

    /** final params − base, zeros omitted */
    public static function adjustments(array $base, array $params): array
    {
        $out = [];
        foreach ($params as $k => $v) {
            $diff = $v - ($base[$k] ?? 0);
            if ($diff != 0) $out[$k] = $diff;
        }
        return $out;
    }

    // ───────────────────────── §4.3 readiness ─────────────────────────

    /**
     * @param array $feedbacks newest first; each: completed_at (CarbonImmutable), session_load, rpe, energy, pain_level
     * @return array{readiness:int, parts:array, acute:int, chronic:float, acwr:?float, monotony:float, sessions28:int}
     */
    public static function readiness(array $feedbacks, CarbonImmutable $now, string $tz): array
    {
        $acute = 0; $sum28 = 0; $n28 = 0; $history = false;
        $daily = [];
        $today = $now->setTimezone($tz)->startOfDay();
        for ($i = 0; $i < 7; $i++) $daily[$today->subDays($i)->toDateString()] = 0;

        foreach ($feedbacks as $f) {
            $age = $now->getTimestamp() - $f['completed_at']->getTimestamp();
            if ($age < 0) $age = 0;
            if ($age < 28 * 86400) { $sum28 += $f['session_load']; $n28++; }
            if ($age < 7 * 86400) $acute += $f['session_load'];
            if ($age >= self::ACWR_MIN_HISTORY_DAYS * 86400) $history = true;
            $day = $f['completed_at']->setTimezone($tz)->toDateString();
            if (array_key_exists($day, $daily)) $daily[$day] += $f['session_load'];
        }

        $chronic = $sum28 / 4;
        $acwr = $chronic > 0 && $history ? round($acute / $chronic, 3) : null;

        $mean = array_sum($daily) / 7;
        $var = 0;
        foreach ($daily as $v) $var += ($v - $mean) ** 2;
        $sd = sqrt($var / 7);
        $monotony = $sd > 0 ? round(min(self::MONOTONY_CAP, $mean / $sd), 3) : ($mean > 0 ? self::MONOTONY_CAP : 0.0);

        $parts = ['base' => self::READINESS_BASE];
        if ($acwr !== null) {
            if ($acwr > self::ACWR_SPIKE) $parts['acwr'] = -25;
            elseif ($acwr > self::ACWR_HIGH) $parts['acwr'] = -10;
            elseif ($acwr < self::ACWR_LOW && $n28 >= 3) $parts['acwr'] = 5;
        }
        if ($monotony > self::MONOTONY_MAX) $parts['monotony'] = -10;

        $last = $feedbacks[0] ?? null;
        if ($last) {
            if ($last['energy'] === 'drained') $parts['energy'] = -10;
            elseif ($last['energy'] === 'fresh') $parts['energy'] = 10;

            $hours = ($now->getTimestamp() - $last['completed_at']->getTimestamp()) / 3600;
            if ($last['rpe'] >= 9 && $hours < 48) $parts['hard_last'] = -15;
            if ($hours < 12) $parts['recent'] = -15;
            elseif ($hours > 72) $parts['rested'] = 10;
        }

        $mildDays = [];
        foreach ($feedbacks as $f) {
            if (($f['pain_level'] ?? 'none') === 'mild' && $now->getTimestamp() - $f['completed_at']->getTimestamp() < 7 * 86400) {
                $mildDays[$f['completed_at']->setTimezone($tz)->toDateString()] = true;
            }
        }
        if ($mildDays) $parts['mild_pain'] = -min(20, 10 * count($mildDays));

        return [
            'readiness'  => max(0, min(100, array_sum($parts))),
            'parts'      => $parts,
            'acute'      => $acute,
            'chronic'    => round($chronic, 1),
            'acwr'       => $acwr,
            'monotony'   => $monotony,
            'sessions28' => $n28,
        ];
    }

    // ───────────────────────── §4.6 decision ─────────────────────────

    /**
     * Picks the one next session.
     *
     * @param array $state
     *   now (CarbonImmutable), tz,
     *   feedbacks: newest first — id, training_id, training_type, is_custom, status, completed_at, rpe, difficulty,
     *              pain_level, pain_areas[], energy, enjoyment, stop_reason, session_load
     *   feedback_total: int,
     *   trainings: [slug => trainingMeta()] — published only,
     *   entitled: [category_group_id…],
     *   profile: experience_years ?float, equipment ?array (null = unknown), products array,
     *   progressions: [slug => ['level' => int]],
     *   last_change: int (−1/0/+1 — what feedback[0] did to its training's level), last_rule: string,
     *   plan: null | ['id', 'start_date' (Y-m-d), 'weeks', 'sessions' => [['day_index', 'training_ids' => [slug…]]]]
     * @return array action, training_id, recommended_date, rest_days, readiness, reason_code, reason_params,
     *               warnings, level, params, step_scale, steps, adjustments, inputs
     */
    public static function decide(array $state): array
    {
        /** @var CarbonImmutable $now */
        $now = $state['now'];
        $tz = $state['tz'] ?? self::DEFAULT_TZ;
        $today = $now->setTimezone($tz)->startOfDay();
        $fbs = array_values($state['feedbacks'] ?? []);
        $trainings = $state['trainings'] ?? [];
        ksort($trainings);
        $L = $fbs[0] ?? null;
        $cold = ($state['feedback_total'] ?? count($fbs)) < self::COLD_START_FEEDBACKS;

        $read = self::readiness($fbs, $now, $tz);
        $r = $read['readiness'];

        // ── pain exclusions (§4.5) ──
        // sharp pain in the last 7 days; mild pain on 2 distinct days less than 7 days
        // apart → the area stays excluded for 7 days after the later of them
        $sharpAreas = [];
        $mildByArea = [];
        foreach ($fbs as $f) {
            $age = $now->getTimestamp() - $f['completed_at']->getTimestamp();
            if ($age >= 14 * 86400) continue;
            $areas = self::painAreasOf($f, $trainings);
            if ($f['pain_level'] === 'sharp' && $age < 7 * 86400) $sharpAreas = array_merge($sharpAreas, $areas);
            if ($f['pain_level'] === 'mild') {
                foreach ($areas as $a) $mildByArea[$a][$f['completed_at']->setTimezone($tz)->toDateString()] = true;
            }
        }
        $excluded = $sharpAreas;
        $todayStr = $now->setTimezone($tz)->toDateString();
        foreach ($mildByArea as $a => $days) {
            $days = array_keys($days);
            rsort($days);
            $latest = CarbonImmutable::parse($days[0], $tz);
            if (count($days) < 2 || $latest->diffInDays(CarbonImmutable::parse($todayStr, $tz)) >= 7) continue;
            if ($latest->diffInDays(CarbonImmutable::parse($days[1], $tz), true) < 7) $excluded[] = $a;
        }
        $lastPain = $L && $L['pain_level'] !== 'none' ? self::painAreasOf($L, $trainings) : [];

        $restDays = $r >= 75 ? 0 : ($r >= 50 ? 1 : ($r >= 30 ? 2 : 3));
        if ($cold && $L && in_array($L['training_type'], ['fingerboard', 'campus'], true)) $restDays = max($restDays, 1);

        $inputs = [
            'acwr' => $read['acwr'], 'acute' => $read['acute'], 'chronic' => $read['chronic'],
            'monotony' => $read['monotony'], 'readinessParts' => $read['parts'],
            'coldStart' => $cold, 'lastLevelChange' => $state['last_change'] ?? 0,
            'progressionRule' => $state['last_rule'] ?? null,
        ];
        $warnings = [];
        $forced = null;
        $reason = null;
        $reasonParams = [];
        $levelDelta = 0;

        // ── SAFETY FIRST ──
        if ($L && $L['pain_level'] === 'sharp') {
            $rest = array_intersect($lastPain, ['fingers', 'elbow', 'shoulder']) ? 3 : 2;
            $excl = array_values(array_unique(array_merge($excluded, $lastPain)));
            $inputs['excludedAreas'] = $excl;
            $flex = self::bestOfType('flexibility', $state, $trainings, $excl, $today->addDays($rest), $read, $fbs);
            return self::output($state, $flex, 'rest', $today->addDays($rest), $rest, $r, 'pain_sharp', [], ['see_physio'], 0, $inputs);
        }

        if ($L && $L['pain_level'] === 'mild') {
            $forced = 'deload'; $reason = 'pain_mild'; $levelDelta = -1;
            $restDays = max(2, $restDays);
            $excluded = array_merge($excluded, $lastPain);
        } elseif ($r < 30) {
            $rest = 3;
            $flex = self::bestOfType('flexibility', $state, $trainings, $excluded, $today->addDays($rest), $read, $fbs);
            return self::output($state, $flex, $flex ? 'recover' : 'rest', $today->addDays($rest), $rest, $r, 'very_low_readiness', [], [], 0, $inputs);
        } elseif ($r < 50) {
            $forced = 'deload'; $levelDelta = -1;
            $reason = ($read['acwr'] !== null && $read['acwr'] > self::ACWR_SPIKE) ? 'load_spike' : 'low_readiness';
        }

        $excluded = array_values(array_unique($excluded));
        sort($excluded);
        $inputs['excludedAreas'] = $excluded;

        $pool = array_filter($trainings, fn($t) => self::allowed($t, $state, $excluded));
        $baseDate = $today->addDays($restDays);
        $chosen = null;
        $date = $baseDate;
        $usedPlan = false;
        $switched = false;

        // ── WITH AN ACTIVE PLAN ──
        if (!empty($state['plan'])) {
            $slot = self::nextPlanSlot($state['plan'], $baseDate, $trainings, $state['entitled'] ?? []);
            if ($slot) {
                [$planDate, $planTraining] = $slot;
                $inputs['plan'] = ['date' => $planDate->toDateString(), 'training' => $planTraining['id']];
                $okHere = isset($pool[$planTraining['id']]) && self::recoveryOk($planTraining, $fbs, $trainings, $planDate, $tz);
                if ($okHere) {
                    $chosen = $planTraining;
                } else {
                    $alts = array_filter($pool, fn($t) => self::recoveryOk($t, $fbs, $trainings, $planDate, $tz));
                    $chosen = self::mostSimilar($planTraining, $alts, $state, $read, $fbs);
                    $switched = $chosen !== null;
                }
                if ($chosen) { $date = $planDate; $usedPlan = true; }
            }
        }

        // ── WITHOUT A PLAN (or the plan has no usable day): score every candidate ──
        if (!$chosen) {
            $candidates = $pool;
            if ($cold) {
                $easy = array_filter($candidates, fn($t) => $t['intensity'] <= 3);
                if ($easy) $candidates = $easy;
            }

            $scores = [];
            foreach ($candidates as $id => $t) $scores[$id] = self::score($t, $state, $read, $fbs);
            uksort($scores, fn($a, $b) => [$scores[$b], $a] <=> [$scores[$a], $b]);
            $inputs['candidates'] = array_map(fn($id) => ['id' => $id, 'score' => round($scores[$id], 3)], array_slice(array_keys($scores), 0, 5));

            $available = array_filter(array_keys($scores), fn($id) => self::recoveryOk($candidates[$id], $fbs, $trainings, $baseDate, $tz));
            if ($available) {
                $chosen = $candidates[reset($available)];
                $top = array_key_first($scores);
                if ($top !== $chosen['id']) {
                    $reasonParams = ['hours' => self::blockingHours($candidates[$top], $fbs, $trainings)];
                    $reason = $reason ?? 'recovery_window';
                }
            } elseif ($scores) {
                // everything is still recovering: the earliest one, then the best score
                $best = null;
                foreach (array_keys($scores) as $id) {
                    $d = self::earliestDate($candidates[$id], $fbs, $trainings, $tz) ?? $baseDate;
                    if ($best === null || $d->lt($best[1])) $best = [$id, $d];
                }
                $chosen = $candidates[$best[0]];
                $date = $best[1]->max($baseDate);
                $reasonParams = ['hours' => self::blockingHours($chosen, $fbs, $trainings)];
                $reason = $reason ?? 'recovery_window';
            } elseif ($forced === 'deload' && $L && $L['training_id'] && isset($trainings[$L['training_id']])
                && self::allowed($trainings[$L['training_id']], $state, [])) {
                // mild pain and nothing else left: deload the same training
                $chosen = $trainings[$L['training_id']];
            }
        }

        if (!$chosen) {
            return self::output($state, null, 'rest', $baseDate, $restDays, $r, $reason ?? 'very_low_readiness', [], $warnings, 0, $inputs);
        }

        $date = $date->max($baseDate);
        if (!$usedPlan) {
            $e = self::earliestDate($chosen, $fbs, $trainings, $tz);
            if ($e && $e->gt($date)) $date = $e;
        }

        // ── action label ──
        if ($chosen['type'] === 'flexibility' && $r < 50) {
            $action = 'recover';
        } elseif ($switched) {
            $action = 'switch_type';
        } elseif ($forced) {
            $action = $forced;
        } elseif ($L && $L['training_id'] === $chosen['id']) {
            $change = $state['last_change'] ?? 0;
            $action = $change > 0 ? 'progress' : ($change < 0 ? 'deload' : 'repeat');
        } elseif ($L && $chosen['type'] !== $L['training_type']) {
            $action = 'switch_type';
        } else {
            $action = 'repeat';
        }

        // ── reason (first that fired wins) ──
        if (!$reason) {
            $sameAsLast = $L && $L['training_id'] === $chosen['id'];
            $rule = $state['last_rule'] ?? null;
            if ($usedPlan) $reason = 'plan_next';
            elseif ($sameAsLast && in_array($rule, ['too_hard', 'too_easy', 'progress_streak'], true)) $reason = $rule;
            elseif ($cold) $reason = 'cold_start';
            elseif ($sameAsLast) $reason = 'repeat_consolidate';
            else $reason = 'variety';
        }

        $restOut = (int) $today->diffInDays($date->startOfDay());
        return self::output($state, $chosen, $action, $date, $restOut, $r, $reason, $reasonParams, $warnings, $levelDelta, $inputs);
    }

    /** Builds the result: personal params at the user's level (± deload), step scaling. */
    private static function output(array $state, ?array $t, string $action, CarbonImmutable $date, int $restDays, int $r,
                                   string $reason, array $reasonParams, array $warnings, int $levelDelta, array $inputs): array
    {
        $out = [
            'action' => $action, 'training_id' => $t['id'] ?? null, 'recommended_date' => $date->toDateString(),
            'rest_days' => max(0, $restDays), 'readiness' => $r, 'reason_code' => $reason, 'reason_params' => $reasonParams,
            'warnings' => $warnings, 'level' => null, 'params' => null, 'step_scale' => null, 'steps' => null,
            'adjustments' => [], 'inputs' => $inputs,
        ];
        if (!$t) return $out;

        $cold = ($state['feedback_total'] ?? 0) < self::COLD_START_FEEDBACKS;
        $level = (int) ($state['progressions'][$t['id']]['level'] ?? 0) + $levelDelta;
        $level = max(self::LEVEL_MIN, min($cold ? self::COLD_START_MAX_LEVEL : self::LEVEL_MAX, $level));
        $out['level'] = $level;

        if ($t['steps']) {
            $out['params'] = $t['base'];
            $out['step_scale'] = self::stepScale($level);
            $out['steps'] = self::scaleSteps($t['steps'], $out['step_scale']);
        } else {
            $out['params'] = self::paramsForLevel($t, $level);
        }
        $out['adjustments'] = self::adjustments($t['base'], $out['params']);
        return $out;
    }

    // ───────────────────────── helpers ─────────────────────────

    /** Areas a feedback's pain refers to: the reported ones, else what that training stresses. */
    public static function painAreasOf(array $f, array $trainings): array
    {
        $areas = array_values(array_intersect(self::PAIN_AREAS, $f['pain_areas'] ?? []));
        return $areas ?: self::stressOf($f, $trainings);
    }

    public static function stressOf(array $f, array $trainings): array
    {
        if (!empty($f['training_id']) && isset($trainings[$f['training_id']])) return $trainings[$f['training_id']]['stress_areas'];
        return (self::TYPE_DEFAULTS[$f['training_type']] ?? self::TYPE_DEFAULTS['strength'])['stress'];
    }

    /** Free, or the user holds any of the training's paid categories. */
    public static function opens(array $t, array $entitled): bool
    {
        $ids = $t['category_group_ids'] ?? ($t['category_group_id'] !== null ? [$t['category_group_id']] : []);
        return !$ids || (bool) array_intersect($ids, $entitled);
    }

    /** §4.5 filters except the recovery window (date-dependent, checked separately). */
    public static function allowed(array $t, array $state, array $excludedAreas): bool
    {
        if (!self::opens($t, $state['entitled'] ?? [])) return false;
        // a warm-up / cool-down is part of a session, never the session (docs/FUNCTIONS_DOCS/training/warmup_cooldown.md)
        if (\App\Models\Training\Training::is_extra_role($t['role'] ?? 'workout')) return false;

        $profile = $state['profile'] ?? [];
        $exp = $profile['experience_years'] ?? null;
        if ($t['min_experience'] > ($exp === null ? self::UNKNOWN_EXPERIENCE_YEARS : (float) $exp)) return false;

        // owns one of the training's compatible shop products → ok; else the type's equipment
        // must be in the profile (equipment unknown = not filtered)
        $owned = array_intersect($t['product_ids'], array_map('intval', $profile['products'] ?? []));
        $need = self::TYPE_EQUIPMENT[$t['type']] ?? null;
        if (!$owned && $need && is_array($profile['equipment'] ?? null) && !in_array($need, $profile['equipment'], true)) return false;

        if (array_intersect($t['stress_areas'], $excludedAreas)) return false;
        return true;
    }

    /** Earliest local date the training's stressed areas have recovered (null = no restriction). */
    public static function earliestDate(array $t, array $fbs, array $trainings, string $tz): ?CarbonImmutable
    {
        $at = self::earliestMoment($t, $fbs, $trainings);
        return $at ? $at->setTimezone($tz)->startOfDay() : null;
    }

    private static function earliestMoment(array $t, array $fbs, array $trainings): ?CarbonImmutable
    {
        if (!$t['stress_areas']) return null;
        $latest = null;
        foreach ($fbs as $f) {
            if (!array_intersect($t['stress_areas'], self::stressOf($f, $trainings))) continue;
            $meta = $f['training_id'] && isset($trainings[$f['training_id']]) ? $trainings[$f['training_id']] : null;
            $hours = max(self::recoveryHours($meta, $f['training_type'], (int) $f['rpe']), (int) ($t['min_rest_hours'] ?? 0));
            if ($hours <= 0) continue;
            $until = $f['completed_at']->addHours($hours);
            if ($latest === null || $until->gt($latest)) $latest = $until;
        }
        return $latest;
    }

    /** The window has passed on $date when it ends before that local day is over. */
    public static function recoveryOk(array $t, array $fbs, array $trainings, CarbonImmutable $date, string $tz): bool
    {
        $at = self::earliestMoment($t, $fbs, $trainings);
        return $at === null || $at->lte($date->setTimezone($tz)->endOfDay());
    }

    private static function blockingHours(array $t, array $fbs, array $trainings): int
    {
        foreach ($fbs as $f) {
            if (!array_intersect($t['stress_areas'], self::stressOf($f, $trainings))) continue;
            $meta = $f['training_id'] && isset($trainings[$f['training_id']]) ? $trainings[$f['training_id']] : null;
            return max(self::recoveryHours($meta, $f['training_type'], (int) $f['rpe']), (int) ($t['min_rest_hours'] ?? 0));
        }
        return 0;
    }

    /** §4.6 score for one candidate (no plan). */
    public static function score(array $t, array $state, array $read, array $fbs): float
    {
        $now = $state['now'];
        $type = $t['type'];

        $lastOfType = null;
        $enjoy = [];
        $lastOnIt = null;
        foreach ($fbs as $f) {
            if ($f['training_type'] === $type) {
                $lastOfType = $lastOfType ?? $f;
                if ($f['enjoyment'] !== null) $enjoy[] = (int) $f['enjoyment'];
            }
            if ($lastOnIt === null && $f['training_id'] === $t['id']) $lastOnIt = $f;
        }

        $need = 2.0;
        if ($lastOfType) {
            $days = ($now->getTimestamp() - $lastOfType['completed_at']->getTimestamp()) / 86400;
            $need = max(0.0, min(2.0, $days / self::TARGET_GAP_DAYS[$type]));
        }

        $r = $read['readiness'];
        $desired = $r >= 75 ? 4 : ($r >= 50 ? 3 : 2);
        $fit = 1 - abs($t['intensity'] - $desired) / 4;

        $avg = $enjoy ? array_sum($enjoy) / count($enjoy) : 3;
        $enjoyTerm = ($avg - 3) / 4;

        $variety = 0;
        foreach (array_slice($fbs, 0, 2) as $f) if ($f['training_id'] === $t['id']) { $variety = self::VARIETY_PENALTY; break; }

        $success = 0;
        if ($lastOnIt) {
            if ($lastOnIt['difficulty'] === 'just_right') $success = self::SUCCESS_BONUS;
            elseif ($lastOnIt['status'] === 'stopped' && $lastOnIt['stop_reason'] === 'too_hard') $success = -self::SUCCESS_BONUS;
        }

        return self::W_NEED * $need + self::W_FIT * $fit + self::W_ENJOY * $enjoyTerm + $variety + $success;
    }

    /** Best allowed training of one type (used for recover / rest sessions). */
    private static function bestOfType(string $type, array $state, array $trainings, array $excluded, CarbonImmutable $date, array $read, array $fbs): ?array
    {
        $best = null; $bestScore = null;
        foreach ($trainings as $id => $t) {
            if ($t['type'] !== $type || !self::allowed($t, $state, $excluded)) continue;
            $s = self::score($t, $state, $read, $fbs);
            if ($best === null || $s > $bestScore) { $best = $t; $bestScore = $s; }
        }
        return $best;
    }

    /** Plan substitute: same type (closest intensity, lower first), then intensity − 1, then the best score. */
    private static function mostSimilar(array $target, array $alts, array $state, array $read, array $fbs): ?array
    {
        if (!$alts) return null;
        $same = array_filter($alts, fn($t) => $t['type'] === $target['type'] && $t['id'] !== $target['id']);
        if ($same) {
            uasort($same, fn($a, $b) => [abs($a['intensity'] - $target['intensity']), $a['intensity'], $a['id']]
                <=> [abs($b['intensity'] - $target['intensity']), $b['intensity'], $b['id']]);
            return reset($same);
        }
        $lower = array_filter($alts, fn($t) => $t['intensity'] === $target['intensity'] - 1);
        $pick = $lower ?: $alts;
        uasort($pick, fn($a, $b) => [self::score($b, $state, $read, $fbs), $a['id']] <=> [self::score($a, $state, $read, $fbs), $b['id']]);
        return reset($pick);
    }

    /**
     * First plan session day on / after $from (within the plan's weeks) that has a
     * published, entitled training → [date, training].
     */
    public static function nextPlanSlot(array $plan, CarbonImmutable $from, array $trainings, array $entitled): ?array
    {
        $start = CarbonImmutable::parse($plan['start_date'], $from->getTimezone())->startOfDay();
        $weeks = (int) ($plan['weeks'] ?? 0);
        $end = $weeks > 0 ? $start->addDays($weeks * 7) : null;

        $byDay = [];
        foreach ($plan['sessions'] ?? [] as $s) $byDay[(int) $s['day_index']] = $s['training_ids'] ?? [];

        $d = $from->max($start);
        for ($i = 0; $i < 14; $i++, $d = $d->addDay()) {
            if ($end && $d->gte($end)) return null;
            foreach ($byDay[$d->dayOfWeekIso - 1] ?? [] as $id) {
                $t = $trainings[$id] ?? null;
                if ($t && self::opens($t, $entitled) && !\App\Models\Training\Training::is_extra_role($t['role'] ?? 'workout')) return [$d, $t];
            }
        }
        return null;
    }
}
