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
        return (new MailMessage)
            // ->markdown('emails.order.order_confirm', 
            //     [
            //         'name'=>$this->name,
            //         'surname'=>$this->surname,
    
            //         'adres'=>$this->adres,
            //         'products'=>$this->products,
            //         'payment'=>$this->payment,
            //         'shiping'=>$this->shiping
            //     ]
            // )
            // ->subject('Order confirm')
            // ->line('Your payment details are wrong')
            // ->action('Pay', url('/'))
            // ->line('Best regards!')
            ->markdown('emails.order.order_confirm', 
                [
                    'action_url'=>config('app.app_ssh').config('app.user_page_url').'/order/confirm_order/'. strval($this->order_id) .'/user/' . strval($this->user_id) . '/token/' . $this->token,
                ]
            )
            // ->action('url', url(config('app.user_page_url').'/confir_ordr/order_id/for_user/user_id'))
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
