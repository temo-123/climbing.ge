<?php

namespace Tests\Feature\Orders;

use App\Models\Shop\Order;
use App\Notifications\order\OrderConfirm;
use App\Notifications\shop\CartReminderNotification;
use App\Notifications\shop\OrderAutoCancelledNotification;
use App\Services\ShopOrderToolsService;
use App\Services\ShopStockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

/**
 * Stock alerts, pick list + packing, unconfirmed COD orders, abandoned carts, size guide,
 * Today page. docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md, today_page.md
 */
class ShopToolsTest extends OrderTestCase
{
    public function test_low_stock_uses_option_minimum_and_counts_waiting_buyers(): void
    {
        $low = $this->product(20, 2);
        $fine = $this->product(20, 50);
        DB::table('product_options')->where('id', $low['option_id'])->update(['min_quantity' => 3]);
        DB::table('product_options')->where('id', $fine['option_id'])->update(['min_quantity' => 3]);
        $wanted = $this->product(20, 0);
        DB::table('stock_notifications')->insert(['option_id' => $wanted['option_id'], 'user_id' => $this->user()->id, 'locale' => 'en', 'created_at' => now(), 'updated_at' => now()]);

        $ids = array_column(ShopStockService::alerts(), 'id');
        $this->assertContains($low['option_id'], $ids);
        $this->assertContains($wanted['option_id'], $ids);
        $this->assertNotContains($fine['option_id'], $ids);
        $this->assertNotContains($wanted['option_id'], array_column(ShopStockService::alerts('low'), 'id'), 'no minimum, stock 0 → only "wanted"');

        // shop default minimum applies to options without their own
        config(['shop.low_stock_default' => 1]);
        $this->assertContains($wanted['option_id'], array_column(ShopStockService::alerts('low'), 'id'));

        Sanctum::actingAs($this->admin());
        $this->getJson('/api/shop_tools/stock_alerts?filter=low')->assertOk()->assertJsonStructure(['rows', 'default_min']);
        $this->postJson('/api/shop_tools/set_min/' . $low['option_id'], ['min_quantity' => 1])->assertOk();
        $this->assertNotContains($low['option_id'], array_column(ShopStockService::alerts('low'), 'id'));

        Sanctum::actingAs($this->user());
        $this->getJson('/api/shop_tools/stock_alerts')->assertStatus(403);
    }

    public function test_pick_list_lists_confirmed_open_orders_and_packed_leaves_it(): void
    {
        $p = $this->product(30, 10);
        DB::table('product_options')->where('id', $p['option_id'])->update(['barcode' => '4860001112223']);
        $staff = $this->admin();
        $this->manual($staff, [$this->manual_line($p, 2)])->assertSuccessful();
        $order = $this->latest_order();
        $this->assertSame(1, (int) $order->confirm);

        Sanctum::actingAs($staff);
        $list = $this->getJson('/api/shop_tools/pick_list')->assertOk()->json();
        $row = collect($list['orders'])->firstWhere('id', $order->id);
        $this->assertNotNull($row);
        $this->assertSame('4860001112223', $row['lines'][0]['barcode']);
        $this->assertSame(2, $row['lines'][0]['quantity']);
        $this->assertSame(2, collect($list['totals'])->firstWhere('key', (string) $p['option_id'])['quantity']);

        $before = ShopOrderToolsService::to_pack_count();
        $this->postJson('/api/shop_tools/set_packed/' . $order->id, ['packed' => true])->assertOk();
        $this->assertSame($before - 1, ShopOrderToolsService::to_pack_count());
        $this->assertNull(collect($this->getJson('/api/shop_tools/pick_list')->json('orders'))->firstWhere('id', $order->id));
        $this->assertNotNull(collect($this->getJson('/api/shop_tools/pick_list?with_packed=1')->json('orders'))->firstWhere('id', $order->id));
    }

    public function test_unconfirmed_cod_order_reminded_then_cancelled_with_stock_back(): void
    {
        $p = $this->product(40, 5);
        $buyer = $this->user();
        $addr = $this->address($buyer, $this->region(0, null, null));
        $this->checkout($buyer, $addr, [$this->cart_line($p, 2)])->assertSuccessful();
        $order = $this->latest_order();
        $this->assertSame(0, (int) $order->confirm);
        $this->assertSame(3, $this->stock($p['option_id']));
        Notification::fake();

        DB::table('orders')->where('id', $order->id)->update(['created_at' => now()->subHours(30)]);
        $this->artisan('app:shop-tasks')->assertSuccessful();
        $this->assertNotNull($order->fresh()->confirm_reminder_sent_at);
        Notification::assertSentTo($buyer, OrderConfirm::class);

        DB::table('orders')->where('id', $order->id)->update(['created_at' => now()->subDays(6)]);
        $this->artisan('app:shop-tasks')->assertSuccessful();
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->auto_cancelled_at);
        $this->assertSame(5, $this->stock($p['option_id']), 'stock given back');
        Notification::assertSentTo($buyer, OrderAutoCancelledNotification::class);
    }

    public function test_abandoned_cart_reminded_once_per_cart_change_and_muted_users_skipped(): void
    {
        $p = $this->product(25, 5);
        $u = $this->user();
        DB::table('carts')->insert(['user_id' => $u->id, 'option_id' => $p['option_id'], 'quantity' => 1, 'created_at' => now()->subHours(30), 'updated_at' => now()->subHours(30)]);
        $muted = $this->user();
        DB::table('carts')->insert(['user_id' => $muted->id, 'option_id' => $p['option_id'], 'quantity' => 1, 'created_at' => now()->subHours(30), 'updated_at' => now()->subHours(30)]);
        \App\Services\NotificationPreferenceService::set_muted($muted, true);

        $this->artisan('app:shop-tasks')->assertSuccessful();
        Notification::assertSentTo($u, CartReminderNotification::class);
        Notification::assertNotSentTo($muted, CartReminderNotification::class);
        $this->assertTrue(DB::table('cart_reminders')->where('user_id', $u->id)->exists());

        Notification::fake();
        $this->artisan('app:shop-tasks')->assertSuccessful();
        Notification::assertNotSentTo($u, CartReminderNotification::class);

        // cart changed (and left again) → one more reminder
        DB::table('carts')->where('user_id', $u->id)->update(['updated_at' => now()->subHours(25)]);
        $this->artisan('app:shop-tasks')->assertSuccessful();
        Notification::assertSentTo($u, CartReminderNotification::class);

        $html = (string) (new CartReminderNotification())->toMail($u)->render();
        $this->assertStringContainsString('/cart', $html);
    }

    public function test_size_guide_reaches_the_product_page(): void
    {
        $p = $this->product(20, 5);
        $cat = DB::table('product_categories')->insertGetId(['us_name' => 'Clothes T', 'ka_name' => 'ტანსაცმელი', 'us_size_guide' => "Size | Chest\nS | 86-90", 'ka_size_guide' => null, 'created_at' => now(), 'updated_at' => now()]);
        $sub = DB::table('product_subcategories')->insertGetId(['us_name' => 'Jackets T', 'ka_name' => 'ქურთუკები', 'category_id' => $cat, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('products')->where('id', $p['product_id'])->update(['subcategory_id' => $sub]);
        $url = DB::table('products')->where('id', $p['product_id'])->value('url_title');

        $this->getJson('/api/get_product/get_local_product_in_page/ka/' . $url)->assertOk()->assertJsonPath('size_guide', "Size | Chest\nS | 86-90");
    }

    public function test_today_page_blocks_follow_permissions(): void
    {
        Sanctum::actingAs($this->admin());
        $d = $this->getJson('/api/shop_tools/today')->assertOk()->json();
        foreach (['orders', 'rentals', 'tours', 'stock'] as $b) $this->assertArrayHasKey($b, $d['blocks']);

        Sanctum::actingAs($this->user());
        $this->getJson('/api/shop_tools/today')->assertStatus(403);
    }
}
