<?php

namespace App\Services;

use App\Models\Shop\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Shop dashboard → "All data" tab: the current state of every shop-side area, all time,
 * one block per area the viewer may see. GET get_order/get_shop_overview.
 * docs/FUNCTIONS_DOCS/shop/order_statistics.md#all-data
 *
 *   orders    all / open (needs work) / awaiting confirmation / done / failed + cancelled,
 *             this month, revenue all time (same counting as the charts)
 *   tours     all / waiting for the guide / upcoming confirmed (+ persons) / completed /
 *             ended but not marked completed / guide fees not settled (per currency)
 *   rentals   out now (+ pieces) / overdue / out and unpaid / returned / cancelled
 *   workouts  active subscribers / active trials / expiring in 7 days / auto-renew,
 *             paid subscriptions all time (money per currency), workouts and plans free vs paid
 */
class ShopOverviewService
{
    const AREAS = [
        'orders'   => ['order', 'show'],
        'tours'    => ['tour_reservation', 'show'],
        'rentals'  => ['gear_rental', 'show'],
        'workouts' => ['training_payment', 'show'],
    ];

    public static function visible_areas(): array
    {
        return array_keys(array_filter(self::AREAS, fn ($p) => PermissionService::checkPermission(...$p)));
    }

    public static function build(array $areas): array
    {
        $out = [];
        foreach (array_intersect(array_keys(self::AREAS), $areas) as $area) {
            $out[$area] = self::{$area}();
        }
        return $out;
    }

    private static function orders(): array
    {
        $done = OrderStatisticsService::DONE_STATUSES;
        $bad  = array_merge(OrderStatisticsService::FAILED_STATUSES, OrderStatisticsService::CANCELLED_STATUSES);

        $all = OrderStatisticsService::build('all')['summary'];
        return [
            'all'       => Order::count(),
            'open'      => OrderStatisticsService::open_orders_count(),
            'awaiting'  => Order::where(fn ($q) => $q->whereNull('confirm')->orWhere('confirm', '!=', 1))
                ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', $bad))->count(),
            'done'      => Order::where('confirm', 1)->whereIn('status', $done)->count(),
            'failed'    => Order::whereIn('status', $bad)->count(),
            'this_month'=> Order::where('created_at', '>=', now()->startOfMonth())->count(),
            'revenue'   => ['GEL' => $all['revenue']],
            'counted'   => $all['orders'],
        ];
    }

    public static function tours(): array
    {
        $today = Carbon::today();
        // cancelled / no-show / expired reservations don't count (TourTripService)
        $rows = DB::table('tour_reservations')->whereNull('status')->get(['check_in', 'days', 'persons', 'verificate', 'completed_at', 'price_currency', 'commission_percent', 'commission_amount', 'commission_paid_at']);
        $t = ['all' => 0, 'waiting' => 0, 'upcoming' => 0, 'persons_upcoming' => 0, 'completed' => 0, 'to_complete' => 0, 'fees_unpaid' => [], 'fees_unpaid_count' => 0];
        foreach ($rows as $r) {
            $t['all']++;
            $confirmed = (int) $r->verificate === 1;
            if (!$confirmed) $t['waiting']++;
            if ($r->completed_at) $t['completed']++;
            try { $start = $r->check_in ? Carbon::parse($r->check_in)->startOfDay() : null; } catch (\Throwable $e) { $start = null; }
            if ($start && $confirmed && !$r->completed_at) {
                $end = $start->copy()->addDays(max((int) $r->days, 1) - 1);
                if ($end->gte($today)) { $t['upcoming']++; $t['persons_upcoming'] += (int) $r->persons; }
                else $t['to_complete']++;
            }
            if ($r->commission_percent && !$r->commission_paid_at) {
                $cur = $r->price_currency ?: TourPriceService::DEFAULT_CURRENCY;
                $t['fees_unpaid'][$cur] = round(($t['fees_unpaid'][$cur] ?? 0) + (float) $r->commission_amount, 2);
                $t['fees_unpaid_count']++;
            }
        }
        return $t;
    }

    private static function rentals(): array
    {
        $active = DB::table('rentals')->where('status', 'active');
        return [
            'out'      => (clone $active)->count(),
            'pieces'   => (int) DB::table('rental_items')->join('rentals', 'rentals.id', '=', 'rental_items.rental_id')->where('rentals.status', 'active')->sum('rental_items.quantity'),
            'overdue'  => (clone $active)->where('due_at', '<', now())->count(),
            'unpaid'   => (clone $active)->whereNull('paid_at')->count(),
            'returned' => DB::table('rentals')->where('status', 'returned')->count(),
            'cancelled'=> DB::table('rentals')->where('status', 'cancelled')->count(),
            'all'      => DB::table('rentals')->count(),
        ];
    }

    public static function workouts(): array
    {
        $now = now();
        $running = DB::table('user_training_payments')->where('status', 'paid')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now));

        $money = DB::table('user_training_payments')->where('status', 'paid')->where('amount', '>', 0)
            ->groupBy('currency')->selectRaw('currency, SUM(amount) s, COUNT(*) c')->get();

        $count = fn ($table, $paid) => DB::table($table)->when($paid, fn ($q) => $q->whereNotNull('category_group_id'), fn ($q) => $q->whereNull('category_group_id'))->count();

        return [
            'subscribers'  => (clone $running)->where('period', '!=', 'trial')->whereNotNull('user_id')->distinct()->count('user_id'),
            'trials'       => (clone $running)->where('period', 'trial')->count(),
            'expiring_7d'  => (clone $running)->whereNotNull('expires_at')->where('expires_at', '<=', $now->copy()->addDays(7))->count(),
            'auto_renew'   => (clone $running)->where('auto_renew', 1)->count(),
            'paid_count'   => (int) $money->sum('c'),
            'revenue'      => $money->mapWithKeys(fn ($r) => [$r->currency ?: 'GEL' => round((float) $r->s, 2)])->all(),
            'pending'      => DB::table('user_training_payments')->where('status', 'pending')->count(),
            'workouts_free'=> $count('trainings', false),
            'workouts_paid'=> $count('trainings', true),
            'plans_free'   => $count('training_plans', false),
            'plans_paid'   => $count('training_plans', true),
        ];
    }
}
