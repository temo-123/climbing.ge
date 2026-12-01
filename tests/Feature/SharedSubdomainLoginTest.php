<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Logged in on user.climbing.ge → also logged in on shop / guide / blog …
 * Each subdomain has its own localStorage token; they recover one from the shared web
 * session (GET /api/token). docs/AUTH.md "Stale tokens on other subdomains".
 */
class SharedSubdomainLoginTest extends TestCase
{
    use DatabaseTransactions;

    private function stateful_origin(): string
    {
        $domains = config('sanctum.stateful');
        $user_host = collect($domains)->first(fn ($d) => str_starts_with($d, 'user.')) ?? $domains[0];
        return 'http://' . $user_host;
    }

    private function make_user(): User
    {
        $u = new User();
        $u->forceFill([
            'name' => 'Shared', 'surname' => 'Login', 'email' => 'shared.' . Str::random(8) . '@example.test',
            'password' => bcrypt(Str::random(16)), 'email_verified_at' => now(),
        ])->save();
        return $u;
    }

    public function test_auth_user_with_a_token_restores_the_shared_web_session(): void
    {
        $user = $this->make_user();
        $token = $user->createToken('authToken')->plainTextToken;
        $origin = $this->stateful_origin();

        // the user page: Bearer token only, no web session yet (expired / never started)
        $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'Origin' => $origin, 'Referer' => $origin . '/'])
            ->getJson('/api/auth_user')->assertOk();
        $this->assertSame($user->id, Auth::guard('web')->id(), 'web session now knows the user');

        // another subdomain without a token can now get its own
        Auth::forgetGuards();
        $this->app['auth']->guard('web')->setUser($user);   // what the shared session cookie gives the next request
        $fresh = $this->withHeaders(['Origin' => $origin, 'Referer' => $origin . '/'])
            ->withoutHeader('Authorization')
            ->get('/api/token')->assertOk()->getContent();
        $this->assertGreaterThan(20, strlen(trim($fresh)));
    }

    public function test_requests_without_a_session_are_left_alone(): void
    {
        $user = $this->make_user();
        $token = $user->createToken('authToken')->plainTextToken;

        // mobile app / non-stateful origin: no session to heal, must still work
        $this->withHeaders(['Authorization' => 'Bearer ' . $token])->getJson('/api/auth_user')->assertOk();
        $this->assertFalse(Auth::guard('web')->check());
    }
}
