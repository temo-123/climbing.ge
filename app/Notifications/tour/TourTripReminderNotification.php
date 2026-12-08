<?php

namespace App\Notifications\tour;

use App\Models\Shop\Tour_reservation;
use App\Services\TourGuestMailService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Your trip is in N days" — meeting point, guide, what to bring, manage link, .ics file.
 * Sent by app:tour-tasks shop.tour_reminder_days_before days before check-in, guest language.
 * docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md#mails
 */
class TourTripReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $reservation_id) {}

    public function viaQueues(): array { return ['mail' => 'emails']; }

    public function via($notifiable) { return ['mail']; }

    public function toMail($notifiable)
    {
        $r = Tour_reservation::findOrFail($this->reservation_id);
        $d = TourGuestMailService::data($r);
        $ka = $d['ka'];
        $days = max(0, (int) now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($r->check_in)->startOfDay(), false));
        $when = $days === 0 ? ($ka ? 'დღეს' : 'today') : ($days === 1 ? ($ka ? 'ხვალ' : 'tomorrow') : ($ka ? "$days დღეში" : "in $days days"));

        $mail = (new MailMessage)
            ->subject($ka ? "შენი ტური {$when} იწყება — {$d['tour']} 🏔" : "Your trip starts {$when} — {$d['tour']} 🏔")
            ->markdown('emails.tour.guest.trip_reminder', [
                'd' => $d,
                'title' => $ka ? "ტური {$when} იწყება! 🏔" : "Your trip starts {$when}! 🏔",
                'intro' => $ka ? 'ძალიან ველით! აქ არის ყველაფერი, რაც მოგზაურობამდე გჭირდება.' : 'We can\'t wait! Here is everything you need before the trip.',
                'calendar_note' => $ka ? 'კალენდარში დასამატებელი ფაილი ამ წერილს ერთვის.' : 'A calendar file for the trip is attached to this email.',
            ]);
        if ($ics = TourGuestMailService::ics($r)) {
            $mail->attachData($ics, 'trip-' . $r->id . '.ics', ['mime' => 'text/calendar; charset=utf-8; method=PUBLISH']);
        }
        return $mail;
    }
}
