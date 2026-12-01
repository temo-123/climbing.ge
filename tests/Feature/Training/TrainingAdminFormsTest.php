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

    /** A real 1x1 GIF89a with $frames frames (frames > 1 = animated). */
    private function gifBytes(int $frames): string
    {
        $gif = "GIF89a\x01\x00\x01\x00\x80\x00\x00" . "\x00\x00\x00\xff\xff\xff"
            . "\x21\xFF\x0BNETSCAPE2.0\x03\x01\x00\x00\x00";
        for ($i = 0; $i < $frames; $i++) {
            $gif .= "\x21\xF9\x04\x04\x0A\x00\x00\x00"           // graphic control: 0.1s delay
                . "\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x00"      // image descriptor 1x1
                . "\x02\x02\x44\x01\x00";                         // LZW pixel data
        }
        return $gif . "\x3B";
    }

    private function gifUpload(string $name, int $frames): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'gif_');
        $this->beforeApplicationDestroyed(fn() => @unlink($path));
        file_put_contents($path, $this->gifBytes($frames));
        return new UploadedFile($path, $name, 'image/gif', null, true);
    }

    private function storedPath(string $url): string
    {
        return public_path(ltrim(parse_url($url, PHP_URL_PATH), '/'));
    }

    public function test_animated_gif_cover_and_step_images_keep_their_animation(): void
    {
        Sanctum::actingAs($this->admin());
        $body = $this->formBody(['image' => $this->gifUpload('cover.gif', 3)]);
        $body['steps'][0]['image'] = $this->gifUpload('hang.gif', 2);

        $res = $this->post('/api/set_training/create_training', $body, ['Accept' => 'application/json'])->assertCreated();

        $cover = $res->json('image_url');
        $this->assertStringEndsWith('.gif', $cover);
        $this->assertSame($this->gifBytes(3), file_get_contents($this->storedPath($cover)));

        $step = $res->json('steps.0.image_url');
        $this->assertStringEndsWith('.gif', $step);
        $this->assertSame($this->gifBytes(2), file_get_contents($this->storedPath($step)));

        // the other step is a png — still converted to webp as before
        $this->assertStringEndsWith('.webp', $res->json('steps.1.image_url'));

        // replacing the cover on update keeps the animation too
        $upd = $this->formBody(['name' => 'Renamed GIF', 'image' => $this->gifUpload('new.gif', 2), 'steps' => [
            ['phase' => 'hang', 'duration_seconds' => 7, 'image_url' => $step],
        ]]);
        $res2 = $this->post('/api/set_training/update_training/' . $res->json('id'), $upd, ['Accept' => 'application/json'])->assertOk();
        $this->assertStringEndsWith('.gif', $res2->json('image_url'));
        $this->assertSame($step, $res2->json('steps.0.image_url'));
    }

    private function bigGifUpload(string $name, int $megabytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'gif_');
        $this->beforeApplicationDestroyed(fn() => @unlink($path));
        // bytes after the trailer are ignored by decoders — a valid animated GIF of the wanted size
        file_put_contents($path, $this->gifBytes(2) . str_repeat("\0", $megabytes * 1024 * 1024));
        return new UploadedFile($path, $name, 'image/gif', null, true);
    }

    public function test_step_gif_over_10mb_is_accepted_and_over_30mb_rejected(): void
    {
        Sanctum::actingAs($this->admin());

        $body = $this->formBody();
        $body['steps'][0]['image'] = $this->bigGifUpload('big.gif', 12);
        $res = $this->post('/api/set_training/create_training', $body, ['Accept' => 'application/json'])->assertCreated();
        $this->assertStringEndsWith('.gif', $res->json('steps.0.image_url'));

        $body = $this->formBody();
        $body['steps'][0]['image'] = $this->bigGifUpload('huge.gif', 31);
        $this->post('/api/set_training/create_training', $body, ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('steps.0.image');
    }

    public function test_one_file_shared_by_several_steps_is_sent_and_stored_once(): void
    {
        Sanctum::actingAs($this->admin());
        $body = $this->formBody(['steps' => [
            ['phase' => 'hang', 'duration_seconds' => 7, 'image' => $this->gifUpload('hang.gif', 2)],
            ['phase' => 'rest', 'duration_seconds' => 3, 'image' => UploadedFile::fake()->image('r.png', 320, 180)],
            ['phase' => 'hang', 'duration_seconds' => 7, 'image_from' => 0],
            ['phase' => 'rest', 'duration_seconds' => 3, 'image_from' => 5],   // unknown index → no image
        ]]);
        $res = $this->post('/api/set_training/create_training', $body, ['Accept' => 'application/json'])->assertCreated();

        $this->assertStringEndsWith('.gif', $res->json('steps.0.image_url'));
        $this->assertSame($res->json('steps.0.image_url'), $res->json('steps.2.image_url'));
        $this->assertNull($res->json('steps.3.image_url'));
    }

    public function test_static_gif_is_still_converted_to_webp(): void
    {
        Sanctum::actingAs($this->admin());
        $res = $this->post('/api/set_training/create_training', $this->formBody(['image' => $this->gifUpload('still.gif', 1)]), ['Accept' => 'application/json'])
            ->assertCreated();
        $this->assertStringEndsWith('.webp', $res->json('image_url'));
        $this->assertFileExists($this->storedPath($res->json('image_url')));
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
