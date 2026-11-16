<?php

namespace Tests\Feature\Training;

use App\Models\Training\TrainingRecommendation;
use App\Services\Training\NextSessionPlanner;
use App\Services\Training\PlannerStateLoader;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * POST /user_training/feedback → progression → recommendation, GET next_recommendation,
 * recommendation status — through the real API (§7).
 */
class TrainingFeedbackApiTest extends TestCase
{
    use DatabaseTransactions;
    use TrainingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();   // the planner must never call out
        $this->freezeAt();
        $this->isolateTrainingLibrary();
    }

    private function lib(): array
    {
        return [
            'fb' => $this->training('fingerboard'),
            'campus' => $this->training('campus', ['difficulty' => 'hard']),
            'str' => $this->training('strength'),
            'end' => $this->training('endurance'),
            'flex' => $this->training('flexibility', ['difficulty' => 'easy']),
        ];
    }

    // ───────── storing ─────────

    public function test_same_client_id_twice_is_one_row_and_200(): void
    {
        $lib = $this->lib();
        $u = $this->trainingUser();
        $body = $this->feedbackBody($lib['fb'], 'fingerboard');

        $first = $this->postFeedback($u, $body)->assertStatus(201);
        $first->assertJsonPath('feedback.clientId', $body['clientId'])
            ->assertJsonPath('recommendation.algorithmVersion', 'adaptive-1')
            ->assertJsonStructure(['recommendation' => ['id', 'action', 'recommendedDate', 'restDays', 'readiness', 'training', 'adjustments', 'reasonCode', 'reason', 'warnings', 'generatedAt']]);

        $second = $this->postFeedback($u, $body)->assertStatus(200);
        $this->assertSame($first->json('recommendation.id'), $second->json('recommendation.id'), 'same recommendation');
        $this->assertSame(1, DB::table('training_feedback')->where('user_id', $u->id)->count());
        $this->assertSame(1, (int) DB::table('user_training_progressions')->where('user_id', $u->id)->value('consecutive_ok'), 'progression applied once');
    }

    public function test_stores_profile_load_and_snake_case_body_works(): void
    {
        $lib = $this->lib();
        $u = $this->trainingUser();
        $body = $this->feedbackBody($lib['fb'], 'fingerboard', ['rpe' => 7]);
        $this->postFeedback($u, $body)->assertStatus(201);

        $row = DB::table('training_feedback')->where('user_id', $u->id)->first();
        $this->assertSame(7 * 20, (int) $row->session_load, 'rpe 7 × 20 min');
        $this->assertSame($lib['fb'], $row->training_id);
        $p = DB::table('user_training_profiles')->where('user_id', $u->id)->first();
        $this->assertEquals(3.0, $p->experience_years);
        $this->assertSame(['fingerboard', 'campus_board'], json_decode($p->equipment, true));
        $this->assertSame('Asia/Tbilisi', $p->timezone);

        $snake = [
            'client_id' => 'snake-' . uniqid(), 'rpe' => 5, 'difficulty' => 'too_easy',
            'session' => ['training_id' => $lib['str'], 'training_name' => 'x', 'training_type' => 'strength', 'status' => 'completed',
                          'completed_at' => now()->subHour()->toIso8601String(), 'duration_seconds' => 600],
        ];
        $this->postFeedback($u, $snake)->assertStatus(201);
    }

    public function test_validation(): void
    {
        $lib = $this->lib();
        $u = $this->trainingUser();

        $this->postFeedback($u, $this->feedbackBody($lib['fb'], 'fingerboard', ['rpe' => 0]))->assertStatus(422)->assertJsonValidationErrors('rpe');
        $this->postFeedback($u, $this->feedbackBody($lib['fb'], 'fingerboard', ['rpe' => 11]))->assertStatus(422);
        $this->postFeedback($u, $this->feedbackBody($lib['fb'], 'fingerboard', ['session.status' => 'stopped']))->assertStatus(422)->assertJsonValidationErrors('stop_reason');
        $this->postFeedback($u, $this->feedbackBody($lib['fb'], 'fingerboard', ['painAreas' => ['nose']]))->assertStatus(422);
        $this->postFeedback($u, $this->feedbackBody($lib['fb'], 'fingerboard', ['clientId' => str_repeat('x', 65)]))->assertStatus(422);
        $this->postFeedback($u, $this->feedbackBody($lib['fb'], 'fingerboard', ['note' => str_repeat('x', 501)]))->assertStatus(422);

        $this->postFeedback($u, $this->feedbackBody($lib['fb'], 'fingerboard', ['somethingNew' => ['x' => 1], 'session.futureField' => 'y']))
            ->assertStatus(201);
        $this->postFeedback($u, $this->feedbackBody($lib['fb'], 'fingerboard', ['session.status' => 'stopped', 'stopReason' => 'no_time']))
            ->assertStatus(201);
    }

    public function test_requires_login(): void
    {
        $this->postJson('/api/user_training/feedback', [])->assertStatus(401);
        $this->getJson('/api/user_training/next_recommendation')->assertStatus(401);
    }

    public function test_unverified_email_can_still_send_feedback(): void
    {
        $lib = $this->lib();
        $u = $this->trainingUser(['email_verified_at' => null]);
        $this->postFeedback($u, $this->feedbackBody($lib['fb'], 'fingerboard'))->assertStatus(201);
    }

    // ───────── safety ─────────

    public function test_sharp_pain_rest_physio_and_no_load_on_that_area(): void
    {
        $lib = $this->lib();
        $u = $this->trainingUser();
        $r = $this->postFeedback($u, $this->feedbackBody($lib['fb'], 'fingerboard', ['painLevel' => 'sharp', 'painAreas' => ['fingers'], 'lang' => 'ka']))
            ->assertStatus(201);

        $r->assertJsonPath('recommendation.action', 'rest')
            ->assertJsonPath('recommendation.reasonCode', 'pain_sharp')
            ->assertJsonPath('recommendation.warnings', ['see_physio']);
        $this->assertGreaterThanOrEqual(2, $r->json('recommendation.restDays'));
        $this->assertStringContainsString('მწვავე', $r->json('recommendation.reason'), 'Georgian reason text');
        $training = $r->json('recommendation.training');
        $this->assertTrue($training === null || $training['type'] === 'flexibility');
        $this->assertSame(-2, (int) DB::table('user_training_progressions')->where('user_id', $u->id)->value('level'));
    }

    public function test_mild_finger_pain_on_two_days_means_no_finger_training_for_seven_days(): void
    {
        $lib = $this->lib();
        $u = $this->trainingUser();
        $this->pastFeedback($u, $lib['fb'], 'fingerboard', 74, ['pain_level' => 'mild', 'pain_areas' => ['fingers']]);
        $this->pastFeedback($u, $lib['fb'], 'fingerboard', 50, ['pain_level' => 'mild', 'pain_areas' => ['fingers']]);

        $r = $this->postFeedback($u, $this->feedbackBody($lib['str'], 'strength', [], 20))->assertStatus(201);
        $this->assertNotContains($r->json('recommendation.training.id'), [$lib['fb'], $lib['campus'], $lib['end']]);

        // still excluded on the next days' recomputations — until 7 days after the later pain day
        foreach ([1, 3] as $days) {
            $this->travel($days)->days();   // Carbon 3: moves Carbon and CarbonImmutable together
            Sanctum::actingAs($u);
            $next = $this->getJson('/api/user_training/next_recommendation?tz=Asia/Tbilisi')->assertOk();
            $this->assertNotContains($next->json('recommendation.training.id'), [$lib['fb'], $lib['campus'], $lib['end']]);
        }
        $this->travel(3)->days();       // later pain day now > 7 days ago
        Sanctum::actingAs($u);
        $rec = \App\Models\Training\TrainingRecommendation::find((int) $this->getJson('/api/user_training/next_recommendation?tz=Asia/Tbilisi')->json('recommendation.id'));
        $this->assertNotContains('fingers', $rec->inputs['excludedAreas']);
    }

    // ───────── progression ─────────

    public function test_too_easy_adds_a_rep_within_caps(): void
    {
        $fb = $this->training('fingerboard', ['progression' => ['maxReps' => 7]]);
        $u = $this->trainingUser();

        $r = $this->postFeedback($u, $this->feedbackBody($fb, 'fingerboard', ['difficulty' => 'too_easy', 'rpe' => 5], 50))->assertStatus(201);
        $this->assertSame(1, (int) DB::table('user_training_progressions')->where('user_id', $u->id)->value('level'));
        $this->assertSame($fb, $r->json('recommendation.training.id'));
        $r->assertJsonPath('recommendation.action', 'progress')
            ->assertJsonPath('recommendation.training.reps', 7)
            ->assertJsonPath('recommendation.adjustments.reps', 1);

        // cold start: never more than +1 — and maxReps 7 caps the reps anyway
        $r = $this->postFeedback($u, $this->feedbackBody($fb, 'fingerboard', ['difficulty' => 'too_easy', 'rpe' => 5], 0.2))->assertStatus(201);
        $this->assertLessThanOrEqual(7, $r->json('recommendation.training.reps') ?? 7);
        $row = DB::table('user_training_progressions')->where('user_id', $u->id)->first();
        $this->assertSame(1, (int) $row->level);
        $this->assertSame(7, json_decode($row->params, true)['reps']);
    }

    public function test_two_just_right_sessions_level_up_one_does_not(): void
    {
        $fb = $this->training('fingerboard');
        $u = $this->trainingUser();
        $this->pastFeedback($u, $fb, 'fingerboard', 400);
        $this->pastFeedback($u, $fb, 'fingerboard', 300);      // not cold start any more

        $this->postFeedback($u, $this->feedbackBody($fb, 'fingerboard', ['rpe' => 7], 100))->assertStatus(201);
        $this->assertSame(0, (int) DB::table('user_training_progressions')->where('user_id', $u->id)->value('level'));

        $this->postFeedback($u, $this->feedbackBody($fb, 'fingerboard', ['rpe' => 7], 60))->assertStatus(201);
        $this->assertSame(1, (int) DB::table('user_training_progressions')->where('user_id', $u->id)->value('level'));
    }

    public function test_load_spike_deloads(): void
    {
        $lib = $this->lib();
        $u = $this->trainingUser();
        foreach ([26, 23, 20, 17, 14, 11] as $d) $this->pastFeedback($u, $lib['str'], 'strength', $d * 24, ['session_load' => 60]);
        foreach ([60, 40] as $h) $this->pastFeedback($u, $lib['str'], 'strength', $h, ['session_load' => 700, 'rpe' => 7]);

        $r = $this->postFeedback($u, $this->feedbackBody($lib['str'], 'strength', ['rpe' => 8, 'session.durationSeconds' => 5400], 20))->assertStatus(201);

        $rec = TrainingRecommendation::find((int) $r->json('recommendation.id'));
        $this->assertGreaterThan(1.5, $rec->inputs['acwr']);
        $this->assertSame(-25, $rec->inputs['readinessParts']['acwr']);
        $this->assertContains($r->json('recommendation.action'), ['deload', 'recover', 'rest']);
        $this->assertContains($r->json('recommendation.reasonCode'), ['load_spike', 'very_low_readiness']);
    }

    public function test_beginner_never_gets_campus_and_no_equipment_never_gets_that_type(): void
    {
        $lib = $this->lib();
        $u = $this->trainingUser();
        for ($i = 0; $i < 4; $i++) {
            $r = $this->postFeedback($u, $this->feedbackBody($lib['str'], 'strength', ['context.profile.experienceYears' => 0.5], 100 - $i * 20))->assertStatus(201);
            $this->assertNotSame($lib['campus'], $r->json('recommendation.training.id'));
            $this->assertNotSame($lib['fb'], $r->json('recommendation.training.id'), 'hangboard needs 1 year');
        }

        $v = $this->trainingUser();
        for ($i = 0; $i < 4; $i++) {
            $r = $this->postFeedback($v, $this->feedbackBody($lib['str'], 'strength', ['context.profile.equipment' => []], 100 - $i * 20))->assertStatus(201);
            $this->assertNotContains($r->json('recommendation.training.id'), [$lib['fb'], $lib['campus']]);
        }
    }

    // ───────── paid content ─────────

    public function test_paid_training_only_with_entitlement_and_elite_includes_pro(): void
    {
        $pro = $this->group('pro', 1);
        $elite = $this->group('elite', 2);
        $paid = $this->training('strength', ['category_group_id' => $pro]);
        $u = $this->trainingUser();

        for ($i = 0; $i < 3; $i++) {
            $r = $this->postFeedback($u, $this->feedbackBody($paid, 'strength', [], 90 - $i * 30))->assertStatus(201);
            $this->assertNull($r->json('recommendation.training'), 'never a paid training without access');
        }

        $this->grant($u, $elite);
        $r = $this->postFeedback($u, $this->feedbackBody($paid, 'strength', [], 1))->assertStatus(201);
        $this->assertSame($paid, $r->json('recommendation.training.id'), 'Elite unlocks Pro');
        $this->assertFalse($r->json('recommendation.training.isLocked'));
    }

    // ───────── plan, steps ─────────

    public function test_active_plan_date_is_a_plan_day_after_rest(): void
    {
        $fb = $this->training('fingerboard');
        $str = $this->training('strength');
        $planId = DB::table('training_plans')->insertGetId(['slug' => 'p-' . uniqid(), 'name' => 'P', 'level' => 'beginner', 'days_per_week' => 2, 'weeks' => 4, 'is_published' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $mon = DB::table('plan_sessions')->insertGetId(['plan_id' => $planId, 'day_index' => 0, 'day_label' => 'Mon']);
        $thu = DB::table('plan_sessions')->insertGetId(['plan_id' => $planId, 'day_index' => 3, 'day_label' => 'Thu']);
        DB::table('plan_session_trainings')->insert(['plan_session_id' => $mon, 'training_id' => DB::table('trainings')->where('slug', $fb)->value('id'), 'sort_order' => 0]);
        DB::table('plan_session_trainings')->insert(['plan_session_id' => $thu, 'training_id' => DB::table('trainings')->where('slug', $str)->value('id'), 'sort_order' => 0]);
        $planSlug = DB::table('training_plans')->where('id', $planId)->value('slug');

        $u = $this->trainingUser();
        $r = $this->postFeedback($u, $this->feedbackBody($fb, 'fingerboard', [
            'context.activePlanId' => $planSlug, 'context.planStartDate' => '2026-11-09',
        ]))->assertStatus(201);

        $date = $r->json('recommendation.recommendedDate');
        $this->assertSame('2026-11-19', $date, 'Thursday — the next plan day');
        $this->assertSame($str, $r->json('recommendation.training.id'));
        $this->assertSame('plan_next', $r->json('recommendation.reasonCode'));
        $this->assertGreaterThanOrEqual(CarbonImmutable::parse('2026-11-16')->addDays($r->json('recommendation.restDays'))->toDateString(), $date);
    }

    public function test_step_mode_training_at_level_two_scales_steps(): void
    {
        $slug = $this->training('fingerboard', ['reps' => 2, 'sets' => 1], [['prepare', 10], ['hang', 10], ['rest', 10], ['hang', 7], ['recover', 120]]);
        $u = $this->trainingUser();
        $this->pastFeedback($u, 'other', 'strength', 600);
        $this->pastFeedback($u, 'other', 'strength', 500);
        DB::table('user_training_progressions')->insert(['user_id' => $u->id, 'training_id' => $slug, 'level' => 1, 'params' => '{}', 'step_scale' => 1.05, 'consecutive_ok' => 1, 'created_at' => now(), 'updated_at' => now()]);

        // second "just right" in a row → level 2
        $r = $this->postFeedback($u, $this->feedbackBody($slug, 'fingerboard', ['rpe' => 6], 60))->assertStatus(201);
        $this->assertSame(2, (int) DB::table('user_training_progressions')->where('user_id', $u->id)->where('training_id', $slug)->value('level'));
        $this->assertSame($slug, $r->json('recommendation.training.id'));
        $this->assertEquals(1.1, $r->json('recommendation.stepScale'));
        $this->assertSame([10, 11, 9, 8, 108], array_column($r->json('recommendation.training.steps'), 'durationSeconds'),
            'hang ×1.10, rest ×0.90, prepare unchanged, rounded');
        $this->assertSame(10, $r->json('recommendation.training.hangTime'), 'step mode leaves the legacy params alone');
    }

    // ───────── next_recommendation ─────────

    public function test_next_recommendation_204_fresh_and_stale(): void
    {
        $lib = $this->lib();
        $u = $this->trainingUser();
        Sanctum::actingAs($u);
        $this->getJson('/api/user_training/next_recommendation')->assertStatus(204);

        $id = $this->postFeedback($u, $this->feedbackBody($lib['str'], 'strength'))->json('recommendation.id');

        Sanctum::actingAs($u);
        $this->getJson('/api/user_training/next_recommendation?lang=en&tz=Asia/Tbilisi')->assertOk()->assertJsonPath('recommendation.id', $id);

        $this->travel(7)->hours();
        $new = $this->getJson('/api/user_training/next_recommendation?lang=en&tz=Asia/Tbilisi')->assertOk()->json('recommendation.id');
        $this->assertNotSame($id, $new, 'older than 6 h → recomputed');
        $this->assertSame('superseded', TrainingRecommendation::find((int) $id)->status);
        $this->assertSame(1, TrainingRecommendation::where('user_id', $u->id)->where('status', 'active')->count());

        $this->getJson('/api/user_training/next_recommendation?lang=en&tz=Asia/Tbilisi')->assertJsonPath('recommendation.id', $new);
        $changed = $this->getJson('/api/user_training/next_recommendation?lang=en&tz=Asia/Tbilisi&active_plan_id=x&plan_start_date=2026-11-01')->json('recommendation.id');
        $this->assertNotSame($new, $changed, 'plan context changed → recomputed');
    }

    public function test_recommendation_status_and_completion(): void
    {
        $lib = $this->lib();
        $u = $this->trainingUser();
        $id = $this->postFeedback($u, $this->feedbackBody($lib['str'], 'strength', [], 30))->json('recommendation.id');

        Sanctum::actingAs($this->trainingUser());
        $this->postJson("/api/user_training/recommendations/{$id}/status", ['status' => 'started'])->assertNotFound();

        Sanctum::actingAs($u);
        $this->postJson("/api/user_training/recommendations/{$id}/status", ['status' => 'bogus'])->assertStatus(422);
        $this->postJson("/api/user_training/recommendations/{$id}/status", ['status' => 'started'])->assertOk()->assertJsonPath('status', 'started');
        $this->assertNotNull(TrainingRecommendation::find((int) $id)->started_at);

        $fb = $this->postFeedback($u, $this->feedbackBody($lib['str'], 'strength', ['session.recommendationId' => $id], 0.1))->json('feedback.id');
        $rec = TrainingRecommendation::find((int) $id);
        $this->assertSame('completed', $rec->status);
        $this->assertSame($fb, $rec->completed_feedback_id);
    }

    public function test_feedback_list(): void
    {
        $lib = $this->lib();
        $u = $this->trainingUser();
        $this->postFeedback($u, $this->feedbackBody($lib['str'], 'strength', ['note' => 'felt good']));
        Sanctum::actingAs($u);
        $this->getJson('/api/user_training/feedback')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.note', 'felt good')->assertJsonPath('data.0.trainingId', $lib['str']);
    }

    // ───────── determinism ─────────

    public function test_planner_is_deterministic_on_the_same_data(): void
    {
        $lib = $this->lib();
        $u = $this->trainingUser();
        $this->pastFeedback($u, $lib['fb'], 'fingerboard', 30, ['enjoyment' => 5]);
        $this->pastFeedback($u, $lib['end'], 'endurance', 80);
        $this->pastFeedback($u, $lib['str'], 'strength', 130, ['pain_level' => 'mild']);

        $ctx = ['tz' => 'Asia/Tbilisi'];
        $now = CarbonImmutable::now('UTC');
        $a = NextSessionPlanner::decide(PlannerStateLoader::load($u, $ctx, $now));
        $b = NextSessionPlanner::decide(PlannerStateLoader::load($u, $ctx, $now));
        $this->assertSame(json_encode($a), json_encode($b));
    }

    // ───────── §9 sync ─────────

    public function test_history_sync_keeps_session_and_training_ids(): void
    {
        $u = $this->trainingUser();
        Sanctum::actingAs($u);
        $this->postJson('/api/user_training/sync', ['history' => [[
            'date' => '2026-11-15T17:24:51.000Z', 'workoutName' => 'X', 'workoutType' => 'fingerboard', 'repsCompleted' => 6,
            'setsCompleted' => 4, 'status' => 'success', 'sessionId' => 'm3x8k2-9fj2kq1a', 'trainingId' => 'prc-fb-foundation-hangs',
            'updatedAt' => '2026-11-15T17:25:00.000Z',
        ]]])->assertOk();

        $row = DB::table('user_training_history')->where('user_id', $u->id)->first();
        $this->assertSame('m3x8k2-9fj2kq1a', $row->session_id);
        $this->assertSame('prc-fb-foundation-hangs', $row->training_id);
    }
}
