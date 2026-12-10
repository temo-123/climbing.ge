<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

use App\Models\Shop\Tour;
use App\Models\Shop\Tour_gear;

/**
 * Tour gear list (docs/FUNCTIONS_DOCS/shop/tour_gear.md).
 *
 * tour_gears is a shared catalogue: an item made for one tour can be picked for any
 * other tour (tour_gear_relations, with "required" + order per tour). The reservation
 * form shows the tour's list and lets the guest say which items they need to rent.
 */
class TourGearService
{
    const MAX_PER_TOUR = 50;

    /** One catalogue item as the admin / form / modals use it. */
    public static function item(Tour_gear $g, ?bool $required = null): array
    {
        $out = [
            'id' => $g->id,
            'us_name' => $g->us_name,
            'ka_name' => $g->ka_name,
            'us_description' => $g->us_description,
            'ka_description' => $g->ka_description,
            'rentable' => (bool) $g->rentable,
            // rent price per person per day (NULL = free / included in the tour)
            'rent_price' => $g->rent_price !== null ? round((float) $g->rent_price, 2) : null,
        ];
        if ($required !== null) $out['required'] = $required;
        return $out;
    }

    /** The tour's gear list, in order. */
    public static function tour_gear($tour_id): array
    {
        $tour = $tour_id instanceof Tour ? $tour_id : Tour::find($tour_id);
        if (!$tour) return [];
        return $tour->gears()->get()
            ->map(fn ($g) => self::item($g, (bool) $g->pivot->required))
            ->values()->all();
    }

    /** Whole catalogue + on how many tours each item is (admin Gear tab). */
    public static function catalog(): array
    {
        $counts = DB::table('tour_gear_relations')->select('tour_gear_id', DB::raw('COUNT(*) as n'))
            ->groupBy('tour_gear_id')->pluck('n', 'tour_gear_id');

        return Tour_gear::orderBy('us_name')->get()
            ->map(fn ($g) => self::item($g) + ['tours_count' => (int) ($counts[$g->id] ?? 0)])
            ->values()->all();
    }

    public static function save_item(array $data, ?Tour_gear $gear = null): Tour_gear
    {
        $gear = $gear ?: new Tour_gear();
        $gear->fill([
            'us_name' => trim($data['us_name']),
            'ka_name' => isset($data['ka_name']) && trim((string) $data['ka_name']) !== '' ? trim($data['ka_name']) : null,
            'us_description' => isset($data['us_description']) && trim((string) $data['us_description']) !== '' ? trim($data['us_description']) : null,
            'ka_description' => isset($data['ka_description']) && trim((string) $data['ka_description']) !== '' ? trim($data['ka_description']) : null,
            'rentable' => array_key_exists('rentable', $data) ? (bool) $data['rentable'] : true,
            'rent_price' => isset($data['rent_price']) && $data['rent_price'] !== '' && (float) $data['rent_price'] > 0 ? round((float) $data['rent_price'], 2) : null,
        ]);
        $gear->save();
        return $gear;
    }

    /**
     * Replace the tour's list: [['id' => gear id, 'required' => bool], …] in display order.
     * Unknown ids are skipped, duplicates count once.
     */
    public static function save_tour_gear(Tour $tour, array $items): array
    {
        $known = Tour_gear::whereIn('id', collect($items)->pluck('id')->map(fn ($v) => (int) $v))->pluck('id')->all();
        $sync = [];
        $order = 0;
        foreach ($items as $it) {
            $id = (int) ($it['id'] ?? 0);
            if (!in_array($id, $known, true) || isset($sync[$id])) continue;
            $sync[$id] = ['required' => !empty($it['required']), 'sort_order' => $order++];
        }
        $tour->gears()->sync($sync);
        return self::tour_gear($tour->id);
    }

    /**
     * Is the gear question answered? Every item of the tour's list must be "have" or
     * "need"; a tour without a list needs gear_choice own / rent.
     * @return array|null ['field' => 'gear.12' | 'gear' | 'gear_choice', 'message' => …]
     */
    public static function answer_problem(Tour $tour, array $data): ?array
    {
        $list = self::tour_gear($tour);
        if (!$list) {
            return in_array($data['gear_choice'] ?? null, ['own', 'rent'], true)
                ? null
                : ['field' => 'gear_choice', 'message' => 'Please tell us whether you have your own gear.'];
        }
        $answers = is_array($data['gear'] ?? null) ? $data['gear'] : [];
        foreach ($list as $g) {
            if (!in_array($answers[$g['id']] ?? null, ['have', 'need'], true)) {
                return ['field' => 'gear', 'message' => 'Please answer "I have it" or "I need it" for every item: ' . $g['us_name'] . '.'];
            }
        }
        return null;
    }

    /**
     * The guest's gear answer, kept with the reservation:
     *   gear_choice: own (has everything) / rent (needs everything) / partial
     *   gear_rent:   snapshot of the items they DON'T have [{id, us_name, ka_name, rentable, price}]
     *                — names and prices stay when an item is renamed, repriced or deleted later
     *   gear_price_total: rent of the rentable missing items for the group (gear_price), or null
     * Without a gear list: gear_choice own / rent as sent, no snapshot.
     */
    public static function answer_snapshot(?Tour $tour, array $data): array
    {
        $list = $tour ? self::tour_gear($tour) : [];
        if (!$list) {
            $choice = in_array($data['gear_choice'] ?? null, ['own', 'rent'], true) ? $data['gear_choice'] : null;
            return ['gear_choice' => $choice, 'gear_rent' => null, 'gear_price_total' => null];
        }
        $answers = is_array($data['gear'] ?? null) ? $data['gear'] : [];
        $need = collect($list)->filter(fn ($g) => ($answers[$g['id']] ?? null) === 'need')
            ->map(fn ($g) => ['id' => $g['id'], 'us_name' => $g['us_name'], 'ka_name' => $g['ka_name'], 'rentable' => $g['rentable'],
                // only gear we rent out has a price
                'price' => $g['rentable'] ? $g['rent_price'] : null])
            ->values()->all();

        $choice = !$need ? 'own' : (count($need) === count($list) ? 'rent' : 'partial');
        $persons = isset($data['persons']) ? (int) $data['persons'] : 0;
        $days = isset($data['days']) ? (int) $data['days'] : 0;
        return [
            'gear_choice' => $choice,
            'gear_rent' => $need ?: null,
            'gear_price_total' => $need ? self::gear_price($need, $persons, $days)['total'] : null,
        ];
    }

    /**
     * Rent of the missing gear: every priced item × persons × days (each person needs
     * their own piece, the price is per day). Same rule as gearPrice() in the shop form
     * (services/shop/tourPrice.js).
     * @return array ['per_person_day' => sum of item prices, 'total' => float|null (null = nothing priced)]
     */
    public static function gear_price(?array $snapshot, int $persons, int $days): array
    {
        $sum = collect($snapshot ?: [])
            ->filter(fn ($g) => !empty($g['rentable']) && isset($g['price']) && (float) $g['price'] > 0)
            ->sum(fn ($g) => (float) $g['price']);
        if ($sum <= 0) return ['per_person_day' => 0.0, 'total' => null];
        return ['per_person_day' => round($sum, 2), 'total' => round($sum * max($persons, 1) * max($days, 1), 2)];
    }

    /** The guest needs some or all of the gear (rent / partial). */
    public static function needs_gear($reservation): bool
    {
        return in_array($reservation->gear_choice ?? null, ['rent', 'partial'], true);
    }

    /**
     * "Gear to prepare" (admin home Tours card + left-menu badge, like open shop orders):
     * confirmed, upcoming, not completed reservations whose guest needs gear and that
     * nobody has marked "Gear prepared" yet.
     */
    public static function to_prepare_query()
    {
        return \App\Models\Shop\Tour_reservation::query()
            ->whereIn('gear_choice', ['rent', 'partial'])
            ->whereNull('gear_ready_at')
            ->whereNull('completed_at')
            ->whereNull('status')   // not cancelled / no-show / expired (TourTripService)
            ->where('verificate', 1)
            // check_in is "YYYY-MM-DD" (older rows "…THH:mm") — string compare against today works
            ->whereNotNull('check_in')->where('check_in', '>=', now()->toDateString());
    }

    /** "Ice axe, Boots, Gloves (not for rent)" in English (mails), or null. */
    public static function rent_names(?array $snapshot): ?string
    {
        if (!$snapshot) return null;
        return collect($snapshot)
            ->map(fn ($g) => ($g['us_name'] ?? '') . ((isset($g['rentable']) && !$g['rentable']) ? ' (not for rent)' : ''))
            ->filter()->implode(', ') ?: null;
    }
}
