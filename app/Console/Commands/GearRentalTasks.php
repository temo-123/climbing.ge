<?php

namespace App\Console\Commands;

use App\Models\Shop\Rental\Rental;
use App\Notifications\rental\RentalReminderNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Hourly gear-rental jobs (docs/FUNCTIONS_DOCS/shop/gear_rental.md#scheduled-jobs):
 * - "due back tomorrow" mail: active, started, due within 24 h, once (reminder_sent_at)
 * - "overdue" mail: active, due more than shop.rental_overdue_mail_after_hours ago, once
 * - ID card photos of closed rentals are deleted shop.rental_id_card_keep_days after closing
 */
class GearRentalTasks extends Command
{
    protected $signature = 'app:gear-rental-tasks';
    protected $description = 'Gear rental reminders (due tomorrow / overdue) and ID card photo clean-up';

    public function handle(): int
    {
        $now = now();
        $sent = $overdue = $cleaned = 0;

        Rental::active()->whereNotNull('email')->where('email', '!=', '')->whereNull('reminder_sent_at')
            ->where('start_at', '<=', $now)->whereBetween('due_at', [$now, $now->copy()->addDay()])
            ->where('days', '>=', 2)   // a 1-day rental doesn't need a "tomorrow" mail
            ->each(function (Rental $r) use (&$sent) {
                if ($this->send($r, 'due_tomorrow')) { $r->forceFill(['reminder_sent_at' => now()])->save(); $sent++; }
            });

        Rental::active()->whereNotNull('email')->where('email', '!=', '')->whereNull('overdue_mail_sent_at')
            ->where('due_at', '<', $now->copy()->subHours((int) config('shop.rental_overdue_mail_after_hours', 2)))
            ->each(function (Rental $r) use (&$overdue) {
                if ($this->send($r, 'overdue')) { $r->forceFill(['overdue_mail_sent_at' => now()])->save(); $overdue++; }
            });

        $keep = max(1, (int) config('shop.rental_id_card_keep_days', 30));
        Rental::whereIn('status', [Rental::RETURNED, Rental::CANCELLED])->whereNotNull('id_card_image')
            ->where(fn ($q) => $q->where('returned_at', '<', $now->copy()->subDays($keep))
                ->orWhere(fn ($w) => $w->whereNull('returned_at')->where('updated_at', '<', $now->copy()->subDays($keep))))
            ->each(function (Rental $r) use (&$cleaned) {
                $path = $r->getRawOriginal('id_card_image');
                if ($path && Storage::disk('local')->exists($path)) Storage::disk('local')->delete($path);
                $r->forceFill(['id_card_image' => null, 'id_card_deleted_at' => now()])->save();
                $cleaned++;
            });

        $this->info("reminders: $sent, overdue: $overdue, id cards deleted: $cleaned");
        return self::SUCCESS;
    }

    private function send(Rental $r, string $kind): bool
    {
        try {
            Notification::route('mail', $r->email)->notify(new RentalReminderNotification($r->id, $kind));
            return true;
        } catch (\Throwable $e) {
            report($e);
            return false;
        }
    }
}
