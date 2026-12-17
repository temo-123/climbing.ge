<?php

namespace Tests\Feature\Orders;

use App\Jobs\UserNotifications;
use App\Models\Shop\Product;
use App\Models\User\user_notification;
use App\Services\NotificationDispatchService;
use App\Services\ProductAnnounceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * "New product" mail waits until the product can be ordered
 * (docs/FUNCTIONS_DOCS/shop/new_product_mail.md).
 */
class NewProductMailTest extends OrderTestCase
{
    private string $email;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        // only this test's subscriber: other subscribed dev users must not decide the counts
        DB::table('products')->whereNotNull('new_mail_pending_at')->update(['new_mail_pending_at' => null]);
        $u = $this->user();
        user_notification::create(['user_id' => $u->id, 'notification_type' => ['add_new_product' => true]]);
        $this->email = $u->email;
    }

    private function mails_to_subscriber(): int
    {
        return Queue::pushed(UserNotifications::class)->filter(fn ($job) => (fn () => $this->email)->call($job) === $this->email)->count();
    }

    /** a product as the admin form saves it: published, nothing else yet */
    private function bare_product(string $sale_type = 'online_order'): int
    {
        $us = DB::table('locale_products')->insertGetId(['locale' => 'us', 'title' => 'New rope', 'created_at' => now(), 'updated_at' => now()]);
        $ka = DB::table('locale_products')->insertGetId(['locale' => 'ka', 'title' => 'ახალი თოკი', 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('products')->insertGetId(['url_title' => 'np-' . uniqid(), 'published' => 1, 'sale_type' => $sale_type, 'us_product_id' => $us, 'ka_product_id' => $ka, 'created_at' => now()->subHour(), 'updated_at' => now()->subHour()]);
    }

    private function option(int $product_id, float $price, ?int $stock, bool $photo = true): int
    {
        $id = DB::table('product_options')->insertGetId(['name' => '60 m', 'price' => $price, 'currency' => '₾', 'product_id' => $product_id, 'created_at' => now()->subHour(), 'updated_at' => now()->subHour()]);
        if ($photo) DB::table('option_images')->insert(['option_id' => $id, 'image' => 'x.jpg', 'created_at' => now()->subHour(), 'updated_at' => now()->subHour()]);
        if ($stock !== null) DB::table('warehouses_product_options')->insert(['warehouse_id' => $this->general_wh, 'product_option_id' => $id, 'quantity' => $stock, 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }

    public function test_publishing_an_empty_product_mails_nobody_until_it_can_be_ordered(): void
    {
        $id = $this->bare_product();
        NotificationDispatchService::notifyNewContent(Product::class, $id);   // what saving as published does

        $this->assertSame(0, $this->mails_to_subscriber());
        $this->assertNotNull(Product::find($id)->new_mail_pending_at);
        $this->assertSame(['option', 'price', 'photo', 'stock'], ProductAnnounceService::missing(Product::find($id)));

        // option with photo but nothing in the warehouse: still waiting
        $opt = $this->option($id, 120, null);
        ProductAnnounceService::run();
        $this->assertSame(0, $this->mails_to_subscriber());
        $this->assertSame(['stock'], ProductAnnounceService::missing(Product::find($id)));

        // stock arrives → one mail, never a second one
        DB::table('warehouses_product_options')->insert(['warehouse_id' => $this->general_wh, 'product_option_id' => $opt, 'quantity' => 3, 'created_at' => now(), 'updated_at' => now()]);
        ProductAnnounceService::run();
        ProductAnnounceService::run();
        $this->assertSame(1, $this->mails_to_subscriber());
        $this->assertNotNull(Product::find($id)->new_mail_sent_at);

        // unpublish → publish again: no new mail
        NotificationDispatchService::notifyNewContent(Product::class, $id);
        ProductAnnounceService::run();
        $this->assertSame(1, $this->mails_to_subscriber());
    }

    public function test_waits_while_the_admin_is_still_adding_options(): void
    {
        $id = $this->bare_product();
        NotificationDispatchService::notifyNewContent(Product::class, $id);
        $opt = $this->option($id, 50, 5);
        DB::table('product_options')->where('id', $opt)->update(['updated_at' => now()]);   // just edited

        ProductAnnounceService::run();
        $this->assertSame(0, $this->mails_to_subscriber());

        DB::table('product_options')->where('id', $opt)->update(['updated_at' => now()->subMinutes(ProductAnnounceService::QUIET_MINUTES + 1)]);
        ProductAnnounceService::run();
        $this->assertSame(1, $this->mails_to_subscriber());
    }

    public function test_made_to_order_needs_no_stock_but_needs_a_photo(): void
    {
        $id = $this->bare_product('produced_by_order');
        NotificationDispatchService::notifyNewContent(Product::class, $id);
        $this->option($id, 300, null, false);

        ProductAnnounceService::run();
        $this->assertSame(['photo'], ProductAnnounceService::missing(Product::find($id)));
        $this->assertSame(0, $this->mails_to_subscriber());

        DB::table('option_images')->insert(['option_id' => DB::table('product_options')->where('product_id', $id)->value('id'), 'image' => 'y.jpg', 'created_at' => now()->subHour(), 'updated_at' => now()->subHour()]);
        ProductAnnounceService::run();
        $this->assertSame(1, $this->mails_to_subscriber());
    }

    public function test_old_products_are_never_announced_by_the_job(): void
    {
        $id = $this->bare_product();             // live product that was never pending
        $this->option($id, 80, 4);
        ProductAnnounceService::run();
        $this->assertSame(0, $this->mails_to_subscriber());
        $this->assertSame('none', ProductAnnounceService::state(Product::find($id))['state']);
    }
}
