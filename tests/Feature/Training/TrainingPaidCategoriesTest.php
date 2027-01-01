<?php

namespace Tests\Feature\Training;

use App\Models\Training\UserTrainingPayment;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use phpseclib3\Crypt\RSA;
use Tests\TestCase;

/** Part A: paid training categories — locking, entitlements, trial, checkout, Google Play. */
class TrainingPaidCategoriesTest extends TestCase
{
    use DatabaseTransactions;
    use TrainingFixtures;

    private string $tbcStatus = 'Created';
    private array $google = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeAt();
        $this->isolateTrainingLibrary();

        config([
            'services.tbc_pay.base_url' => 'https://tbc.test/v1/tpay',
            'services.tbc_pay.training.client_id' => 'id', 'services.tbc_pay.training.client_secret' => 'secret',
            'services.tbc_pay.training.api_key' => 'key',
            'services.google_play.package_name' => null,
        ]);
        Cache::forget('tbc_pay_token_training');
        Cache::forget('google_play_access_token');

        Http::fake(function ($request) {
            $url = $request->url();
            if (str_starts_with($url, 'https://tbc.test/')) {
                if (str_ends_with($url, '/access-token')) return Http::response(['access_token' => 'tok']);
                if (str_ends_with($url, '/payments') && $request->method() === 'POST') {
                    return Http::response(['payId' => 'PAY-' . uniqid(), 'status' => 'Created', 'links' => [['method' => 'REDIRECT', 'uri' => 'https://tbc.test/pay']]]);
                }
                return Http::response(['status' => $this->tbcStatus]);
            }
            if (str_starts_with($url, 'https://oauth2.googleapis.com/token')) return Http::response(['access_token' => 'g-token', 'expires_in' => 3600]);
            if (str_contains($url, 'androidpublisher')) {
                $this->google[] = [$request->method(), $url];
                if (str_ends_with($url, ':acknowledge')) return Http::response([]);
                if (str_contains($url, 'bad-token')) return Http::response(['error' => ['code' => 400]], 400);
                if (str_contains($url, '/subscriptionsv2/')) {
                    return Http::response([
                        'subscriptionState' => 'SUBSCRIPTION_STATE_ACTIVE', 'startTime' => '2026-11-16T08:00:00Z',
                        'acknowledgementState' => 'ACKNOWLEDGEMENT_STATE_PENDING',
                        'lineItems' => [['productId' => 'pro_monthly', 'expiryTime' => '2026-12-16T08:00:00Z', 'autoRenewingPlan' => ['autoRenewEnabled' => true]]],
                    ]);
                }
                return Http::response(['purchaseState' => 0, 'acknowledgementState' => 0, 'purchaseTimeMillis' => '1794816000000']);
            }
            return Http::response([], 599);
        });
    }

    // ───────── content protection ─────────

    public function test_paid_trainings_are_locked_without_access(): void
    {
        $pro = $this->group('pro', 1);
        $paid = $this->training('fingerboard', ['category_group_id' => $pro], [['hang', 10], ['rest', 5]]);
        $free = $this->training('strength', [], [['work', 30]]);

        $this->getJson('/api/get_training/get_training_data/' . $paid)->assertStatus(403)
            ->assertJsonPath('message', 'subscription_required')->assertJsonPath('categoryGroupId', $pro);
        $listed = collect($this->getJson('/api/get_training/get_all_trainings')->json())->keyBy('id');
        $this->assertTrue($listed[$paid]['isLocked']);
        $this->assertSame([], $listed[$paid]['steps'], 'list keeps the paywall metadata, drops the steps');
        $this->assertSame(10, $listed[$paid]['hangTime']);
        $this->getJson('/api/get_training/get_training_data/' . $free)->assertOk()
            ->assertJsonPath('isLocked', false)->assertJsonCount(1, 'steps');

        $u = $this->trainingUser();
        $this->grant($u, $pro);
        Sanctum::actingAs($u);
        $this->getJson('/api/get_training/get_training_data/' . $paid)->assertJsonPath('isLocked', false)->assertJsonCount(2, 'steps');
        $all = collect($this->getJson('/api/get_training/get_all_trainings')->json())->keyBy('id');
        $this->assertFalse($all[$paid]['isLocked']);
    }

    public function test_plan_nests_locked_trainings(): void
    {
        $pro = $this->group('pro', 1);
        $paid = $this->training('fingerboard', ['category_group_id' => $pro], [['hang', 10]]);
        $planId = DB::table('training_plans')->insertGetId(['slug' => 'p-' . uniqid(), 'name' => 'P', 'level' => 'beginner', 'days_per_week' => 1, 'weeks' => 4, 'is_published' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $s = DB::table('plan_sessions')->insertGetId(['plan_id' => $planId, 'day_index' => 0, 'day_label' => 'Mon']);
        DB::table('plan_session_trainings')->insert(['plan_session_id' => $s, 'training_id' => DB::table('trainings')->where('slug', $paid)->value('id'), 'sort_order' => 0]);

        $plan = $this->getJson('/api/get_training_plan/get_plan_data/' . DB::table('training_plans')->where('id', $planId)->value('slug'))->assertOk();
        $plan->assertJsonPath('sessions.0.workouts.0.isLocked', true)->assertJsonPath('sessions.0.workouts.0.steps', []);
    }

    public function test_a_paid_plan_locks_all_its_workouts_until_bought(): void
    {
        $pro = $this->group('pro', 1);
        $free = $this->training('fingerboard', [], [['hang', 10]]);
        $planId = $this->paidPlan([$pro]);
        $s = DB::table('plan_sessions')->insertGetId(['plan_id' => $planId, 'day_index' => 0, 'day_label' => 'Mon']);
        DB::table('plan_session_trainings')->insert(['plan_session_id' => $s, 'training_id' => DB::table('trainings')->where('slug', $free)->value('id'), 'sort_order' => 0]);
        $slug = DB::table('training_plans')->where('id', $planId)->value('slug');

        // guest: plan visible for the paywall, the (otherwise free) workout locked
        $this->getJson('/api/get_training_plan/get_plan_data/' . $slug)->assertOk()
            ->assertJsonPath('categoryGroupId', $pro)->assertJsonPath('isLocked', true)
            ->assertJsonPath('name', 'Paid plan')
            ->assertJsonPath('sessions.0.workouts.0.isLocked', true)->assertJsonPath('sessions.0.workouts.0.steps', []);
        // the same training on its own stays free
        $all = collect($this->getJson('/api/get_training/get_all_trainings')->json())->keyBy('id');
        $this->assertFalse($all[$free]['isLocked']);

        $user = $this->trainingUser();
        $this->grant($user, $pro);
        \Laravel\Sanctum\Sanctum::actingAs($user);
        $this->getJson('/api/get_training_plan/get_plan_data/' . $slug)->assertOk()
            ->assertJsonPath('isLocked', false)->assertJsonPath('sessions.0.workouts.0.isLocked', false)
            ->assertJsonCount(1, 'sessions.0.workouts.0.steps');

        $groups = collect($this->getJson('/api/get_training/get_category_groups')->json())->keyBy('id');
        $this->assertSame(1, $groups[$pro]['planCount']);
    }

    public function test_planner_ignores_a_paid_plan_the_user_does_not_hold(): void
    {
        $pro = $this->group('pro', 1);
        $user = $this->trainingUser();
        $planId = $this->paidPlan([$pro]);
        $slug = DB::table('training_plans')->where('id', $planId)->value('slug');
        $ctx = ['active_plan_id' => $slug, 'plan_start_date' => '2026-11-16'];

        $this->assertNull(\App\Services\Training\PlannerStateLoader::load($user, $ctx, \Carbon\CarbonImmutable::now())['plan']);
        $this->grant($user, $pro);
        $this->assertSame($slug, \App\Services\Training\PlannerStateLoader::load($user, $ctx, \Carbon\CarbonImmutable::now())['plan']['id']);
    }

    public function test_category_groups_price_list(): void
    {
        $pro = $this->group('pro', 1, ['price_lifetime' => null, 'us_features' => json_encode(['A'])]);
        $this->group('hidden', 3, ['is_published' => 0]);
        $this->training('fingerboard', ['category_group_id' => $pro]);

        $list = $this->getJson('/api/get_training/get_category_groups')->assertOk()->json();
        $this->assertCount(1, $list);
        $this->assertSame($pro, $list[0]['id']);
        $this->assertEquals(9.99, $list[0]['prices']['month']);
        $this->assertNull($list[0]['prices']['lifetime']);
        $this->assertSame(1, $list[0]['trainingCount']);
        $this->assertSame(['A'], $list[0]['features']);
    }

    // ───────── entitlements ─────────

    public function test_entitlements_tier_inclusion_and_expiry(): void
    {
        $pro = $this->group('pro', 1);
        $elite = $this->group('elite', 2);
        $solo = $this->group('solo', 3, ['includes_lower_tiers' => 0]);
        $u = $this->trainingUser();

        $this->grant($u, $elite, ['expires_at' => now()->addDays(10)]);
        $this->grant($u, $pro, ['period' => 'lifetime', 'expires_at' => null]);
        $this->grant($u, $solo, ['expires_at' => now()->subDay()]);              // expired

        Sanctum::actingAs($u);
        $body = $this->getJson('/api/user_training/entitlements')->assertOk();
        $body->assertJsonStructure(['accessibleCategoryGroups', 'subscriptions' => [['id', 'categoryGroupId', 'period', 'status', 'provider', 'autoRenew', 'startsAt', 'expiresAt']], 'usedTrialGroupIds', 'serverTime']);
        $this->assertCount(3, $body->json('subscriptions'), 'all payment rows, expired too');
        $this->assertStringEndsWith('Z', $body->json('serverTime'));
        $e = collect($body->json('accessibleCategoryGroups'))->keyBy('id');
        $this->assertEqualsCanonicalizing([$pro, $elite], $e->keys()->all(), 'Elite includes Pro; expired Solo gone');
        $this->assertNull($e[$pro]['expiresAt'], 'lifetime wins');
        $this->assertSame(now()->addDays(10)->utc()->toIso8601ZuluString(), $e[$elite]['expiresAt']);

        // a tier-3 group that doesn't include lower tiers unlocks only itself
        $v = $this->trainingUser();
        $this->grant($v, $solo);
        Sanctum::actingAs($v);
        $this->assertSame([$solo], array_column($this->getJson('/api/user_training/entitlements')->json('accessibleCategoryGroups'), 'id'));
    }

    // ───────── trial ─────────

    public function test_trial_once_per_group_default_highest_tier(): void
    {
        $pro = $this->group('pro', 1);
        $elite = $this->group('elite', 2, ['trial_days' => 14]);
        $u = $this->trainingUser();
        Sanctum::actingAs($u);

        // response = the entitlements body, so the app unlocks immediately
        $r = $this->postJson('/api/user_training/payments/trial')->assertOk();
        $r->assertJsonPath('subscriptions.0.categoryGroupId', $elite)->assertJsonPath('subscriptions.0.period', 'trial')
            ->assertJsonPath('subscriptions.0.provider', 'trial')->assertJsonPath('usedTrialGroupIds', [$elite]);
        $this->assertSame(now()->addDays(14)->utc()->toIso8601ZuluString(), $r->json('subscriptions.0.expiresAt'));
        $this->assertEqualsCanonicalizing([$pro, $elite], array_column($r->json('accessibleCategoryGroups'), 'id'));

        $this->postJson('/api/user_training/payments/trial', ['categoryGroupId' => $elite])->assertStatus(409)->assertJsonPath('message', 'trial_already_used');
        $this->postJson('/api/user_training/payments/trial', ['categoryGroupId' => $pro])->assertOk();

        $none = $this->group('none', 4, ['trial_days' => 0]);
        $this->postJson('/api/user_training/payments/trial', ['categoryGroupId' => $none])->assertStatus(422)->assertJsonPath('message', 'no_trial');
    }

    public function test_unverified_user_cannot_start_trial(): void
    {
        $this->group('pro', 1);
        Sanctum::actingAs($this->trainingUser(['email_verified_at' => null]));
        $this->postJson('/api/user_training/payments/trial')->assertStatus(403)->assertJsonPath('code', 'email_not_verified');
    }

    // ───────── web checkout ─────────

    public function test_checkout_callback_activates_and_renewals_stack(): void
    {
        $pro = $this->group('pro', 1);
        $u = $this->trainingUser();
        Sanctum::actingAs($u);

        $this->postJson('/api/user_training/payments/checkout', ['categoryGroupId' => $pro, 'period' => 'quarter'])->assertStatus(422)->assertJsonPath('message', 'period_not_offered');

        $r = $this->postJson('/api/user_training/payments/checkout', ['categoryGroupId' => $pro, 'period' => 'month', 'returnUrl' => 'climbingtrainer://paid'])
            ->assertStatus(201)->assertJsonPath('checkoutUrl', 'https://tbc.test/pay')->assertJsonPath('gateway', 'tbc');
        $this->assertIsInt($r->json('paymentId'));
        $p = UserTrainingPayment::find($r->json('paymentId'));
        $this->assertSame('pending', $p->status);
        $this->assertEquals(9.99, $p->amount);
        $this->assertSame('climbingtrainer://paid', $p->meta['return_url']);

        // gateway says paid → callback activates for one month
        $this->tbcStatus = 'Succeeded';
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/user_training/payments/callback', ['PaymentId' => $p->provider_payment_id])->assertOk();
        $p->refresh();
        $this->assertSame('paid', $p->status);
        $this->assertSame(now()->addMonthNoOverflow()->toDateTimeString(), $p->expires_at->toDateTimeString());

        // a second month starts when the first ends
        Sanctum::actingAs($u);
        $id2 = $this->postJson('/api/user_training/payments/checkout', ['categoryGroupId' => $pro, 'period' => 'month'])->json('paymentId');
        $this->getJson("/api/user_training/payments/{$id2}/status")->assertOk()->assertJsonPath('payment.status', 'paid');
        $p2 = UserTrainingPayment::find((int) $id2);
        $this->assertSame($p->expires_at->toDateTimeString(), $p2->starts_at->toDateTimeString());
        $this->assertSame($p->expires_at->copy()->addMonthNoOverflow()->toDateTimeString(), $p2->expires_at->toDateTimeString());
        $this->assertSame($p2->expires_at->utc()->toIso8601ZuluString(), $this->getJson('/api/user_training/entitlements')->json('accessibleCategoryGroups.0.expiresAt'));

        // a renewal paid in advance doesn't grant access on its own before it starts
        DB::table('user_training_payments')->where('id', $p->id)->update(['status' => 'refunded']);
        $this->assertSame([], $this->getJson('/api/user_training/entitlements')->json('accessibleCategoryGroups'));

        // someone else's payment
        Sanctum::actingAs($this->trainingUser());
        $this->getJson("/api/user_training/payments/{$id2}/status")->assertNotFound();
    }

    public function test_failed_payment_and_unsafe_return_url(): void
    {
        $pro = $this->group('pro', 1);
        Sanctum::actingAs($this->trainingUser());
        $id = $this->postJson('/api/user_training/payments/checkout', ['categoryGroupId' => $pro, 'period' => 'year', 'returnUrl' => 'https://evil.example/'])->json('paymentId');
        $p = UserTrainingPayment::find((int) $id);
        $this->assertNull($p->meta['return_url'], 'only allowed app schemes');

        $this->tbcStatus = 'Failed';
        $this->getJson("/api/user_training/payments/{$id}/status")->assertJsonPath('payment.status', 'failed')->assertJsonPath('accessibleCategoryGroups', []);
    }

    public function test_checkout_unavailable_without_gateway(): void
    {
        $pro = $this->group('pro', 1);
        config(['services.tbc_pay.training.client_id' => '']);
        Sanctum::actingAs($this->trainingUser());
        $this->postJson('/api/user_training/payments/checkout', ['categoryGroupId' => $pro, 'period' => 'month'])->assertStatus(503);
    }

    public function test_return_page_checks_the_token(): void
    {
        $pro = $this->group('pro', 1);
        Sanctum::actingAs($this->trainingUser());
        $id = $this->postJson('/api/user_training/payments/checkout', ['categoryGroupId' => $pro, 'period' => 'month', 'returnUrl' => 'climbingtrainer://paid'])->json('paymentId');
        $token = UserTrainingPayment::find((int) $id)->meta['return_token'];
        $this->app['auth']->forgetGuards();

        $this->tbcStatus = 'Succeeded';
        $this->get("/api/user_training/payments/return?payment_id={$id}&token=wrong")->assertOk()->assertSee('Payment not completed');
        $this->assertSame('pending', UserTrainingPayment::find((int) $id)->status);

        $this->get("/api/user_training/payments/return?payment_id={$id}&token={$token}")->assertOk()
            ->assertSee('Payment received')->assertSee('climbingtrainer://paid?paymentId=' . $id . '&amp;status=paid', false);
        $this->assertSame('paid', UserTrainingPayment::find((int) $id)->status);
    }

    // ───────── Google Play ─────────

    private function configureGooglePlay(): void
    {
        $key = RSA::createKey(2048);
        config([
            'services.google_play.package_name' => 'ge.climbing.trainer',
            'services.google_play.service_account' => json_encode([
                'client_email' => 'sa@test.iam.gserviceaccount.com', 'private_key' => $key->toString('PKCS8'),
                'token_uri' => 'https://oauth2.googleapis.com/token',
            ]),
        ]);
    }

    public function test_google_play_not_configured_is_501(): void
    {
        Sanctum::actingAs($this->trainingUser());
        $this->postJson('/api/user_training/payments/google_play/verify', ['productId' => 'x', 'purchaseToken' => 'y'])->assertStatus(501);
    }

    public function test_google_play_subscription_and_lifetime(): void
    {
        $this->configureGooglePlay();
        $pro = $this->group('pro', 1, ['store_product_ids' => json_encode(['month' => 'pro_monthly', 'lifetime' => 'pro_forever'])]);
        $u = $this->trainingUser();
        Sanctum::actingAs($u);

        $this->postJson('/api/user_training/payments/google_play/verify', ['productId' => 'nope', 'purchaseToken' => 't'])->assertStatus(422)->assertJsonPath('message', 'unknown_product');

        $this->postJson('/api/user_training/payments/google_play/verify', ['categoryGroupId' => $pro + 1000, 'period' => 'month', 'productId' => 'pro_monthly', 'purchaseToken' => 'tok-1'])
            ->assertStatus(422)->assertJsonPath('message', 'product_mismatch');

        $r = $this->postJson('/api/user_training/payments/google_play/verify', ['categoryGroupId' => $pro, 'period' => 'month', 'productId' => 'pro_monthly', 'purchaseToken' => 'tok-1'])->assertOk();
        $r->assertJsonPath('subscriptions.0.status', 'paid')->assertJsonPath('subscriptions.0.autoRenew', true)
            ->assertJsonPath('subscriptions.0.provider', 'google_play')
            ->assertJsonPath('subscriptions.0.expiresAt', '2026-12-16T08:00:00Z')
            ->assertJsonPath('accessibleCategoryGroups.0.id', $pro);
        $this->assertTrue(collect($this->google)->contains(fn($c) => $c[0] === 'POST' && str_ends_with($c[1], ':acknowledge')), 'purchase acknowledged');

        // repeat = same row
        $this->postJson('/api/user_training/payments/google_play/verify', ['productId' => 'pro_monthly', 'purchaseToken' => 'tok-1'])->assertOk();
        $this->assertSame(1, UserTrainingPayment::where('provider', 'google_play')->where('provider_payment_id', 'tok-1')->count());

        // another account can't claim the same purchase
        Sanctum::actingAs($this->trainingUser());
        $this->postJson('/api/user_training/payments/google_play/verify', ['productId' => 'pro_monthly', 'purchaseToken' => 'tok-1'])->assertStatus(409);

        // one-time lifetime product
        $this->postJson('/api/user_training/payments/google_play/verify', ['productId' => 'pro_forever', 'purchaseToken' => 'tok-2'])
            ->assertOk()->assertJsonPath('subscriptions.0.period', 'lifetime')->assertJsonPath('subscriptions.0.expiresAt', null)
            ->assertJsonPath('accessibleCategoryGroups.0.expiresAt', null);

        $this->postJson('/api/user_training/payments/google_play/verify', ['productId' => 'pro_monthly', 'purchaseToken' => 'bad-token'])->assertStatus(422);
    }

    public function test_refund_in_the_tbc_panel_ends_access(): void
    {
        $pro = $this->group('pro', 1);
        Sanctum::actingAs($this->trainingUser());
        $id = $this->postJson('/api/user_training/payments/checkout', ['categoryGroupId' => $pro, 'period' => 'month'])->json('paymentId');
        $p = UserTrainingPayment::find($id);

        foreach (['Succeeded' => 'paid', 'PartialReturned' => 'paid', 'Returned' => 'refunded'] as $tbc => $status) {
            $this->tbcStatus = $tbc;
            $this->postJson('/api/user_training/payments/callback', ['PaymentId' => $p->provider_payment_id])->assertOk();
            $this->assertSame($status, $p->fresh()->status, $tbc);
        }
        $this->assertSame([], $this->getJson('/api/user_training/entitlements')->json('accessibleCategoryGroups'));
    }
}
