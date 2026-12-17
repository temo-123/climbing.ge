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
    private function photo(int $option_id, string $file): void
    {
        DB::table('option_images')->insert(['option_id' => $option_id, 'image' => $file, 'created_at' => now(), 'updated_at' => now()]);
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
