<?php

namespace App\Notifications\rental;

use App\Models\Shop\Rental\Rental;
use App\Services\RentalMailService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Rental receipt for the renter (gear, period, money, terms) — sent from the rental
 * details modal. Reflects the rental as it is when the mail is sent (out / returned).
 * docs/FUNCTIONS_DOCS/shop/gear_rental.md#renter-mails
 */
class RentalReceiptNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $rental_id, public string $lang = 'ka') {}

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
        $lang = $this->lang === 'us' ? 'us' : 'ka';
        $ka = $lang === 'ka';
        $back = $r->status === Rental::RETURNED;

        return (new MailMessage)
            ->subject($ka ? "ქირაობის ქვითარი #{$r->id} 🧾" : "Your rental receipt #{$r->id} 🧾")
            ->markdown('emails.rental.receipt', [
                'd' => RentalMailService::data($r, $lang),
                'title' => $back ? ($ka ? 'მადლობა, აღჭურვილობა დაბრუნდა! ✅' : 'Thanks, the gear is back! ✅') : ($ka ? 'შენი ქირაობა 🧗' : 'Your gear rental 🧗'),
                'intro' => $back
                    ? ($ka ? 'აღჭურვილობა მივიღეთ. აქ არის ქირაობის საბოლოო ქვითარი.' : 'We got the gear back. Here is the final receipt of your rental.')
                    : ($ka ? 'აქ არის შენი ქირაობის დეტალები. შეინახე ეს წერილი.' : 'Here are the details of your rental. Keep this email for later.'),
            ]);
    }
}
