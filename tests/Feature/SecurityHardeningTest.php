<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\LoginRsaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Regression tests for the December 2026 security audit: other users' data is
 * admin-only, moderation needs a permission, guest data links only after the
 * address is verified, e-mail links are signed, uploads can't become HTML.
 */
class SecurityHardeningTest extends TestCase
{
    use DatabaseTransactions;

    private const H = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        // shared file cache is owned by www-data; throttles are checked separately
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        \Illuminate\Support\Facades\Cache::setDefaultDriver('array');
    }

    private function user(array $extra = []): User
    {
        $id = DB::table('users')->insertGetId(array_merge([
            'name' => 'Sec', 'surname' => 'T' . Str::random(4), 'email' => 'sec-' . Str::random(10) . '@example.test',
            'password' => bcrypt('secret123'), 'email_verified_at' => now(), 'birthday' => '1990-01-01',
            'created_at' => now(), 'updated_at' => now(),
        ], $extra));
        return User::find($id);
    }

    // ---- login key -------------------------------------------------------

    public function test_login_with_the_served_public_key(): void
    {
        config(['services.recaptcha_v3.secret_key' => null]);   // reCAPTCHA is tested elsewhere
        $key = $this->getJson('api/login/public_key', self::H)->assertOk()->json('public_key');
        $this->assertStringContainsString('BEGIN PUBLIC KEY', $key);

        $user = $this->user();
        openssl_public_encrypt('secret123', $cipher, $key);
        $this->postJson('api/login', ['email' => $user->email, 'password' => base64_encode($cipher)], self::H)
            ->assertOk()->assertJsonStructure(['token']);

        $this->assertNull(LoginRsaService::decrypt('not-base64-%%'));
    }

    // ---- other users' data ------------------------------------------------

    public function test_plain_user_cannot_list_or_read_other_users(): void
    {
        $me = $this->user();
        $other = $this->user();
        Sanctum::actingAs($me);

        // the unprotected copies are gone (unknown paths fall through to the SPA page)
        $this->assertStringNotContainsString($other->email, $this->getJson('api/get_user/get_all_users', self::H)->getContent());
        $this->assertStringNotContainsString($other->email, $this->getJson('api/get_user/get_user_data/' . $other->id, self::H)->getContent());
        // the admin routes refuse
        $this->getJson('api/set_user/get_all_users', self::H)->assertForbidden();
        $this->getJson('api/set_user/get_worker_users', self::H)->assertForbidden();
        // own profile yes, someone else's no
        $this->getJson('api/get_options/get_selected_user_data/' . $me->id, self::H)->assertOk()->assertJsonPath('id', $me->id);
        $this->getJson('api/get_options/get_selected_user_data/' . $other->id, self::H)->assertForbidden();
        // staff task board
        $this->getJson('api/get_task/get_all_tasks', self::H)->assertForbidden();
        // all products with sellers: admin only now
        $this->assertStringNotContainsString('"product_options"', $this->getJson('api/get_product/get_all_products', self::H)->getContent());
        $this->getJson('api/set_product/get_all_products', self::H)->assertForbidden();
    }

    public function test_task_data_only_for_its_people(): void
    {
        $boss = $this->user();
        $worker = $this->user();
        $stranger = $this->user();
        $task_id = DB::table('tasks')->insertGetId([
            'title' => 'T', 'text' => 'x', 'from_user_id' => $boss->id, 'for_user_id' => $worker->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Sanctum::actingAs($worker);
        $this->getJson("api/get_task/get_task_data/{$task_id}", self::H)->assertOk()
            ->assertJsonMissingPath('for_user.email');
        Sanctum::actingAs($stranger);
        $this->getJson("api/get_task/get_task_data/{$task_id}", self::H)->assertForbidden();
    }

    // ---- tours ----------------------------------------------------------------

    public function test_plain_user_cannot_make_themselves_tour_guide(): void
    {
        $me = $this->user();
        Sanctum::actingAs($me);
        $tour_id = DB::table('tours')->value('id');
        if (!$tour_id) $this->markTestSkipped('no tour in the dev DB');

        $this->postJson('api/set_tour/change_user_relation', ['data' => [
            'tour_id' => $tour_id, 'old_user_id' => [], 'new_user_id' => $me->id,
        ]], self::H)->assertForbidden();
        $this->assertFalse(DB::table('user_tours')->where('tour_id', $tour_id)->where('user_id', $me->id)->exists());
    }

    // ---- links ------------------------------------------------------------------

    public function test_site_social_links_need_admin(): void
    {
        $this->postJson('api/set_site_social_links/add_site_social_links', ['data' => ['url' => 'https://evil.test']], self::H)
            ->assertUnauthorized();
        Sanctum::actingAs($this->user());
        $this->postJson('api/set_site_social_links/add_site_social_links', ['data' => ['url' => 'https://evil.test']], self::H)
            ->assertForbidden();
    }

    public function test_profile_links_belong_to_their_owner(): void
    {
        $owner = $this->user();
        $site_id = DB::table('user_sites')->insertGetId(['url' => 'https://mine.test', 'user_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);

        Sanctum::actingAs($this->user());
        $this->getJson("api/user_site/{$site_id}", self::H)->assertNotFound();
        $this->patchJson("api/user_site/{$site_id}", ['editing_data' => ['url' => 'https://phish.test']], self::H)->assertNotFound();
        $this->deleteJson("api/user_site/{$site_id}", [], self::H)->assertNotFound();
        $this->assertSame('https://mine.test', DB::table('user_sites')->where('id', $site_id)->value('url'));

        Sanctum::actingAs($owner);
        $this->patchJson("api/user_site/{$site_id}", ['editing_data' => ['url' => 'javascript:alert(1)']], self::H)->assertStatus(422);
        $this->patchJson("api/user_site/{$site_id}", ['editing_data' => ['url' => 'https://new.test']], self::H)->assertOk();
        $this->assertSame('https://new.test', DB::table('user_sites')->where('id', $site_id)->value('url'));
    }

    // ---- moderation ---------------------------------------------------------------

    public function test_plain_user_cannot_hide_others_reviews(): void
    {
        $author = $this->user();
        $mtp_id = DB::table('mtps')->value('id');
        if (!$mtp_id) $this->markTestSkipped('no multi-pitch in the dev DB');
        $review_id = DB::table('mtp_reviews')->insertGetId([
            'stars' => 5, 'published' => 1, 'text' => 'nice', 'mtp_id' => $mtp_id, 'user_id' => $author->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Sanctum::actingAs($this->user());
        $this->postJson("api/set_mtp_review/hide_mtp_review/{$review_id}", [], self::H)->assertForbidden();
        $this->getJson('api/set_mtp_review/get_all_mtp_reviews_admin', self::H)->assertForbidden();
        $this->assertSame(1, (int) DB::table('mtp_reviews')->where('id', $review_id)->value('published'));
    }

    // ---- guest data linking ---------------------------------------------------------

    public function test_guest_data_links_only_after_verification(): void
    {
        Notification::fake();
        $email = 'victim-' . Str::random(8) . '@example.test';
        $donation_id = DB::table('donations')->insertGetId(['email' => $email, 'amount' => 10, 'created_at' => now(), 'updated_at' => now()]);

        // an unverified account with that address gets nothing yet
        $user = $this->user(['email' => $email, 'email_verified_at' => null]);
        app(\App\Http\Controllers\Auth\RegisterController::class);   // (registration itself no longer calls link_all)
        $this->assertNull(DB::table('donations')->where('id', $donation_id)->value('user_id'));

        // clicking the verification link proves the address → linked
        $hash = hash_hmac('sha256', $user->email . '|' . $user->id, config('app.key'));
        $this->getJson("api/email/verify/{$user->id}/{$hash}", self::H)->assertOk();
        $this->assertSame($user->id, (int) DB::table('donations')->where('id', $donation_id)->value('user_id'));
    }

    public function test_donation_status_has_no_donor_details(): void
    {
        $id = DB::table('donations')->insertGetId(['email' => 'donor@example.test', 'phone_number' => '555', 'name' => 'D', 'amount' => 10, 'created_at' => now(), 'updated_at' => now()]);
        $this->getJson("api/set_donation/status/{$id}", self::H)->assertOk()
            ->assertJsonMissingPath('donator')
            ->assertJsonPath('donation.amount', fn ($v) => (float) $v === 10.0);
    }

    // ---- e-mail links ------------------------------------------------------------------

    public function test_unfollow_needs_the_signed_link(): void
    {
        $id = DB::table('service_followers')->insertGetId(['email' => 'f-' . Str::random(6) . '@example.test', 'service' => 'guide', 'created_at' => now(), 'updated_at' => now()]);
        $follow = \App\Models\User\Following_users::find($id);

        $this->deleteJson("api/set_follow/del_follower/{$follow->id}", [], self::H)->assertNotFound();
        $this->deleteJson("api/set_follow/del_follower/{$follow->id}?t=wrong", [], self::H)->assertNotFound();
        $this->assertTrue(\App\Models\User\Following_users::whereKey($follow->id)->exists());

        $t = \App\Http\Controllers\Api\ServiceFollowing::unfollow_token($follow);
        $this->deleteJson("api/set_follow/del_follower/{$follow->id}?t={$t}", [], self::H)->assertOk();
        $this->assertFalse(\App\Models\User\Following_users::whereKey($follow->id)->exists());
    }

    // ---- uploads ------------------------------------------------------------------------

    public function test_editor_image_extension_comes_from_content(): void
    {
        // (the upload dir belongs to www-data, so the rule is checked without writing the file)
        $png = UploadedFile::fake()->image('x.png', 2, 2);
        $polyglot = new UploadedFile($png->getRealPath(), 'evil.html', null, null, true);
        $this->assertSame('png', \App\Http\Controllers\Api\EditorImageController::safe_extension($polyglot));

        $tmp = tempnam(sys_get_temp_dir(), 'sec');
        file_put_contents($tmp, '<html><script>alert(1)</script></html>');
        $html = new UploadedFile($tmp, 'evil.png', null, null, true);   // real finfo detection, not the fake's name-based MIME
        $this->assertSame('', \App\Http\Controllers\Api\EditorImageController::safe_extension($html));
        @unlink($tmp);
    }

    // ---- social login ---------------------------------------------------------------------

    public function test_social_login_takes_back_an_unverified_account(): void
    {
        Notification::fake();
        config(['services.google.client_id' => 'web-client.apps.googleusercontent.com', 'services.google.mobile_client_ids' => []]);
        // someone registered the victim's address with their own password, never verified it
        $squatter = $this->user(['email_verified_at' => null]);
        $squatter->createToken('squatter');
        \Illuminate\Support\Facades\Http::fake(['oauth2.googleapis.com/*' => \Illuminate\Support\Facades\Http::response([
            'iss' => 'https://accounts.google.com', 'aud' => 'web-client.apps.googleusercontent.com',
            'sub' => '107827680723230391799', 'email' => $squatter->email, 'email_verified' => 'true',
            'exp' => (string) (time() + 3600), 'name' => 'Real Owner',
        ])]);

        $this->postJson('api/login/google/mobile', ['id_token' => 'tok'], self::H)->assertJsonPath('status', 'login');

        $user = $squatter->fresh();
        $this->assertNotNull($user->email_verified_at);
        $this->assertFalse(\Hash::check('secret123', $user->password));   // squatter's password is dead
        $this->assertSame(1, $user->tokens()->count());                    // only the owner's new token
        $this->assertTrue((bool) $user->password_is_random);
    }

    // ---- password -------------------------------------------------------------------------

    public function test_password_change_validates_and_signs_out_other_devices(): void
    {
        $user = $this->user();
        $user->createToken('other-device');
        $current = $user->createToken('this-device');

        $h = self::H + ['Authorization' => 'Bearer ' . $current->plainTextToken];
        $this->postJson('api/user/update_password', ['data' => ['old_pass' => 'secret123', 'new_pass' => 'short']], $h)->assertStatus(422);
        $this->postJson('api/user/update_password', ['data' => ['old_pass' => 'secret123', 'new_pass' => 'long-enough-1']], $h)->assertOk();

        $this->assertSame(1, $user->tokens()->count());
        $this->assertTrue(\Hash::check('long-enough-1', $user->fresh()->password));
    }

    // ---- headers --------------------------------------------------------------------------

    public function test_hsts_sent_on_https_production_host_but_not_on_a_dev_host(): void
    {
        // Behind Cloudflare the origin connection looks plain but the client scheme arrives as
        // X-Forwarded-Proto: https; HSTS must still fire on a real host (pen-test M1).
        $prod = $this->withHeaders(['X-Forwarded-Proto' => 'https'])->get('http://climbing.ge/api/__hsts_probe__');
        $this->assertNotNull($prod->headers->get('Strict-Transport-Security'));

        // A dev host never gets HSTS, even over https — so APP_ENV can't accidentally suppress it.
        $dev = $this->get('https://climbing.loc/api/__hsts_probe__');
        $this->assertNull($dev->headers->get('Strict-Transport-Security'));
    }

    // ---- old web auth, follow --------------------------------------------

    public function test_old_web_login_and_sign_up_without_captcha_are_gone(): void
    {
        $user = $this->user();
        $this->post('http://unknown-host.test/login', ['email' => $user->email, 'password' => 'secret123']);
        $this->assertGuest('web');
        foreach (['/register', '/password/email', '/password/reset'] as $path) {
            $status = $this->post('http://unknown-host.test' . $path, ['email' => 'x@example.test'])->status();
            $this->assertContains($status, [404, 405], $path);
        }
    }

    public function test_follow_does_not_tell_who_has_an_account(): void
    {
        config(['services.recaptcha_v3.secret_key' => null]);
        \Illuminate\Support\Facades\Mail::fake();
        $new = $this->postJson('api/set_follow/guide', ['email' => 'new-' . Str::random(8) . '@example.test'], self::H)->assertOk()->json();
        $known = $this->postJson('api/set_follow/guide', ['email' => $this->user()->email], self::H)->assertOk()->json();
        $this->assertSame($new, $known);
    }
}
