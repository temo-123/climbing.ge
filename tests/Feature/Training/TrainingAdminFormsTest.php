<?php

namespace Tests\Feature\Training;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Admin CMS training forms, posted exactly like the Vue forms post them (multipart FormData). */
class TrainingAdminFormsTest extends TestCase
{
    use DatabaseTransactions;
    use TrainingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        // uploads are real files — remove the ones this test wrote
        $dirs = [public_path('images/training_step_img'), public_path('images/training_img')];
        $before = collect($dirs)->flatMap(fn($d) => glob($d . '/*') ?: [])->all();
        $this->beforeApplicationDestroyed(function () use ($dirs, $before) {
            $after = collect($dirs)->flatMap(fn($d) => glob($d . '/*') ?: [])->all();
            foreach (array_diff($after, $before) as $file) @unlink($file);
        });
    }

    private function admin(): User
    {
        $u = $this->trainingUser(['name' => 'Admin']);
        DB::table('user_role')->insert(['user_id' => $u->id, 'role_id' => DB::table('roles')->where('slug', 'admin')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        return $u->fresh();
    }

    /** What TrainingAddComponent::buildFormData() sends (planner fields empty = defaults). */
    private function formBody(array $over = []): array
    {
        return $over + [
            'name' => 'Form test ' . uniqid(), 'type' => 'fingerboard', 'difficulty' => 'medium',
            'hang_time' => 7, 'rest_time' => 3, 'reps' => 2, 'sets' => 2, 'recover_time' => 180, 'is_published' => 1,
            'intensity' => '', 'min_rest_hours' => '', 'min_experience_years' => '', 'category_group_id' => '', 'stress_areas' => '',
            'progression' => ['maxHangTime' => '', 'maxReps' => '', 'maxSets' => '', 'minRestTime' => ''],
            'steps' => [
                ['phase' => 'hang', 'label' => 'Hang 1', 'duration_seconds' => 7, 'image' => UploadedFile::fake()->image('a.jpg', 320, 180)],
                ['phase' => 'rest', 'duration_seconds' => 3, 'image' => UploadedFile::fake()->image('b.png', 320, 180)],
            ],
        ];
    }

    private function productId(): int
    {
        $id = DB::table('products')->value('id');
        if (!$id) $this->markTestSkipped('no products in the dev DB');
        return $id;
    }

    public function test_create_custom_training(): void
    {
        Sanctum::actingAs($this->admin());
        $this->post('/api/set_training/create_training', $this->formBody(), ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonCount(2, 'steps')->assertJsonPath('steps.0.label', 'Hang 1');
    }

    public function test_create_shop_product_training_with_step_images(): void
    {
        Sanctum::actingAs($this->admin());
        $pid = $this->productId();
        // main product only — it must land in the linked (compatible) list too
        $res = $this->post('/api/set_training/create_training', $this->formBody(['product_id' => $pid]), ['Accept' => 'application/json']);
        $res->assertCreated();
        $this->assertSame($pid, $res->json('product_id'));
        $this->assertNotNull($res->json('steps.0.image_url'));
        $this->assertSame([$pid], array_column($res->json('products'), 'id'));
    }

    public function test_update_training_keeps_step_images(): void
    {
        Sanctum::actingAs($this->admin());
        $pid = $this->productId();
        $created = $this->post('/api/set_training/create_training', $this->formBody(['product_id' => $pid]), ['Accept' => 'application/json'])->assertCreated()->json();

        $body = $this->formBody(['product_id' => $pid, 'name' => 'Renamed', 'steps' => [
            ['phase' => 'hang', 'label' => 'Hang 1', 'instructions' => 'Open hand', 'duration_seconds' => 7, 'image_url' => $created['steps'][0]['image_url']],
            ['phase' => 'rest', 'duration_seconds' => 3, 'image_url' => $created['steps'][1]['image_url']],
        ]]);
        $res = $this->post('/api/set_training/update_training/' . $created['id'], $body, ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('Renamed', $res->json('name'));
        $this->assertSame($created['steps'][0]['image_url'], $res->json('steps.0.image_url'));
        $this->assertSame('Hang 1', $res->json('steps.0.label'));
        $this->assertSame('Open hand', $res->json('steps.0.instructions'));
    }

    /** What TrainingPlanAddComponent posts (JSON of its form). */
    private function planBody(array $over = []): array
    {
        return $over + [
            'name' => 'Plan ' . uniqid(), 'emoji' => '', 'level' => 'beginner', 'tagline' => '', 'description' => '', 'coach_note' => '',
            'days_per_week' => 3, 'weeks' => 0, 'is_published' => 1, 'sessions' => [],
            'translations' => ['ka' => ['name' => '', 'tagline' => '', 'description' => '', 'coach_note' => '']],
        ];
    }

    public function test_plan_create_and_update(): void
    {
        Sanctum::actingAs($this->admin());
        $tid = DB::table('trainings')->where('slug', $this->training('strength'))->value('id');

        $plan = $this->postJson('/api/set_training_plan/create_plan', $this->planBody([
            'sessions' => [['day_index' => 0, 'day_label' => 'Mon', 'training_ids' => [$tid]]],
        ]))->assertSuccessful()->json();
        $this->assertCount(1, $plan['sessions']);
        $this->assertSame([], $plan['translations'], 'empty ka translation not stored');

        $this->postJson('/api/set_training_plan/update_plan/' . $plan['id'], $this->planBody([
            'name' => 'Renamed plan', 'emoji' => null,
            'sessions' => [['day_index' => 2, 'day_label' => 'Wed', 'training_ids' => [$tid]]],
            'translations' => ['ka' => ['name' => 'გეგმა']],
        ]))->assertOk()->assertJsonPath('name', 'Renamed plan')->assertJsonPath('sessions.0.day_index', 2)->assertJsonPath('translations.0.name', 'გეგმა');
    }

    public function test_plan_with_unknown_training_is_a_validation_error(): void
    {
        Sanctum::actingAs($this->admin());
        $this->postJson('/api/set_training_plan/create_plan', $this->planBody([
            'sessions' => [['day_index' => 0, 'day_label' => 'Mon', 'training_ids' => [999999999]]],
        ]))->assertStatus(422)->assertJsonValidationErrors('sessions.0.training_ids.0');
    }

    public function test_step_label_too_long_is_a_validation_error_not_500(): void
    {
        Sanctum::actingAs($this->admin());
        $body = $this->formBody(['steps' => [['phase' => 'hang', 'label' => str_repeat('x', 121), 'duration_seconds' => 7]]]);
        $this->post('/api/set_training/create_training', $body, ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('steps.0.label');
    }
}
