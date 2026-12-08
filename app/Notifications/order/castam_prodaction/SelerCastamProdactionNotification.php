<?php

namespace App\Notifications\order\castam_prodaction;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SelerCastamProdactionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    // declared so they survive queue serialization (SerializesModels skips dynamic properties)
    public $product_name;
    public $messaged_user_name;
    public $messaged_user_email;
    public $product_id;
    public $option_name;
    public $option_id;
    public $number;
    public $message;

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
    public function __construct($info)
    {
        $this->product_name = $info['product_name'];
        $this->messaged_user_name = $info['messaged_user_name'];
        $this->messaged_user_email = $info['messaged_user_email'];
        $this->product_id = $info['product_id'];
        $this->option_name = $info['option_name'] ?? null;
        $this->option_id = $info['option_id'] ?? null;
        $this->number = $info['number'];
        $this->message = $info['message'];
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
        return (new MailMessage)
        ->markdown('emails.order.castom_prodaction.seler_castam_prodaction', [
            'message' => "Your have new order message. Please answer buyer as soon as possible!",
            'product_id' => $this->product_id,
            'product_name' => $this->product_name,
            'option_name' => $this->option_name,
            'messaged_user_name' => $this->messaged_user_name,
            'messaged_user_email' => $this->messaged_user_email,
            'buyer_number' => $this->number,
            'buyer_message' => $this->message,
            'product' => $this->card(),
        ])
        ->subject('📦 New order request: ' . $this->product_name);
    }

    /** the product (+ the variant the buyer picked) as a card with photo and price */
    private function card(): ?array
    {
        $p = \App\Models\Shop\Product::find($this->product_id);
        if (!$p) return null;
        $o = $this->option_id ? \App\Models\Shop\Product_option::where('product_id', $p->id)->find($this->option_id) : null;
        return \App\Services\MailProductService::product_card($p, $o);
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
