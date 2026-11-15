<?php

namespace Tests\Feature\Payments;

use App\Models\Shop\Order;
use App\Models\Site;
use App\Models\User;
use App\Notifications\order\AdminOrderDeclorationNotification;
use App\Services\Payment\KeepzCrypto;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Orders\OrderTestCase;

/**
 * Shop online payment with PAYMENT_GATEWAY=keepz: checkout → initiate →
 * Keepz callback / status poll, against a fake Keepz server that really
 * encrypts / decrypts (FakesKeepz).
 */
class KeepzShopPaymentTest extends OrderTestCase
{
    use FakesKeepz;

    /** TBC calls seen while Keepz is faked (switch-back test) */
    private array $tbcCalls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeKeepz();
    }

    protected function otherHttp(HttpRequest $request)
    {
        $this->tbcCalls[] = $request->url();
        return Http::response([], 500);
    }

    private function online_order(array $lines): Order
    {
        $buyer = $this->user();
        $res = $this->checkout($buyer, $this->address($buyer, $this->region(10, 50, 150)), $lines, 'online payment');
        $res->assertOk();
        return Order::find($res->json('order_id'));
    }

    private function paid_checkout(array $lines): Order
    {
        $order = $this->online_order($lines);
        $this->postJson('/api/payment/shop/initiate/' . $order->id)->assertOk()->assertJsonPath('gateway', 'keepz');
        return $order->fresh();
    }

    private function keepz_callback(Order $order, string $keepzStatus, ?string $claimed = null)
    {
        $this->keepzStatuses[$order->tbc_pay_id] = $keepzStatus;
        $this->app['auth']->forgetGuards();
        return $this->postJson('/api/payment/shop/callback', $this->keepzCallbackBody($order->tbc_pay_id, $claimed ?? $keepzStatus));
    }

    private function poll(Order $order)
    {
        Sanctum::actingAs(User::find($order->user_id));
        return $this->getJson('/api/payment/shop/status/' . $order->id);
    }

    // ───────────── initiate ─────────────

    public function test_initiate_sends_an_encrypted_keepz_order(): void
    {
        $p = $this->product(60, 10);
        $order = $this->online_order([$this->cart_line($p, 1)]);

        $res = $this->postJson('/api/payment/shop/initiate/' . $order->id)->assertOk();
        $order->refresh();

        $this->assertSame('keepz', $order->payment_gateway);
        $this->assertTrue(Str::isUuid($order->tbc_pay_id), 'integratorOrderId is a UUID');
        $this->assertSame('INITIAL', $order->tbc_pay_status);
        $this->assertEquals(70, (float) $order->payment_amount, '60 + 10 shipping');
        $res->assertJsonPath('payment_url', 'https://checkout.keepz.test/' . $order->tbc_pay_id);

        $sent = $this->keepzRequestsTo('/api/integrator/order');
        $this->assertCount(1, $sent);
        $this->assertSame('11111111-1111-4111-8111-111111111111', $sent[0]['identifier']);
        $payload = $sent[0]['payload'];
        $this->assertEquals(70, $payload['amount']);
        $this->assertSame('GEL', $payload['currency']);
        $this->assertSame('22222222-2222-4222-8222-222222222222', $payload['receiverId'], 'shop receiver');
        $this->assertSame('BRANCH', $payload['receiverType']);
        $this->assertSame('11111111-1111-4111-8111-111111111111', $payload['integratorId']);
        $this->assertSame($order->tbc_pay_id, $payload['integratorOrderId']);
        $this->assertStringEndsWith('/payment/success?order_id=' . $order->id, $payload['successRedirectUri']);
        $this->assertSame($payload['successRedirectUri'], $payload['failRedirectUri']);
        $this->assertStringEndsWith('/api/payment/shop/callback', $payload['callbackUri']);
        $this->assertArrayNotHasKey('directLinkProvider', $payload, 'full Keepz checkout by default');

        $this->postJson('/api/payment/shop/initiate/' . $order->id)->assertStatus(400);   // only once
    }

    public function test_optional_keepz_settings_reach_the_payload(): void
    {
        config([
            'services.keepz.commission_type'      => 'receiver',
            'services.keepz.direct_link_provider' => 'default',
            'services.keepz.send_urls'            => false,
        ]);
        $order = $this->paid_checkout([$this->cart_line($this->product(60, 10), 1)]);
        $this->assertNotNull($order->tbc_pay_id);

        $payload = $this->keepzRequestsTo('/api/integrator/order')[0]['payload'];
        $this->assertSame('RECEIVER', $payload['commissionType']);
        $this->assertSame('DEFAULT', $payload['directLinkProvider']);
        $this->assertArrayNotHasKey('callbackUri', $payload, 'static URLs configured on the Keepz side');
        $this->assertArrayNotHasKey('successRedirectUri', $payload);
    }

    public function test_keepz_error_on_create_returns_502_and_allows_retry(): void
    {
        $order = $this->online_order([$this->cart_line($this->product(60, 10), 1)]);

        $this->keepzCreateError = ['message' => 'Active integrator not found', 'statusCode' => 6004, 'exceptionGroup' => 5];
        $this->postJson('/api/payment/shop/initiate/' . $order->id)->assertStatus(502);
        $this->assertNull($order->fresh()->tbc_pay_id, 'nothing stored — the buyer can retry');

        $this->postJson('/api/payment/shop/initiate/' . $order->id)->assertOk();
        $this->assertNotNull($order->fresh()->tbc_pay_id);
    }

    public function test_not_configured_keepz_is_unavailable(): void
    {
        config(['services.keepz.shop.receiver_id' => null]);
        $order = $this->online_order([$this->cart_line($this->product(60, 10), 1)]);

        $this->postJson('/api/payment/shop/initiate/' . $order->id)->assertStatus(503);
        $this->getJson('/api/payment/status')->assertJsonPath('shop_enabled', false)->assertJsonPath('shop_gateway', 'keepz');
        $this->assertSame([], $this->keepzRequests, 'Keepz never called with missing settings');
    }

    public function test_a_wrong_private_key_fails_cleanly(): void
    {
        $order = $this->online_order([$this->cart_line($this->product(60, 10), 1)]);
        config(['services.keepz.private_key' => \phpseclib3\Crypt\RSA::createKey(2048)->toString('PKCS8')]);

        $this->postJson('/api/payment/shop/initiate/' . $order->id)->assertStatus(502);
        $this->assertNull($order->fresh()->tbc_pay_id);
    }

    // ───────────── result ─────────────

    public function test_successful_payment_confirms_and_notifies_seller_once(): void
    {
        $p = $this->product(60, 10);
        $order = $this->paid_checkout([$this->cart_line($p, 1)]);

        $this->keepz_callback($order, 'SUCCESS')->assertOk();
        $order->refresh();
        $this->assertSame('paid', $order->status);
        $this->assertEquals(1, $order->confirm);
        $this->assertSame('SUCCESS', $order->tbc_pay_status);
        $this->assertSame(9, $this->stock($p['option_id']), 'stock stays taken');

        $this->poll($order)->assertOk()
            ->assertJsonPath('status', 'paid')
            ->assertJsonPath('payment_state', 'paid')
            ->assertJsonPath('gateway', 'keepz');

        $this->keepz_callback($order, 'SUCCESS')->assertOk();   // duplicate callback
        Notification::assertSentToTimes(Site::first(), AdminOrderDeclorationNotification::class, 1);
    }

    public function test_status_poll_alone_completes_the_payment(): void
    {
        $order = $this->paid_checkout([$this->cart_line($this->product(60, 10), 1)]);
        $this->poll($order)->assertJsonPath('payment_state', 'pending')->assertJsonPath('status', $order->status);

        $this->keepzStatuses[$order->tbc_pay_id] = 'PROCESSING';
        $this->poll($order)->assertJsonPath('payment_state', 'pending');

        $this->keepzStatuses[$order->tbc_pay_id] = 'SUCCESS';
        $this->poll($order)->assertJsonPath('payment_state', 'paid')->assertJsonPath('status', 'paid');
        Notification::assertSentToTimes(Site::first(), AdminOrderDeclorationNotification::class, 1);
    }

    public function test_forged_success_callback_does_not_mark_paid(): void
    {
        $order = $this->paid_checkout([$this->cart_line($this->product(60, 10), 1)]);

        // Body claims SUCCESS, but Keepz's API says the payment is still INITIAL
        $this->keepz_callback($order, 'INITIAL', 'SUCCESS')->assertOk();
        $this->assertNotSame('paid', $order->fresh()->status);
        $this->assertEquals(0, (int) $order->fresh()->confirm);
    }

    public function test_failed_payment_gives_stock_back_exactly_once(): void
    {
        $a = $this->product(30, 10);
        $order = $this->paid_checkout([$this->cart_line($a, 2)]);
        $this->assertSame(8, $this->stock($a['option_id']));

        $this->keepz_callback($order, 'FAILED')->assertOk();
        $this->assertSame('payment_failed', $order->fresh()->status);
        $this->assertSame(10, $this->stock($a['option_id']));

        $this->keepz_callback($order, 'FAILED')->assertOk();
        $this->keepzStatuses[$order->tbc_pay_id] = 'EXPIRED';
        $this->poll($order)->assertOk()->assertJsonPath('payment_state', 'expired');

        $this->assertSame(10, $this->stock($a['option_id']), 'not restocked twice');
        $this->assertSame(0, DB::table('order_products')->where('order_id', $order->id)->whereNotNull('stock_warehouse_id')->count());
    }

    public function test_canceled_on_keepz_counts_as_failed(): void
    {
        $a = $this->product(60, 10);   // over the region's 50 GEL minimum
        $order = $this->paid_checkout([$this->cart_line($a, 1)]);

        $this->keepz_callback($order, 'CANCELED')->assertOk();
        $this->assertSame('payment_failed', $order->fresh()->status);
        $this->assertSame(10, $this->stock($a['option_id']));
    }

    public function test_refund_after_payment_keeps_the_order_paid(): void
    {
        $a = $this->product(60, 10);   // over the region's 50 GEL minimum
        $order = $this->paid_checkout([$this->cart_line($a, 1)]);
        $this->keepz_callback($order, 'SUCCESS');

        $this->keepzStatuses[$order->tbc_pay_id] = 'REFUNDED_BY_INTEGRATOR';
        $this->poll($order)->assertJsonPath('payment_state', 'refunded')->assertJsonPath('status', 'paid');
        $this->assertSame(9, $this->stock($a['option_id']), 'a refund is handled by the admin, stock untouched');
    }

    public function test_encrypted_callback_envelope_is_accepted(): void
    {
        $order = $this->paid_checkout([$this->cart_line($this->product(60, 10), 1)]);
        $this->keepzStatuses[$order->tbc_pay_id] = 'SUCCESS';

        $envelope = KeepzCrypto::encrypt($this->keepzCallbackBody($order->tbc_pay_id, 'SUCCESS'), self::keepzKeys()['our_public']);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/payment/shop/callback', $envelope)->assertOk();

        $this->assertSame('paid', $order->fresh()->status);
    }

    public function test_unknown_callback_is_404(): void
    {
        $this->postJson('/api/payment/shop/callback', $this->keepzCallbackBody((string) Str::uuid(), 'SUCCESS'))->assertNotFound();
        $this->postJson('/api/payment/shop/callback', ['integratorOrderId' => 'not-a-uuid'])->assertNotFound();
    }

    public function test_status_of_someone_elses_order_is_404(): void
    {
        $order = $this->paid_checkout([$this->cart_line($this->product(60, 10), 1)]);
        Sanctum::actingAs($this->user());
        $this->getJson('/api/payment/shop/status/' . $order->id)->assertNotFound();
    }

    // ───────────── switching ─────────────

    public function test_switching_back_to_tbc_still_finishes_keepz_payments(): void
    {
        $order = $this->paid_checkout([$this->cart_line($this->product(60, 10), 1)]);

        // Owner switches back to TBC while this Keepz payment is pending
        config(['services.payment.gateway' => 'tbc']);
        $this->getJson('/api/payment/status')->assertJsonPath('shop_gateway', 'tbc')->assertJsonPath('shop_gateway_label', 'TBC');

        $this->keepzStatuses[$order->tbc_pay_id] = 'SUCCESS';
        $this->poll($order)->assertJsonPath('payment_state', 'paid')->assertJsonPath('gateway', 'keepz');
        $this->keepz_callback($order, 'SUCCESS')->assertOk();

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame([], $this->tbcCalls, 'TBC is never asked about a Keepz payment');
    }

    public function test_old_rows_without_gateway_are_checked_with_tbc(): void
    {
        $order = $this->online_order([$this->cart_line($this->product(60, 10), 1)]);
        $order->update(['tbc_pay_id' => 'TBC-OLD-1', 'tbc_pay_status' => 'Created', 'payment_gateway' => null]);

        $this->poll($order)->assertOk()->assertJsonPath('gateway', 'tbc');
        $this->assertNotEmpty($this->tbcCalls, 'legacy row went to TBC');
        $this->assertSame([], $this->keepzRequestsTo('/status'));
    }

    public function test_per_channel_override(): void
    {
        config(['services.payment.gateway' => 'tbc', 'services.payment.shop_gateway' => 'keepz']);
        $this->getJson('/api/payment/status')
            ->assertJsonPath('shop_gateway', 'keepz')
            ->assertJsonPath('shop_gateway_label', 'Keepz')
            ->assertJsonPath('shop_enabled', true)
            ->assertJsonPath('donation_gateway', 'tbc');
    }

    public function test_unknown_gateway_name_falls_back_to_tbc(): void
    {
        config(['services.payment.gateway' => 'paypal']);
        $this->getJson('/api/payment/status')->assertJsonPath('shop_gateway', 'tbc');
    }
}
