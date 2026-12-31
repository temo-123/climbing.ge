<?php

namespace App\Console\Commands;

use App\Models\Shop\Order;
use App\Models\User;
use App\Notifications\order\OrderConfirm;
use App\Notifications\shop\CartReminderNotification;
use App\Notifications\shop\OrderAutoCancelledNotification;
use App\Services\OrderLifecycleService;
use App\Services\ShopOrderToolsService;
use Illuminate\Console\Command;

/**
 * Hourly shop jobs (docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md#scheduled-jobs):
 * 1. unconfirmed cash-on-delivery orders: one confirm-mail reminder after shop.order_confirm_reminder_hours,
 *    cancelled (stock back) after shop.order_unconfirmed_cancel_days — only recent ones get the mail;
 * 2. abandoned carts: one reminder per cart change after shop.abandoned_cart_hours (muted users skipped).
 */
class ShopTasks extends Command
{
    protected $signature = 'app:shop-tasks';
    protected $description = 'Unconfirmed order reminders / auto-cancel and abandoned cart reminders';

    public function handle(): int
    {
        $n = ['order_reminders' => 0, 'orders_cancelled' => 0, 'unpaid_expired' => 0, 'cart_reminders' => 0];
        $now = now();

        $days = max(1, (int) config('shop.order_unconfirmed_cancel_days', 5));
        ShopOrderToolsService::unconfirmed_cod_query()->where('created_at', '<=', $now->copy()->subDays($days))->get()->each(function (Order $o) use (&$n, $now, $days) {
            if (!ShopOrderToolsService::auto_cancel($o)) return;   // confirmed at this very moment
            $n['orders_cancelled']++;
            // old ones (first run on old data) are cancelled silently
            $u = User::find($o->user_id);
            if ($u && $u->email && $o->created_at->gte($now->copy()->subDays($days + 2))) {
                $this->send(fn () => $u->notify(new OrderAutoCancelledNotification($o->id)));
            }
        });

        // online orders nobody paid: stock back (the buyer can still retry the payment)
        OrderLifecycleService::unpaid_online_query(max(1, (int) config('shop.order_unpaid_online_expire_hours', 2)))->get()->each(function (Order $o) use (&$n) {
            $r = OrderLifecycleService::expire_unpaid($o);
            if ($r['expired']) $n['unpaid_expired']++;
            OrderLifecycleService::notify_seller($o, $r['payment']);   // it was paid after all
        });

        $hours = max(1, (int) config('shop.order_confirm_reminder_hours', 24));
        ShopOrderToolsService::unconfirmed_cod_query()->whereNull('confirm_reminder_sent_at')
            ->where('created_at', '<=', $now->copy()->subHours($hours))
            ->where('created_at', '>=', $now->copy()->subDays($days))
            ->each(function (Order $o) use (&$n) {
                $u = User::find($o->user_id);
                if (!$u || !$u->email) return;
                if ($this->send(fn () => $u->notify(new OrderConfirm(['name' => $u->name, 'surname' => $u->surname, 'user_id' => $u->id, 'order_id' => $o->id])))) {
                    $o->forceFill(['confirm_reminder_sent_at' => now()])->save();
                    $n['order_reminders']++;
                }
            });

        foreach (ShopOrderToolsService::carts_to_remind(max(1, (int) config('shop.abandoned_cart_hours', 24))) as $c) {
            if ($this->send(fn () => $c['user']->notify(new CartReminderNotification()))) {
                ShopOrderToolsService::mark_cart_reminded($c['user'], $c['changed_at']);
                $n['cart_reminders']++;
            }
        }

        $this->info(collect($n)->map(fn ($v, $k) => "$k: $v")->implode(', '));
        return self::SUCCESS;
    }

    private function send(callable $fn): bool
    {
        try { $fn(); return true; } catch (\Throwable $e) { report($e); return false; }
    }
}
