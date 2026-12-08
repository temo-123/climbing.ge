<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * "A big sale is coming" mail, sent ~7 days before a sale starts.
 * Built by SaleCampaignService::send_mail(); queued on `emails`.
 */
class SaleCampaignMessage extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public array $data;

    public function __construct(array $data)
    {
        $this->data = $data;
        $this->onQueue('emails');
    }

    public function build()
    {
        $ka = ($this->data['locale'] ?? 'us') === 'ka';
        $d = $this->data;
        $fmt = fn ($date) => \Carbon\Carbon::parse($date)->timezone(config('app.timezone'))->format('d.m.Y');
        $pct = (int) ($d['max_discount'] ?? 0);

        $subject = $ka
            ? "🏷️ {$d['title']} — ფასდაკლება " . ($pct ? "{$pct}%-მდე " : '') . "იწყება {$fmt($d['start_at'])}"
            : "🏷️ {$d['title']} — " . ($pct ? "up to {$pct}% off, " : '') . "starts {$fmt($d['start_at'])}";

        return $this->subject($subject)
            ->markdown('emails.shop.sale_campaign_announce', [
                'd' => $d,
                'pct' => $pct,
                'dates' => $fmt($d['start_at']) . ' – ' . $fmt($d['end_at']),
                'l' => [
                    'hi'      => $ka ? 'გამარჯობა' : 'Hi',
                    'coming'  => $ka ? 'climbing.ge-ს მაღაზიაში დიდი ფასდაკლება იწყება.' : 'A big sale is coming to the climbing.ge shop.',
                    'upto'    => $ka ? 'ფასდაკლება %s%%-მდე' : 'Up to %s%% off',
                    'when'    => $ka ? 'როდის' : 'When',
                    'on_sale' => $ka ? 'რაზე იქნება ფასდაკლება' : 'What will be on sale',
                    'more'    => $ka ? 'და კიდევ %d პროდუქტი ფასდაკლებით →' : 'and %d more products on sale →',
                    'tip'     => $ka ? 'დაამატე სასურველი ნივთები რჩეულებში, რომ ფასდაკლების დაწყებისას სწრაფად იპოვო.' : 'Add the gear you like to your favourites now, so it is quick to find when the sale starts.',
                    'open'    => $ka ? 'ფასდაკლების ნახვა' : 'See the sale',
                    'why'     => $ka ? 'ამ წერილს იღებ, რადგან ჩართული გაქვს მაღაზიის ფასდაკლებების შეტყობინებები.' : 'You get this because shop sale alerts are switched on in your account.',
                    'manage'  => $ka ? 'აირჩიე რა წერილები გინდა' : 'Choose which emails you get',
                    'all_off' => $ka ? 'ყველა შეტყობინების გამორთვა' : 'Unsubscribe from all',
                    'bye'     => $ka ? 'შეხვედრამდე კლდეზე! 🧗' : 'See you out there! 🧗',
                    'team'    => $ka ? 'climbing.ge-ს გუნდი' : 'The climbing.ge team',
                ],
            ])
            ->withSymfonyMessage(function ($message) use ($d) {
                \App\Services\NotificationPreferenceService::add_headers($message, $d['manage_url'], $d['unsubscribe_url'] ?? null);
            });
    }
}
