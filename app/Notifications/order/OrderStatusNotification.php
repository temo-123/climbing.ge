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

        // the progress bar shows every step up to this one as done, so a skipped
        // status ("Treatment" → "Delivered") still reads right (OrderStatusService)
        $pickup = \App\Services\OrderStatusService::is_pickup($order);

        return (new MailMessage)
            ->markdown('emails.order.order_status_notification', [
                'status'     => \App\Services\OrderStatusService::label($this->status, $loc),
                'message'    => \App\Services\OrderStatusService::message($this->status, $loc, $pickup),
                'tracker'    => \App\Services\OrderStatusService::tracker($this->status, $loc, $pickup),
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
            // the new status in the subject: the inbox alone tells where the order is
            ->subject(($ka ? 'შეკვეთა #' : 'Your order #') . $this->order_id . ': ' . \App\Services\OrderStatusService::label($this->status, $loc) . ' 📦');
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
