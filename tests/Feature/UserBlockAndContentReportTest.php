<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\User\ContentReport;
use App\Models\User\UserBlock;
use App\Models\User\UserFollow;
use App\Models\Guide\Sport_route_review;
use App\Notifications\ContentReportedNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * App Store guideline 1.2: blocking users and reporting content.
 * docs/FUNCTIONS_DOCS/user/user_blocks.md, docs/FUNCTIONS_DOCS/user/content_reports.md
 */
class UserBlockAndContentReportTest extends TestCase
{
    use DatabaseTransactions;

    private const H = ['Accept' => 'application/json'];

    protected function setUp(): void
    {
        parent::setUp();
        // The limiter uses the shared file cache (dirs owned by www-data, counters shared with
        // real local requests from 127.0.0.1) — throttling is checked with curl, not here.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        \Illuminate\Support\Facades\Cache::setDefaultDriver('array');
    }

    private function user(array $extra = []): User
    {
        $id = DB::table('users')->insertGetId(array_merge([
            'name' => 'Block', 'surname' => 'T' . Str::random(4), 'email' => 'block-' . Str::random(10) . '@example.test',
            'password' => bcrypt('secret'), 'email_verified_at' => now(), 'birthday' => '1990-01-01',
            'created_at' => now(), 'updated_at' => now(),
        ], $extra));
        return User::find($id);
    }

    private function review_by(User $user): Sport_route_review
    {
        $route_id = DB::table('routes')->value('id');
        $this->assertNotNull($route_id, 'needs at least one route in the dev DB');

        $review = new Sport_route_review;
        $review->route_id = $route_id;
        $review->user_id = $user->id;
        $review->stars = 3;
        $review->text = 'block test';
        $review->save();
        return $review;
    }

    // ---------- blocking ----------

    public function test_block_is_idempotent_removes_follows_and_lists_the_user(): void
    {
        [$a, $b] = [$this->user(), $this->user()];
        UserFollow::create(['follower_id' => $a->id, 'followed_id' => $b->id]);
        UserFollow::create(['follower_id' => $b->id, 'followed_id' => $a->id]);

        Sanctum::actingAs($a);
        $this->postJson('/api/user_block/block/' . $b->id, [], self::H)->assertOk()->assertExactJson(['status' => 'blocked']);
        $this->postJson('/api/user_block/block/' . $b->id, [], self::H)->assertOk()->assertExactJson(['status' => 'blocked']);

        $this->assertSame(1, UserBlock::where('user_id', $a->id)->where('blocked_user_id', $b->id)->count());
        $this->assertSame(0, UserFollow::whereIn('follower_id', [$a->id, $b->id])->whereIn('followed_id', [$a->id, $b->id])->count());

        $list = $this->getJson('/api/user_block/list', self::H)->assertOk()->json();
        $this->assertCount(1, $list);
        $this->assertSame(['id', 'name', 'surname', 'image', 'updated_at'], array_keys($list[0]));
        $this->assertSame($b->id, $list[0]['id']);

        $this->deleteJson('/api/user_block/unblock/' . $b->id, [], self::H)->assertOk()->assertExactJson(['status' => 'unblocked']);
        $this->deleteJson('/api/user_block/unblock/' . $b->id, [], self::H)->assertOk()->assertExactJson(['status' => 'unblocked']);
        $this->getJson('/api/user_block/list', self::H)->assertOk()->assertExactJson([]);
    }

    public function test_block_rejects_self_and_unknown_user(): void
    {
        $a = $this->user();
        Sanctum::actingAs($a);
        $this->postJson('/api/user_block/block/' . $a->id, [], self::H)->assertStatus(422);
        $this->postJson('/api/user_block/block/999999999', [], self::H)->assertStatus(404);
    }

    public function test_block_routes_need_a_token(): void
    {
        $this->getJson('/api/user_block/list', self::H)->assertStatus(401);
    }

    public function test_blocked_user_cannot_follow_the_blocker(): void
    {
        [$a, $b] = [$this->user(), $this->user()];
        UserBlock::create(['user_id' => $a->id, 'blocked_user_id' => $b->id]);

        Sanctum::actingAs($b);
        $this->postJson('/api/set_user_follow/follow/' . $a->id, [], self::H)->assertStatus(403)->assertJson(['code' => 'blocked']);
    }

    public function test_blocked_content_is_hidden_from_the_blocker_only(): void
    {
        [$a, $b] = [$this->user(), $this->user()];
        $review = $this->review_by($b);
        UserBlock::create(['user_id' => $a->id, 'blocked_user_id' => $b->id]);

        $url = '/api/get_route/get_route_review/get_all_route_reviews/' . $review->route_id;

        $guest_ids = collect($this->getJson($url, self::H)->assertOk()->json())->pluck('id');
        $this->assertContains($review->id, $guest_ids);

        Sanctum::actingAs($a);
        $ids = collect($this->getJson($url, self::H)->assertOk()->json())->pluck('id');
        $this->assertNotContains($review->id, $ids);

        $profile = $this->getJson('/api/get_climber_profile/' . $b->id, self::H)->assertOk()->json();
        $this->assertTrue($profile['blocked_by_me']);
    }

    // ---------- reports ----------

    public function test_guest_report_is_stored_mailed_and_deduplicated(): void
    {
        Notification::fake();
        $review = $this->review_by($this->user());
        $body = ['type' => 'route_review', 'id' => $review->id, 'reason' => 'spam', 'details' => 'test', 'email' => 'guest@example.test'];

        $this->postJson('/api/content_report', $body, self::H)->assertStatus(201)->assertExactJson(['status' => 'reported']);
        $this->postJson('/api/content_report', $body, self::H)->assertOk()->assertExactJson(['status' => 'already_reported']);

        $report = ContentReport::where('type', 'route_review')->where('content_id', $review->id)->sole();
        $this->assertSame('open', $report->status);
        $this->assertSame($review->user_id, (int) $report->content_user_id);

        Notification::assertSentOnDemand(ContentReportedNotification::class, function ($n, $channels, AnonymousNotifiable $notifiable) {
            return $notifiable->routes['mail'] === 'info@climbing.ge';
        });
    }

    public function test_report_validation_and_missing_content(): void
    {
        Notification::fake();
        $this->postJson('/api/content_report', ['type' => 'nope', 'id' => 'x', 'reason' => 'rude'], self::H)
            ->assertStatus(422)->assertJsonValidationErrors(['type', 'id', 'reason']);
        $this->postJson('/api/content_report', ['type' => 'comment', 'id' => 999999999, 'reason' => 'spam'], self::H)
            ->assertStatus(404);
    }

    public function test_logged_in_unverified_user_can_still_report(): void
    {
        Notification::fake();
        $reporter = $this->user(['email_verified_at' => null]);
        $target = $this->user();

        Sanctum::actingAs($reporter);
        $this->postJson('/api/content_report', ['type' => 'user', 'id' => $target->id, 'reason' => 'hostile'], self::H)
            ->assertStatus(201);
        $this->assertSame($reporter->id, (int) ContentReport::where('type', 'user')->where('content_id', $target->id)->value('reporter_user_id'));
    }

    // ---------- account deletion ----------

    public function test_social_signup_without_own_password_deletes_without_password(): void
    {
        $social = $this->user(['password_is_random' => true]);
        Sanctum::actingAs($social);
        $this->postJson('/api/account/delete', [], self::H)->assertStatus(422)
            ->assertJsonValidationErrors(['confirm'])->assertJsonMissingValidationErrors(['password']);

        $normal = $this->user();
        Sanctum::actingAs($normal);
        $this->postJson('/api/account/delete', [], self::H)->assertStatus(422)
            ->assertJsonValidationErrors(['confirm', 'password']);
    }

    public function test_setting_a_password_clears_the_random_flag(): void
    {
        $user = $this->user(['password_is_random' => true]);
        $user->password = bcrypt('chosen-one');
        $user->save();
        $this->assertFalse($user->fresh()->password_is_random);
    }
}
