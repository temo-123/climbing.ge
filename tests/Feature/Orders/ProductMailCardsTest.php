<?php

namespace Tests\Feature\Orders;

use App\Jobs\UserNotifications;
use App\Mail\UserNotificationMessage;
use App\Models\Shop\Order;
use App\Models\Shop\Product;
use App\Models\Shop\Product_option;
use App\Notifications\order\AdminOrderDeclorationNotification;
use App\Notifications\order\OrderCompletedNotification;
use App\Notifications\order\OrderConfirm;
use App\Notifications\order\OrderStatusNotification;
use App\Notifications\order\castam_prodaction\SelerCastamProdactionNotification;
use App\Services\MailProductService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/**
 * Product cards in the product mails (docs/FUNCTIONS_DOCS/global/mail_design.md#product-cards):
 * order mails list the items with photo / qty × price / totals, back-in-stock and the
 * seller's request mail show one product card.
 */
class ProductMailCardsTest extends OrderTestCase
{
    /** test photo files put on disk (mails skip a photo whose file is gone) — removed in tearDown */
    private array $photo_files = [];

    private function photo(int $option_id, string $file, bool $on_disk = true): void
    {
        DB::table('option_images')->insert(['option_id' => $option_id, 'image' => $file, 'created_at' => now(), 'updated_at' => now()]);
        if ($on_disk) {
            $path = public_path('images/product_option_img/' . $file);
            if (!is_file($path)) { file_put_contents($path, 'x'); $this->photo_files[] = $path; }
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->photo_files as $path) @unlink($path);
        $this->photo_files = [];
        parent::tearDown();
    }

    /** an order line → its mail photo file name (or null) */
    private function line_photo(Order $order, int $i = 0): ?string
    {
        $img = MailProductService::order_lines($order)['items'][$i]['image'] ?? null;
        return $img ? rawurldecode(basename($img)) : null;
    }

    public function test_order_mail_photo_is_the_ordered_options_own_photo(): void
    {
        Notification::fake();
        $buyer = $this->user();
        $a = $this->product(30, 10);   // cheapest option → the product's first photo
        $b = ['product_id' => $a['product_id'], 'option_id' => DB::table('product_options')->insertGetId([
            'name' => 'Big', 'price' => 50, 'currency' => '₾', 'product_id' => $a['product_id'], 'created_at' => now(), 'updated_at' => now(),
        ])];
        DB::table('warehouses_product_options')->insert(['warehouse_id' => $this->general_wh, 'product_option_id' => $b['option_id'], 'quantity' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $this->photo($a['option_id'], 'mail-opt-a.jpg');
        $this->photo($b['option_id'], 'mail-opt-b-gone.jpg', false);   // its first row's file is gone
        $this->photo($b['option_id'], 'mail-opt-b.jpg');

        $order = Order::find($this->checkout($buyer, $this->address($buyer, $this->region(10, null, null)), [$this->cart_line($b, 1)])->assertOk()->json('order_id'));
        $this->assertSame('mail-opt-b.jpg', $this->line_photo($order), "the ordered option's own (existing) photo, not the product's first");

        // the ordered option has no photo on disk → the product's photo, never a broken one
        DB::table('option_images')->where('image', 'mail-opt-b.jpg')->delete();
        $this->assertSame('mail-opt-a.jpg', $this->line_photo($order));

        // no photo at all → no image (the 🧗 tile)
        DB::table('option_images')->where('image', 'mail-opt-a.jpg')->delete();
        $this->assertNull($this->line_photo($order));
        $html = $this->render(new OrderConfirm(['name' => 'N', 'surname' => 'B', 'user_id' => $buyer->id, 'order_id' => $order->id]), $buyer);
        $this->assertStringNotContainsString('product_option_img', $html);
        $this->assertStringContainsString('🧗', $html);
    }

    public function test_order_mail_photo_of_a_combination(): void
    {
        Notification::fake();
        $buyer = $this->user();
        $a = $this->product(30, 10);
        $order = Order::find($this->checkout($buyer, $this->address($buyer, $this->region(10, null, null)), [$this->cart_line($a, 1)])->assertOk()->json('order_id'));

        // a combination of two other products' options, ordered on the same order
        $p1 = $this->product(40, 5);
        $p2 = $this->product(35, 5);
        $combo_product = $this->product(60, 0);
        $combo_id = DB::table('product_option_combinations')->insertGetId([
            'product_id' => $combo_product['product_id'], 'name' => 'Set', 'price' => 60, 'currency' => '₾', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('product_option_combination_items')->insert([
            ['combination_id' => $combo_id, 'product_option_id' => $p1['option_id'], 'quantity' => 1],
            ['combination_id' => $combo_id, 'product_option_id' => $p2['option_id'], 'quantity' => 1],
        ]);
        DB::table('order_products')->insert([
            'order_id' => $order->id, 'product_id' => $combo_product['product_id'], 'product_option_id' => null, 'combination_id' => $combo_id,
            'combination_options' => json_encode([['id' => $p1['option_id'], 'qty' => 1], ['id' => $p2['option_id'], 'qty' => 1]]),
            'quantity' => 1, 'item_price' => 60, 'total_price' => 60, 'product_title' => 'Set', 'option_name' => 'Set', 'currency' => '₾',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->photo($p2['option_id'], 'mail-part-2.jpg');
        $this->photo($combo_product['option_id'], 'mail-combo-product.jpg');

        // no own photo → its first part with a photo
        $this->assertSame('mail-part-2.jpg', $this->line_photo($order, 1));

        // its own photo first
        DB::table('combinate_product_option_images')->insert(['combination_id' => $combo_id, 'image' => 'mail-combo-own.jpg', 'created_at' => now(), 'updated_at' => now()]);
        file_put_contents(public_path('images/product_option_img/mail-combo-own.jpg'), 'x');
        $this->photo_files[] = public_path('images/product_option_img/mail-combo-own.jpg');
        $this->assertSame('mail-combo-own.jpg', $this->line_photo($order, 1));

        // the combination is gone (own photos + parts) → the parts the order took
        DB::table('combinate_product_option_images')->where('combination_id', $combo_id)->delete();
        DB::table('product_option_combination_items')->where('combination_id', $combo_id)->delete();
        DB::table('product_option_combinations')->where('id', $combo_id)->delete();
        $this->assertSame('mail-part-2.jpg', $this->line_photo($order, 1));

        // the first line (a plain option) is unaffected
        $this->assertNull($this->line_photo($order, 0));
    }

    public function test_a_photo_whose_file_is_gone_is_skipped(): void
    {
        $a = $this->product(30, 10);
        $this->photo($a['option_id'], 'mail-card-gone.jpg', false);
        $this->assertSame([], MailProductService::option_photos([$a['option_id']]), 'no file → no broken image');
        $this->photo($a['option_id'], 'mail-card-c.jpg');
        $this->assertSame([$a['option_id'] => 'mail-card-c.jpg'], MailProductService::option_photos([$a['option_id']]), 'the next photo that exists');
    }

    private function render($notification, $notifiable = null): string
    {
        return (string) $notification->toMail($notifiable)->render();
    }

    public function test_order_mails_list_the_products_with_photos_prices_and_totals(): void
    {
        Notification::fake();
        $buyer = $this->user(['name' => 'Nino']);
        $a = $this->product(30, 10);
        $b = $this->product(40, 10, 'online_order', [], 25);   // own −25% → 30 ₾, was 40 ₾
        $this->photo($a['option_id'], 'mail-card-a.jpg');
        $res = $this->checkout($buyer, $this->address($buyer, $this->region(10, 50, 150)), [$this->cart_line($a, 2), $this->cart_line($b, 1)]);
        $res->assertOk();
        $order = Order::find($res->json('order_id'));

        $lines = MailProductService::order_lines($order);
        $this->assertCount(2, $lines['items']);
        $this->assertSame('30 ₾', $lines['items'][0]['price']);
        $this->assertSame('60 ₾', $lines['items'][0]['total']);
        $this->assertStringEndsWith('/images/product_option_img/mail-card-a.jpg', $lines['items'][0]['image']);
        $this->assertSame('40 ₾', $lines['items'][1]['old_price'], 'the discount shows as the struck-through old price');
        $this->assertSame('90 ₾', $lines['totals']['subtotal']);
        $this->assertSame('10 ₾', $lines['totals']['shipping']);
        $this->assertSame('100 ₾', $lines['totals']['total']);

        $info = ['name' => 'Nino', 'surname' => 'B', 'user_id' => $buyer->id, 'order_id' => $order->id];
        $mails = [
            'confirm' => $this->render(new OrderConfirm($info), $buyer),
            'status' => $this->render(new OrderStatusNotification(['status' => 'shipped', 'data_time' => now(), 'order_id' => $order->id]), $buyer),
            'completed' => $this->render(new OrderCompletedNotification($order->id, 'Nino', [], '#'), $buyer),
            'admin' => $this->render(new AdminOrderDeclorationNotification($info)),
            'auto_cancelled' => $this->render(new \App\Notifications\shop\OrderAutoCancelledNotification($order->id), $buyer),
        ];
        foreach ($mails as $k => $html) {
            $this->assertStringContainsString('mail-card-a.jpg', $html, $k);
            $this->assertStringContainsString('2 × 30 ₾', $html, $k);
            $this->assertStringContainsString('40 ₾</s>', $html, $k);
            $this->assertStringContainsString('100 ₾', $html, $k);
            $this->assertStringContainsString('/product/', $html, $k);
        }
        $this->assertStringContainsString('#' . $order->id, $mails['admin']);

        // an old admin mail without an order id still renders (no list)
        $old = $this->render(new AdminOrderDeclorationNotification(['name' => 'N', 'surname' => 'B', 'user_id' => $buyer->id]));
        $this->assertStringContainsString('just placed an order', $old);
    }

    public function test_order_mails_are_in_georgian_for_a_ka_buyer(): void
    {
        Notification::fake();
        $buyer = $this->user(['name' => 'Nino', 'lang' => 'ka']);
        $a = $this->product(30, 10);
        $res = $this->checkout($buyer, $this->address($buyer, $this->region(10, 50, 150)), [$this->cart_line($a, 2)]);
        $res->assertOk();
        $order = Order::find($res->json('order_id'));
        $info = ['name' => 'Nino', 'surname' => 'B', 'user_id' => $buyer->id, 'order_id' => $order->id];

        $confirm = (new OrderConfirm($info))->toMail($buyer);
        $this->assertStringContainsString('დაადასტურე შეკვეთა #' . $order->id, $confirm->subject);
        $html = (string) $confirm->render();
        $this->assertStringContainsString('შეკვეთის დადასტურება', $html);
        $this->assertStringContainsString('სულ', $html, 'totals labels in Georgian');
        $this->assertStringContainsString('/ka/product/', $html, 'product links open the Georgian shop');
        $this->assertStringNotContainsString('Confirm my order', $html);

        $status = (new OrderStatusNotification(['status' => 'Delivered', 'data_time' => '2026-12-08 14:05:00', 'order_id' => $order->id]))->toMail($buyer);
        $this->assertStringContainsString('შეკვეთა #' . $order->id . ': მიწოდებულია', $status->subject);   // the new status is in the subject
        $html = (string) $status->render();
        $this->assertStringContainsString('მიწოდებულია', $html);
        $this->assertStringContainsString('08.12.2026 14:05', $html);

        $done = (new OrderCompletedNotification($order->id, 'Nino', [], '#'))->toMail($buyer);
        $this->assertStringContainsString('დასრულდა', $done->subject);
        $this->assertStringContainsString('შეკვეთის შეფასება', (string) $done->render());

        // a mail routed to the address only (custom order) finds the language through the order's buyer
        $routed = (new OrderStatusNotification(['status' => 'Delivered', 'data_time' => now(), 'order_id' => $order->id]))->toMail(null);
        $this->assertStringContainsString('მიწოდებულია', $routed->subject);

        // an English buyer keeps the English mail
        $buyer->forceFill(['lang' => 'us'])->save();
        $en = (new OrderConfirm($info))->toMail($buyer->fresh());
        $this->assertStringContainsString('Confirm my order', (string) $en->render());
    }

    public function test_back_in_stock_and_seller_request_mails_show_the_product_card(): void
    {
        $p = $this->product(80, 0, 'online_order', [], 10);   // 72 ₾, −10%
        $this->photo($p['option_id'], 'mail-card-b.jpg');
        $buyer = $this->user();
        DB::table('stock_notifications')->insert(['user_id' => $buyer->id, 'option_id' => $p['option_id'], 'locale' => 'us', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('warehouses_product_options')->where('product_option_id', $p['option_id'])->update(['quantity' => 5]);

        Queue::fake();
        $this->artisan('app:send-back-in-stock')->assertSuccessful();
        $job = null;
        Queue::assertPushed(UserNotifications::class, function ($j) use (&$job, $buyer) {
            $email = (fn () => $this->email)->call($j);
            if ($email === $buyer->email) $job = $j;
            return $email === $buyer->email;
        });
        $data = (fn () => ['url' => $this->url, 'text' => $this->text, 'subject' => $this->subject, 'email' => $this->email] + $this->extra)->call($job);
        $html = (string) (new UserNotificationMessage($data))->render();
        $this->assertStringContainsString('Back in stock 🎉', $html);
        $this->assertStringContainsString('mail-card-b.jpg', $html);
        $this->assertStringContainsString('72 ₾', $html);
        $this->assertStringContainsString('80 ₾</s>', $html);
        $this->assertStringContainsString('−10%', $html);
        $this->assertStringContainsString('option=' . $p['option_id'], $html, 'opens the awaited variant');

        // a job queued before the card existed still renders
        $plain = (string) (new UserNotificationMessage(['url' => '#', 'text' => 'Hi', 'subject' => 'x', 'email' => $buyer->email]))->render();
        $this->assertStringContainsString('Something new for you', $plain);

        $seller = $this->render(new SelerCastamProdactionNotification([
            'product_name' => 'Rope', 'messaged_user_name' => 'Nino B', 'messaged_user_email' => 'nino@example.test',
            'product_id' => $p['product_id'], 'option_name' => 'Opt', 'option_id' => $p['option_id'], 'number' => '599', 'message' => 'Hello',
        ]));
        $this->assertStringContainsString('mail-card-b.jpg', $seller);
        $this->assertStringContainsString('72 ₾', $seller);
    }

    public function test_product_card_uses_the_cheapest_variant_without_an_option(): void
    {
        $p = $this->product(50, 3);
        DB::table('product_options')->insert(['name' => 'Cheap', 'price' => 20, 'discount' => 0, 'currency' => '₾', 'product_id' => $p['product_id'], 'created_at' => now(), 'updated_at' => now()]);
        $card = MailProductService::product_card(Product::find($p['product_id']), null, 'ka');
        $this->assertSame('20 ₾', $card['price']);
        $this->assertNull($card['old_price']);
        $this->assertNull($card['variant']);
        $this->assertStringStartsWith('KA ', $card['title']);
        $this->assertStringContainsString('/ka/product/', $card['url']);
        $this->assertSame('17.50 ₾', MailProductService::money(17.5, 'GEL'));
        $this->assertSame('1 000 ₾', MailProductService::money(1000, '₾'));
    }
}
