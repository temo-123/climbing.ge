<?php

namespace App\Notifications\tour;

use App\Models\Shop\Tour_reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;

/** Staff mail: a guest sent a request from the manage page (guide in charge + site address). */
class TourGuestRequestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $reservation_id, public int $request_id, public string $url) {}

    public function viaQueues(): array { return ['mail' => 'emails']; }

    public function via($notifiable) { return ['mail']; }

    public function toMail($notifiable)
    {
        $r = Tour_reservation::findOrFail($this->reservation_id);
        $q = DB::table('tour_reservation_requests')->where('id', $this->request_id)->first();
        $type = ['change' => 'Change dates', 'cancel' => 'Cancel', 'message' => 'Message'][$q->type ?? 'message'];
        $end = \App\Services\TourTripService::end_date($r);
        $dates = ($r->check_in ? \Carbon\Carbon::parse($r->check_in)->format('d.m.Y') : '—') . ((int) $r->days > 1 && $end ? ' – ' . $end->format('d.m.Y') : '');
        return (new MailMessage)
            ->subject("✋ Guest request: {$type} — #{$r->id} {$r->name}")
            ->markdown('emails.tour.guest.staff_request', [
                'title' => "Guest request: {$type}",
                'r' => $r, 'req' => $q, 'url' => $this->url, 'dates' => $dates,
                'tour_card' => \App\Services\MailTourService::for_reservation($r, 'us'),
            ]);
    }
}
