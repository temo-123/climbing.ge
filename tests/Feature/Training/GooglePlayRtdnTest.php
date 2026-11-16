<?php

namespace Tests\Feature\Training;

use App\Models\Training\UserTrainingPayment;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use phpseclib3\Crypt\RSA;
use Tests\TestCase;

/**
 * Google Play Real-time Developer Notifications (Pub/Sub push) → renewals, cancel,
 * hold / expiry, revoke, voided purchases. Google (OIDC certs, OAuth, Play API) is faked;
 * push tokens are real RS256 JWTs checked against the fake JWKS.
 */
class GooglePlayRtdnTest extends TestCase
{
    use DatabaseTransactions;
    use TrainingFixtures;

    private const PKG = 'ge.climbing.trainer';
    private const AUD = 'https://climbing.ge/api/user_training/payments/google_play/rtdn';
    private const SA = 'rtdn-push@climbing-ge.iam.gserviceaccount.com';

    private static ?array $keys = null;
    /** purchaseToken → subscriptionsv2 body the fake Play API returns */
    private array $subs = [];
    private array $products = [];
    private bool $playDown = false;
    private array $acks = [];
    private int $proId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeAt();
        $this->isolateTrainingLibrary();
        self::$keys ??= ['push' => RSA::createKey(2048), 'other' => RSA::createKey(2048), 'sa' => RSA::createKey(2048)];

        config([
            'services.google_play.package_name' => self::PKG,
            'services.google_play.service_account' => json_encode(['client_email' => 'play@x.iam.gserviceaccount.com', 'private_key' => self::$keys['sa']->toString('PKCS8'), 'token_uri' => 'https://oauth2.googleapis.com/token']),
            'services.google_play.rtdn_audience' => self::AUD,
            'services.google_play.rtdn_service_account' => self::SA,
            'services.google_play.rtdn_token' => null,
        ]);
        Cache::forget('google_play_access_token');
        Cache::forget('google_oidc_certs');

        $this->proId = $this->group('pro', 1, ['store_product_ids' => json_encode(['month' => 'pro_monthly', 'lifetime' => 'pro_forever'])]);

        Http::fake(function ($request) {
            $url = $request->url();
            if (str_starts_with($url, 'https://www.googleapis.com/oauth2/v3/certs')) {
                $jwk = json_decode(self::$keys['push']->getPublicKey()->toString('JWK'), true)['keys'][0];
                return Http::response(['keys' => [$jwk + ['kid' => 'k1', 'alg' => 'RS256', 'use' => 'sig']]]);
            }
            if (str_starts_with($url, 'https://oauth2.googleapis.com/token')) return Http::response(['access_token' => 'g', 'expires_in' => 3600]);
            if (str_contains($url, 'androidpublisher')) {
                if ($this->playDown) return Http::response(['error' => 'backend'], 500);
                if (str_ends_with($url, ':acknowledge')) { $this->acks[] = $url; return Http::response([]); }
                if (preg_match('#/subscriptionsv2/tokens/([^/?]+)#', $url, $m)) {
                    $t = rawurldecode($m[1]);
                    return isset($this->subs[$t]) ? Http::response($this->subs[$t]) : Http::response(['error' => ['code' => 404]], 404);
                }
                if (preg_match('#/products/[^/]+/tokens/([^/?]+)#', $url, $m)) {
                    $t = rawurldecode($m[1]);
                    return isset($this->products[$t]) ? Http::response($this->products[$t]) : Http::response([], 404);
                }
            }
            return Http::response([], 599);
        });
    }

    // ───────── helpers ─────────

    private function sub(string $state, string $order, string $expiry, bool $autoRenew = true, array $extra = []): array
    {
        return $extra + [
            'subscriptionState' => $state, 'startTime' => '2026-11-16T08:00:00Z', 'acknowledgementState' => 'ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED',
            'lineItems' => [['productId' => 'pro_monthly', 'expiryTime' => $expiry, 'latestSuccessfulOrderId' => $order,
                             'autoRenewingPlan' => ['autoRenewEnabled' => $autoRenew]]],
        ];
    }

    private function jwt(array $over = [], string $key = 'push'): string
    {
        return JWT::encode($over + [
            'iss' => 'https://accounts.google.com', 'aud' => self::AUD, 'email' => self::SA, 'email_verified' => true,
            'iat' => time(), 'exp' => time() + 3600, 'sub' => '1',
        ], self::$keys[$key]->toString('PKCS8'), 'RS256', 'k1');
    }

    private function push(array $notification, ?string $jwt = null, string $query = '')
    {
        $this->app['auth']->forgetGuards();
        return $this->postJson('/api/user_training/payments/google_play/rtdn' . $query, [
            'message' => ['data' => base64_encode(json_encode($notification + ['version' => '1.0', 'packageName' => self::PKG, 'eventTimeMillis' => '1794816000000'])),
                          'messageId' => (string) random_int(1, PHP_INT_MAX)],
            'subscription' => 'projects/climbing-ge/subscriptions/play-rtdn',
        ], $jwt === '' ? [] : ['Authorization' => 'Bearer ' . ($jwt ?? $this->jwt())]);
    }

    private function subNotification(string $token, int $type): array
    {
        return ['subscriptionNotification' => ['version' => '1.0', 'notificationType' => $type, 'purchaseToken' => $token, 'subscriptionId' => 'pro_monthly']];
    }

    /** The app verified a monthly subscription (first order ..0, until 2026-12-16). */
    private function verified(string $token = 'tok-A', string $order = 'GPA.1111-0'): User
    {
        $u = $this->trainingUser();
        $this->subs[$token] = $this->sub('SUBSCRIPTION_STATE_ACTIVE', $order, '2026-12-16T08:00:00Z');
        Sanctum::actingAs($u);
        $this->postJson('/api/user_training/payments/google_play/verify', ['productId' => 'pro_monthly', 'purchaseToken' => $token])->assertOk();
        return $u;
    }

    private function access(User $u): array
    {
        Sanctum::actingAs($u);
        return $this->getJson('/api/user_training/entitlements')->json('accessibleCategoryGroups');
    }

    // ───────── authentication ─────────

    public function test_push_must_be_authenticated(): void
    {
        $n = ['testNotification' => ['version' => '1.0']];
        $this->push($n, '')->assertStatus(401);                                          // no token
        $this->push($n, $this->jwt(['aud' => 'https://evil.example']))->assertStatus(401);
        $this->push($n, $this->jwt(['email' => 'someone@else.iam.gserviceaccount.com']))->assertStatus(401);
        $this->push($n, $this->jwt(['iss' => 'https://evil.example']))->assertStatus(401);
        $this->push($n, $this->jwt(['exp' => time() - 3600]))->assertStatus(401);
        $this->push($n, $this->jwt([], 'other'))->assertStatus(401);                     // not signed by Google
        $this->push($n)->assertOk()->assertJsonPath('outcome', 'test');

        // shared-secret mode
        config(['services.google_play.rtdn_audience' => null, 'services.google_play.rtdn_token' => 's3cret']);
        $this->push($n, '', '?token=wrong')->assertStatus(401);
        $this->push($n, '', '?token=s3cret')->assertOk();

        // nothing configured → refused
        config(['services.google_play.rtdn_token' => null]);
        $this->push($n, '', '?token=s3cret')->assertStatus(401);
    }

    public function test_other_package_bad_payload_and_not_configured(): void
    {
        $this->push(['packageName' => 'com.other.app', 'testNotification' => []])->assertOk()->assertJsonPath('outcome', 'ignored_package');

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/user_training/payments/google_play/rtdn', ['message' => ['data' => '%%%']], ['Authorization' => 'Bearer ' . $this->jwt()])
            ->assertOk()->assertJsonPath('outcome', 'invalid');

        config(['services.google_play.package_name' => null]);
        $this->push(['testNotification' => []])->assertStatus(503);
    }

    // ───────── subscription lifecycle ─────────

    public function test_renewal_adds_a_new_row_starting_where_the_last_ended(): void
    {
        $u = $this->verified();
        $first = UserTrainingPayment::where('provider', 'google_play')->sole();
        $this->assertSame(['GPA.1111-0', 'tok-A'], [$first->provider_payment_id, $first->purchase_token]);

        // Google renews: new order ..1 until 2027-01-16
        $this->subs['tok-A'] = $this->sub('SUBSCRIPTION_STATE_ACTIVE', 'GPA.1111-1', '2027-01-16T08:00:00Z');
        $this->push($this->subNotification('tok-A', 2))->assertOk()->assertJsonPath('outcome', 'subscription:2');

        $rows = UserTrainingPayment::where('user_id', $u->id)->orderBy('id')->get();
        $this->assertCount(2, $rows, 'one row per paid order (audit trail)');
        $this->assertSame('GPA.1111-1', $rows[1]->provider_payment_id);
        $this->assertSame($rows[0]->expires_at->toDateTimeString(), $rows[1]->starts_at->toDateTimeString());
        $this->assertSame('2027-01-16T08:00:00Z', $rows[1]->expires_at->utc()->toIso8601ZuluString());
        $this->assertSame('2027-01-16T08:00:00Z', $this->access($u)[0]['expiresAt']);

        // the same notification delivered twice changes nothing
        $this->push($this->subNotification('tok-A', 2))->assertOk();
        $this->assertSame(2, UserTrainingPayment::where('user_id', $u->id)->count());
    }

    public function test_cancel_keeps_access_until_the_period_ends(): void
    {
        $u = $this->verified();
        $this->subs['tok-A'] = $this->sub('SUBSCRIPTION_STATE_CANCELED', 'GPA.1111-0', '2026-12-16T08:00:00Z', false);
        $this->push($this->subNotification('tok-A', 3))->assertOk();

        $row = UserTrainingPayment::where('user_id', $u->id)->sole();
        $this->assertSame('paid', $row->status);
        $this->assertFalse($row->auto_renew);
        $this->assertNotNull($row->canceled_at);
        $this->assertSame($this->proId, $this->access($u)[0]['id'], 'still open until 2026-12-16');

        // user restores auto-renew before the end
        $this->subs['tok-A'] = $this->sub('SUBSCRIPTION_STATE_ACTIVE', 'GPA.1111-0', '2026-12-16T08:00:00Z', true);
        $this->push($this->subNotification('tok-A', 7))->assertOk();
        $this->assertNull(UserTrainingPayment::where('user_id', $u->id)->sole()->canceled_at);
    }

    public function test_grace_period_extends_and_hold_or_expiry_ends_access(): void
    {
        $u = $this->verified();
        $this->travel(31)->days();   // 2026-12-17: past the first period

        // renewal payment failing: grace period — Google moves expiry forward, same order
        $this->subs['tok-A'] = $this->sub('SUBSCRIPTION_STATE_IN_GRACE_PERIOD', 'GPA.1111-0', '2026-12-23T08:00:00Z');
        $this->push($this->subNotification('tok-A', 6))->assertOk();
        $this->assertCount(1, $this->access($u), 'access during the grace period');

        // grace over → account hold: expiry back at the paid end
        $this->subs['tok-A'] = $this->sub('SUBSCRIPTION_STATE_ON_HOLD', 'GPA.1111-0', '2026-12-16T08:00:00Z');
        $this->push($this->subNotification('tok-A', 5))->assertOk();
        $this->assertSame([], $this->access($u));
        $this->assertSame(1, UserTrainingPayment::where('user_id', $u->id)->count(), 'no new row without a new order');

        // payment fixed → recovered with a new order
        $this->subs['tok-A'] = $this->sub('SUBSCRIPTION_STATE_ACTIVE', 'GPA.1111-1', '2027-01-17T08:00:00Z');
        $this->push($this->subNotification('tok-A', 1))->assertOk();
        $this->assertCount(1, $this->access($u));

        // expired
        $this->travel(40)->days();
        $this->subs['tok-A'] = $this->sub('SUBSCRIPTION_STATE_EXPIRED', 'GPA.1111-1', '2027-01-17T08:00:00Z', false);
        $this->push($this->subNotification('tok-A', 13))->assertOk();
        $this->assertSame([], $this->access($u));
    }

    public function test_revoked_and_voided_refund(): void
    {
        $u = $this->verified();
        $this->subs['tok-A'] = $this->sub('SUBSCRIPTION_STATE_REVOKED', 'GPA.1111-0', '2026-12-16T08:00:00Z', false);
        $this->push($this->subNotification('tok-A', 12))->assertOk();
        $this->assertSame('refunded', UserTrainingPayment::where('user_id', $u->id)->sole()->status);
        $this->assertSame([], $this->access($u));

        // voided purchase (refund / chargeback) by order id
        $v = $this->verified('tok-B', 'GPA.5555-0');
        $this->push(['voidedPurchaseNotification' => ['purchaseToken' => 'tok-B', 'orderId' => 'GPA.5555-0', 'productType' => 1, 'refundType' => 1]])
            ->assertOk()->assertJsonPath('outcome', 'voided');
        $this->assertSame('refunded', UserTrainingPayment::where('user_id', $v->id)->sole()->status);

        // a later renewal notification can't revive a refunded order
        $this->subs['tok-B'] = $this->sub('SUBSCRIPTION_STATE_ACTIVE', 'GPA.5555-0', '2026-12-16T08:00:00Z');
        $this->push($this->subNotification('tok-B', 2))->assertOk();
        $this->assertSame('refunded', UserTrainingPayment::where('user_id', $v->id)->sole()->status);

        // an order id already stored for another account is never moved to this one
        $w = $this->trainingUser();
        $this->subs['tok-C'] = $this->sub('SUBSCRIPTION_STATE_ACTIVE', 'GPA.5555-0', '2026-12-16T08:00:00Z');
        Sanctum::actingAs($w);
        $this->postJson('/api/user_training/payments/google_play/verify', ['productId' => 'pro_monthly', 'purchaseToken' => 'tok-C'])->assertStatus(409);
        $this->assertSame(0, UserTrainingPayment::where('user_id', $w->id)->count());
    }

    // ───────── matching purchases to users ─────────

    public function test_unknown_purchase_is_acknowledged_and_ignored(): void
    {
        $this->subs['tok-X'] = $this->sub('SUBSCRIPTION_STATE_ACTIVE', 'GPA.9-0', '2026-12-16T08:00:00Z');
        $this->push($this->subNotification('tok-X', 4))->assertOk()->assertJsonPath('outcome', 'unknown_purchase');
        $this->push($this->subNotification('tok-gone', 4))->assertOk()->assertJsonPath('outcome', 'unknown_token');
        $this->assertSame(0, UserTrainingPayment::where('provider', 'google_play')->count());
    }

    public function test_resubscribe_with_linked_token_stays_with_the_owner(): void
    {
        $u = $this->verified();
        $this->subs['tok-NEW'] = $this->sub('SUBSCRIPTION_STATE_ACTIVE', 'GPA.2222-0', '2027-02-16T08:00:00Z', true, ['linkedPurchaseToken' => 'tok-A']);
        $this->push($this->subNotification('tok-NEW', 4))->assertOk();

        $row = UserTrainingPayment::where('provider_payment_id', 'GPA.2222-0')->sole();
        $this->assertSame($u->id, $row->user_id);
        $this->assertSame('tok-NEW', $row->purchase_token);

        // another account can't claim the new token through verify either
        Sanctum::actingAs($this->trainingUser());
        $this->postJson('/api/user_training/payments/google_play/verify', ['productId' => 'pro_monthly', 'purchaseToken' => 'tok-NEW'])->assertStatus(409);
    }

    public function test_old_token_keyed_rows_are_adopted(): void
    {
        $u = $this->trainingUser();
        $legacy = $this->grant($u, $this->proId, ['provider' => 'google_play', 'provider_payment_id' => 'tok-OLD', 'expires_at' => now()->addDays(5)]);
        $this->subs['tok-OLD'] = $this->sub('SUBSCRIPTION_STATE_ACTIVE', 'GPA.3333-0', '2026-12-21T08:00:00Z');

        $this->push($this->subNotification('tok-OLD', 2))->assertOk();
        $row = UserTrainingPayment::find($legacy);
        $this->assertSame(['GPA.3333-0', 'tok-OLD'], [$row->provider_payment_id, $row->purchase_token]);
        $this->assertSame(1, UserTrainingPayment::where('user_id', $u->id)->count());
    }

    public function test_lifetime_product_canceled_is_refunded(): void
    {
        $u = $this->trainingUser();
        $this->products['tok-L'] = ['purchaseState' => 0, 'orderId' => 'GPA.4444', 'acknowledgementState' => 0, 'purchaseTimeMillis' => '1794816000000'];
        Sanctum::actingAs($u);
        $this->postJson('/api/user_training/payments/google_play/verify', ['productId' => 'pro_forever', 'purchaseToken' => 'tok-L'])
            ->assertOk()->assertJsonPath('accessibleCategoryGroups.0.expiresAt', null);
        $this->assertCount(1, $this->acks, 'acknowledged');

        $this->products['tok-L']['purchaseState'] = 1;
        $this->push(['oneTimeProductNotification' => ['version' => '1.0', 'notificationType' => 2, 'purchaseToken' => 'tok-L', 'sku' => 'pro_forever']])->assertOk();
        $this->assertSame('refunded', UserTrainingPayment::where('user_id', $u->id)->sole()->status);
    }

    public function test_play_api_down_asks_pubsub_to_retry(): void
    {
        $this->verified();
        $this->playDown = true;
        $this->push($this->subNotification('tok-A', 2))->assertStatus(503);
    }

    public function test_permanent_conflict_is_acknowledged_not_retried(): void
    {
        $this->verified('tok-A', 'GPA.1111-0');
        $this->verified('tok-Z', 'GPA.7777-0');
        // Google reports an order for tok-Z that is stored for the other account
        $this->subs['tok-Z'] = $this->sub('SUBSCRIPTION_STATE_ACTIVE', 'GPA.1111-0', '2027-01-16T08:00:00Z');
        $this->push($this->subNotification('tok-Z', 2))->assertOk()->assertJsonPath('outcome', 'purchase_owned');
    }
}
