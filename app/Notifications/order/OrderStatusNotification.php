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
        // return (new MailMessage)->markdown('emails.order.order_status_notification');

        return (new MailMessage)
            ->markdown('emails.order.order_status_notification', 
                [
                    'status'=>$this->status,
                    'data_time'=>$this->data_time,
                    'order_id'=>$this->order_id,

                    'action_url'=>config('app.app_ssh').config('app.user_page_url').'/order/userOrders',
                ]
            )
            ->subject('Your order #' . $this->order_id . ' has an update 📦');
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
