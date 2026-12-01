<?php

namespace Tests\Unit\Training;

use App\Services\Training\NextSessionPlanner as P;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Pure planner rules (§4): arrays in, decision out — no database, no clock, no network.
 */
class NextSessionPlannerTest extends TestCase
{
    private CarbonImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        // Monday 2026-11-16 12:00 in Tbilisi
        $this->now = CarbonImmutable::parse('2026-11-16 08:00:00', 'UTC');
    }

    private function t(string $slug, string $type, array $extra = []): array
    {
        return P::trainingMeta($extra + [
            'slug' => $slug, 'type' => $type, 'difficulty' => 'medium',
            'hang_time' => 10, 'rest_time' => 3, 'reps' => 6, 'sets' => 4, 'recover_time' => 180,
        ]);
    }

    private function fb(string $trainingId, string $type, float $hoursAgo, array $extra = []): array
    {
        static $id = 0;
        return $extra + [
            'id' => ++$id, 'training_id' => $trainingId, 'training_type' => $type, 'is_custom' => false,
            'status' => 'completed', 'completed_at' => $this->now->subMinutes((int) round($hoursAgo * 60)),
            'rpe' => 6, 'difficulty' => 'just_right', 'pain_level' => 'none', 'pain_areas' => [],
            'energy' => 'ok', 'enjoyment' => 3, 'stop_reason' => null, 'session_load' => 120,
        ];
    }

    private function state(array $trainings, array $feedbacks, array $extra = []): array
    {
        $byId = [];
        foreach ($trainings as $t) $byId[$t['id']] = $t;
        return $extra + [
            'now' => $this->now, 'tz' => 'Asia/Tbilisi', 'feedbacks' => $feedbacks,
            'feedback_total' => max(10, count($feedbacks)), 'trainings' => $byId, 'entitled' => [],
            'profile' => ['experience_years' => 5, 'equipment' => ['fingerboard', 'campus_board'], 'products' => []],
            'progressions' => [], 'last_change' => 0, 'last_rule' => null, 'plan' => null,
        ];
    }

    private function library(): array
    {
        return [
            $this->t('fb-hangs', 'fingerboard'),
            $this->t('campus-ladders', 'campus'),
            $this->t('pullups', 'strength'),
            $this->t('arc', 'endurance'),
            $this->t('stretch', 'flexibility'),
        ];
    }

    // ───────── §4.1 load ─────────

    public function test_session_load_is_rpe_times_minutes(): void
    {
        $this->assertSame(7 * 20, P::sessionLoad(['rpe' => 7, 'duration_seconds' => 1200, 'status' => 'completed', 'params' => []]));
        $this->assertSame(10 * 120, P::sessionLoad(['rpe' => 10, 'duration_seconds' => 99999, 'status' => 'completed', 'params' => []]), 'capped at 120 min');
    }

    public function test_load_estimated_from_params_when_duration_is_zero(): void
    {
        // (12 + 4*(6*10 + 5*3) + 3*180) / 60 = 852 / 60 = 14.2 min
        $fb = ['rpe' => 5, 'duration_seconds' => 0, 'status' => 'completed', 'params' => ['hangTime' => 10, 'restTime' => 3, 'reps' => 6, 'sets' => 4, 'recoverTime' => 180]];
        $this->assertSame((int) round(5 * 852 / 60), P::sessionLoad($fb));
    }

    public function test_stopped_session_load_scaled_by_completion_min_20_percent(): void
    {
        $base = ['rpe' => 8, 'duration_seconds' => 600, 'params' => ['reps' => 6, 'sets' => 4]];
        // 2 sets + 3 reps of 24 planned
        $this->assertSame((int) round(8 * 10 * 15 / 24), P::sessionLoad($base + ['status' => 'stopped', 'sets_completed' => 2, 'reps_completed' => 3]));
        $this->assertSame((int) round(8 * 10 * 0.2), P::sessionLoad($base + ['status' => 'stopped', 'sets_completed' => 0, 'reps_completed' => 0]));
        $this->assertSame((int) round(8 * 10 * 0.5), P::sessionLoad(['rpe' => 8, 'duration_seconds' => 600, 'status' => 'stopped', 'steps_completed' => 5, 'steps_total' => 10, 'params' => []]));
    }

    // ───────── §4.4 progression ─────────

    public function test_progression_rules(): void
    {
        $p = ['level' => 0, 'consecutive_ok' => 0];
        $this->assertSame(1, P::updateProgression($p, ['rpe' => 5, 'difficulty' => 'too_easy', 'status' => 'completed'])['level']);
        $this->assertSame(-1, P::updateProgression($p, ['rpe' => 7, 'difficulty' => 'too_hard', 'status' => 'completed'])['level']);
        $this->assertSame(-1, P::updateProgression($p, ['rpe' => 9, 'difficulty' => 'just_right', 'status' => 'completed'])['level'], 'RPE ≥ 9');
        $this->assertSame(-2, P::updateProgression($p, ['rpe' => 5, 'difficulty' => 'just_right', 'status' => 'completed', 'pain_level' => 'sharp'])['level']);
        $this->assertSame(-1, P::updateProgression($p, ['rpe' => 5, 'difficulty' => 'just_right', 'status' => 'stopped', 'stop_reason' => 'pain'])['level']);
        $this->assertSame(0, P::updateProgression($p, ['rpe' => 9, 'difficulty' => 'too_hard', 'status' => 'stopped', 'stop_reason' => 'no_time'])['level'], 'no_time is not a fitness signal');
        $this->assertSame(0, P::updateProgression($p, ['rpe' => 8, 'difficulty' => 'just_right', 'status' => 'completed'])['level'], 'just right at RPE 8 holds');
    }

    public function test_two_just_right_sessions_level_up_one_does_not(): void
    {
        $fb = ['rpe' => 7, 'difficulty' => 'just_right', 'status' => 'completed'];
        $one = P::updateProgression(['level' => 0, 'consecutive_ok' => 0], $fb);
        $this->assertSame([0, 1, 'repeat_consolidate'], [$one['level'], $one['consecutive_ok'], $one['rule']]);
        $two = P::updateProgression($one, $fb);
        $this->assertSame([1, 0, 1, 'progress_streak'], [$two['level'], $two['consecutive_ok'], $two['change'], $two['rule']]);
    }

    public function test_level_clamped_and_cold_start_caps_progress(): void
    {
        $this->assertSame(12, P::updateProgression(['level' => 12], ['rpe' => 5, 'difficulty' => 'too_easy', 'status' => 'completed'])['level']);
        $this->assertSame(-5, P::updateProgression(['level' => -4], ['rpe' => 5, 'difficulty' => 'just_right', 'status' => 'completed', 'pain_level' => 'sharp'])['level']);
        $this->assertSame(1, P::updateProgression(['level' => 1], ['rpe' => 5, 'difficulty' => 'too_easy', 'status' => 'completed'], true)['level'], 'cold start: never above +1');
    }

    public function test_fingerboard_ladder_and_caps(): void
    {
        $t = $this->t('fb', 'fingerboard');            // base 10 s × 6 reps × 4 sets
        $this->assertSame(7, P::paramsForLevel($t, 1)['reps'], 'too_easy → +1 rep first');
        $this->assertEquals(['hangTime' => 11, 'reps' => 7], array_intersect_key(P::paramsForLevel($t, 2), ['hangTime' => 1, 'reps' => 1]));
        $this->assertSame(5, P::paramsForLevel($t, 3)['sets']);

        $max = P::paramsForLevel($t, 12);
        $this->assertSame(8, $max['reps'], 'fingerboard ladder: base + 2 reps');
        $this->assertSame(6, $max['sets'], 'base + 2 sets');
        $this->assertSame(15, $max['hangTime'], 'hang ≤ min(base + 5, 15)');

        $capped = $this->t('fb2', 'fingerboard', ['progression' => ['maxReps' => 6, 'maxHangTime' => 10]]);
        $this->assertEquals(['reps' => 6, 'hangTime' => 10, 'sets' => 5], array_intersect_key(P::paramsForLevel($capped, 1), ['reps' => 1, 'hangTime' => 1, 'sets' => 1]),
            'trainings.progression caps win: reps and hang capped, the ladder moves on to sets');

        $low = P::paramsForLevel($t, -5);
        $this->assertGreaterThanOrEqual(1, $low['reps']);
        $this->assertGreaterThanOrEqual(3, $low['hangTime']);
        $this->assertEquals(['sets' => 2, 'hangTime' => 8, 'reps' => 5], array_intersect_key($low, ['sets' => 1, 'hangTime' => 1, 'reps' => 1]), 'reverse order: set, hang, rep');
    }

    public function test_endurance_rest_and_flexibility_hold(): void
    {
        $e = $this->t('arc', 'endurance', ['rest_time' => 10]);
        $this->assertSame(9, P::paramsForLevel($e, 3)['restTime'], 'rep, set, then −10 % rest');
        $f = $this->t('st', 'flexibility', ['hang_time' => 30]);
        $this->assertSame(35, P::paramsForLevel($f, 1)['hangTime']);
        $this->assertSame(35, P::paramsForLevel($f, 4)['hangTime'], 'default cap hang ≤ base + 5');
    }

    public function test_step_mode_scaling(): void
    {
        $this->assertSame(1.10, P::stepScale(2));
        $this->assertSame(0.75, P::stepScale(-9));
        $this->assertSame(1.5, P::stepScale(12));

        $steps = P::scaleSteps([
            ['phase' => 'prepare', 'duration_seconds' => 10],
            ['phase' => 'hang', 'duration_seconds' => 7],
            ['phase' => 'rest', 'duration_seconds' => 3],
            ['phase' => 'recover', 'duration_seconds' => 120],
            ['phase' => 'stretch', 'duration_seconds' => 30],
        ], 1.10);
        $this->assertSame([10, 8, 3, 108, 30], array_column($steps, 'duration_seconds'), 'hang 7×1.1→8, rest 3×0.9→3 (min 2), recover 120×0.9');
    }

    public function test_untimed_campus_hangs_stay_untimed_when_scaled(): void
    {
        $steps = P::scaleSteps([
            ['phase' => 'hang', 'duration_seconds' => 0],
            ['phase' => 'hang', 'duration_seconds' => 0],
            ['phase' => 'recover', 'duration_seconds' => 180],
            ['phase' => 'hang', 'duration_seconds' => 0],
        ], 0.75);
        $this->assertSame([0, 0, 225, 0], array_column($steps, 'duration_seconds'), '0 s hangs are not raised to STEP_WORK_MIN');
    }

    // ───────── §4.3 readiness ─────────

    public function test_readiness_drops_on_load_spike(): void
    {
        $old = [];
        for ($d = 8; $d < 28; $d += 3) $old[] = $this->fb('pullups', 'strength', $d * 24, ['session_load' => 50]);
        $fbs = [$this->fb('pullups', 'strength', 30, ['session_load' => 900])];
        $fbs = array_merge($fbs, $old);

        $r = P::readiness($fbs, $this->now, 'Asia/Tbilisi');
        $this->assertGreaterThan(1.5, $r['acwr']);
        $this->assertSame(-25, $r['parts']['acwr']);
        $this->assertLessThanOrEqual(70 - 25, $r['readiness']);
    }

    public function test_no_acwr_without_three_weeks_of_history(): void
    {
        // five sessions this week, nothing older: no chronic base → no "spike" for a new user
        $fbs = [];
        for ($h = 10; $h < 120; $h += 24) $fbs[] = $this->fb('pullups', 'strength', $h, ['session_load' => 200]);
        $r = P::readiness($fbs, $this->now, 'Asia/Tbilisi');
        $this->assertNull($r['acwr']);
        $this->assertArrayNotHasKey('acwr', $r['parts']);
    }

    public function test_readiness_parts(): void
    {
        $r = P::readiness([$this->fb('a', 'strength', 6, ['energy' => 'drained', 'rpe' => 9])], $this->now, 'Asia/Tbilisi');
        $this->assertSame(-10, $r['parts']['energy']);
        $this->assertSame(-15, $r['parts']['hard_last']);
        $this->assertSame(-15, $r['parts']['recent'], '< 12 h since last session');

        $r = P::readiness([$this->fb('a', 'strength', 80, ['energy' => 'fresh'])], $this->now, 'Asia/Tbilisi');
        $this->assertSame(70 + 10 + 10, $r['readiness'], 'fresh + > 72 h rest');

        $r = P::readiness([
            $this->fb('a', 'strength', 20, ['pain_level' => 'mild']),
            $this->fb('a', 'strength', 50, ['pain_level' => 'mild']),
            $this->fb('a', 'strength', 74, ['pain_level' => 'mild']),
        ], $this->now, 'Asia/Tbilisi');
        $this->assertSame(-20, $r['parts']['mild_pain'], '−10 per day, max −20');
    }

    // ───────── §4.6 decisions ─────────

    public function test_sharp_pain_means_rest_physio_and_nothing_loading_that_area(): void
    {
        $fbs = [$this->fb('fb-hangs', 'fingerboard', 2, ['pain_level' => 'sharp', 'pain_areas' => ['fingers']])];
        $out = P::decide($this->state($this->library(), $fbs));

        $this->assertSame('rest', $out['action']);
        $this->assertSame('pain_sharp', $out['reason_code']);
        $this->assertSame(['see_physio'], $out['warnings']);
        $this->assertSame(3, $out['rest_days'], 'fingers → 3 days');
        $this->assertSame('2026-11-19', $out['recommended_date']);
        $this->assertSame('stretch', $out['training_id'], 'easy flexibility session, no finger load');

        $out = P::decide($this->state($this->library(), [$this->fb('pullups', 'strength', 2, ['pain_level' => 'sharp', 'pain_areas' => ['back']])]));
        $this->assertSame(2, $out['rest_days'], 'other areas → 2 days');
    }

    public function test_mild_pain_deloads_and_avoids_the_area(): void
    {
        $fbs = [$this->fb('fb-hangs', 'fingerboard', 20, ['pain_level' => 'mild', 'pain_areas' => ['fingers']])];
        $out = P::decide($this->state($this->library(), $fbs));

        $this->assertSame('deload', $out['action']);
        $this->assertSame('pain_mild', $out['reason_code']);
        $this->assertGreaterThanOrEqual(2, $out['rest_days']);
        $this->assertNotContains($out['training_id'], ['fb-hangs', 'campus-ladders', 'arc'], 'nothing that loads fingers');
    }

    public function test_mild_pain_on_two_days_excludes_finger_training_for_a_week(): void
    {
        $fbs = [
            $this->fb('pullups', 'strength', 30),
            $this->fb('fb-hangs', 'fingerboard', 75, ['pain_level' => 'mild', 'pain_areas' => ['fingers']]),
            $this->fb('fb-hangs', 'fingerboard', 120, ['pain_level' => 'mild', 'pain_areas' => ['fingers']]),
        ];
        $out = P::decide($this->state($this->library(), $fbs));
        $this->assertContains('fingers', $out['inputs']['excludedAreas']);
        $this->assertNotContains($out['training_id'], ['fb-hangs', 'campus-ladders', 'arc']);
    }

    public function test_too_easy_progresses_the_same_training(): void
    {
        // only finger training available, 3 days of rest since → same training, one level up
        $state = $this->state([$this->t('fb-hangs', 'fingerboard')], [$this->fb('fb-hangs', 'fingerboard', 72, ['difficulty' => 'too_easy', 'rpe' => 5])], [
            'progressions' => ['fb-hangs' => ['level' => 1]], 'last_change' => 1, 'last_rule' => 'too_easy',
        ]);
        $out = P::decide($state);
        $this->assertSame('fb-hangs', $out['training_id']);
        $this->assertSame('progress', $out['action']);
        $this->assertSame('too_easy', $out['reason_code']);
        $this->assertSame(['reps' => 1], $out['adjustments']);
        $this->assertSame(7, $out['params']['reps']);
    }

    public function test_load_spike_deloads(): void
    {
        $fbs = [$this->fb('pullups', 'strength', 30, ['session_load' => 900])];
        for ($d = 8; $d < 28; $d += 3) $fbs[] = $this->fb('pullups', 'strength', $d * 24, ['session_load' => 50]);
        $out = P::decide($this->state($this->library(), $fbs));

        $this->assertLessThanOrEqual(45, $out['readiness']);
        $this->assertContains($out['action'], ['deload', 'recover']);
        $this->assertSame('load_spike', $out['reason_code']);
        $this->assertGreaterThanOrEqual(2, $out['rest_days']);
    }

    public function test_beginner_never_gets_campus_and_missing_equipment_excludes_the_type(): void
    {
        $lib = [$this->t('campus-ladders', 'campus'), $this->t('fb-hangs', 'fingerboard'), $this->t('pullups', 'strength')];
        $fbs = [$this->fb('pullups', 'strength', 80)];

        $s = $this->state($lib, $fbs);
        $s['profile'] = ['experience_years' => 0.5, 'equipment' => ['fingerboard', 'campus_board'], 'products' => []];
        $out = P::decide($s);
        $this->assertNotSame('campus-ladders', $out['training_id']);
        $this->assertNotSame('fb-hangs', $out['training_id'], 'hangboarding needs 1 year');

        $s['profile'] = ['experience_years' => 5, 'equipment' => ['campus_board'], 'products' => []];
        foreach ([0, 1, 2] as $_) {
            $this->assertNotSame('fb-hangs', P::decide($s)['training_id'], 'no fingerboard in the profile');
        }

        // owning one of the training's shop products counts as having the equipment
        $s['trainings']['fb-hangs'] = $this->t('fb-hangs', 'fingerboard', ['product_ids' => [12]]);
        $s['profile']['products'] = [12];
        $this->assertTrue(P::allowed($s['trainings']['fb-hangs'], $s, []));
    }

    public function test_paid_trainings_need_an_entitlement(): void
    {
        $pro = $this->t('pro-hangs', 'fingerboard', ['category_group_id' => 7]);
        $s = $this->state([$pro], [$this->fb('x', 'strength', 80)]);

        $this->assertNull(P::decide($s)['training_id'], 'nothing allowed → rest, never the paid one');
        $s['entitled'] = [7];
        $this->assertSame('pro-hangs', P::decide($s)['training_id']);
    }

    public function test_recovery_window_pushes_to_something_else(): void
    {
        // hard fingerboard 20 h ago → fingers need 48 h; strength / flexibility are free
        $fbs = [$this->fb('fb-hangs', 'fingerboard', 20, ['rpe' => 8, 'energy' => 'fresh'])];
        $out = P::decide($this->state($this->library(), $fbs));
        $this->assertNotContains($out['training_id'], ['fb-hangs', 'campus-ladders', 'arc']);
    }

    public function test_active_plan_picks_the_next_plan_day(): void
    {
        $plan = [
            'id' => 'plan', 'start_date' => '2026-11-09', 'weeks' => 4,
            'sessions' => [
                ['day_index' => 0, 'training_ids' => ['fb-hangs']],   // Monday
                ['day_index' => 3, 'training_ids' => ['pullups']],    // Thursday
            ],
        ];
        // trained today (Monday) → rest ≥ 1 → next plan day is Thursday
        $out = P::decide($this->state($this->library(), [$this->fb('fb-hangs', 'fingerboard', 3)], ['plan' => $plan]));
        $this->assertSame('2026-11-19', $out['recommended_date']);
        $this->assertSame('pullups', $out['training_id']);
        $this->assertSame('plan_next', $out['reason_code']);
        $this->assertGreaterThanOrEqual($out['rest_days'], 3);
    }

    public function test_plan_training_excluded_by_safety_is_swapped(): void
    {
        $plan = ['id' => 'p', 'start_date' => '2026-11-01', 'weeks' => 0, 'sessions' => [['day_index' => 3, 'training_ids' => ['fb-hangs']]]];
        $lib = array_merge($this->library(), [$this->t('fb-easy', 'fingerboard', ['stress_areas' => ['wrist']])]);
        $fbs = [$this->fb('pullups', 'strength', 30, ['pain_level' => 'mild', 'pain_areas' => ['fingers']])];
        $out = P::decide($this->state($lib, $fbs, ['plan' => $plan]));

        $this->assertSame('switch_type', $out['action']);
        $this->assertSame('fb-easy', $out['training_id'], 'same type, not loading the painful area');
        $this->assertSame('pain_mild', $out['reason_code']);
    }

    public function test_cold_start_is_conservative(): void
    {
        $s = $this->state($this->library(), [$this->fb('fb-hangs', 'fingerboard', 2)], ['feedback_total' => 1]);
        $out = P::decide($s);
        $this->assertGreaterThanOrEqual(1, $out['rest_days'], 'rest after fingerboard');
        $this->assertLessThanOrEqual(3, $s['trainings'][$out['training_id']]['intensity']);
    }

    public function test_determinism(): void
    {
        $fbs = [$this->fb('fb-hangs', 'fingerboard', 30, ['enjoyment' => 5]), $this->fb('pullups', 'strength', 60), $this->fb('arc', 'endurance', 90)];
        $s = $this->state($this->library(), $fbs);
        $this->assertSame(P::decide($s), P::decide($s));
        $this->assertSame(json_encode(P::decide($s)), json_encode(P::decide($s)));
    }
}
