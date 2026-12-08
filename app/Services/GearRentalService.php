<?php

namespace App\Services;

use App\Models\Shop\Rental\Rental;
use App\Models\Shop\Rental\RentalGear;
use App\Models\Shop\Rental\RentalItem;
use App\Models\Shop\Rental\RentalWarehouse;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gear rental logic — prices per period, stock / availability, saving and
 * returning rentals, the public price list on linked shop services.
 * docs/FUNCTIONS_DOCS/shop/gear_rental.md
 */
class GearRentalService
{
    const CURRENCY = 'GEL';

    /**
     * Price of ONE piece for `$days` days from its period prices [days => price]:
     * - exact period  → its price (2 days = the "2 days" price)
     * - longer than a period → the longest shorter period + every extra day at the
     *   day rate (the 1-day price, or that period's price / its days)
     * - shorter than every period → the shortest period's price (minimum charge)
     * - no prices → null (the admin types the price)
     */
    public static function price_for(array $prices, int $days): ?float
    {
        if ($days < 1 || !$prices) return null;
        ksort($prices);
        if (isset($prices[$days])) return round((float) $prices[$days], 2);

        $lower = array_filter(array_keys($prices), fn ($d) => $d < $days);
        if (!$lower) return round((float) reset($prices), 2);

        $base_days = max($lower);
        $day_rate = isset($prices[1]) ? (float) $prices[1] : (float) $prices[$base_days] / $base_days;
        return round((float) $prices[$base_days] + ($days - $base_days) * $day_rate, 2);
    }

    public static function price_map(RentalGear $gear): array
    {
        return $gear->prices->mapWithKeys(fn ($p) => [(int) $p->days => (float) $p->price])->all();
    }

    /**
     * Pieces held by active rentals: [{gear_id, warehouse_id, rental_id, qty, start, end, ...}].
     * A rental holds its outstanding pieces (not back, not lost) from start_at to due_at;
     * an overdue one isn't back yet, so it counts as held until a day from now.
     */
    public static function holding_rows(?int $warehouse_id = null, ?int $except_rental_id = null): \Illuminate\Support\Collection
    {
        $now = now();
        return RentalItem::query()
            ->join('rentals', 'rentals.id', '=', 'rental_items.rental_id')
            ->where('rentals.status', Rental::ACTIVE)
            ->whereNotNull('rental_items.rental_gear_id')
            ->when($warehouse_id, fn ($q) => $q->where('rentals.rental_warehouse_id', $warehouse_id))
            ->when($except_rental_id, fn ($q) => $q->where('rentals.id', '!=', $except_rental_id))
            ->get([
                'rental_items.rental_gear_id', 'rental_items.quantity', 'rental_items.returned_quantity', 'rental_items.lost_quantity',
                'rentals.id as rental_id', 'rentals.rental_warehouse_id', 'rentals.start_at', 'rentals.due_at', 'rentals.name', 'rentals.surname',
            ])
            ->map(function ($r) use ($now) {
                $due = Carbon::parse($r->due_at);
                return (object) [
                    'gear_id' => (int) $r->rental_gear_id,
                    'warehouse_id' => $r->rental_warehouse_id ? (int) $r->rental_warehouse_id : null,
                    'rental_id' => (int) $r->rental_id,
                    'name' => trim($r->name . ' ' . $r->surname),
                    'qty' => max(0, (int) $r->quantity - (int) $r->returned_quantity - (int) $r->lost_quantity),
                    'start' => Carbon::parse($r->start_at),
                    'due' => $due,
                    'end' => $due->lt($now) ? $now->copy()->addDay() : $due,
                ];
            })
            ->filter(fn ($r) => $r->qty > 0)
            ->values();
    }

    /**
     * gear_id => the most pieces held AT THE SAME TIME by active rentals during [from, to)
     * (one warehouse, or all with null). Date-based: a rental next week doesn't hold
     * pieces today, and two rentals that don't overlap each other can share a piece.
     * Defaults: from = now, to = open end (every active rental from now on) — the
     * number stock edits and deletes must respect.
     */
    public static function rented_map(?int $warehouse_id = null, ?int $except_rental_id = null, $from = null, $to = null): array
    {
        $from = $from ? Carbon::parse($from) : now();
        $to = $to ? Carbon::parse($to) : null;

        $events = [];
        foreach (self::holding_rows($warehouse_id, $except_rental_id) as $r) {
            if ($to && !$r->start->lt($to)) continue;   // starts after the window
            if (!$r->end->gt($from)) continue;          // ended before the window
            $a = $r->start->gt($from) ? $r->start : $from;
            $b = ($to && $r->end->gt($to)) ? $to : $r->end;
            $events[$r->gear_id][] = [$a->getTimestamp(), $r->qty];
            $events[$r->gear_id][] = [$b->getTimestamp(), -$r->qty];
        }

        $out = [];
        foreach ($events as $gear_id => $list) {
            // at the same moment a piece coming back is free for one going out
            usort($list, fn ($x, $y) => $x[0] <=> $y[0] ?: $x[1] <=> $y[1]);
            $cur = $peak = 0;
            foreach ($list as [, $d]) { $cur += $d; $peak = max($peak, $cur); }
            if ($peak > 0) $out[$gear_id] = $peak;
        }
        return $out;
    }

    /** gear_id => pieces out right now (rentals that started and aren't back) */
    public static function out_now_map(?int $warehouse_id = null): array
    {
        $now = now();
        return self::rented_map($warehouse_id, null, $now, $now->copy()->addSecond());
    }

    /** gear_id => pieces the warehouse owns */
    public static function stock_map(int $warehouse_id): array
    {
        return DB::table('rental_warehouse_gear')
            ->where('rental_warehouse_id', $warehouse_id)
            ->pluck('quantity', 'rental_gear_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    /**
     * Admin gear list: prices, stock / rented / available per warehouse and in
     * total, and who has it right now.
     */
    public static function gear_list(): array
    {
        $warehouses = RentalWarehouse::orderByDesc('general')->orderBy('name')->get();
        $stock = DB::table('rental_warehouse_gear')->get()->groupBy('rental_gear_id');

        $now = now();
        $rows = self::holding_rows();
        $out_rows = $rows->filter(fn ($r) => $r->start->lte($now))->groupBy('gear_id');
        $ahead_rows = $rows->filter(fn ($r) => $r->start->gt($now))->groupBy('gear_id');
        $last_inspections = \App\Models\Shop\Rental\RentalGearInspection::orderByDesc('inspected_at')->orderByDesc('id')->get()->unique('rental_gear_id')->keyBy('rental_gear_id');

        return RentalGear::with('prices')->orderBy('sort_order')->orderBy('us_name')->get()
            ->map(function (RentalGear $g) use ($warehouses, $stock, $out_rows, $ahead_rows, $last_inspections) {
                $mine = $stock->get($g->id, collect())->keyBy('rental_warehouse_id');
                $out = $out_rows->get($g->id, collect());
                $ahead = $ahead_rows->get($g->id, collect());

                $per_wh = $warehouses->map(function ($w) use ($mine, $out, $ahead) {
                    $qty = (int) optional($mine->get($w->id))->quantity;
                    $rented = (int) $out->where('warehouse_id', $w->id)->sum('qty');
                    return ['id' => $w->id, 'name' => $w->name, 'general' => $w->general,
                        'quantity' => $qty, 'rented' => $rented, 'available' => max(0, $qty - $rented),
                        'booked_ahead' => (int) $ahead->where('warehouse_id', $w->id)->sum('qty')];
                })->values();

                $total = (int) $per_wh->sum('quantity');
                $rented = (int) $out->sum('qty');

                return array_merge($g->toArray(), [
                    'prices' => $g->prices->map(fn ($p) => ['days' => $p->days, 'price' => $p->price])->values(),
                    'warehouses' => $per_wh,
                    'total_quantity' => $total,
                    'rented' => $rented,
                    'available' => max(0, $total - $rented),
                    'is_rented' => $rented > 0,
                    'booked_ahead' => (int) $ahead->sum('qty'),
                    'renters' => $out->map(fn ($r) => [
                        'rental_id' => $r->rental_id,
                        'name' => $r->name,
                        'quantity' => $r->qty,
                        'due_at' => $r->due->toDateTimeString(),
                    ])->values(),
                    'upcoming' => $ahead->sortBy('start')->map(fn ($r) => [
                        'rental_id' => $r->rental_id,
                        'name' => $r->name,
                        'quantity' => $r->qty,
                        'start_at' => $r->start->toDateTimeString(),
                        'due_at' => $r->due->toDateTimeString(),
                    ])->values(),
                ], self::lifecycle($g, $last_inspections->get($g->id)));
            })->all();
    }

    /**
     * Price lines for the rental form: [{gear_id, quantity, unit_price?}] + days →
     * suggested unit price, line total, available pieces in that warehouse.
     */
    public static function quote(array $lines, int $days, ?int $warehouse_id, ?int $except_rental_id = null, $start_at = null): array
    {
        $gear = RentalGear::with('prices')->whereIn('id', collect($lines)->pluck('gear_id')->filter())->get()->keyBy('id');
        $stock = $warehouse_id ? self::stock_map($warehouse_id) : [];
        // free during THIS rental's period (start → start + days), not just today
        $from = $start_at ? Carbon::parse($start_at) : now();
        $rented = $warehouse_id ? self::rented_map($warehouse_id, $except_rental_id, $from, $from->copy()->addDays(max(1, $days))) : [];

        $rows = [];
        $subtotal = 0;
        foreach ($lines as $line) {
            $g = $gear->get((int) ($line['gear_id'] ?? 0));
            if (!$g) continue;
            $qty = max(1, (int) ($line['quantity'] ?? 1));
            $suggested = self::price_for(self::price_map($g), $days);
            $unit = isset($line['unit_price']) && $line['unit_price'] !== '' && $line['unit_price'] !== null
                ? round((float) $line['unit_price'], 2) : $suggested;
            $line_total = $unit === null ? null : round($unit * $qty, 2);
            $subtotal += (float) $line_total;
            $rows[] = [
                'gear_id' => $g->id,
                'gear_name' => $g->us_name,
                'quantity' => $qty,
                'suggested_price' => $suggested,
                'unit_price' => $unit,
                'line_total' => $line_total,
                'available' => max(0, ($stock[$g->id] ?? 0) - ($rented[$g->id] ?? 0)),
                'deposit' => $g->deposit,
            ];
        }

        return ['lines' => $rows, 'subtotal' => round($subtotal, 2), 'currency' => self::CURRENCY];
    }

    /**
     * Create (or edit) a rental. Checks stock in the warehouse inside a
     * transaction (stock rows locked, so two people can't rent the last piece),
     * computes prices, links the renter to their account (given user_id, or the
     * account with the same e-mail).
     *
     * @throws ValidationException
     */
    public static function save(array $data, ?Rental $rental, ?User $by): Rental
    {
        return DB::transaction(function () use ($data, $rental, $by) {
            $warehouse_id = (int) $data['rental_warehouse_id'];
            $days = (int) $data['days'];

            // lock this warehouse's stock rows for the check
            DB::table('rental_warehouse_gear')->where('rental_warehouse_id', $warehouse_id)->lockForUpdate()->get();

            // the same gear twice in the form → one line
            $lines = collect($data['items'])
                ->groupBy(fn ($l) => (int) $l['gear_id'])
                ->map(fn ($group, $gear_id) => [
                    'gear_id' => $gear_id,
                    'quantity' => (int) $group->sum(fn ($l) => (int) $l['quantity']),
                    'unit_price' => $group->first()['unit_price'] ?? null,
                ])->values()->all();

            $quote = self::quote($lines, $days, $warehouse_id, $rental?->id, $data['start_at']);

            // a returned / cancelled rental holds no stock
            $holds_stock = !$rental || $rental->status === Rental::ACTIVE;
            $errors = [];
            foreach ($quote['lines'] as $i => $l) {
                if ($holds_stock && $l['quantity'] > $l['available']) {
                    $errors["items.$i.quantity"] = ["Only {$l['available']} × {$l['gear_name']} free in this warehouse for these dates."];
                }
                if ($l['unit_price'] === null) {
                    $errors["items.$i.unit_price"] = ["{$l['gear_name']} has no price for {$days} days — enter one."];
                }
            }
            if (count($quote['lines']) !== count($lines)) $errors['items'] = ['Unknown gear in the list.'];
            // an edit keeps what already came back / was lost — the line can't drop below it
            $kept = $rental ? $rental->items()->get()->keyBy('rental_gear_id') : collect();
            foreach ($quote['lines'] as $i => $l) {
                $k = $kept->get($l['gear_id']);
                $done = $k ? (int) $k->returned_quantity + (int) $k->lost_quantity : 0;
                if ($done > $l['quantity']) $errors["items.$i.quantity"] = ["{$done} × {$l['gear_name']} already came back or were lost."];
            }
            if ($errors) throw ValidationException::withMessages($errors);

            $start = Carbon::parse($data['start_at']);
            $discount = round(max(0, (float) ($data['discount'] ?? 0)), 2);

            $rental = $rental ?? new Rental(['status' => Rental::ACTIVE]);
            $rental->fill([
                'rental_warehouse_id' => $warehouse_id,
                'name' => $data['name'],
                'surname' => $data['surname'],
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'],
                'id_number' => $data['id_number'] ?? null,
                'lang' => ($data['lang'] ?? ($rental->lang ?? 'ka')) === 'us' ? 'us' : 'ka',
                'start_at' => $start,
                'days' => $days,
                'due_at' => $start->copy()->addDays($days),
                'subtotal' => $quote['subtotal'],
                'discount' => min($discount, $quote['subtotal']),
                'total' => round(max(0, $quote['subtotal'] - $discount), 2),
                'deposit' => round(max(0, (float) ($data['deposit'] ?? 0)), 2),
                'notes' => $data['notes'] ?? null,
            ]);
            $rental->user_id = self::resolve_user_id($data);
            // "Paid for the rental period" in the form: keep the first payment time
            if (array_key_exists('paid', $data) && $data['paid'] !== null) {
                $rental->paid_at = $data['paid'] ? ($rental->paid_at ?? now()) : null;
            }
            if (!$rental->exists) $rental->created_by = $by?->id;
            $rental->save();

            $rental->items()->delete();
            foreach ($quote['lines'] as $l) {
                $k = $kept->get($l['gear_id']);
                $rental->items()->create([
                    'rental_gear_id' => $l['gear_id'],
                    'gear_name' => $l['gear_name'],
                    'quantity' => $l['quantity'],
                    'returned_quantity' => $k ? (int) $k->returned_quantity : 0,
                    'lost_quantity' => $k ? (int) $k->lost_quantity : 0,
                    'damage_note' => $k->damage_note ?? null,
                    'unit_price' => $l['unit_price'],
                    'line_total' => $l['line_total'],
                ]);
            }

            return $rental->fresh(['items', 'warehouse', 'user:id,name,surname,email,phone_number,image']);
        });
    }

    // chosen account, else the registered account with this e-mail
    private static function resolve_user_id(array $data): ?int
    {
        if (!empty($data['user_id']) && User::whereKey($data['user_id'])->exists()) return (int) $data['user_id'];
        if (!empty($data['email'])) return User::where('email', $data['email'])->value('id');
        return null;
    }

    public static function mark_returned(Rental $rental, bool $deposit_returned): Rental
    {
        return self::process_return($rental, ['deposit_returned' => $deposit_returned]);
    }

    /**
     * Late days and the suggested late fee of an active rental: each late day of every
     * piece still out costs what the longer period would cost (price_for(days + late)
     * − price_for(days)), a typed price without a list falls back to its price per day.
     * The first `shop.rental_late_grace_minutes` after due_at are free.
     * @return array{late_days: int, late_fee_suggested: float}
     */
    public static function late_info(Rental $rental): array
    {
        $none = ['late_days' => 0, 'late_fee_suggested' => 0.0];
        if ($rental->status !== Rental::ACTIVE || !$rental->due_at) return $none;
        $minutes = $rental->due_at->diffInMinutes(now(), false);
        $grace = (int) config('shop.rental_late_grace_minutes', 60);
        if ($minutes <= $grace) return $none;
        $late = (int) ceil(($minutes - $grace) / 1440);

        $rental->loadMissing('items.gear.prices');
        $fee = 0.0;
        foreach ($rental->items as $i) {
            $qty = $i->outstanding;
            if ($qty < 1) continue;
            $prices = $i->gear ? self::price_map($i->gear) : [];
            $base = self::price_for($prices, (int) $rental->days);
            $longer = self::price_for($prices, (int) $rental->days + $late);
            $per_piece = ($base !== null && $longer !== null)
                ? max(0, $longer - $base)
                : ((float) $i->unit_price / max(1, (int) $rental->days)) * $late;
            $fee += $per_piece * $qty;
        }
        return ['late_days' => $late, 'late_fee_suggested' => round($fee, 2)];
    }

    /**
     * Gear coming back at the shop — all at once or a part now, the rest later.
     * $data:
     *   items?           [{id, returned, lost, damage_note}] pieces back NOW / lost per line
     *                    (missing = every piece still out comes back)
     *   late_fee?, damage_charge?, deposit_kept?  money (missing = keep)
     *   deposit_returned? bool, paid? bool, return_note?
     * Lost pieces leave the warehouse stock. When nothing is out any more the rental
     * becomes `returned`.
     * @throws ValidationException
     */
    public static function process_return(Rental $rental, array $data): Rental
    {
        if ($rental->status !== Rental::ACTIVE) throw ValidationException::withMessages(['rental' => ['This rental is not active.']]);

        return DB::transaction(function () use ($rental, $data) {
            $items = $rental->items()->lockForUpdate()->get()->keyBy('id');
            $given = isset($data['items']) && is_array($data['items']) ? collect($data['items'])->keyBy(fn ($l) => (int) ($l['id'] ?? 0)) : null;

            foreach ($items as $item) {
                $out = $item->outstanding;
                if ($given === null) {
                    $back = $out; $lost = 0; $note = null;
                } else {
                    $l = $given->get($item->id, []);
                    $back = min($out, max(0, (int) ($l['returned'] ?? 0)));
                    $lost = min($out - $back, max(0, (int) ($l['lost'] ?? 0)));
                    $note = isset($l['damage_note']) ? trim((string) $l['damage_note']) : null;
                }
                if ($back || $lost || $note !== null) {
                    $item->returned_quantity += $back;
                    $item->lost_quantity += $lost;
                    if ($note !== null) $item->damage_note = $note !== '' ? mb_substr($note, 0, 500) : null;
                    $item->save();
                }
                // lost pieces are gone from the warehouse
                if ($lost && $item->rental_gear_id && $rental->rental_warehouse_id) {
                    DB::table('rental_warehouse_gear')
                        ->where('rental_warehouse_id', $rental->rental_warehouse_id)->where('rental_gear_id', $item->rental_gear_id)
                        ->update(['quantity' => DB::raw('GREATEST(CAST(quantity AS SIGNED) - ' . (int) $lost . ', 0)'), 'updated_at' => now()]);
                }
            }

            foreach (['late_fee', 'damage_charge'] as $k) {
                if (array_key_exists($k, $data) && $data[$k] !== null && $data[$k] !== '') $rental->{$k} = round(max(0, (float) $data[$k]), 2);
            }
            if (array_key_exists('deposit_kept', $data) && $data['deposit_kept'] !== null && $data['deposit_kept'] !== '') {
                $rental->deposit_kept = round(min((float) $rental->deposit, max(0, (float) $data['deposit_kept'])), 2);
            }
            if (array_key_exists('return_note', $data)) $rental->return_note = $data['return_note'] ? mb_substr((string) $data['return_note'], 0, 5000) : null;
            if (!empty($data['paid']) && !$rental->paid_at) $rental->paid_at = now();

            $still_out = $rental->items()->get()->sum(fn ($i) => $i->outstanding);
            if ($still_out === 0) {
                $rental->status = Rental::RETURNED;
                $rental->returned_at = now();
                $rental->deposit_returned = (bool) ($data['deposit_returned'] ?? true);
            }
            $rental->save();
            return $rental->fresh(['items', 'warehouse', 'user:id,name,surname']);
        });
    }

    /**
     * Gear life: age, the end of its lifespan ("retire by"), the next safety check.
     * Warnings: retire_due when the lifespan ends within `shop.rental_retire_warn_days`
     * (or is over); inspection_due when the interval since the last check (or the
     * purchase) has passed.
     */
    public static function lifecycle(RentalGear $g, $last_inspection = null): array
    {
        $today = now()->startOfDay();
        $bought = $g->purchased_at ? Carbon::parse($g->purchased_at)->startOfDay() : null;
        $retire_at = ($bought && $g->lifespan_years) ? $bought->copy()->addYears((int) $g->lifespan_years) : null;
        $last = $last_inspection ? Carbon::parse($last_inspection->inspected_at)->startOfDay() : null;
        $next = $g->inspect_every_days ? (($last ?: $bought ?: null)?->copy()->addDays((int) $g->inspect_every_days)) : null;
        if ($g->inspect_every_days && !$last && !$bought) $next = $today->copy();   // never checked

        return [
            'age_years' => $bought ? round($bought->diffInDays($today) / 365.25, 1) : null,
            'retire_at' => $retire_at?->toDateString(),
            'retire_due' => $retire_at ? $retire_at->lte($today->copy()->addDays((int) config('shop.rental_retire_warn_days', 60))) : false,
            'last_inspection' => $last_inspection ? [
                'inspected_at' => $last->toDateString(), 'result' => $last_inspection->result, 'note' => $last_inspection->note,
            ] : null,
            'inspection_due_at' => $next?->toDateString(),
            'inspection_due' => $next ? $next->lte($today) : false,
        ];
    }

    /**
     * Record a safety check. `retired` pieces leave that warehouse's stock (not below
     * what rentals hold from now on), `repair` is a note for staff.
     * @throws ValidationException
     */
    public static function add_inspection(RentalGear $g, array $data, ?User $by): \App\Models\Shop\Rental\RentalGearInspection
    {
        return DB::transaction(function () use ($g, $data, $by) {
            $pieces = max(0, (int) ($data['pieces'] ?? 0));
            $wh = !empty($data['rental_warehouse_id']) ? (int) $data['rental_warehouse_id'] : null;
            if ($data['result'] === 'retired' && $pieces > 0) {
                if (!$wh) throw ValidationException::withMessages(['rental_warehouse_id' => ['Choose the warehouse the retired pieces leave.']]);
                $row = DB::table('rental_warehouse_gear')->where('rental_warehouse_id', $wh)->where('rental_gear_id', $g->id)->lockForUpdate()->first();
                $qty = (int) optional($row)->quantity;
                $held = self::rented_map($wh)[$g->id] ?? 0;
                if ($pieces > $qty - $held) {
                    throw ValidationException::withMessages(['pieces' => ['Only ' . max(0, $qty - $held) . ' pieces are on the shelf in this warehouse (the rest are on rentals).']]);
                }
                DB::table('rental_warehouse_gear')->where('id', $row->id)->update(['quantity' => $qty - $pieces, 'updated_at' => now()]);
            }
            return $g->inspections()->create([
                'rental_warehouse_id' => $wh,
                'inspected_at' => $data['inspected_at'] ?? now()->toDateString(),
                'result' => $data['result'],
                'pieces' => $pieces,
                'note' => $data['note'] ?? null,
                'user_id' => $by?->id,
            ]);
        });
    }

    /**
     * Earnings and use per gear over the last $days days (cancelled rentals don't count):
     * rentals started in the window, pieces, piece-days on rental inside the window,
     * revenue (line totals of rentals started in the window) and utilisation =
     * piece-days / (pieces owned × days).
     */
    public static function gear_stats(int $days = 90): array
    {
        $days = max(1, min(730, $days));
        $to = now();
        $from = $to->copy()->subDays($days);

        $rows = RentalItem::query()->join('rentals', 'rentals.id', '=', 'rental_items.rental_id')
            ->where('rentals.status', '!=', Rental::CANCELLED)
            ->whereNotNull('rental_items.rental_gear_id')
            ->where('rentals.start_at', '<=', $to)
            ->where(fn ($q) => $q->where('rentals.due_at', '>', $from)->orWhere('rentals.returned_at', '>', $from)->orWhere('rentals.status', Rental::ACTIVE))
            ->get(['rental_items.rental_gear_id', 'rental_items.quantity', 'rental_items.line_total', 'rentals.id as rental_id',
                'rentals.start_at', 'rentals.due_at', 'rentals.returned_at', 'rentals.status']);

        $owned = DB::table('rental_warehouse_gear')->groupBy('rental_gear_id')->selectRaw('rental_gear_id, SUM(quantity) as q')->pluck('q', 'rental_gear_id');
        $gear = RentalGear::orderBy('sort_order')->orderBy('us_name')->get(['id', 'us_name', 'category']);

        $stats = [];
        foreach ($gear as $g) $stats[$g->id] = ['gear_id' => $g->id, 'name' => $g->us_name, 'category' => $g->category,
            'owned' => (int) ($owned[$g->id] ?? 0), 'rentals' => 0, 'pieces' => 0, 'piece_days' => 0.0, 'revenue' => 0.0];

        $rentals_seen = [];
        foreach ($rows as $r) {
            if (!isset($stats[$r->rental_gear_id])) continue;
            $start = Carbon::parse($r->start_at);
            $due = Carbon::parse($r->due_at);
            $end = $r->returned_at ? Carbon::parse($r->returned_at) : (($r->status === Rental::ACTIVE && $due->lt($to)) ? $to->copy() : $due);
            $a = $start->gt($from) ? $start : $from;
            $b = $end->lt($to) ? $end : $to;
            if ($b->gt($a)) $stats[$r->rental_gear_id]['piece_days'] += $a->diffInMinutes($b) / 1440 * (int) $r->quantity;
            if ($start->gte($from)) {
                $stats[$r->rental_gear_id]['revenue'] += (float) $r->line_total;
                $stats[$r->rental_gear_id]['pieces'] += (int) $r->quantity;
                if (!isset($rentals_seen[$r->rental_gear_id][$r->rental_id])) {
                    $rentals_seen[$r->rental_gear_id][$r->rental_id] = true;
                    $stats[$r->rental_gear_id]['rentals']++;
                }
            }
        }

        $out = array_map(function ($s) use ($days) {
            $s['piece_days'] = round($s['piece_days'], 1);
            $s['revenue'] = round($s['revenue'], 2);
            $s['utilization'] = $s['owned'] > 0 ? round(min(100, $s['piece_days'] / ($s['owned'] * $days) * 100), 1) : null;
            $s['revenue_per_piece'] = $s['owned'] > 0 ? round($s['revenue'] / $s['owned'], 2) : null;
            return $s;
        }, array_values($stats));
        usort($out, fn ($a, $b) => $b['revenue'] <=> $a['revenue'] ?: strcmp($a['name'], $b['name']));

        return ['days' => $days, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'currency' => self::CURRENCY, 'gear' => $out,
            'totals' => ['revenue' => round(array_sum(array_column($out, 'revenue')), 2), 'rentals' => Rental::where('status', '!=', Rental::CANCELLED)->whereBetween('start_at', [$from, $to])->count()]];
    }

    /**
     * Past renters for "rent again": by personal no. / phone / name / e-mail, one row
     * per person (personal no., else phone) with the latest rental, how often they
     * rented and how often they were late.
     */
    public static function search_renters(string $q): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) return [];
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';

        $rentals = Rental::with('items:id,rental_id,rental_gear_id,gear_name,quantity')
            ->where(fn ($w) => $w->where('id_number', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like)
                ->orWhere('name', 'like', $like)->orWhere('surname', 'like', $like)
                ->orWhereRaw("CONCAT(name, ' ', surname) LIKE ?", [$like]))
            ->orderByDesc('start_at')->limit(200)->get();

        return $rentals->groupBy(fn ($r) => $r->id_number ? 'id:' . mb_strtolower(trim($r->id_number)) : 'ph:' . preg_replace('/\D+/', '', (string) $r->phone))
            ->map(function ($group) {
                $last = $group->first();
                return [
                    'last_rental_id' => $last->id,
                    'name' => $last->name, 'surname' => $last->surname, 'phone' => $last->phone, 'email' => $last->email,
                    'id_number' => $last->id_number, 'lang' => $last->lang, 'user_id' => $last->user_id,
                    'last_start_at' => optional($last->start_at)->toDateTimeString(),
                    'rentals' => $group->count(),
                    'late' => $group->filter(fn ($r) => $r->returned_at && $r->due_at && $r->returned_at->gt($r->due_at->copy()->addMinutes((int) config('shop.rental_late_grace_minutes', 60))))->count(),
                    'lost_or_damaged' => $group->filter(fn ($r) => (float) $r->damage_charge > 0 || $r->items->sum('lost_quantity') > 0)->count(),
                    'last_items' => $last->items->filter(fn ($i) => $i->rental_gear_id)->map(fn ($i) => ['gear_id' => $i->rental_gear_id, 'gear_name' => $i->gear_name, 'quantity' => $i->quantity])->values(),
                ];
            })->values()->take(10)->all();
    }

    /** Dashboard numbers */
    public static function summary(): array
    {
        $now = now();
        $active = Rental::active();
        $month_start = $now->copy()->startOfMonth();

        return [
            'active' => (clone $active)->count(),
            'overdue' => (clone $active)->where('due_at', '<', $now)->count(),
            'due_today' => (clone $active)->whereBetween('due_at', [$now->copy()->startOfDay(), $now->copy()->endOfDay()])->count(),
            'unpaid' => (clone $active)->whereNull('paid_at')->count(),
            'pieces_out' => (int) array_sum(self::out_now_map()),
            'starting_today' => (clone $active)->whereBetween('start_at', [$now->copy()->startOfDay(), $now->copy()->endOfDay()])->where('start_at', '>', $now)->count(),
            'pieces_total' => (int) DB::table('rental_warehouse_gear')->sum('quantity'),
            'returned_month' => Rental::where('status', Rental::RETURNED)->where('returned_at', '>=', $month_start)->count(),
            'revenue_month' => round((float) Rental::where('status', '!=', Rental::CANCELLED)->where('start_at', '>=', $month_start)->sum(DB::raw('total + late_fee + damage_charge')), 2),
            'gear_attention' => self::gear_attention_count(),
            'currency' => self::CURRENCY,
        ];
    }

    /** gear kinds that need a safety check or are near the end of their lifespan */
    public static function gear_attention_count(): int
    {
        $gear = RentalGear::where(fn ($q) => $q->whereNotNull('inspect_every_days')->orWhere(fn ($w) => $w->whereNotNull('purchased_at')->whereNotNull('lifespan_years')))->get();
        if ($gear->isEmpty()) return 0;
        $last = \App\Models\Shop\Rental\RentalGearInspection::whereIn('rental_gear_id', $gear->pluck('id'))->orderByDesc('inspected_at')->orderByDesc('id')->get()->unique('rental_gear_id')->keyBy('rental_gear_id');
        return $gear->filter(function ($g) use ($last) {
            $l = self::lifecycle($g, $last->get($g->id));
            return $l['retire_due'] || $l['inspection_due'];
        })->count();
    }

    /**
     * Public price list for a shop service linked to gear rental
     * (services.link_type = 'gear_rental'; link_id = warehouse, null = the general one).
     * Only gear with `show_in_shop`, at least one price and stock in that warehouse;
     * no renter data and no availability / stock counts.
     */
    public static function public_price_list(?int $warehouse_id, string $lang): ?array
    {
        $warehouse = $warehouse_id ? RentalWarehouse::find($warehouse_id) : RentalWarehouse::general();
        if (!$warehouse) return null;

        $stock = self::stock_map($warehouse->id);

        $gear = RentalGear::with('prices')->where('show_in_shop', true)
            ->orderBy('sort_order')->orderBy('us_name')->get()
            ->filter(fn ($g) => $g->prices->isNotEmpty() && ($stock[$g->id] ?? 0) > 0);

        $periods = $gear->flatMap(fn ($g) => $g->prices->pluck('days'))->unique()->sort()->values();

        return [
            'type' => 'gear_rental',
            'currency' => self::CURRENCY,
            'periods' => $periods,
            'gear' => $gear->map(fn ($g) => [
                'id' => $g->id,
                'name' => $g->name_for($lang),
                'description' => $g->description_for($lang),
                'category' => $g->category,
                'deposit' => $g->deposit,
                'prices' => $g->prices->mapWithKeys(fn ($p) => [$p->days => $p->price]),
            ])->values(),
        ];
    }
}
