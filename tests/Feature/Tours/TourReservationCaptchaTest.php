<?php

namespace Tests\Feature\Tours;

use App\Models\Shop\Tour_reservation;
use App\Notifications\tour\AdminNewReservationNotification;
use App\Notifications\tour\ReservationVerifyEmail;
use App\Services\ReCaptchaV3Service;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * reCAPTCHA on the public tour reservation form (UserTourReservationController):
 * a passed check books as before; a failed one (blocked script, low score, no token)
 * may still book within per-IP / per-e-mail / site-wide limits; the bot trap refuses.
 * docs/FUNCTIONS_DOCS/shop/tour_reservation_verification.md#recaptcha
 */
class TourReservationCaptchaTest extends TourTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // fresh limiter state for this test (the cache is shared with the dev app)
        $this->clear_limits();
    }

    protected function tearDown(): void
    {
        $this->clear_limits();
        parent::tearDown();
    }

    private array $used_emails = [];
    private array $used_ips = ['127.0.0.1', '203.0.113.7', '203.0.113.8', '203.0.113.9'];

    private function clear_limits(): void
    {
        RateLimiter::clear('tour_res_unverified:site');
        foreach ($this->used_ips as $ip) RateLimiter::clear('tour_res_unverified:ip:' . $ip);
        foreach ($this->used_emails as $e) RateLimiter::clear('tour_res_unverified:email:' . sha1(strtolower($e)));
    }

    /** reCAPTCHA on; verify() answers $passes (token "good" passes when $passes is null). */
    private function captcha(?bool $passes = null): void
    {
        $this->mock(ReCaptchaV3Service::class, function ($m) use ($passes) {
            $m->shouldReceive('isConfigured')->andReturn(true);
            $m->shouldReceive('verify')->andReturnUsing(fn ($token) => $passes ?? ($token === 'good'));
        });
    }

    private function send($tour, array $body = [], array $form = [], string $ip = '127.0.0.1')
    {
        $form_data = $this->form($form);
        $this->used_emails[] = $form_data['email'];
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/set_user_reservation/create_reservation/' . $tour->id, ['form_data' => $form_data] + $body);
    }

    public function test_passed_recaptcha_books_without_using_the_allowance(): void
    {
        $this->captcha();
        $tour = $this->tour();

        for ($i = 0; $i < 5; $i++) {
            $this->send($tour, ['recaptcha_token' => 'good'])->assertOk()->assertJsonPath('status', 'verify_email');
        }
        $this->assertSame(0, RateLimiter::attempts('tour_res_unverified:site'));
        $this->assertSame(5, Tour_reservation::where('tour_id', $tour->id)->count());
    }

    public function test_blocked_script_no_token_still_books_and_needs_email_confirmation(): void
    {
        $this->captcha();
        $tour = $this->tour();

        $res = $this->send($tour, ['recaptcha_token' => null, 'recaptcha_reason' => 'blocked'])->assertOk()
            ->assertJsonPath('status', 'verify_email');

        $r = Tour_reservation::where('email', $res->json('email'))->first();
        $this->assertNotNull($r);
        $this->assertSame(0, (int) $r->verificate, 'still waits for the e-mail confirmation');
        $this->assertSame(1, RateLimiter::attempts('tour_res_unverified:site'));
        $this->assertTrue($this->mailedTo(ReservationVerifyEmail::class, $r->email), 'guest gets the confirmation link');
        $this->assertTrue($this->mailedTo(AdminNewReservationNotification::class, $this->siteEmail()));
    }

    public function test_low_score_token_still_books(): void
    {
        $this->captcha(false);   // Google: token valid but score < 0.5 (VPN, privacy browser…)
        $tour = $this->tour();

        $this->send($tour, ['recaptcha_token' => 'low-score'])->assertOk()->assertJsonPath('status', 'verify_email');
    }

    public function test_unverified_limit_per_ip(): void
    {
        $this->captcha();
        $tour = $this->tour();

        for ($i = 0; $i < 3; $i++) {
            $this->send($tour, [], [], '203.0.113.7')->assertOk();
        }
        $this->send($tour, [], [], '203.0.113.7')->assertStatus(422)->assertJsonPath('code', 'captcha_required');
        // another visitor is not affected, and a passed reCAPTCHA always books
        $this->send($tour, [], [], '203.0.113.8')->assertOk();
        $this->send($tour, ['recaptcha_token' => 'good'], [], '203.0.113.7')->assertOk();
    }

    public function test_unverified_limit_per_email(): void
    {
        $this->captcha();
        $tour = $this->tour();
        $email = 'Same-' . Str::random(6) . '@example.test';

        $ips = ['203.0.113.7', '203.0.113.8', '203.0.113.9'];
        foreach ($ips as $ip) {
            $this->send($tour, [], ['email' => $email], $ip)->assertOk();
        }
        // a 4th from a new IP, same address in other letter case → refused
        $this->used_ips[] = '203.0.113.10';
        $this->send($tour, [], ['email' => strtolower($email)], '203.0.113.10')->assertStatus(422)->assertJsonPath('code', 'captcha_required');
        RateLimiter::clear('tour_res_unverified:ip:203.0.113.10');
    }

    public function test_site_wide_unverified_limit(): void
    {
        $this->captcha();
        $tour = $this->tour();
        for ($i = 0; $i < 20; $i++) RateLimiter::hit('tour_res_unverified:site', 3600);

        $this->send($tour)->assertStatus(422)->assertJsonPath('code', 'captcha_required');
        $this->send($tour, ['recaptcha_token' => 'good'])->assertOk();
    }

    public function test_refused_attempts_do_not_use_up_the_allowance(): void
    {
        $this->captcha();
        $tour = $this->tour();

        // field mistakes (422 from validation) and a date outside the schedule don't count
        $this->send($tour, [], ['text' => ''])->assertStatus(422);
        $this->send($tour, [], ['persons' => 50])->assertStatus(422);
        $this->assertSame(0, RateLimiter::attempts('tour_res_unverified:site'));

        $this->send($tour)->assertOk();
        $this->assertSame(1, RateLimiter::attempts('tour_res_unverified:site'));
    }

    public function test_bot_trap_refuses_without_recaptcha_but_autofill_with_recaptcha_books(): void
    {
        $this->captcha();
        $tour = $this->tour();

        $this->send($tour, ['website' => 'http://spam.example'])->assertStatus(422)->assertJsonPath('code', 'captcha_required');
        $this->assertSame(0, RateLimiter::attempts('tour_res_unverified:site'));

        $this->send($tour, ['recaptcha_token' => 'good', 'website' => 'autofilled'])->assertOk();
    }

    public function test_recaptcha_not_configured_books_as_before(): void
    {
        // TourTestCase: isConfigured() = false
        $tour = $this->tour();
        $this->send($tour)->assertOk();
        $this->assertSame(0, RateLimiter::attempts('tour_res_unverified:site'));
    }
}
