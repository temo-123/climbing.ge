<?php

namespace App\Notifications\order;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderConfirm extends Notification implements ShouldQueue
{
    use Queueable;

    // declared so they survive queue serialization (SerializesModels skips dynamic properties)
    public $name;
    public $surname;
    public $user_id;
    public $order_id;
    public $token;

    // Sent by the supervisor queue worker, not inside the web request.
    public function viaQueues(): array
    {
        return ['mail' => 'emails'];
    }

    /**
     * Create a new notification instance.
     *
     * @return void
     */
    public function __construct($user_order_info)
    {
        $this->name = $user_order_info['name'];
        $this->surname = $user_order_info['surname'];

        $this->user_id = $user_order_info['user_id'];
        $this->order_id = $user_order_info['order_id'];
        $this->token = hash_hmac('sha256', $this->order_id . '|' . $this->user_id, config('app.key'));
    }

    /**
     * Get the notification's delivery channels.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function via($notifiable)
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail($notifiable)
    {

        // dd(config('app.user_page_url').'/confir_ordr/order_id/for_user/user_id');
        // $url = 'test';
        $order = \App\Models\Shop\Order::find($this->order_id);
        $loc = \App\Services\MailProductService::buyer_locale($notifiable, $order);
        $ka = $loc === 'ka';

        return (new MailMessage)
            ->subject($ka ? 'მადლობა შეკვეთისთვის! დაადასტურე შეკვეთა #' . $this->order_id . ' 🛒' : 'Thanks for your order! Please confirm order #' . $this->order_id . ' 🛒')
            ->markdown('emails.order.order_confirm', [
                'action_url' => config('app.app_ssh').config('app.user_page_url').'/order/confirm_order/'. strval($this->order_id) .'/user/' . strval($this->user_id) . '/token/' . $this->token,
                // the ordered products: photo, name, variant, qty × price, totals
                'lines' => \App\Services\MailProductService::order_lines($order, $loc),
                'order_id' => $this->order_id,
                'l' => [
                    'title'   => $ka ? 'მადლობა შეკვეთისთვის! 🛒' : 'Thanks for your order! 🛒',
                    'got_it'  => $ka ? 'შეკვეთა მივიღეთ და მალე დავიწყებთ შენი აღჭურვილობის მომზადებას.' : "We've got it and we're excited to get your gear ready.",
                    'step'    => $ka ? 'დარჩა **ერთი პატარა ნაბიჯი**: დაადასტურე შეკვეთა, რომ ვიცოდეთ, ყველაფერი სწორადაა.' : "There's just **one quick step**: please confirm your order, so we know everything is right.",
                    'button'  => $ka ? 'შეკვეთის დადასტურება' : 'Confirm my order',
                    'after'   => $ka ? 'დადასტურებისთანავე დავიწყებთ შეფუთვას. შეკვეთას ნებისმიერ დროს ნახავ შენს ანგარიშში.' : "As soon as you confirm, we'll start packing. You can follow the order any time in your account.",
                    'not_you' => $ka ? 'ეს შეკვეთა შენ არ გაგიკეთებია? უბრალოდ ყურადღება არ მიაქციო ამ წერილს.' : "Didn't place this order? Just ignore this email.",
                    'bye'     => $ka ? 'კარგ ცოცვას გისურვებ! 🧗' : 'Happy climbing! 🧗',
                    'team'    => $ka ? config('app.name') . '-ს გუნდი' : 'The ' . config('app.name') . ' team',
                ],
            ]);
    }

    /**
     * Get the array representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function toArray($notifiable)
    {
        return [
            //
        ];
    }
}
