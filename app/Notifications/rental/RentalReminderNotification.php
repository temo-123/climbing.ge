<?php

namespace App\Notifications\rental;

use App\Models\Shop\Rental\Rental;
use App\Services\RentalMailService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Renter reminders from app:gear-rental-tasks: `due_tomorrow` (within 24 h of due_at)
 * and `overdue` (once, a few hours after due_at). Language = rentals.lang.
 * docs/FUNCTIONS_DOCS/shop/gear_rental.md#renter-mails
 */
class RentalReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $rental_id, public string $kind = 'due_tomorrow') {}

    public function viaQueues(): array
    {
        return ['mail' => 'emails'];
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        $r = Rental::findOrFail($this->rental_id);
        $lang = $r->lang === 'us' ? 'us' : 'ka';
        $ka = $lang === 'ka';
        $d = RentalMailService::data($r, $lang);
        $late = $this->kind === 'overdue';

        return (new MailMessage)
            ->subject($late
                ? ($ka ? "ქირის ვადა გავიდა — დააბრუნე აღჭურვილობა #{$r->id}" : "Your rental is overdue — please bring the gear back #{$r->id}")
                : ($ka ? "შეხსენება: აღჭურვილობის დაბრუნება {$d['due']} ⏰" : "Reminder: the gear is due back {$d['due']} ⏰"))
            ->markdown('emails.rental.reminder', [
                'd' => $d,
                'title' => $late ? ($ka ? 'ქირის ვადა გავიდა ⏰' : 'Your rental is overdue ⏰') : ($ka ? 'ხვალ აღჭურვილობის დაბრუნების დღეა ⏰' : 'Your gear is due back soon ⏰'),
                'intro' => $late
                    ? ($ka ? 'აღჭურვილობის დაბრუნების დრო გავიდა. გთხოვ, რაც შეიძლება მალე მოიტანე მაღაზიაში.' : 'The time to bring the gear back has passed. Please bring it to the shop as soon as you can.')
                    : ($ka ? 'მოკლე შეხსენება — ქირაობის ვადა მალე სრულდება.' : 'A quick reminder — your rental ends soon.'),
                'outro' => $late
                    ? ($ka ? 'ყოველი დაგვიანებული დღე დღიური ფასით ფასდება. თუ ქირის გაგრძელება გინდა, დაგვირეკე.' : 'Every late day is charged at the daily price. If you want to keep it longer, give us a call.')
                    : ($ka ? 'მეტი დრო გჭირდება? დაგვირეკე ან უპასუხე ამ წერილს და ვადას გავაგრძელებთ.' : 'Need more time? Call us or reply to this email and we will extend it.'),
            ]);
    }
}
