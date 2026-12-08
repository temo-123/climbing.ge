<?php

namespace App\Notifications\tour;

use App\Models\Shop\Tour_reservation;
use App\Services\TourGuestMailService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** An unconfirmed reservation expired (app:tour-tasks). docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md#confirmation-reminder--expiry */
class TourReservationExpiredNotification extends Notification implements ShouldQueue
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
        $base = rtrim(config('app.app_ssh') . config('app.shop_url'), '/') . ($ka ? '/ka' : '');
        $tour = \App\Models\Shop\Tour::find($r->tour_id);
        return (new MailMessage)
            ->subject($ka ? "ჯავშანი არ დადასტურდა — {$d['tour']}" : "Your reservation wasn't confirmed — {$d['tour']}")
            ->markdown('emails.tour.guest.simple', [
                'd' => $d,
                'title' => $ka ? 'ჯავშანი გაუქმდა' : 'Your reservation expired',
                'intro' => $ka
                    ? 'ჯავშანი ელფოსტით არ დადასტურდა, ამიტომ ადგილები გავათავისუფლეთ. ისევ გინდა წამოსვლა? ხელახლა დაჯავშნა ერთ წუთს წაიღებს.'
                    : 'The reservation wasn\'t confirmed by e-mail, so we freed the places. Still want to come? Booking again takes a minute.',
                'button_url' => $tour ? $base . '/tour/' . $tour->url_title : $base . '/tours',
                'button' => $ka ? 'ხელახლა დაჯავშნა' : 'Book again',
            ]);
    }
}
