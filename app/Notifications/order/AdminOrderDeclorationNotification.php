<?php

namespace App\Notifications\order;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminOrderDeclorationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    // declared so they survive queue serialization (SerializesModels skips dynamic properties)
    public $name;
    public $surname;
    public $user_id;
    public $order_id;
    public $note = null;     // OrderLifecycleService::NOTE_*
    public $short = [];      // lines without stock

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
    public function __construct($order_info)
    {
        $this->name = $order_info['name'];
        $this->surname = $order_info['surname'];
        $this->user_id = $order_info['user_id'];
        $this->order_id = $order_info['order_id'] ?? null;
        $this->note = $order_info['note'] ?? null;
        $this->short = $order_info['short'] ?? [];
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
        // return (new MailMessage)->markdown('emails.order.admin_order_decloration_notification');

        return (new MailMessage)
            ->markdown('emails.order.admin_order_decloration_notification', 
                [
                    'name'=>$this->name,
                    'surname'=>$this->surname,
                    'user_id'=>$this->user_id,
                    'order_id'=>$this->order_id,
                    'note'=>$this->note,
                    'short'=>$this->short,
                    // what to pack: photo, name, variant, qty × price, totals
                    'lines' => $this->order_id ? \App\Services\MailProductService::order_lines(\App\Models\Shop\Order::find($this->order_id)) : null,

                    'action_url'=>config('app.app_ssh').config('app.user_page_url').'/order/all_orders',

                    // 'adres'=>$this->adres,
                    // 'products'=>$this->products,
                    // 'payment'=>$this->payment,
                    // 'shiping'=>$this->shiping
                ]
            )
            ->subject(($this->note === 'paid_after_cancel' ? '⚠️ Refund needed: cancelled order' : ($this->note ? '⚠️ ' : '🛒 ') . 'New order') . ($this->order_id ? ' #' . $this->order_id : '') . ' from ' . trim($this->name . ' ' . $this->surname))
        ;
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
