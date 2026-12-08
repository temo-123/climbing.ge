<?php

namespace App\Notifications\tour;

use App\Models\Shop\Tour_reservation;
use App\Services\TourGuestMailService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;

/** Staff answered the guest's request (done / declined + answer). docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md#guest-manage-page */
class TourRequestAnswerNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $reservation_id, public int $request_id) {}

    public function viaQueues(): array { return ['mail' => 'emails']; }

    public function via($notifiable) { return ['mail']; }

    public function toMail($notifiable)
    {
        $r = Tour_reservation::findOrFail($this->reservation_id);
        $q = DB::table('tour_reservation_requests')->where('id', $this->request_id)->first();
        $d = TourGuestMailService::data($r);
        $ka = $d['ka'];
        $done = $q && $q->state === 'done';
        $what = [
            'change' => $ka ? 'თარიღის შეცვლის' : 'change of dates',
            'cancel' => $ka ? 'გაუქმების' : 'cancellation',
            'message' => $ka ? 'შეტყობინების' : 'message',
        ][$q->type ?? 'message'];

        return (new MailMessage)
            ->subject($ka ? "პასუხი შენს მოთხოვნაზე — {$d['tour']}" : "We answered your request — {$d['tour']}")
            ->markdown('emails.tour.guest.simple', [
                'd' => $d,
                'title' => $done ? ($ka ? 'შენი მოთხოვნა შესრულდა ✅' : 'Your request is done ✅') : ($ka ? 'პასუხი შენს მოთხოვნაზე' : 'About your request'),
                'intro' => $ka
                    ? ($done ? "შენი {$what} მოთხოვნა შევასრულეთ." : "სამწუხაროდ, შენი {$what} მოთხოვნის შესრულება ვერ მოხერხდა.")
                    : ($done ? "We took care of your request ({$what})." : "Sorry, we couldn't do your request ({$what})."),
                'quote' => $q->answer ?? null,
                'button_url' => $d['manage_url'],
                'button' => $d['l']['manage'],
            ]);
    }
}
