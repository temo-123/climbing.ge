<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OrderPlacementService;
use App\Services\ProfileCompletionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Social sign-up photo + "complete your profile" + the order gate.
 * docs/FUNCTIONS_DOCS/user/profile_completion.md
 */
class ProfileCompletionTest extends TestCase
{
    use DatabaseTransactions;

    private const H = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        // file-cache dirs belong to www-data, not the CLI user; throttle uses the shared file cache
        Cache::setDefaultDriver('array');
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        config([
            'services.google.client_id'         => 'web-client.apps.googleusercontent.com',
            'services.google.mobile_client_ids' => ['android-client.apps.googleusercontent.com'],
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $f) @unlink(public_path('images/user_profil_img/' . $f));
        parent::tearDown();
    }

    private function png(): string
    {
        $img = imagecreatetruecolor(40, 40);
        imagefill($img, 0, 0, imagecolorallocate($img, 31, 147, 176));
        ob_start(); imagepng($img); $bytes = ob_get_clean();
        imagedestroy($img);
        return $bytes;
    }

    private function fake_google(string $email): void
    {
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response([
                'iss' => 'https://accounts.google.com', 'aud' => 'android-client.apps.googleusercontent.com',
                'sub' => (string) random_int(10 ** 9, 10 ** 10), 'email_verified' => 'true', 'exp' => (string) (time() + 3600),
                'email' => $email, 'name' => 'Nino Maria Beridze', 'given_name' => 'Nino Maria', 'family_name' => 'Beridze',
                'picture' => 'https://lh3.googleusercontent.com/a/photo=s96-c',
            ]),
            'lh3.googleusercontent.com/*' => Http::response($this->png(), 200, ['Content-Type' => 'image/png']),
        ]);
    }

    private function user(array $extra = []): User
    {
        $id = DB::table('users')->insertGetId(array_merge([
            'name' => 'Pc', 'surname' => 'T' . Str::random(4), 'email' => 'pc-' . Str::random(10) . '@example.test',
            'password' => bcrypt('secret'), 'email_verified_at' => now(), 'birthday' => '1990-01-01',
            'phone_number' => '+995 599 123456', 'country' => 'Georgia', 'city' => 'Tbilisi',
            'created_at' => now(), 'updated_at' => now(),
        ], $extra));
        return User::find($id);
    }

    public function test_social_sign_up_stores_the_photo_as_a_file_and_splits_the_name(): void
    {
        $email = 'pc-social-' . Str::random(8) . '@example.test';
        $this->fake_google($email);

        $res = $this->postJson('api/login/google/mobile', ['id_token' => 'tok', 'birthday' => '1990-05-05'], self::H)
            ->assertOk()->assertJsonPath('status', 'registratione')->json();

        $user = User::where('email', $email)->first();
        $this->files[] = $user->image;
        $this->assertMatchesRegularExpression('/\.webp$/', (string) $user->image);
        $this->assertFileExists(public_path('images/user_profil_img/' . $user->image));
        $this->assertSame(['Nino Maria', 'Beridze'], [$user->name, $user->surname]);
        $this->assertSame(['phone_number', 'country', 'city'], $res['profile_missing']);

        // the 400 px photo was requested, not the 96 px default
        Http::assertSent(fn ($r) => str_contains($r->url(), 'lh3.googleusercontent.com') && str_ends_with($r->url(), '=s400-c'));

        Sanctum::actingAs($user);
        $this->getJson('api/auth_user', self::H)->assertOk()
            ->assertJsonPath('profile_required', true)
            ->assertJsonPath('profile_missing', ['phone_number', 'country', 'city']);
    }

    public function test_existing_account_with_a_url_photo_gets_a_file_on_next_social_login(): void
    {
        $user = $this->user(['image' => 'https://lh3.googleusercontent.com/a/old=s96-c']);
        $this->fake_google($user->email);

        $this->postJson('api/login/google/mobile', ['id_token' => 'tok'], self::H)->assertOk()->assertJsonPath('status', 'login');

        $image = $user->fresh()->image;
        $this->files[] = $image;
        $this->assertStringEndsWith('.webp', $image);
    }

    public function test_complete_profile_requires_every_missing_field(): void
    {
        $user = $this->user(['phone_number' => null, 'city' => null]);
        Sanctum::actingAs($user);

        $this->postJson('api/get_options/complete_profile', ['phone_number' => '+995 599 11 22 33'], self::H)
            ->assertStatus(422)->assertJsonValidationErrors(['city']);

        $this->postJson('api/get_options/complete_profile', ['phone_number' => 'abc', 'city' => 'Kutaisi'], self::H)
            ->assertStatus(422)->assertJsonValidationErrors(['phone_number']);

        $this->postJson('api/get_options/complete_profile', ['phone_number' => '+995 599 11 22 33', 'city' => 'Kutaisi'], self::H)
            ->assertOk()->assertJsonPath('profile_missing', []);

        $this->assertSame('Kutaisi', $user->fresh()->city);
    }

    public function test_incomplete_profile_cannot_order(): void
    {
        $user = $this->user(['phone_number' => null]);

        $quote = OrderPlacementService::quote_website($user, null, []);
        $issue = collect($quote['issues'])->firstWhere('code', 'profile_incomplete');
        $this->assertSame(['phone_number'], $issue['missing']);
        $this->assertFalse($quote['can_place']);

        Sanctum::actingAs($user);
        $this->postJson('api/set_order/create_order', [
            'order_product_list' => [['product' => ['id' => 1], 'option' => ['id' => 1], 'quantity' => 1]],
            'payment_tupe' => 'deliverd payment', 'adres' => 0,
        ], self::H)->assertStatus(400)->assertJsonPath('code', 'profile_incomplete');
    }

    public function test_only_social_accounts_are_blocked_by_the_form(): void
    {
        $plain = $this->user(['phone_number' => null]);
        $this->assertFalse(ProfileCompletionService::required($plain));
        $this->assertSame(['phone_number'], ProfileCompletionService::missing($plain));

        DB::table('social_accounts')->insert(['user_id' => $plain->id, 'provider' => 'google', 'provider_user_id' => 'x' . Str::random(8), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertTrue(ProfileCompletionService::required($plain));
        $this->assertFalse(ProfileCompletionService::required($this->user()));
    }
}
