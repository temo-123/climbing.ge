<?php

namespace App\Services;

use App\Models\Shop\Order;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Staff "Today" page: what needs doing today across orders, gear rentals, tours and stock,
 * each block only with its permission. docs/FUNCTIONS_DOCS/shop/today_page.md
 */
class TodayService
{
    public static function build(): array
    {
        $out = ['date' => today()->toDateString(), 'blocks' => []];
        $can = fn ($s, $a = 'show') => PermissionService::checkPermission($s, $a);

        if ($can('order')) {
            $pack = ShopOrderToolsService::open_query()->whereNull('packed_at')->orderBy('created_at')->limit(30)->get();
            $out['blocks']['orders'] = [
                'to_pack' => $pack->map(function (Order $o) {
                    $d = OrderService::delivery($o);
                    return [
                        'id' => $o->id, 'buyer' => $d['recipient'], 'method' => $d['method'], 'city' => $d['city'],
                        'pieces' => (int) DB::table('order_products')->where('order_id', $o->id)->sum('quantity'),
                        'created_at' => $o->created_at, 'waiting_days' => (int) $o->created_at->startOfDay()->diffInDays(today()),
                    ];
                })->values(),
                'to_pack_count' => ShopOrderToolsService::to_pack_count(),
                'packed_today' => Order::whereDate('packed_at', today())->count(),
                'awaiting_confirmation' => ShopOrderToolsService::unconfirmed_cod_query()->count(),
            ];
        }

        if ($can('gear_rental')) {
            $row = fn ($r) => ['id' => $r->id, 'renter' => trim($r->name . ' ' . $r->surname), 'phone' => $r->phone, 'start_at' => $r->start_at, 'due_at' => $r->due_at,
                'pieces' => (int) DB::table('rental_items')->where('rental_id', $r->id)->sum('quantity')];
            $active = DB::table('rentals')->where('status', 'active');
            $out['blocks']['rentals'] = [
                'starting' => (clone $active)->whereDate('start_at', today())->where('start_at', '>', now())->orderBy('start_at')->get()->map($row)->values(),
                'due' => (clone $active)->whereDate('due_at', today())->orderBy('due_at')->get()->map($row)->values(),
                'overdue' => (clone $active)->where('due_at', '<', today())->orderBy('due_at')->limit(30)->get()->map($row)->values(),
                'gear_attention' => GearRentalService::gear_attention_count(),
            ];
        }

        $all_tours = $can('tour_reservation');
        if ($all_tours || $can('tour_guide')) {
            $guide = $all_tours ? null : (int) auth('sanctum')->id();
            $sheet = TourTripService::trip_sheet(today()->toDateString(), $guide);
            $soon = TourTripService::open_query()->when($guide, fn ($q) => $q->where('guide_id', $guide))
                ->whereBetween('check_in', [today()->addDay()->toDateString(), today()->addDays(3)->toDateString() . ' 23:59:59']);
            $out['blocks']['tours'] = [
                'today' => collect($sheet['groups'])->map(fn ($g) => [
                    'tour' => $g['tour'], 'persons' => $g['persons'], 'meeting' => $g['meeting'],
                    'groups' => count($g['reservations']),
                    'starting' => collect($g['reservations'])->where('day_n', 1)->count(),
                    'unconfirmed' => collect($g['reservations'])->where('verified', false)->count(),
                ])->values(),
                'persons_today' => $sheet['persons'],
                'unconfirmed_soon' => (clone $soon)->where(fn ($q) => $q->whereNull('verificate')->orWhere('verificate', '!=', 1))->count(),
                'starting_soon' => (clone $soon)->where('verificate', 1)->count(),
                'gear_to_prepare' => TourGearService::to_prepare_query()->when($guide, fn ($q) => $q->where('guide_id', $guide))
                    ->where('check_in', '<=', today()->addDays(3)->toDateString() . ' 23:59:59')->count(),
                'requests_open' => DB::table('tour_reservation_requests as q')->join('tour_reservations as r', 'r.id', '=', 'q.reservation_id')
                    ->where('q.state', 'open')->when($guide, fn ($w) => $w->where('r.guide_id', $guide))->count(),
            ];
        }

        // calendar (the shared booking calendar on the page): last month … 3 months ahead,
        // each kind only with its permission; guides see only the trips in their charge
        $from = today()->subMonth()->startOfMonth();
        $to = today()->addMonths(3)->endOfMonth();
        $calendar = [];
        if ($all_tours || $can('tour_guide')) {
            $guide = $all_tours ? null : (int) auth('sanctum')->id();
            $calendar['tours'] = TourTripService::open_query()->when($guide, fn ($q) => $q->where('guide_id', $guide))
                ->whereNotNull('check_in')
                ->whereBetween('check_in', [$from->copy()->subDays(60)->toDateString(), $to->toDateString() . ' 23:59:59'])
                ->get(['id', 'name', 'check_in', 'days', 'persons', 'verificate', 'guide_id', 'tour_title'])
                ->filter(fn ($r) => TourTripService::end_date($r) && TourTripService::end_date($r)->gte($from))
                ->map(fn ($r) => [
                    'id' => $r->id, 'name' => $r->name, 'tour' => $r->tour_title,
                    'start' => Carbon::parse($r->check_in)->toDateString(), 'days' => max(1, (int) $r->days),
                    'persons' => (int) $r->persons, 'confirmed' => (int) $r->verificate === 1,
                ])->values();
        }
        if ($can('gear_rental')) {
            $rows = DB::table('rentals')->where('status', '!=', 'cancelled')
                ->where('start_at', '<=', $to)
                ->where(fn ($q) => $q->where('due_at', '>=', $from)->orWhere('returned_at', '>=', $from)->orWhere('status', 'active'))
                ->orderBy('start_at')->limit(500)
                ->get(['id', 'name', 'surname', 'status', 'start_at', 'due_at', 'returned_at']);
            // pieces per rental in one query
            $pieces = DB::table('rental_items')->whereIn('rental_id', $rows->pluck('id'))->groupBy('rental_id')
                ->pluck(DB::raw('SUM(quantity)'), 'rental_id');
            $calendar['rentals'] = $rows
                ->map(fn ($r) => [
                    'id' => $r->id, 'renter' => trim($r->name . ' ' . $r->surname), 'status' => $r->status,
                    'start_at' => $r->start_at, 'due_at' => $r->due_at, 'returned_at' => $r->returned_at,
                    'has_started' => $r->start_at ? Carbon::parse($r->start_at)->lte(now()) : true,
                    'pieces' => (int) ($pieces[$r->id] ?? 0),
                ])->values();
        }
        if ($calendar) $out['calendar'] = $calendar;

        if ($can('product')) {
            $low = array_values(array_filter(ShopStockService::alerts('low'), fn ($r) => $r->is_low));
            $out['blocks']['stock'] = [
                'low_count' => count($low),
                'top' => array_slice(array_map(fn ($r) => ['id' => $r->id, 'title' => $r->product_title ?: $r->url_title, 'variant' => $r->name, 'quantity' => (int) $r->quantity, 'min' => (int) $r->min_used, 'waiting' => (int) $r->waiting], $low), 0, 8),
                'wanted' => DB::table('stock_notifications')->whereNull('notified_at')->distinct()->count('option_id'),
            ];
        }
        return $out;
    }
}
