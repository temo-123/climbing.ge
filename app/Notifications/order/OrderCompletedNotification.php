<?php

namespace App\Notifications\order;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent once, instead of the generic status mail, when an order becomes "Order Complete":
 * thanks + the ordered products + one button to the review page (order + product reviews).
 * Docs: docs/FUNCTIONS_DOCS/shop/order_review.md
 */
class OrderCompletedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    // Sent by the supervisor queue worker, not inside the web request.
    public function viaQueues(): array
    {
        return ['mail' => 'emails'];
    }

    public function __construct(
        public int $order_id,
        public string $name,
        public array $products,     // [['title' => …, 'options' => […]], …]
        public string $review_url
    ) {}

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        $order = \App\Models\Shop\Order::find($this->order_id);
        $loc = \App\Services\MailProductService::buyer_locale($notifiable, $order);
        $ka = $loc === 'ka';

        return (new MailMessage)
            ->markdown('emails.order.order_completed', [
                'order_id'   => $this->order_id,
                'name'       => $this->name,
                'products'   => $this->products,
                'lines'      => \App\Services\MailProductService::order_lines($order, $loc),
                'review_url' => $this->review_url,
                'l' => [
                    'title'  => $ka ? 'შეკვეთა დასრულებულია! 🎉' : 'Your order is complete! 🎉',
                    'hi'     => $ka ? 'გამარჯობა' : 'Hi',
                    'done'   => $ka ? 'შენი შეკვეთა **#%s** დასრულდა. მადლობა, რომ ჩვენთან აღიჭურვე.' : 'Your order **#%s** is done. Thanks for gearing up with us.',
                    'ask'    => $ka ? 'როგორ ჩაიარა? შეაფასე მიწოდება და მიღებული აღჭურვილობა. ერთ წუთს წაიღებს, შენი შეფასებები კი სხვა მცოცავებს არჩევანში დაეხმარება.' : 'How did it go? Tell us about the delivery and rate the gear you got. It takes a minute, and your product reviews help other climbers choose.',
                    'button' => $ka ? 'შეკვეთის შეფასება' : 'Rate my order',
                    'note'   => $ka ? 'მიწოდების შეფასებას მხოლოდ ჩვენი გუნდი ნახავს. პროდუქტების შეფასებები პროდუქტების გვერდებზე გამოჩნდება.' : 'The delivery review is only seen by our team. Product reviews appear on the product pages.',
                    'bye'    => $ka ? 'კარგ ცოცვას გისურვებ! 🧗' : 'Happy climbing! 🧗',
                    'team'   => $ka ? config('app.name') . '-ს გუნდი' : 'The ' . config('app.name') . ' team',
                ],
            ])
            ->subject($ka ? 'შეკვეთა #' . $this->order_id . ' დასრულდა 🎉 როგორ ჩაიარა?' : 'Your order #' . $this->order_id . ' is complete 🎉 How did it go?');
    }

    public function toArray($notifiable)
    {
        return [];
    }
}
