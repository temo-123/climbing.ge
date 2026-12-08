<?php

namespace App\Notifications\order;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderStatusNotification extends Notification implements ShouldQueue
{
    use Queueable;

    // declared so they survive queue serialization (SerializesModels skips dynamic properties)
    public $status;
    public $data_time;
    public $order_id;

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
    public function __construct($order_status_info)
    {
        $this->status = $order_status_info['status'];
        $this->data_time = $order_status_info['data_time'];
        $this->order_id = $order_status_info['order_id'];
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
        $order = \App\Models\Shop\Order::find($this->order_id);
        $loc = \App\Services\MailProductService::buyer_locale($notifiable, $order);
        $ka = $loc === 'ka';
        try {
            $when = \Carbon\Carbon::parse($this->data_time)->format('d.m.Y H:i');
        } catch (\Throwable $e) {
            $when = (string) $this->data_time;
        }

        return (new MailMessage)
            ->markdown('emails.order.order_status_notification', [
                'status'     => \App\Services\MailProductService::order_status_label($this->status, $loc),
                'data_time'  => $when,
                'order_id'   => $this->order_id,
                'lines'      => \App\Services\MailProductService::order_lines($order, $loc),
                'action_url' => config('app.app_ssh').config('app.user_page_url').'/order/userOrders',
                'l' => [
                    'title'    => $ka ? 'შენს შეკვეთაზე სიახლეა 📦' : 'Your order has an update 📦',
                    'intro'    => $ka ? 'გამარჯობა! მოკლედ გაცნობებ — შეკვეთის **#%s** სტატუსი შეიცვალა.' : 'Hi! Just a quick note — the status of your order **#%s** changed.',
                    'status'   => $ka ? 'ახალი სტატუსი' : 'New status',
                    'updated'  => $ka ? 'განახლდა' : 'Updated',
                    'details'  => $ka ? 'ყველა დეტალს და სრულ ისტორიას შენს შეკვეთებში ნახავ.' : 'You can see all the details and the full history in your orders.',
                    'button'   => $ka ? 'ჩემი შეკვეთები' : 'See my orders',
                    'question' => $ka ? 'შეკითხვა გაქვს შეკვეთაზე? უბრალოდ უპასუხე ამ წერილს.' : 'Questions about your order? Just reply to this email.',
                    'bye'      => $ka ? 'მადლობა, რომ ჩვენთან ყიდულობ! 🏔' : 'Thanks for shopping with us! 🏔',
                    'team'     => $ka ? config('app.name') . '-ს გუნდი' : 'The ' . config('app.name') . ' team',
                ],
            ])
            ->subject($ka ? 'შეკვეთა #' . $this->order_id . ' — სტატუსი განახლდა 📦' : 'Your order #' . $this->order_id . ' has an update 📦');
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
