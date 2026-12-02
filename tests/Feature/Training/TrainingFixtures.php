<?php

namespace Tests\Feature\Training;

use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/**
 * Fixtures for the training-app tests. Used with DatabaseTransactions: every row
 * (including unpublishing the dev database's own trainings, so only the test
 * library is visible) is rolled back after each test.
 */
trait TrainingFixtures
{
    protected function isolateTrainingLibrary(): void
    {
        DB::table('trainings')->update(['is_published' => 0]);
        DB::table('training_category_groups')->update(['is_published' => 0]);
    }

    /** Monday 2026-11-16 12:00 Tbilisi */
    protected function freezeAt(string $at = '2026-11-16 08:00:00'): void
    {
        // in the app timezone, like now() in production (DB datetimes are app-timezone strings)
        Carbon::setTestNow(Carbon::parse($at, 'UTC')->setTimezone(config('app.timezone')));
        CarbonImmutable::setTestNow(CarbonImmutable::parse($at, 'UTC')->setTimezone(config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    protected function trainingUser(array $attrs = []): User
    {
        $id = DB::table('users')->insertGetId(array_merge([
            'name' => 'Climber', 'surname' => 'T' . Str::random(4),
            'email' => 'training-test-' . Str::random(10) . '@example.test',
            'password' => bcrypt('secret'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
        return User::find($id);
    }

    /** A published training; returns its slug (the app's training id). */
    protected function training(string $type, array $attrs = [], array $steps = []): string
    {
        $slug = $attrs['slug'] ?? ('t-' . $type . '-' . Str::lower(Str::random(6)));
        unset($attrs['slug']);
        $links = $attrs['category_group_ids'] ?? null;
        unset($attrs['category_group_ids']);
        foreach (['stress_areas', 'progression'] as $j) {
            if (isset($attrs[$j]) && is_array($attrs[$j])) $attrs[$j] = json_encode($attrs[$j]);
        }
        $id = DB::table('trainings')->insertGetId(array_merge([
            'slug' => $slug, 'name' => 'Test ' . $slug, 'type' => $type, 'difficulty' => 'medium',
            'hang_time' => 10, 'rest_time' => 3, 'reps' => 6, 'sets' => 4, 'recover_time' => 180,
            'is_published' => 1, 'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
        // paid: category_group_id (one) and / or category_group_ids (several) → link rows,
        // written like the admin does (TrainingAccessService keeps the mirror column)
        $groups = $links ?? (isset($attrs['category_group_id']) ? [$attrs['category_group_id']] : []);
        if ($groups) \App\Services\Training\TrainingAccessService::apply('training', [$id], 'set', $groups);
        foreach (array_values($steps) as $i => $s) {
            DB::table('training_steps')->insert(['training_id' => $id, 'step_order' => $i + 1, 'phase' => $s[0], 'duration_seconds' => $s[1], 'label' => $s[0]]);
        }
        return $slug;
    }

    /** A published plan in the given paid categories; returns its id. */
    protected function paidPlan(array $groupIds, array $attrs = []): int
    {
        $id = DB::table('training_plans')->insertGetId(array_merge(['slug' => 'pp-' . Str::lower(Str::random(8)), 'name' => 'Paid plan', 'level' => 'beginner',
            'days_per_week' => 1, 'weeks' => 4, 'is_published' => 1, 'created_at' => now(), 'updated_at' => now()], $attrs));
        \App\Services\Training\TrainingAccessService::apply('plan', [$id], 'set', $groupIds);
        return $id;
    }

    /** Published paid group; returns id. */
    protected function group(string $slug, int $tier, array $attrs = []): int
    {
        return DB::table('training_category_groups')->insertGetId(array_merge([
            'slug' => $slug . '-' . Str::lower(Str::random(5)), 'us_name' => ucfirst($slug), 'ka_name' => ucfirst($slug),
            'tier' => $tier, 'includes_lower_tiers' => 1, 'currency' => 'GEL',
            'price_month' => 9.99, 'price_year' => 79.99, 'trial_days' => 7, 'sort_order' => $tier,
            'is_published' => 1, 'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
    }

    protected function grant(User $user, int $groupId, array $attrs = []): int
    {
        return DB::table('user_training_payments')->insertGetId(array_merge([
            'user_id' => $user->id, 'category_group_id' => $groupId, 'period' => 'month', 'amount' => 9.99,
            'currency' => 'GEL', 'status' => 'paid', 'provider' => 'manual', 'provider_payment_id' => 'm-' . Str::random(10),
            'starts_at' => now()->subDay(), 'paid_at' => now()->subDay(), 'expires_at' => now()->addMonth(),
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
    }

    /** The app's feedback body (§2.1), overridable with dot keys. */
    protected function feedbackBody(string $trainingId, string $type, array $over = [], float $hoursAgo = 0.5): array
    {
        $done = CarbonImmutable::now('UTC')->subMinutes((int) round($hoursAgo * 60));
        $body = [
            'clientId' => 'c-' . Str::random(12),
            'session' => [
                'sessionId' => 's-' . Str::random(8), 'trainingId' => $trainingId, 'trainingName' => 'Test',
                'trainingType' => $type, 'isCustom' => false, 'planId' => null, 'status' => 'completed',
                'startedAt' => $done->subMinutes(20)->toIso8601ZuluString(), 'completedAt' => $done->toIso8601ZuluString(),
                'durationSeconds' => 1200, 'repsCompleted' => 6, 'setsCompleted' => 4,
                'stepsCompleted' => null, 'stepsTotal' => null,
                'params' => ['hangTime' => 10, 'restTime' => 3, 'reps' => 6, 'sets' => 4, 'recoverTime' => 180],
            ],
            'rpe' => 6, 'difficulty' => 'just_right', 'painLevel' => 'none', 'painAreas' => [], 'energy' => 'ok',
            'enjoyment' => 4, 'stopReason' => null, 'note' => null, 'createdAt' => $done->toIso8601ZuluString(), 'lang' => 'en',
            'context' => [
                'timezone' => 'Asia/Tbilisi',
                'profile' => ['age' => 28, 'sex' => 'male', 'weight' => 70, 'height' => 178, 'experienceYears' => 3,
                              'climbingGrade' => '7a', 'equipment' => ['fingerboard', 'campus_board'], 'products' => []],
            ],
        ];
        foreach ($over as $k => $v) data_set($body, $k, $v);
        return $body;
    }

    protected function postFeedback(User $user, array $body)
    {
        Sanctum::actingAs($user);
        return $this->postJson('/api/user_training/feedback', $body);
    }

    /** Inserts a past feedback row directly (history fixture). */
    protected function pastFeedback(User $user, string $trainingId, string $type, float $hoursAgo, array $attrs = []): int
    {
        return DB::table('training_feedback')->insertGetId(array_merge([
            'user_id' => $user->id, 'client_id' => 'h-' . Str::random(12), 'training_id' => $trainingId,
            'training_type' => $type, 'training_name' => 'past', 'is_custom' => 0, 'status' => 'completed',
            'completed_at' => now()->subMinutes((int) round($hoursAgo * 60)), 'duration_seconds' => 1200,
            'reps_completed' => 6, 'sets_completed' => 4, 'params' => json_encode([]),
            'rpe' => 6, 'difficulty' => 'just_right', 'pain_level' => 'none', 'energy' => 'ok', 'enjoyment' => 3,
            'session_load' => 120, 'created_at' => now(), 'updated_at' => now(),
        ], array_map(fn($v) => is_array($v) ? json_encode($v) : $v, $attrs)));
    }
}
