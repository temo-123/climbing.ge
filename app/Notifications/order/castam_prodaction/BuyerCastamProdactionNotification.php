<?php

namespace App\Notifications\order\castam_prodaction;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BuyerCastamProdactionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    // Sent by the supervisor queue worker, not inside the web request.
    public function viaQueues(): array
    {
        return ['mail' => 'emails'];
    }

    // the buyer's language ('ka' | 'us'), declared so it survives queue serialization
    public $lang;

    public function __construct(?string $lang = 'us')
    {
        $this->lang = $lang === 'ka' ? 'ka' : 'us';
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
        $ka = ($this->lang ?? 'us') === 'ka';
        return (new MailMessage)
        ->markdown('emails.order.castom_prodaction.castom_prodactio_completed', [
            'message' => $ka
                ? 'შენი მოთხოვნა უკვე ჩვენთანაა და გუნდის წევრი მალე დაგიკავშირდება დეტალების განსახილველად.'
                : "Your request is with us now, and someone from the team will get back to you soon to talk through the details.",
            'l' => [
                'title' => $ka ? 'მადლობა მოთხოვნისთვის! 🙌' : 'Thanks for your request! 🙌',
                'got'   => $ka ? 'შენი წერილი მივიღეთ — მადლობა, რომ ჩვენ აგვირჩიე.' : 'We got your message — thank you for thinking of us.',
                'soon'  => $ka ? 'ჩვეულებრივ ერთ დღეში ვპასუხობთ. თუ რამის დამატება გინდა, უბრალოდ უპასუხე ამ წერილს.' : 'Usually we answer within a day. If you want to add something in the meantime, just reply to this email.',
                'bye'   => $ka ? 'მალე დაგიკავშირდებით! 🧗' : 'Talk soon! 🧗',
                'team'  => $ka ? config('app.name') . '-ს გუნდი' : 'The ' . config('app.name') . ' team',
            ],
        ])
        ->subject($ka ? 'მადლობა მოთხოვნისთვის! 🙌' : 'Thanks for your request! 🙌');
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
