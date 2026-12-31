<?php

namespace App\Services;

use App\Models\User;
use App\Models\User\User_tour;
use App\Models\Shop\Tour;
use App\Models\Shop\Tour_reservation;

/**
 * Manual (custom) tour reservations — docs/FUNCTIONS_DOCS/shop/tour_manual_reservations.md
 *
 * A guest booked outside the website (phone, WhatsApp, Facebook, walk-in…): staff add
 * the reservation in the panel so it shows in every table, calendar, capacity count,
 * trip sheet, fee and stat like a website reservation.
 *
 * Differences from the website form:
 *   - only name + phone or email are required; trip answers are optional (the guide may not know them yet)
 *   - any date (also past trips, to record them), capacity can be overridden
 *   - the price can be agreed by hand (price_manual) instead of the tour's price rules
 *   - "Confirmed" (default) = verified at once (verify_method = manual), otherwise it waits
 *     for the guest, who gets the normal confirmation mail when an email is given
 *   - mails are chosen: the guest only when "notify the guest" is on, the guide in charge always
 *   - never linked to an account by email (staff typed the address, the guest didn't confirm it)
 *   - source / source_note / created_by say where it came from and who added it
 */
class TourManualReservationService
{
    const SOURCES = ['phone', 'whatsapp', 'viber', 'messenger', 'instagram', 'email', 'walk_in', 'partner', 'other'];

    /** Tours this user may add reservations for: all with tour_reservation › add, else the ones they guide. */
    public static function allowed_tour_ids(User $user)
    {
        if (PermissionService::checkPermission('tour_reservation', 'add')) {
            return Tour::pluck('id');
        }
        // only tours they are a guide of (not ones where they once took a single reservation)
        return User_tour::where('user_id', $user->id)->pluck('tour_id');
    }

    public static function can_add(User $user, Tour $tour): bool
    {
        return PermissionService::checkPermission('tour_reservation', 'add')
            || (PermissionService::checkPermission('tour_guide', 'show') && TourGuideService::is_guide($tour->id, $user->id));
    }

    /** Staff with tour_reservation › edit; a guide only the manual reservations they added. */
    public static function can_edit(User $user, Tour_reservation $r): bool
    {
        if (PermissionService::checkPermission('tour_reservation', 'edit')) return true;
        return $r->source !== null && (int) $r->created_by === (int) $user->id
            && PermissionService::checkPermission('tour_guide', 'show');
    }

    /** The add form: tours (title + guides) this user may book. Prices / gear come from get_tour/get_tour_prices. */
    public static function form_data(User $user): array
    {
        $ids = self::allowed_tour_ids($user);
        $tours = Tour::with('us_tour:id,title', 'ka_tour:id,title')->whereIn('id', $ids)->orderBy('id', 'desc')->get();
        $admin = PermissionService::checkPermission('tour_reservation', 'add');
        return [
            'sources' => self::SOURCES,
            // guides may only put a reservation in their own charge
            'can_pick_guide' => $admin,
            'tours' => $tours->map(function ($t) {
                $guides = TourGuideService::relations($t->id)->map(function ($rel) {
                    $u = User::find($rel->user_id, ['id', 'name', 'surname']);
                    return $u ? ['id' => $u->id, 'name' => trim($u->name . ' ' . $u->surname), 'is_main' => (bool) $rel->is_main] : null;
                })->filter()->values();
                return [
                    'id' => $t->id,
                    'us_title' => optional($t->us_tour)->title ?: $t->url_title,
                    'ka_title' => optional($t->ka_tour)->title,
                    'published' => (int) $t->published === 1,
                    'guides' => $guides,
                ];
            })->values(),
        ];
    }

    public static function create(array $data, Tour $tour, User $by): Tour_reservation
    {
        $r = new Tour_reservation();
        $r->fill([
            'tour_id' => $tour->id,
            'tour_title' => optional($tour->us_tour)->title ?: (optional($tour->ka_tour)->title ?: $tour->url_title),
            'tour_title_ka' => optional($tour->ka_tour)->title ?: optional($tour->us_tour)->title,
            'source' => $data['source'],
            'created_by' => $by->id,
            'verificate' => 0,
        ]);
        self::fill($r, $data, $tour);
        $r->guide_id = self::guide_for($data, $tour, $by, $r);
        TourGuideService::apply_commission($r);
        TourTripService::save_within_capacity($r, $tour, !empty($data['ignore_capacity']) || $r->status !== null);

        $notify_guest = !empty($data['notify_guest']) && $r->email;
        if (!array_key_exists('confirmed', $data) || !empty($data['confirmed'])) {
            // the guide in charge (and the site address) always hear about it; the guest only when asked
            TourReservationService::verify($r, 'manual', ['client' => $notify_guest, 'staff' => true], false);
        } elseif ($notify_guest) {
            // not confirmed yet → the guest confirms by the normal mail link
            TourReservationService::send_verify_mail($r);
        }
        return $r->fresh();
    }

    /**
     * Edit any reservation's details (typos, other dates, group size, agreed price…).
     * The guide is changed with assign_guide (it has its own mails); a paid fee isn't touched.
     */
    public static function update(Tour_reservation $r, array $data): Tour_reservation
    {
        $tour = Tour::find($r->tour_id);
        if (array_key_exists('source', $data) && $r->source !== null) $r->source = $data['source'];
        self::fill($r, $data, $tour);
        TourGuideService::apply_commission($r);
        TourTripService::save_within_capacity($r, $tour, !empty($data['ignore_capacity']) || $r->status !== null);
        return $r->fresh();
    }

    /** Fields shared by create / update. */
    private static function fill(Tour_reservation $r, array $data, ?Tour $tour): void
    {
        $str = fn ($k, $max = 255) => isset($data[$k]) && trim((string) $data[$k]) !== '' ? mb_substr(trim((string) $data[$k]), 0, $max) : null;
        $days = (int) $data['days'];
        $persons = (int) $data['persons'];

        $r->fill([
            'name' => $str('name'),
            'email' => $str('email') ? strtolower($str('email')) : null,
            'phone' => $str('phone', 50),
            'country' => $str('country'),
            'city' => $str('city'),
            'check_in' => $data['check_in'],
            'days' => $days,
            'persons' => $persons,
            'tour_language' => in_array($data['tour_language'] ?? null, array_keys(TourReservationService::LANGUAGES), true) ? $data['tour_language'] : null,
            'lang' => ($data['lang'] ?? null) === 'ka' ? 'ka' : 'us',
            'text' => $str('text', 2000),
            'source_note' => $str('source_note'),
            'climbing_experience' => isset(TourReservationService::EXPERIENCE[$data['climbing_experience'] ?? '']) ? $data['climbing_experience'] : null,
            'transfer' => isset(TourReservationService::TRANSFERS[$data['transfer'] ?? '']) ? $data['transfer'] : null,
            'emergency_name' => $str('emergency_name', 120),
            'emergency_phone' => $str('emergency_phone', 50),
            'health_notes' => $str('health_notes', 1000),
        ]);
        $r->fill(self::gear_answer($tour, $data, $persons, $days));

        // price: agreed by hand, or the tour's rules for this duration + group size (+ transfer)
        $quote = $tour ? TourPriceService::quote($tour, $days, $persons, $r->transfer) : null;
        $manual = isset($data['price_total']) && $data['price_total'] !== '' && $data['price_total'] !== null;
        $r->price_manual = $manual;
        $r->price_total = $manual ? round((float) $data['price_total'], 2) : ($quote ? $quote['total'] : null);
        $r->price_currency = $quote ? $quote['currency'] : ($tour ? TourPriceService::currency($tour) : ($r->price_currency ?: TourPriceService::DEFAULT_CURRENCY));
        // same keys as a TourPriceService::quote() snapshot, so the price card, the mails and
        // the guest pages read it the same way; price_type 'manual' = agreed by hand
        $r->price_details = $manual
            ? [
                'manual' => true, 'price_type' => 'manual',
                'days' => $days, 'persons' => $persons,
                'total' => $r->price_total, 'currency' => $r->price_currency,
                'unit_price' => round($r->price_total / max($persons, 1), 2),
                'per_person' => round($r->price_total / max($persons, 1), 2),
                'rule_total' => $quote ? $quote['total'] : null,   // what the tour's prices would say
            ]
            : $quote;
    }

    /**
     * Gear: the answers staff know. With a list, only the items marked "need" count and
     * nothing answered = unknown (gear_choice NULL); without a list, own / rent or unknown.
     */
    private static function gear_answer(?Tour $tour, array $data, int $persons, int $days): array
    {
        $list = $tour ? TourGearService::tour_gear($tour) : [];
        $answers = is_array($data['gear'] ?? null) ? array_filter($data['gear'], fn ($v) => in_array($v, ['have', 'need'], true)) : [];
        if ($list && $answers) {
            return TourGearService::answer_snapshot($tour, ['gear' => $answers, 'persons' => $persons, 'days' => $days]);
        }
        if (!$list && in_array($data['gear_choice'] ?? null, ['own', 'rent'], true)) {
            return ['gear_choice' => $data['gear_choice'], 'gear_rent' => null, 'gear_price_total' => null];
        }
        return ['gear_choice' => null, 'gear_rent' => null, 'gear_price_total' => null];
    }

    /** Guide in charge: the chosen guide of the tour (staff), the guide themselves, or the usual pick. */
    private static function guide_for(array $data, Tour $tour, User $by, Tour_reservation $r): ?int
    {
        if (!PermissionService::checkPermission('tour_reservation', 'add')) {
            return $by->id;   // a guide adds a booking for themselves
        }
        $id = isset($data['guide_id']) ? (int) $data['guide_id'] : 0;
        if ($id && TourGuideService::is_guide($tour->id, $id)) return $id;
        return TourTripService::pick_guide($tour->id, $r->check_in, (int) $r->days);
    }
}
