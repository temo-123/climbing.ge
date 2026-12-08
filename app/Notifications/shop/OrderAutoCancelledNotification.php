<?php

namespace App\Notifications\shop;

use App\Models\Shop\Order;
use App\Services\MailProductService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Unconfirmed cash-on-delivery order cancelled by app:shop-tasks. docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md#unconfirmed-orders */
class OrderAutoCancelledNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $order_id) {}

    public function viaQueues(): array { return ['mail' => 'emails']; }

    public function via($notifiable) { return ['mail']; }

    public function toMail($notifiable)
    {
        $order = Order::findOrFail($this->order_id);
        $loc = MailProductService::buyer_locale($notifiable, $order);
        $ka = $loc === 'ka';
        $l = [
            'title' => $ka ? "შეკვეთა #{$order->id} გაუქმდა" : "Order #{$order->id} was cancelled",
            'hi' => $ka ? 'გამარჯობა' : 'Hi',
            'intro' => $ka
                ? 'შეკვეთა ელფოსტით არ დადასტურდა, ამიტომ გავაუქმეთ და ნივთები მარაგში დავაბრუნეთ. ისევ გინდა? ხელახლა შეკვეთა ერთ წუთს წაიღებს.'
                : 'The order wasn\'t confirmed by e-mail, so we cancelled it and put the items back on the shelf. Still want them? Ordering again takes a minute.',
            'button' => $ka ? 'მაღაზიაში გადასვლა' : 'Back to the shop',
            'bye' => $ka ? 'კარგ ცოცვას გისურვებთ! 🧗' : 'Happy climbing! 🧗',
            'team' => $ka ? config('app.name') . '-ს გუნდი' : 'The ' . config('app.name') . ' team',
        ];
        return (new MailMessage)->subject($l['title'])->markdown('emails.order.order_auto_cancelled', [
            'l' => $l,
            'name' => $notifiable->name ?? null,
            'lines' => MailProductService::order_lines($order, $loc),
            'shop_url' => MailProductService::shop_url($loc),
        ]);
    }
}
