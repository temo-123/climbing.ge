<?php

namespace Tests\Feature\Training;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Warm-up / cool-down trainings and plan day blocks. docs/FUNCTIONS_DOCS/training/warmup_cooldown.md */
class WarmupCooldownTest extends TestCase
{
    use DatabaseTransactions;
    use TrainingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeAt();
        $this->isolateTrainingLibrary();
    }

    private function admin(): User
    {
        $u = $this->trainingUser(['name' => 'Admin']);
        DB::table('user_role')->insert(['user_id' => $u->id, 'role_id' => DB::table('roles')->where('slug', 'admin')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        return $u->fresh();
    }

    private function id_of(string $slug): int
    {
        return (int) DB::table('trainings')->where('slug', $slug)->value('id');
    }

    private function trainingBody(array $over = []): array
    {
        return $over + [
            'name' => 'WU ' . uniqid(), 'type' => 'flexibility', 'difficulty' => 'easy',
            'hang_time' => 30, 'rest_time' => 5, 'reps' => 3, 'sets' => 1, 'recover_time' => 0, 'is_published' => 1,
        ];
    }

    public function test_training_role_and_suits_are_saved_and_cleared_for_workouts(): void
    {
        Sanctum::actingAs($this->admin());
        $t = $this->post('/api/set_training/create_training', $this->trainingBody(['role' => 'warmup', 'suits' => ['fingerboard', 'yoga']]), ['Accept' => 'application/json'])
            ->assertSuccessful()->json();
        $this->assertSame('warmup', $t['role']);
        $this->assertSame(['fingerboard', 'yoga'], $t['suits']);

        // back to a normal workout → no "suits"
        $u = $this->post('/api/set_training/update_training/' . $t['id'], $this->trainingBody(['name' => $t['name'], 'role' => 'workout', 'suits' => ['yoga']]), ['Accept' => 'application/json'])
            ->assertSuccessful()->json();
        $this->assertSame('workout', $u['role']);
        $this->assertNull($u['suits']);

        // an older client that doesn't send role keeps it
        DB::table('trainings')->where('id', $t['id'])->update(['role' => 'both']);
        $this->post('/api/set_training/update_training/' . $t['id'], $this->trainingBody(['name' => $t['name']]), ['Accept' => 'application/json'])->assertSuccessful();
        $this->assertSame('both', DB::table('trainings')->where('id', $t['id'])->value('role'));

        $this->post('/api/set_training/create_training', $this->trainingBody(['role' => 'warmup', 'suits' => ['karate']]), ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('suits.0');
        $this->post('/api/set_training/create_training', $this->trainingBody(['role' => 'stretchy']), ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('role');
    }

    public function test_plan_days_keep_warmup_main_and_cooldown_apart(): void
    {
        $wu = $this->training('flexibility', ['role' => 'warmup', 'suits' => json_encode(['fingerboard'])]);
        $main = $this->training('fingerboard');
        $cd = $this->training('flexibility', ['role' => 'cooldown']);
        $general = $this->training('strength');   // a normal workout used as a cool-down

        Sanctum::actingAs($this->admin());
        $plan = $this->postJson('/api/set_training_plan/create_plan', [
            'name' => 'WU plan ' . uniqid(), 'level' => 'beginner', 'days_per_week' => 2, 'weeks' => 0, 'is_published' => 1,
            'sessions' => [
                ['day_index' => 0, 'day_label' => 'Monday', 'warmup_ids' => [$this->id_of($wu)], 'training_ids' => [$this->id_of($main)], 'cooldown_ids' => [$this->id_of($cd), $this->id_of($general)]],
                ['day_index' => 3, 'day_label' => 'Thursday', 'training_ids' => [$this->id_of($main)]],   // no warm-up / cool-down
            ],
        ])->assertSuccessful()->json();

        $rows = DB::table('plan_session_trainings')->join('plan_sessions', 'plan_sessions.id', '=', 'plan_session_trainings.plan_session_id')
            ->where('plan_sessions.plan_id', $plan['id'])->where('plan_sessions.day_index', 0)->orderBy('sort_order')->pluck('block')->all();
        $this->assertSame(['warmup', 'main', 'cooldown', 'cooldown'], $rows);

        // public API: workouts = main only (older apps), warmups / cooldowns beside it
        $slug = DB::table('training_plans')->where('id', $plan['id'])->value('slug');
        $pub = $this->getJson('/api/get_training_plan/get_plan_data/' . $slug)->assertOk()->json();
        $mon = collect($pub['sessions'])->firstWhere('dayIndex', 0);
        $this->assertSame([$main], array_column($mon['workouts'], 'id'));
        $this->assertSame([$wu], array_column($mon['warmups'], 'id'));
        $this->assertSame([$cd, $general], array_column($mon['cooldowns'], 'id'));
        $this->assertSame('warmup', $mon['warmups'][0]['role']);
        $this->assertSame(['fingerboard'], $mon['warmups'][0]['suits']);
        $thu = collect($pub['sessions'])->firstWhere('dayIndex', 3);
        $this->assertSame([], $thu['warmups']);
        $this->assertSame([], $thu['cooldowns']);

        // too many in one block
        $this->postJson('/api/set_training_plan/update_plan/' . $plan['id'], [
            'name' => 'x', 'level' => 'beginner', 'days_per_week' => 1,
            'sessions' => [['day_index' => 0, 'day_label' => 'Monday', 'training_ids' => [], 'warmup_ids' => array_fill(0, 6, $this->id_of($wu))]],
        ])->assertStatus(422)->assertJsonValidationErrors('sessions.0.warmup_ids');
    }

    public function test_public_training_list_filters_by_role_and_suits(): void
    {
        $fbWu = $this->training('flexibility', ['role' => 'warmup', 'suits' => json_encode(['fingerboard'])]);
        $yogaBoth = $this->training('flexibility', ['role' => 'both', 'suits' => json_encode(['yoga'])]);
        $generalWu = $this->training('flexibility', ['role' => 'warmup']);
        $workout = $this->training('fingerboard');

        $ids = fn($q) => array_column($this->getJson('/api/get_training/get_all_trainings' . $q)->assertOk()->json(), 'id');

        $warm = $ids('?role=warmup');
        $this->assertEqualsCanonicalizing([$fbWu, $yogaBoth, $generalWu], array_intersect($warm, [$fbWu, $yogaBoth, $generalWu, $workout]));
        $this->assertSame([$yogaBoth], array_values(array_intersect($ids('?role=cooldown'), [$fbWu, $yogaBoth, $generalWu, $workout])));
        $this->assertEqualsCanonicalizing([$yogaBoth, $generalWu], array_values(array_intersect($ids('?role=warmup&suits=yoga'), [$fbWu, $yogaBoth, $generalWu, $workout])));
        $this->assertContains($workout, $ids('?role=workout'));
        $this->assertNotContains($fbWu, $ids('?role=workout'));
        $this->assertContains($fbWu, $ids(''), 'no filter = everything, as before');
    }

    public function test_planner_takes_the_main_workout_of_a_plan_day_never_its_warmup(): void
    {
        $fb = $this->training('fingerboard');
        $str = $this->training('strength');
        $wu = $this->training('flexibility', ['role' => 'warmup', 'intensity' => 1]);
        $planId = DB::table('training_plans')->insertGetId(['slug' => 'p-' . uniqid(), 'name' => 'P', 'level' => 'beginner', 'days_per_week' => 2, 'weeks' => 4, 'is_published' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $mon = DB::table('plan_sessions')->insertGetId(['plan_id' => $planId, 'day_index' => 0, 'day_label' => 'Mon']);
        $thu = DB::table('plan_sessions')->insertGetId(['plan_id' => $planId, 'day_index' => 3, 'day_label' => 'Thu']);
        DB::table('plan_session_trainings')->insert(['plan_session_id' => $mon, 'training_id' => $this->id_of($fb), 'block' => 'main', 'sort_order' => 0]);
        // Thursday: the warm-up comes first in the day, the strength workout is the session
        DB::table('plan_session_trainings')->insert(['plan_session_id' => $thu, 'training_id' => $this->id_of($wu), 'block' => 'warmup', 'sort_order' => 0]);
        DB::table('plan_session_trainings')->insert(['plan_session_id' => $thu, 'training_id' => $this->id_of($str), 'block' => 'main', 'sort_order' => 1]);
        $planSlug = DB::table('training_plans')->where('id', $planId)->value('slug');

        $u = $this->trainingUser();
        $r = $this->postFeedback($u, $this->feedbackBody($fb, 'fingerboard', [
            'context.activePlanId' => $planSlug, 'context.planStartDate' => '2026-11-09',
        ]))->assertStatus(201);
        $this->assertSame('2026-11-19', $r->json('recommendation.recommendedDate'));
        $this->assertSame($str, $r->json('recommendation.training.id'));

        // without a plan the planner never picks a warm-up / cool-down either
        $u2 = $this->trainingUser();
        $r2 = $this->postFeedback($u2, $this->feedbackBody($fb, 'fingerboard', ['pain_level' => 'sharp', 'pain_areas' => ['fingers']]))->assertStatus(201);
        $this->assertNotSame($wu, $r2->json('recommendation.training.id'));
    }
}
