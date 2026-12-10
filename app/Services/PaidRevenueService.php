<?php

namespace App\Services;

use App\Models\Shop\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Shop dashboard → "All paid": every kind of thing the company is paid for, side by side,
 * for the same periods / buckets as the order charts (OrderStatisticsService).
 * GET get_order/get_paid_dashboard/{period}. docs/FUNCTIONS_DOCS/shop/order_statistics.md#all-paid
 *
 * What counts as paid (counted) and what is still open (pending), per source:
 *   shop      orders: confirmed, not failed / cancelled — exactly the order charts' rule;
 *             amount = order total (products − discount + shipping), GEL; date = created_at
 *   tours     reservations confirmed by the guide (verificate = 1); amount = price_total + gear_price_total
 *             in the tour's currency (EUR by default), commission reported beside it;
 *             date = created_at (when it was booked). Pending = not confirmed yet
 *   donations status paid; date = created_at. Pending = pending / processing
 *   training  subscription payments status paid with an amount (free trials and manual
 *             grants at 0 are not money); date = paid_at, else created_at. Refunded /
 *             canceled rows are not counted. Pending = pending
 *   rentals   gear rentals with paid_at, not cancelled; amount = total (deposit excluded);
 *             date = paid_at. Pending = active and not paid yet
 *
 * Money is kept per currency — never added across currencies.
 */
class PaidRevenueService
{
    const SOURCES = ['shop', 'tours', 'donations', 'training', 'rentals'];

    /** Permission needed to see each source (the dashboard shows only what the viewer may see). */
    const PERMISSIONS = [
        'shop'      => ['order', 'show'],
        'tours'     => ['tour_reservation', 'show'],
        'donations' => ['donation', 'show'],
        'training'  => ['training_payment', 'show'],
        'rentals'   => ['gear_rental', 'show'],
    ];

    public static function visible_sources(): array
    {
        return array_values(array_filter(self::SOURCES, fn ($s) => PermissionService::checkPermission(...self::PERMISSIONS[$s])));
    }

    public static function build(string $period, array $sources, ?Carbon $now = null): ?array
    {
        if (!in_array($period, OrderStatisticsService::PERIODS, true)) return null;
        $sources = array_values(array_intersect(self::SOURCES, $sources));

        $now  = ($now ?? now())->copy();
        $unit = OrderStatisticsService::granularity($period);
        $start = $period === 'all' ? self::first_date($sources, $now) : OrderStatisticsService::period_start($period, $now);
        $from = OrderStatisticsService::bucket_start($start, $unit);

        $buckets = [];
        for ($c = $from->copy(); $c <= $now; $c = OrderStatisticsService::next_bucket($c, $unit)) {
            $key = OrderStatisticsService::bucket_key($c, $unit);
            $buckets[$key] = ['key' => $key, 'from' => $unit === 'hour' ? $c->format('Y-m-d\TH:i:s') : $c->toDateString()] + array_fill_keys($sources, 0);
        }

        $out = [];
        foreach ($sources as $source) {
            $rows = self::rows($source, $from, $now);
            $s = ['source' => $source, 'count' => 0, 'pending' => 0, 'money' => [], 'extra' => []];
            foreach ($rows as $r) {
                if ($r['state'] !== 'counted') { $s['pending']++; continue; }
                $s['count']++;
                $s['money'][$r['currency']] = ($s['money'][$r['currency']] ?? 0) + $r['amount'];
                foreach ($r['extra'] ?? [] as $k => $v) {
                    $s['extra'][$k][$r['currency']] = ($s['extra'][$k][$r['currency']] ?? 0) + $v;
                }
                $key = OrderStatisticsService::bucket_key($r['date'], $unit);
                if (isset($buckets[$key])) $buckets[$key][$source]++;
            }
            $s['money'] = array_map(fn ($v) => round($v, 2), $s['money']);
            $s['extra'] = array_map(fn ($m) => array_map(fn ($v) => round($v, 2), $m), $s['extra']);
            $s['previous'] = $period === 'all' ? null : self::previous($source, $from, $now);
            $out[] = $s;
        }

        $totals = [];
        foreach ($out as $s) foreach ($s['money'] as $cur => $v) $totals[$cur] = round(($totals[$cur] ?? 0) + $v, 2);

        return [
            'period'      => $period,
            'granularity' => $unit,
            'from'        => $from->toDateString(),
            'to'          => $now->toDateString(),
            'sources'     => $out,
            'totals'      => $totals,
            'count'       => array_sum(array_column($out, 'count')),
            'buckets'     => array_values($buckets),
        ];
    }

    /** Same-length window right before this one: counted items + money per currency. */
    private static function previous(string $source, Carbon $from, Carbon $now): array
    {
        $prev_from = $from->copy()->subSeconds($from->diffInSeconds($now));
        $count = 0; $money = [];
        foreach (self::rows($source, $prev_from, $from->copy()->subSecond()) as $r) {
            if ($r['state'] !== 'counted') continue;
            $count++;
            $money[$r['currency']] = round(($money[$r['currency']] ?? 0) + $r['amount'], 2);
        }
        return ['count' => $count, 'money' => $money];
    }

    /**
     * [date: Carbon, amount: float, currency: string, state: counted|pending, extra?: [name => amount]]
     * Rows that are neither (failed, cancelled, refunded…) are left out.
     */
    private static function rows(string $source, Carbon $from, Carbon $to): array
    {
        $rows = [];
        switch ($source) {
            case 'shop':
                $orders = Order::with('orderProducts.option:id,price,discount,currency')
                    ->where('created_at', '>=', $from)->where('created_at', '<=', $to)->get();
                foreach ($orders as $o) {
                    $state = OrderStatisticsService::state($o);
                    if ($state === 'failed' || $state === 'cancelled') continue;
                    $rows[] = [
                        'date' => Carbon::parse($o->created_at), 'currency' => 'GEL',
                        'amount' => $state === 'counted' ? (float) OrderService::list_summary($o)['order_total'] : 0.0,
                        'state' => $state === 'counted' ? 'counted' : 'pending',
                    ];
                }
                break;

            case 'tours':
                $q = DB::table('tour_reservations')->whereBetween('created_at', [$from, $to])
                    ->get(['created_at', 'price_total', 'gear_price_total', 'price_currency', 'verificate', 'commission_amount']);
                foreach ($q as $r) {
                    $rows[] = [
                        'date' => Carbon::parse($r->created_at), 'currency' => $r->price_currency ?: TourPriceService::DEFAULT_CURRENCY,
                        'amount' => (float) TourReservationService::amount($r->price_total, $r->gear_price_total), 'state' => (int) $r->verificate === 1 ? 'counted' : 'pending',
                        'extra' => ['commission' => (float) $r->commission_amount],
                    ];
                }
                break;

            case 'donations':
                $q = DB::table('donations')->whereBetween('created_at', [$from, $to])
                    ->whereIn('status', ['paid', 'pending', 'processing'])->get(['created_at', 'amount', 'currency', 'status']);
                foreach ($q as $r) {
                    $rows[] = ['date' => Carbon::parse($r->created_at), 'currency' => $r->currency ?: 'GEL',
                        'amount' => (float) $r->amount, 'state' => $r->status === 'paid' ? 'counted' : 'pending'];
                }
                break;

            case 'training':
                $q = DB::table('user_training_payments')
                    ->whereRaw('COALESCE(paid_at, created_at) BETWEEN ? AND ?', [$from, $to])
                    ->where(fn ($w) => $w->where(fn ($p) => $p->where('status', 'paid')->where('amount', '>', 0))->orWhere('status', 'pending'))
                    ->get(['paid_at', 'created_at', 'amount', 'currency', 'status']);
                foreach ($q as $r) {
                    $rows[] = ['date' => Carbon::parse($r->paid_at ?: $r->created_at), 'currency' => $r->currency ?: 'GEL',
                        'amount' => (float) $r->amount, 'state' => $r->status === 'paid' ? 'counted' : 'pending'];
                }
                break;

            case 'rentals':
                $q = DB::table('rentals')->where('status', '!=', 'cancelled')
                    ->whereRaw('COALESCE(paid_at, created_at) BETWEEN ? AND ?', [$from, $to])
                    ->get(['paid_at', 'created_at', 'total', 'status']);
                foreach ($q as $r) {
                    if (!$r->paid_at && $r->status !== 'active') continue;   // returned without a payment record
                    $rows[] = ['date' => Carbon::parse($r->paid_at ?: $r->created_at), 'currency' => GearRentalService::CURRENCY,
                        'amount' => (float) $r->total, 'state' => $r->paid_at ? 'counted' : 'pending'];
                }
                break;
        }
        return $rows;
    }

    private static function first_date(array $sources, Carbon $now): Carbon
    {
        $col = ['shop' => ['orders', 'created_at'], 'tours' => ['tour_reservations', 'created_at'], 'donations' => ['donations', 'created_at'],
            'training' => ['user_training_payments', 'created_at'], 'rentals' => ['rentals', 'created_at']];
        $dates = array_filter(array_map(fn ($s) => DB::table($col[$s][0])->min($col[$s][1]), $sources));
        return $dates ? Carbon::parse(min($dates)) : $now->copy();
    }
}
