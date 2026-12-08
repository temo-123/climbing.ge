<?php

namespace App\Notifications\shop;

use App\Models\User;
use App\Services\MailProductService;
use App\Services\NotificationPreferenceService;
use App\Services\ShopOrderToolsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "You left something in your cart" — once per cart change (app:shop-tasks). docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md#abandoned-cart */
class CartReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function viaQueues(): array { return ['mail' => 'emails']; }

    public function via($notifiable) { return ['mail']; }

    public function toMail($notifiable)
    {
        $loc = MailProductService::buyer_locale($notifiable);
        $ka = $loc === 'ka';
        $l = [
            'title' => $ka ? 'კალათაში რაღაც დაგრჩა 🛒' : 'You left something in your cart 🛒',
            'hi' => $ka ? 'გამარჯობა' : 'Hi',
            'intro' => $ka ? 'შენი არჩეული ნივთები ისევ გელოდება. მარაგი შეზღუდულია — დაასრულე შეკვეთა, სანამ ჯერ კიდევ არის.' : 'Your picks are still waiting for you. Stock is limited — finish your order while it lasts.',
            'button' => $ka ? 'კალათაში გადასვლა' : 'Go to my cart',
            'note' => $ka ? 'ამ წერილს მხოლოდ ერთხელ ვგზავნით.' : 'We send this reminder only once.',
            'unsubscribe' => $ka ? 'წერილების გამორთვა' : 'Unsubscribe',
            'bye' => $ka ? 'კარგ ცოცვას გისურვებთ! 🧗' : 'Happy climbing! 🧗',
            'team' => $ka ? config('app.name') . '-ს გუნდი' : 'The ' . config('app.name') . ' team',
        ];
        $user = $notifiable instanceof User ? $notifiable : null;
        $mail = (new MailMessage)->subject($l['title'])->markdown('emails.shop.cart_reminder', [
            'l' => $l,
            'name' => $user?->name,
            'products' => $user ? ShopOrderToolsService::cart_cards($user, $loc) : [],
            // the cart page lives in the user panel
            'cart_url' => rtrim(config('app.app_ssh') . config('app.user_page_url'), '/') . ($ka ? '/ka' : '') . '/cart?utm_source=email&utm_campaign=cart_reminder',
            'unsubscribe_url' => $user ? NotificationPreferenceService::unsubscribe_url($user) : null,
        ]);
        return $mail;
    }
}
