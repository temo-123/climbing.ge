<?php

namespace App\Notifications\tour;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Confirm your reservation" mail to the reserver. The button opens the shop page
 * /confirm_reservation/{id}/{token} (TourReservationService::confirm_url), where the
 * reserver presses "Confirm reservation".
 */
class ReservationVerifyEmail extends Notification implements ShouldQueue
{
    use Queueable;

    // Sent by the supervisor queue worker, not inside the web request.
    public function viaQueues(): array
    {
        return ['mail' => 'emails'];
    }

    protected $action_url;
    protected $reservation;

    public function __construct($info)
    {
        $this->action_url = $info['action_url'];
        $this->reservation = $info['reservation'] ?? null;
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        return (new MailMessage)
            ->markdown('emails.tour.reservation_varification', [
                'action_url' => $this->action_url,
                'reservation' => $this->reservation,
            ])
            ->subject('One click left — please confirm your tour reservation' . (!empty($this->reservation['tour']) ? ' 🏔' : ''));
    }

    public function toArray($notifiable)
    {
        return [];
    }
}
