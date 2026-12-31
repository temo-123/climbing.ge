<?php

namespace Tests\Feature\Orders;

use App\Models\Shop\Order;
use App\Models\Site;
use App\Notifications\order\AdminOrderDeclorationNotification;
use App\Services\OrderLifecycleService;
use App\Services\OrderService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

/**
 * OrderLifecycleService: cancel, confirm, staff status, late / failed / retried payments,
 * expiry — stock and one-time codes must be right after every one of them.
 */
class OrderAfterPlacementTest extends OrderTestCase
{
    private string $bank = 'Created';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.tbc_pay.base_url' => 'https://tbc.test/v1/tpay',
            'services.tbc_pay.shop.client_id' => 'id', 'services.tbc_pay.shop.client_secret' => 's', 'services.tbc_pay.shop.api_key' => 'k',
        ]);
        Cache::forget('tbc_pay_token_shop');
        Http::fake(function ($r) {
            if (str_ends_with($r->url(), '/access-token')) return Http::response(['access_token' => 't']);
            if (str_ends_with($r->url(), '/payments')) {
                $this->bank = 'Created';
                $id = 'P-' . uniqid();
                return Http::response(['payId' => $id, 'status' => 'Created', 'links' => [['method' => 'REDIRECT', 'uri' => 'https://tbc.test/' . $id]]]);
            }
            if (str_ends_with($r->url(), '/cancel')) return Http::response([]);
            return Http::response(['status' => $this->bank]);
        });
        // other rows of the dev database must not be touched by the hourly job here
        DB::table('orders')->update(['confirm' => 1]);
    }

    private function make(int $qty = 2, string $payment = 'deliverd payment', ?string $code = null, float $price = 100): array
    {
        $p = $this->product($price, 5);
        $buyer = $this->user();
        $res = $this->checkout($buyer, $this->address($buyer, $this->region(10, 0, 9999)), [$this->cart_line($p, $qty)], $payment, ['sale_code' => $code])->assertOk();
        return [Order::find($res->json('order_id')), $p['option_id'], $buyer];
    }

    private function pay(Order $order)
    {
        return $this->postJson('/api/payment/shop/initiate/' . $order->id);
    }

    private function bank_says(Order $order, string $status): Order
    {
        $this->bank = $status;
        $this->postJson('/api/payment/shop/callback', ['PaymentId' => $order->fresh()->tbc_pay_id])->assertOk();
        return $order->fresh();
    }

    private function staff_sets(Order $order, string $status)
    {
        Sanctum::actingAs($this->admin());
        return $this->postJson('/api/set_order/edit_order_status/' . $order->id, ['status' => $status]);
    }

    private function age(Order $order, int $hours): void
    {
        DB::table('orders')->where('id', $order->id)->update(['created_at' => now()->subHours($hours), 'status_updating_data' => now()->subHours($hours)]);
    }

    public function test_an_order_staff_work_on_is_never_auto_cancelled(): void
    {
        [$order, $option] = $this->make();
        $this->staff_sets($order, 'Delivered')->assertOk();
        $this->assertEquals(1, $order->fresh()->confirm, 'staff working on it confirms it');
        // an order handled before that rule: advanced, but still unconfirmed
        DB::table('orders')->where('id', $order->id)->update(['confirm' => 0]);
        $this->age($order, 24 * 6);

        $this->artisan('app:shop-tasks')->assertSuccessful();
        $this->assertSame('Delivered', $order->fresh()->status);
        $this->assertSame(3, $this->stock($option));
        $this->assertFalse(OrderLifecycleService::auto_cancel($order), 'also refused when called directly');
    }

    public function test_bank_is_asked_for_the_checkout_total(): void
    {
        [$order] = $this->make(1, 'online payment', $this->sale_code(50));
        $this->pay($order)->assertOk();
        $this->assertEquals(60, OrderService::totals($order->fresh())['total'], '100 − 50 % + 10 shipping');
        $this->assertEquals(60, (float) $order->fresh()->payment_amount);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/payments') && $r['amount']['total'] == 60);
    }

    public function test_late_payment_takes_the_stock_again(): void
    {
        [$order, $option] = $this->make(2, 'online payment');
        $this->pay($order)->assertOk();
        $this->assertSame('payment_failed', $this->bank_says($order, 'Failed')->status);
        $this->assertSame(5, $this->stock($option));

        $this->assertSame('paid', $this->bank_says($order, 'Succeeded')->status);
        $this->assertSame(3, $this->stock($option));
        Notification::assertSentToTimes(Site::first(), AdminOrderDeclorationNotification::class, 1);
    }

    public function test_late_payment_without_stock_left_warns_the_seller(): void
    {
        [$order, $option] = $this->make(2, 'online payment');
        $this->pay($order)->assertOk();
        $this->bank_says($order, 'Failed');
        DB::table('warehouses_product_options')->where('product_option_id', $option)->update(['quantity' => 1]);

        $this->assertSame('paid', $this->bank_says($order, 'Succeeded')->status);
        $this->assertSame(1, $this->stock($option), 'never negative');
        Notification::assertSentTo(Site::first(), AdminOrderDeclorationNotification::class, function ($n) {
            return $n->note === 'stock_short' && str_contains((string) $n->toMail(null)->render(), 'Check the stock first');
        });
    }

    public function test_failed_payment_can_be_retried(): void
    {
        [$order, $option] = $this->make(2, 'online payment');
        $first = $this->pay($order)->assertOk()->json();
        $this->assertSame($first['payment_url'], $this->pay($order)->assertOk()->json('payment_url'), 'still open → the same page');

        $this->bank_says($order, 'Failed');
        $this->assertNotSame($first['pay_id'], $this->pay($order)->assertOk()->json('pay_id'));
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame(3, $this->stock($option), 'reserved again');

        $this->bank_says($order, 'Succeeded');
        $this->pay($order)->assertStatus(400)->assertJsonPath('code', 'already_paid');
        $this->assertSame(3, $this->stock($option));
    }

    public function test_retry_is_refused_when_the_stock_is_gone(): void
    {
        [$order, $option] = $this->make(2, 'online payment');
        $this->pay($order)->assertOk();
        $this->bank_says($order, 'Failed');
        DB::table('warehouses_product_options')->where('product_option_id', $option)->update(['quantity' => 1]);

        $this->pay($order)->assertStatus(400)->assertJsonPath('code', 'out_of_stock');
        $this->assertSame('payment_failed', $order->fresh()->status);
        $this->assertSame(1, $this->stock($option));
    }

    public function test_unpaid_online_order_expires_and_can_still_be_paid(): void
    {
        [$order, $option] = $this->make(2, 'online payment');
        $this->pay($order)->assertOk();
        $this->artisan('app:shop-tasks')->assertSuccessful();
        $this->assertSame('pending', $order->fresh()->status, 'too early');

        $this->age($order, 3);
        $this->artisan('app:shop-tasks')->assertSuccessful();
        $this->assertSame('payment_failed', $order->fresh()->status);
        $this->assertSame(5, $this->stock($option));

        $this->pay($order)->assertOk();
        $this->assertSame(3, $this->stock($option), 'an open payment page always has its stock');
    }

    public function test_expiry_finds_a_payment_whose_callback_never_came(): void
    {
        [$order, $option] = $this->make(2, 'online payment');
        $this->pay($order)->assertOk();
        $this->age($order, 3);
        $this->bank = 'Succeeded';

        $this->artisan('app:shop-tasks')->assertSuccessful();
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame(3, $this->stock($option));
        Notification::assertSentToTimes(Site::first(), AdminOrderDeclorationNotification::class, 1);
    }

    public function test_confirm_link_of_a_cancelled_order_does_nothing(): void
    {
        [$order, $option, $buyer] = $this->make();
        $this->age($order, 24 * 6);
        $this->artisan('app:shop-tasks')->assertSuccessful();
        $this->assertSame('cancelled', $order->fresh()->status);

        Sanctum::actingAs($buyer);
        $token = hash_hmac('sha256', $order->id . '|' . $order->user_id, config('app.key'));
        $this->postJson('/api/set_order/order_is_confirm/' . $order->id, ['token' => $token])->assertStatus(400)->assertJsonPath('code', 'cancelled');
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(5, $this->stock($option));
    }

    public function test_staff_cancel_and_reopen_move_stock_and_code(): void
    {
        $code = $this->sale_code(10);
        [$order, $option] = $this->make(2, 'deliverd payment', $code);
        $used = fn () => DB::table('sale_codes')->where('code', $code)->value('used_at');
        $this->assertNotNull($used());

        $this->staff_sets($order, 'cancelled')->assertOk()->assertJsonPath('refund_needed', false);
        $this->assertSame(5, $this->stock($option));
        $this->assertNull($used(), 'the buyer can use the code again');

        $this->staff_sets($order, 'Preparation for shipment')->assertOk();
        $this->assertSame(3, $this->stock($option));
        $this->assertNotNull($used());

        $this->staff_sets($order, 'cancelled')->assertOk();
        DB::table('warehouses_product_options')->where('product_option_id', $option)->update(['quantity' => 0]);
        $this->staff_sets($order, 'Delivered')->assertStatus(422)->assertJsonPath('code', 'out_of_stock');
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->staff_sets($order, 'whatever')->assertStatus(422);
    }

    public function test_cash_and_cancelled_orders_cannot_be_paid_online(): void
    {
        [$cash, , $buyer] = $this->make();
        $this->pay($cash)->assertStatus(400)->assertJsonPath('code', 'not_online');

        [$online, , $buyer] = $this->make(1, 'online payment');
        $this->staff_sets($online, 'cancelled')->assertOk();
        Sanctum::actingAs($buyer);
        $this->pay($online)->assertStatus(400)->assertJsonPath('code', 'cancelled');
    }

    public function test_payment_for_an_order_cancelled_meanwhile_asks_for_a_refund(): void
    {
        [$order, $option] = $this->make(2, 'online payment');
        $this->pay($order)->assertOk();
        $this->staff_sets($order, 'cancelled')->assertOk();

        $this->assertSame('cancelled', $this->bank_says($order, 'Succeeded')->status);
        $this->assertSame(5, $this->stock($option));
        Notification::assertSentTo(Site::first(), AdminOrderDeclorationNotification::class,
            fn ($n) => $n->note === 'paid_after_cancel' && str_contains($n->toMail(null)->subject, 'Refund needed'));
    }

    public function test_stock_comes_back_even_when_the_warehouse_row_was_deleted(): void
    {
        [$order, $option] = $this->make();
        DB::table('warehouses_product_options')->where('product_option_id', $option)->delete();
        OrderLifecycleService::cancel($order);
        $this->assertSame(2, $this->stock($option));
        $this->assertFalse(OrderLifecycleService::cancel($order), 'only once');
        $this->assertSame(2, $this->stock($option));
    }

    public function test_a_one_time_code_that_loses_to_the_partner_discount_stays_valid(): void
    {
        $code = $this->sale_code(10);
        $p = $this->product(100, 5);
        $buyer = $this->user();
        $this->partner(20, $buyer);
        $this->checkout($buyer, $this->address($buyer, $this->region(10, 0, 9999)), [$this->cart_line($p, 1)], 'deliverd payment', ['sale_code' => $code])->assertOk();
        $this->assertNull(DB::table('sale_codes')->where('code', $code)->value('used_at'));
    }

    public function test_a_code_reused_after_a_failed_payment_is_not_freed_again(): void
    {
        $code = $this->sale_code(10);
        $used = fn () => DB::table('sale_codes')->where('code', $code)->value('used_at');
        [$first] = $this->make(1, 'online payment', $code);
        $this->pay($first)->assertOk();
        $this->bank_says($first, 'Failed');
        $this->assertNull($used());

        $this->make(1, 'deliverd payment', $code);
        $this->assertNotNull($used());
        $this->staff_sets($first, 'cancelled')->assertOk();
        $this->assertNotNull($used(), 'the second order still uses it');
    }

    public function test_a_late_started_payment_is_not_expired_while_the_buyer_pays(): void
    {
        [$order] = $this->make(1, 'online payment');
        $this->age($order, 5);
        $this->pay($order)->assertOk();
        $this->artisan('app:shop-tasks')->assertSuccessful();
        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_unpublished_products_and_absurd_quantities_are_refused(): void
    {
        $p = $this->product(100, 0, 'produced_by_order');
        $buyer = $this->user();
        $address = $this->address($buyer, $this->region(10, 0, 9999));
        $this->checkout($buyer, $address, [$this->cart_line($p, 100000)])->assertStatus(400)->assertJsonPath('code', 'invalid_quantity');
        DB::table('products')->where('id', $p['product_id'])->update(['published' => 0]);
        $this->checkout($buyer, $address, [$this->cart_line($p, 1)])->assertStatus(400)->assertJsonPath('code', 'product_unavailable');
    }
}
