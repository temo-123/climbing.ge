<?php

namespace App\Notifications\tour;

use App\Models\Shop\Tour_reservation;
use App\Services\TourGuestMailService;
use App\Services\TourTripService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "How was the trip?" after the last day — link to the review page. docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md#reviews */
class TourReviewRequestNotification extends Notification implements ShouldQueue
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
        return (new MailMessage)
            ->subject($ka ? "როგორ ჩაიარა ტურმა? {$d['tour']} ⭐" : "How was your trip? {$d['tour']} ⭐")
            ->markdown('emails.tour.guest.review_request', [
                'd' => $d,
                'review_url' => TourTripService::review_url($r),
                'title' => $ka ? 'მადლობა, რომ ჩვენთან ერთად იყავი! 🙌' : 'Thanks for climbing with us! 🙌',
                'intro' => $ka
                    ? "იმედია, {$d['tour']} დაგამახსოვრდა. როგორ ჩაიარა? შეაფასე ტური და გიდი — ერთ წუთს წაიღებს და სხვა მცოცავებს არჩევანში დაეხმარება."
                    : "We hope you enjoyed {$d['tour']}. How did it go? Rate the trip and your guide — it takes a minute and helps other climbers choose.",
                'button' => $ka ? 'ტურის შეფასება' : 'Rate the trip',
                'note' => $ka ? 'შეფასება ტურის გვერდზე გამოჩნდება (სახელი და გვარის პირველი ასო).' : 'Your review appears on the tour page (first name and initial).',
            ]);
    }
}
