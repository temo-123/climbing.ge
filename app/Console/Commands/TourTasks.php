<?php

namespace App\Console\Commands;

use App\Models\Shop\Tour_reservation;
use App\Notifications\tour\TourReservationExpiredNotification;
use App\Notifications\tour\TourReviewRequestNotification;
use App\Notifications\tour\TourTripReminderNotification;
use App\Services\TourReservationService;
use App\Services\TourTripService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Hourly tour jobs (docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md#scheduled-jobs):
 * 1. confirmation reminder — unconfirmed after shop.tour_confirm_reminder_hours → the confirm mail once more
 * 2. expiry — still unconfirmed after shop.tour_unconfirmed_expire_days (or the trip date passed) → expired + mail
 * 3. trip reminder — confirmed, check-in within shop.tour_reminder_days_before days → once, with .ics
 * 4. review request — shop.tour_review_days_after days after the last day (max 30 days back) → once
 */
class TourTasks extends Command
{
    protected $signature = 'app:tour-tasks';
    protected $description = 'Tour reservation reminders, expiry and review requests';

    public function handle(): int
    {
        $now = now();
        $today = Carbon::today();
        $n = ['confirm_reminders' => 0, 'expired' => 0, 'trip_reminders' => 0, 'reviews' => 0];
        $unconfirmed = fn () => Tour_reservation::whereNull('status')->where(fn ($q) => $q->whereNull('verificate')->orWhere('verificate', '!=', 1));

        // 2. expiry first (an expired one gets no reminder)
        $expire_days = max(1, (int) config('shop.tour_unconfirmed_expire_days', 5));
        $unconfirmed()->where(fn ($q) => $q->where('created_at', '<=', $now->copy()->subDays($expire_days))
                ->orWhere(fn ($w) => $w->whereNotNull('check_in')->where('check_in', '<', $today->toDateString())))
            ->each(function (Tour_reservation $r) use (&$n, $now, $expire_days) {
                TourTripService::set_state($r, 'expired', 'Not confirmed by e-mail', 'system');
                $n['expired']++;
                // only reservations that just reached the age get the mail — old ones (e.g. the
                // first run after deploying this) expire silently
                if ($r->email && $r->created_at && $r->created_at->gte($now->copy()->subDays($expire_days + 2))) {
                    $this->send($r->email, new TourReservationExpiredNotification($r->id));
                }
            });

        // 1. one confirmation reminder
        $unconfirmed()->whereNull('confirm_reminder_sent_at')->whereNotNull('email')
            ->where('created_at', '<=', $now->copy()->subHours(max(1, (int) config('shop.tour_confirm_reminder_hours', 24))))
            ->each(function (Tour_reservation $r) use (&$n) {
                TourReservationService::resend_verify_mail($r);
                $r->forceFill(['confirm_reminder_sent_at' => now()])->save();
                $n['confirm_reminders']++;
            });

        $confirmed = fn () => Tour_reservation::whereNull('status')->where('verificate', 1)->whereNotNull('email')->whereNotNull('check_in');

        // 3. trip reminder
        $ahead = max(0, (int) config('shop.tour_reminder_days_before', 2));
        $confirmed()->whereNull('trip_reminder_sent_at')->whereNull('completed_at')
            ->whereBetween('check_in', [$today->toDateString(), $today->copy()->addDays($ahead)->toDateString() . ' 23:59:59'])
            ->each(function (Tour_reservation $r) use (&$n) {
                if ($this->send($r->email, new TourTripReminderNotification($r->id))) {
                    $r->forceFill(['trip_reminder_sent_at' => now()])->save();
                    $n['trip_reminders']++;
                }
            });

        // 4. review request after the trip
        $after = max(0, (int) config('shop.tour_review_days_after', 1));
        $confirmed()->whereNull('review_requested_at')
            ->where('check_in', '>=', $today->copy()->subDays(90)->toDateString())
            ->get()
            ->filter(function ($r) use ($today, $after) {
                $end = TourTripService::end_date($r);
                return $end && $end->copy()->addDays($after)->lte($today) && $end->gte($today->copy()->subDays(30));
            })
            ->each(function (Tour_reservation $r) use (&$n) {
                if (TourTripService::review_of($r)) { $r->forceFill(['review_requested_at' => now()])->save(); return; }
                if ($this->send($r->email, new TourReviewRequestNotification($r->id))) {
                    $r->forceFill(['review_requested_at' => now()])->save();
                    $n['reviews']++;
                }
            });

        $this->info(collect($n)->map(fn ($v, $k) => "$k: $v")->implode(', '));
        return self::SUCCESS;
    }

    private function send(string $email, $notification): bool
    {
        try {
            Notification::route('mail', $email)->notify($notification);
            return true;
        } catch (\Throwable $e) {
            report($e);
            return false;
        }
    }
}
