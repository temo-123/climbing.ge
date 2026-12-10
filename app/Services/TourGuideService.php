<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

use App\Models\User;
use App\Models\User\User_tour;
use App\Models\Shop\Tour;
use App\Models\Shop\Tour_category;
use App\Models\Shop\Tour_reservation;
use App\Models\Shop\Tour_reservation_guide_change;

use App\Notifications\tour\ReservationGuideAssignedNotification;

/**
 * Tour guides — docs/FUNCTIONS_DOCS/shop/tour_guides.md
 *
 * - Every tour has up to 4 guides (user_tours); one of them is the GENERAL guide
 *   (is_main). The first guide added becomes general automatically.
 * - Every reservation has a guide in charge (tour_reservations.guide_id), always one of
 *   the tour's guides. New reservations go to the general guide.
 * - Switching (assign) is logged in tour_reservation_guide_changes and mailed to exactly
 *   two addresses: the new guide and info@ (send_switch_mails).
 */
class TourGuideService
{
    const MAX_GUIDES = 4;
    // climbing.ge fee when a reservation is with a guide who is NOT the tour's general guide
    const COMMISSION_PERCENT = 15;
    const PUBLIC_USER = ['users.id', 'users.name', 'users.surname', 'users.image'];

    /** Guide relations of a tour, general first, then in the order they were added. */
    public static function relations($tour_id)
    {
        $rels = User_tour::where('tour_id', $tour_id)->orderByDesc('is_main')->orderBy('id')->get();
        // self-heal: guides but nobody general (old data / manual edits) → the first one is
        if ($rels->isNotEmpty() && !$rels->first()->is_main) {
            $rels->first()->is_main = true;
            $rels->first()->save();
        }
        return $rels;
    }

    /** The general guide's user id (falls back to the first guide). */
    public static function main_guide_id($tour_id): ?int
    {
        $rel = self::relations($tour_id)->first();
        return $rel ? (int) $rel->user_id : null;
    }

    public static function is_guide($tour_id, $user_id): bool
    {
        return User_tour::where('tour_id', $tour_id)->where('user_id', $user_id)->exists();
    }

    /** Admin list: guides with contact + how many open reservations each has in charge. */
    public static function admin_guides(Tour $tour): array
    {
        $today = now()->toDateString();
        $open = Tour_reservation::where('tour_id', $tour->id)
            ->where(fn ($q) => $q->whereNull('check_in')->orWhere('check_in', '>=', $today))
            ->selectRaw('guide_id, COUNT(*) as n')->groupBy('guide_id')->pluck('n', 'guide_id');
        $total = Tour_reservation::where('tour_id', $tour->id)->selectRaw('guide_id, COUNT(*) as n')->groupBy('guide_id')->pluck('n', 'guide_id');

        return self::relations($tour->id)->map(function ($rel) use ($open, $total) {
            $u = User::find($rel->user_id, ['id', 'name', 'surname', 'image', 'email', 'phone_number']);
            if (!$u) return null;
            return [
                'relation_id' => $rel->id,
                'is_main' => (bool) $rel->is_main,
                'user' => $u->only(['id', 'name', 'surname', 'image', 'email', 'phone_number']),
                'open_reservations' => (int) ($open[$u->id] ?? 0),
                'all_reservations' => (int) ($total[$u->id] ?? 0),
            ];
        })->filter()->values()->all();
    }

    /**
     * Users who may be tour guides: `tour_guide › show` directly or via a role (Guide, Admin),
     * banned users excluded. Used for the "Add a guide" list and checked in add_guide().
     */
    public static function candidate_ids()
    {
        $perm = DB::table('permissions')->where('subject', 'tour_guide')->where('action', 'show')->value('id');
        if (!$perm) return collect();
        $via_role = DB::table('user_role')->join('role_permissions', 'role_permissions.role_id', '=', 'user_role.role_id')
            ->where('role_permissions.permission_id', $perm)->pluck('user_role.user_id');
        $direct = DB::table('user_permissions')->where('permission_id', $perm)->pluck('user_id');
        $banned = DB::table('user_role')->join('roles', 'roles.id', '=', 'user_role.role_id')->where('roles.slug', 'ban')->pluck('user_role.user_id');
        return $via_role->merge($direct)->unique()->diff($banned)->values();
    }

    /**
     * Everyone who guides a tour needs `tour_guide › show` to open the Guide page: gives the
     * Guide role to a user who has no such permission yet (banned users are left alone).
     */
    public static function ensure_guide_role($user_id): void
    {
        $user_id = (int) $user_id;
        if (!$user_id || self::candidate_ids()->contains($user_id)) return;
        $banned = DB::table('user_role')->join('roles', 'roles.id', '=', 'user_role.role_id')
            ->where('roles.slug', 'ban')->where('user_role.user_id', $user_id)->exists();
        $role = DB::table('roles')->where('slug', 'guide')->value('id');
        if ($banned || !$role || !User::where('id', $user_id)->exists()) return;
        DB::table('user_role')->insertOrIgnore(['user_id' => $user_id, 'role_id' => $role, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Tours a user may see on the Guide page: tours they guide + tours where they're in charge of a reservation. */
    public static function guide_tour_ids($user_id)
    {
        return User_tour::where('user_id', $user_id)->pluck('tour_id')
            ->merge(Tour_reservation::where('guide_id', $user_id)->distinct()->pluck('tour_id'))
            ->filter()->map(fn ($id) => (int) $id)->unique()->values();
    }

    public static function candidates(): array
    {
        return User::whereIn('id', self::candidate_ids())->orderBy('name')->get(['id', 'name', 'surname', 'image', 'email'])
            ->map(fn ($u) => $u->only(['id', 'name', 'surname', 'image', 'email']))->all();
    }

    /** @return string|null error */
    public static function add_guide(Tour $tour, $user_id, bool $check_permission = true): ?string
    {
        if (!User::where('id', $user_id)->exists()) return 'User not found.';
        if ($check_permission && !self::candidate_ids()->contains((int) $user_id)) return 'Only users with the Guide role (tour_guide permission) can be tour guides.';
        if (self::is_guide($tour->id, $user_id)) return 'This user is already a guide for this tour.';
        if (User_tour::where('tour_id', $tour->id)->count() >= self::MAX_GUIDES) return 'Maximum ' . self::MAX_GUIDES . ' guides allowed per tour.';

        $first = !User_tour::where('tour_id', $tour->id)->exists();
        User_tour::create(['tour_id' => $tour->id, 'user_id' => $user_id, 'is_main' => $first]);
        // a tour's creator is added without the check → give them the Guide role, or
        // they could not open their Guide page
        self::ensure_guide_role($user_id);

        // the tour had no guide → its reservations had nobody in charge
        if ($first) {
            Tour_reservation::where('tour_id', $tour->id)->whereNull('guide_id')->update(['guide_id' => $user_id]);
        }
        return null;
    }

    /** Make a guide the tour's general guide. */
    public static function set_main(Tour $tour, $user_id): ?string
    {
        if (!self::is_guide($tour->id, $user_id)) return 'This user is not a guide of this tour.';
        DB::transaction(function () use ($tour, $user_id) {
            User_tour::where('tour_id', $tour->id)->update(['is_main' => false]);
            User_tour::where('tour_id', $tour->id)->where('user_id', $user_id)->update(['is_main' => true]);
        });
        return null;
    }

    /**
     * Remove a guide. A general guide hands over to the next guide; the removed guide's
     * open reservations move to the (new) general guide, with the usual mails.
     * @return array ['error' => ?string, 'moved' => int]
     */
    public static function remove_guide(Tour $tour, $user_id, ?User $by = null): array
    {
        $rel = User_tour::where('tour_id', $tour->id)->where('user_id', $user_id)->first();
        if (!$rel) return ['error' => 'This user is not a guide of this tour.', 'moved' => 0];

        $was_main = (bool) $rel->is_main;
        $rel->delete();

        if ($was_main) {
            $next = User_tour::where('tour_id', $tour->id)->orderBy('id')->first();
            if ($next) { $next->is_main = true; $next->save(); }
        }

        $new_id = self::main_guide_id($tour->id);
        $moved = 0;
        foreach (self::open_reservations_of($tour->id, $user_id) as $r) {
            if ($new_id) {
                self::assign($r, $new_id, $by, 'guide_removed', null, true);
            } else {
                $r->guide_id = null; $r->save(); // no guide left
            }
            $moved++;
        }
        // finished / past ones keep the history but point to nobody who is still a guide
        Tour_reservation::where('tour_id', $tour->id)->where('guide_id', $user_id)->update(['guide_id' => $new_id]);

        return ['error' => null, 'moved' => $moved];
    }

    /**
     * Guide page (/guide_page): my tours (general or helper), reservations in my charge
     * (upcoming + last 60 days), fees I owe, numbers for the cards.
     */
    public static function guide_panel(User $user): array
    {
        $rels = User_tour::where('user_id', $user->id)->get()->keyBy('tour_id');
        // also tours where I only have reservations in charge (not in the tour's guide list)
        $ids = self::guide_tour_ids($user->id);
        $today_ymd = now()->toDateString();
        // tours table columns: category, how many guides, my upcoming trips per tour
        $categories = Tour_category::get(['id', 'us_name', 'ka_name'])->keyBy('id');
        $guide_counts = User_tour::whereIn('tour_id', $ids)->selectRaw('tour_id, COUNT(*) as n')->groupBy('tour_id')->pluck('n', 'tour_id');
        $my_upcoming = Tour_reservation::where('guide_id', $user->id)->whereIn('tour_id', $ids)->where('check_in', '>=', $today_ymd)
            ->selectRaw('tour_id, COUNT(*) as n')->groupBy('tour_id')->pluck('n', 'tour_id');
        // my results per tour (reservations in my charge, not cancelled / no-show / expired):
        // bookings, guests (confirmed), trips done, next trip, money this year, guest ratings
        $year = now()->year;
        $mine = Tour_reservation::where('guide_id', $user->id)->whereIn('tour_id', $ids)->whereNull('status')
            ->get(['id', 'tour_id', 'check_in', 'persons', 'verificate', 'completed_at', 'price_total', 'gear_price_total', 'price_currency']);
        $ratings = DB::table('tour_reviews as v')->join('tour_reservations as r', 'r.id', '=', 'v.reservation_id')
            ->where('r.guide_id', $user->id)->whereIn('v.tour_id', $ids)
            ->get(['v.tour_id', 'v.rating', 'v.guide_rating']);
        $per_tour = $mine->groupBy('tour_id')->map(function ($list) use ($today_ymd, $year) {
            $confirmed = $list->filter(fn ($r) => (int) $r->verificate === 1);
            $this_year = $confirmed->filter(fn ($r) => $r->check_in && substr((string) $r->check_in, 0, 4) == $year);
            $next = $list->filter(fn ($r) => $r->check_in && substr((string) $r->check_in, 0, 10) >= $today_ymd)->min(fn ($r) => substr((string) $r->check_in, 0, 10));
            return [
                'bookings' => $list->count(),
                'guests' => (int) $confirmed->sum('persons'),
                'done' => $list->whereNotNull('completed_at')->count(),
                'next_trip' => $next,
                'revenue_year' => round($this_year->sum(fn ($r) => (float) TourReservationService::amount($r->price_total, $r->gear_price_total)), 2),
                'currency' => optional($list->first())->price_currency ?: TourPriceService::DEFAULT_CURRENCY,
            ];
        });
        $rating_of = fn ($rows) => $rows->count() ? round($rows->avg('rating'), 1) : null;
        $tours = Tour::with('us_tour:id,title', 'ka_tour:id,title')->whereIn('id', $ids)->get()->map(fn ($t) => [
            'stats' => ($per_tour[$t->id] ?? ['bookings' => 0, 'guests' => 0, 'done' => 0, 'next_trip' => null, 'revenue_year' => 0, 'currency' => TourPriceService::currency($t)])
                + ['rating' => $rating_of($ratings->where('tour_id', $t->id)), 'reviews' => $ratings->where('tour_id', $t->id)->count()],
            'category' => ($c = $categories->get($t->category_id)) ? ['us' => $c->us_name, 'ka' => $c->ka_name] : null,
            'guides_count' => (int) ($guide_counts[$t->id] ?? 0),
            'my_upcoming' => (int) ($my_upcoming[$t->id] ?? 0),
            'id' => $t->id,
            'url_title' => $t->url_title,
            'us_title' => optional($t->us_tour)->title ?: $t->url_title,
            'ka_title' => optional($t->ka_tour)->title ?: (optional($t->us_tour)->title ?: $t->url_title),
            'published' => (int) $t->published,
            'is_main' => (bool) optional($rels->get($t->id))->is_main,
            'in_charge_only' => !$rels->has($t->id),
            'public_url' => rtrim(config('app.app_ssh') . config('app.shop_url'), '/') . '/tour/' . $t->url_title,
        ])->values();

        $titles = $tours->mapWithKeys(fn ($t) => [$t['id'] => ['us' => $t['us_title'], 'ka' => $t['ka_title']]]);
        $reservations = self::guide_reservations($user->id, null, $titles);

        $owed = Tour_reservation::where('guide_id', $user->id)->whereNotNull('commission_percent')->whereNull('commission_paid_at')->get(['commission_amount', 'price_currency']);
        return [
            'tours' => $tours,
            'reservations' => $reservations,
            'stats' => [
                'tours' => $tours->count(),
                'general_of' => $tours->where('is_main', true)->count(),
                'upcoming' => $reservations->where('upcoming', true)->count(),
                'upcoming_confirmed' => $reservations->where('upcoming', true)->where('verified', true)->count(),
                'fees_owed_count' => $owed->count(),
                'fees_owed' => $owed->groupBy(fn ($r) => $r->price_currency ?: 'EUR')->map(fn ($g) => round($g->sum('commission_amount'), 2)),
                // my results (cards above the tours table)
                'done' => $mine->whereNotNull('completed_at')->count(),
                'guests_year' => (int) $mine->filter(fn ($r) => (int) $r->verificate === 1 && $r->check_in && substr((string) $r->check_in, 0, 4) == $year)->sum('persons'),
                'guests_all' => (int) $mine->filter(fn ($r) => (int) $r->verificate === 1)->sum('persons'),
                'revenue_year' => $mine->filter(fn ($r) => (int) $r->verificate === 1 && $r->check_in && substr((string) $r->check_in, 0, 4) == $year)
                    ->groupBy(fn ($r) => $r->price_currency ?: TourPriceService::DEFAULT_CURRENCY)
                    ->map(fn ($g) => round($g->sum(fn ($r) => (float) TourReservationService::amount($r->price_total, $r->gear_price_total)), 2)),
                'unpriced_year' => $mine->filter(fn ($r) => (int) $r->verificate === 1 && $r->price_total === null && $r->check_in && substr((string) $r->check_in, 0, 4) == $year)->count(),
                'rating' => $rating_of($ratings),
                'guide_rating' => $ratings->whereNotNull('guide_rating')->count() ? round($ratings->whereNotNull('guide_rating')->avg('guide_rating'), 1) : null,
                'reviews' => $ratings->count(),
            ],
        ];
    }

    /**
     * Left-menu badge on "Guide page" (services/menuBadges.js): upcoming reservations in my
     * charge that still happen (not cancelled / no-show / expired, not completed).
     * soon = the trip starts within 7 days (urgent: time to prepare), later = the rest.
     */
    public static function guide_badge($user_id): array
    {
        $today = now()->toDateString();
        $week = now()->addDays(7)->toDateString();
        $rows = Tour_reservation::where('guide_id', $user_id)->whereNull('status')->whereNull('completed_at')
            ->whereNotNull('check_in')->where('check_in', '>=', $today)
            ->pluck('check_in');
        $soon = $rows->filter(fn ($d) => substr((string) $d, 0, 10) <= $week)->count();
        return ['soon' => $soon, 'later' => $rows->count() - $soon];
    }

    /**
     * Reservations in a guide's charge for the Guide page and the tour details modal: only
     * dated ones from the last 60 days on (old rows from before the date field are left out).
     * All guest data (contacts, message, trip answers) is shown, also before the guest confirms.
     */
    public static function guide_reservations($user_id, $tour_id = null, $titles = null)
    {
        $since = now()->subDays(60)->toDateString();
        $today = now()->toDateString();
        return Tour_reservation::where('guide_id', $user_id)
            ->when($tour_id, fn ($q) => $q->where('tour_id', $tour_id))
            ->whereNotNull('check_in')->where('check_in', '>=', $since)
            ->orderBy('check_in')->get()
            ->map(fn ($r) => [
                'id' => $r->id, 'tour_id' => $r->tour_id, 'tour' => $titles[$r->tour_id] ?? null,
                'name' => $r->name, 'email' => $r->email, 'phone' => $r->phone,
                'check_in' => $r->check_in, 'days' => $r->days, 'persons' => $r->persons, 'tour_language' => $r->tour_language,
                'price_total' => $r->price_total, 'price_currency' => $r->price_currency,
                'verified' => (int) $r->verificate === 1, 'completed' => (bool) $r->completed_at,
                'verificate' => (int) $r->verificate === 1 ? 1 : 0, 'verified_at' => $r->verified_at, 'verify_method' => $r->verify_method,
                'verify_sent_at' => $r->verify_sent_at, 'verify_sent_count' => $r->verify_sent_count, 'created_at' => $r->created_at,
                'source' => $r->source, 'created_by' => $r->created_by,
                'commission_amount' => $r->commission_amount, 'commission_percent' => $r->commission_percent, 'commission_paid' => (bool) $r->commission_paid_at,
                'upcoming' => $r->check_in >= $today,
                // trip answers (tour_gear.md) + message: the guide needs them to prepare
                'climbing_experience' => $r->climbing_experience,
                'gear_choice' => $r->gear_choice,
                'gear_rent' => $r->gear_rent,
                'gear_price_total' => $r->gear_price_total,
                'gear_ready_at' => $r->gear_ready_at,
                'transfer' => $r->transfer,
                'country' => $r->country,
                'city' => $r->city,
                'text' => $r->text,
            ])->values();
    }

    /**
     * "My tours reservations" → reservation details modal for guides (no admin permission
     * needed). Read-only, whitelisted fields: everything about the reservation — contacts,
     * message, trip answers — also before the guest confirmed.
     */
    public static function guide_reservation_details(Tour_reservation $r, ?User $me = null): array
    {
        $tour = Tour::with('us_tour:id,title,location,duration', 'ka_tour:id,title,location,duration')->find($r->tour_id);
        $verified = (int) $r->verificate === 1;

        return [
            'id' => $r->id,
            'tour_id' => $r->tour_id,
            'tour_title' => $r->tour_title,
            'tour_title_ka' => $r->tour_title_ka,
            'check_in' => $r->check_in,
            'days' => $r->days,
            'persons' => $r->persons,
            'tour_language' => $r->tour_language,
            'price_total' => $r->price_total,
            'price_currency' => $r->price_currency,
            'price_details' => $r->price_details,
            'created_at' => $r->created_at,
            'verified' => $verified,
            // same names as the admin details, so one modal shows both (TourReservationDetailsModal)
            'verificate' => $verified ? 1 : 0,
            'verified_at' => $r->verified_at,
            'verify_method' => $r->verify_method,
            'verify_sent_at' => $r->verify_sent_at,
            'verify_sent_count' => $r->verify_sent_count,
            // manual reservations (TourManualReservationService): where it came from, who added it
            'source' => $r->source,
            'source_note' => $r->source_note,
            'created_by' => $r->created_by,
            'created_by_name' => $r->created_by ? TourGuideService::user_name($r->created_by) : null,
            'price_manual' => (bool) $r->price_manual,
            // trip details from the form — not private, the guide needs them to prepare
            'climbing_experience' => $r->climbing_experience,
            'gear_choice' => $r->gear_choice,
            'gear_rent' => $r->gear_rent,
            'gear_price_total' => $r->gear_price_total,
            'gear_ready_at' => $r->gear_ready_at,
            'transfer' => $r->transfer,
            'tour_gear' => TourGearService::tour_gear($tour),
            'completed_at' => $r->completed_at,
            'commission_percent' => $r->commission_percent,
            'commission_amount' => $r->commission_amount,
            'commission_paid_at' => $r->commission_paid_at,
            'name' => $r->name,
            'email' => $r->email,
            'phone' => $r->phone,
            'country' => $r->country,
            'city' => $r->city,
            'text' => $r->text,
            'is_mine' => $me && (int) $r->guide_id === (int) $me->id,
            // a guide edits the manual reservations they added (TourManualReservationService)
            'can_edit' => $me && TourManualReservationService::can_edit($me, $r),
            'guide' => self::contact($r->guide_id),
            'tour' => $tour ? [
                'id' => $tour->id,
                'published' => (int) $tour->published === 1,
                'us_title' => optional($tour->us_tour)->title ?: $tour->url_title,
                'ka_title' => optional($tour->ka_tour)->title ?: (optional($tour->us_tour)->title ?: $tour->url_title),
                'us_location' => optional($tour->us_tour)->location,
                'ka_location' => optional($tour->ka_tour)->location,
                'us_duration' => optional($tour->us_tour)->duration,
                'ka_duration' => optional($tour->ka_tour)->duration,
                'min_price' => $tour->min_price,
                'public_url' => (int) $tour->published === 1 ? rtrim(config('app.app_ssh') . config('app.shop_url'), '/') . '/tour/' . $tour->url_title : null,
            ] : null,
            'tour_guides' => self::relations($r->tour_id)->map(function ($rel) {
                $c = self::contact($rel->user_id);
                return $c ? $c + ['is_main' => (bool) $rel->is_main] : null;
            })->filter()->values(),
            'guide_history' => self::history($r),
        ] + TourReservationService::trip_tool_data($r);
    }

    /** May this user see this reservation as a guide? Only the guide in charge of it. */
    public static function can_see_reservation(Tour_reservation $r, $user_id): bool
    {
        return (int) $r->guide_id === (int) $user_id;
    }

    /**
     * Guide page → tour details modal: everything a guide needs to know about a tour they
     * guide (texts in both languages, schedule, prices, co-guides, photos, the reservations
     * of this tour in my charge), also for unpublished tours that have no public page. Read-only.
     */
    public static function guide_tour(Tour $tour, ?User $me = null): array
    {
        $locale = fn ($l) => $l ? $l->only(['title', 'short_description', 'text', 'duration', 'location']) : null;
        $category = Tour_category::find($tour->category_id, ['id', 'us_name', 'ka_name']);

        $guides = self::relations($tour->id)->map(function ($rel) {
            $u = User::find($rel->user_id, ['id', 'name', 'surname', 'image', 'email', 'phone_number']);
            return $u ? ['is_main' => (bool) $rel->is_main, 'user' => $u->only(['id', 'name', 'surname', 'image', 'email', 'phone_number'])] : null;
        })->filter()->values();

        return [
            'id' => $tour->id,
            'url_title' => $tour->url_title,
            'published' => (int) $tour->published,
            'category' => $category ? ['us' => $category->us_name, 'ka' => $category->ka_name] : null,
            'us' => $locale($tour->us_tour),
            'ka' => $locale($tour->ka_tour),
            'images' => $tour->tour_images->pluck('image')->values(),
            'schedule' => TourScheduleService::public_schedule($tour),
            'summary' => TourScheduleService::summary($tour),
            'currency' => TourPriceService::currency($tour),
            'prices' => TourPriceService::rules($tour->id)->values(),
            // gear list with rent prices (TourGearService, tour_gear.md#gear-prices)
            'gear' => TourGearService::tour_gear($tour),
            'guides' => $guides,
            'my_reservations' => $me ? self::guide_reservations($me->id, $tour->id) : [],
            'public_url' => (int) $tour->published === 1 ? rtrim(config('app.app_ssh') . config('app.shop_url'), '/') . '/tour/' . $tour->url_title : null,
        ];
    }

    /** A user is being deleted: leave every tour they guide (see User::booted). */
    public static function release_user(User $user): void
    {
        $tour_ids = User_tour::where('user_id', $user->id)->pluck('tour_id');
        foreach (Tour::whereIn('id', $tour_ids)->get() as $tour) {
            try {
                self::remove_guide($tour, $user->id, auth('sanctum')->user() ?: null);
            } catch (\Throwable $e) {
                Log::warning('Tour guide release failed', ['tour_id' => $tour->id, 'user_id' => $user->id, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Hand the tour over: $user_id becomes the general guide, and (optionally) every open
     * reservation of the previous general guide moves to them.
     */
    public static function handover(Tour $tour, $user_id, bool $move_reservations, bool $notify_clients, ?User $by = null): array
    {
        if (!self::is_guide($tour->id, $user_id)) return ['error' => 'This user is not a guide of this tour.', 'moved' => 0];
        $old = self::main_guide_id($tour->id);
        self::set_main($tour, $user_id);

        $moved = 0;
        if ($move_reservations && $old && (int) $old !== (int) $user_id) {
            foreach (self::open_reservations_of($tour->id, $old) as $r) {
                self::assign($r, $user_id, $by, 'handover', null, $notify_clients);
                $moved++;
            }
        }
        return ['error' => null, 'moved' => $moved];
    }

    /** Reservations of a tour that are still ahead (or without a date) and in $user_id's charge. */
    public static function open_reservations_of($tour_id, $user_id)
    {
        return Tour_reservation::where('tour_id', $tour_id)->where('guide_id', $user_id)
            ->where(fn ($q) => $q->whereNull('check_in')->orWhere('check_in', '>=', now()->toDateString()))
            ->get();
    }

    /**
     * Switch the guide in charge of one reservation (must be a guide of its tour).
     * @return string|null error
     */
    public static function assign(Tour_reservation $r, $user_id, ?User $by = null, string $reason = 'manual', ?string $note = null, bool $notify_client = true): ?string
    {
        if (!self::is_guide($r->tour_id, $user_id)) return 'This user is not a guide of this tour.';
        $from = $r->guide_id ? (int) $r->guide_id : null;
        if ($from === (int) $user_id) return null; // nothing to do

        $r->guide_id = (int) $user_id;
        self::apply_commission($r);
        $r->save();

        Tour_reservation_guide_change::create([
            'reservation_id' => $r->id,
            'from_user_id' => $from,
            'to_user_id' => (int) $user_id,
            'changed_by' => $by ? $by->id : null,
            'reason' => $reason,
            'note' => $note ? mb_substr($note, 0, 500) : null,
        ]);

        self::send_switch_mails($r->fresh(), $from, (int) $user_id, $by, $note, $notify_client);
        return null;
    }

    /**
     * Fee snapshot: 15 % of the total (tour price + gear rent, TourReservationService::amount) when the guide in charge is not the general guide,
     * cleared when the reservation is (back) with the general guide. A paid fee is never touched.
     * Called on every switch (manual / handover / guide removed).
     */
    public static function apply_commission(Tour_reservation $r): void
    {
        if ($r->commission_paid_at) return;
        $main = self::main_guide_id($r->tour_id);
        if ($r->guide_id && $main && (int) $r->guide_id !== (int) $main) {
            $r->commission_percent = self::COMMISSION_PERCENT;
            $amount = TourReservationService::amount($r->price_total, $r->gear_price_total);
            $r->commission_amount = $amount !== null ? round($amount * self::COMMISSION_PERCENT / 100, 2) : null;
        } else {
            $r->commission_percent = null;
            $r->commission_amount = null;
        }
    }

    /** Admin: mark the tour completed / the fee paid (or undo). @return string|null error */
    public static function set_status(Tour_reservation $r, ?bool $completed, ?bool $paid, ?bool $gear_ready = null): ?string
    {
        if ($paid !== null && !$r->commission_percent) return 'This reservation has no fee.';
        if ($completed && $r->status) return 'This reservation is ' . str_replace('_', '-', $r->status) . ' — reopen it first.';
        if ($gear_ready !== null && !TourGearService::needs_gear($r)) return 'The guest has all the gear.';
        // "Gear prepared": takes the reservation out of the "Gear to prepare" alert
        if ($gear_ready !== null) $r->gear_ready_at = $gear_ready ? ($r->gear_ready_at ?: now()) : null;
        if ($completed !== null) $r->completed_at = $completed ? ($r->completed_at ?: now()) : null;
        if ($paid !== null) $r->commission_paid_at = $paid ? ($r->commission_paid_at ?: now()) : null;
        $r->save();
        return null;
    }

    /** History for the details modal, newest first. */
    public static function history(Tour_reservation $r): array
    {
        $rows = Tour_reservation_guide_change::where('reservation_id', $r->id)->orderByDesc('id')->get();
        $ids = $rows->pluck('from_user_id')->merge($rows->pluck('to_user_id'))->merge($rows->pluck('changed_by'))->filter()->unique();
        $names = User::whereIn('id', $ids)->get(['id', 'name', 'surname'])->mapWithKeys(fn ($u) => [$u->id => trim($u->name . ' ' . $u->surname)]);
        return $rows->map(fn ($c) => [
            'id' => $c->id,
            'from' => $c->from_user_id ? ($names[$c->from_user_id] ?? '#' . $c->from_user_id) : null,
            'to' => $c->to_user_id ? ($names[$c->to_user_id] ?? '#' . $c->to_user_id) : null,
            'by' => $c->changed_by ? ($names[$c->changed_by] ?? '#' . $c->changed_by) : null,
            'reason' => $c->reason,
            'note' => $c->note,
            'at' => $c->created_at,
        ])->all();
    }

    /** Contact of a guide for mails / modal ({name, email, phone}). */
    /** "Name Surname" of a user (who added a manual reservation), null when gone. */
    public static function user_name($user_id): ?string
    {
        $u = User::find($user_id, ['id', 'name', 'surname']);
        return $u ? trim($u->name . ' ' . $u->surname) : null;
    }

    public static function contact($user_id): ?array
    {
        if (!$user_id) return null;
        $u = User::find($user_id, ['id', 'name', 'surname', 'email', 'phone_number']);
        return $u ? ['id' => $u->id, 'name' => trim($u->name . ' ' . $u->surname), 'email' => $u->email, 'phone' => $u->phone_number] : null;
    }

    /**
     * A switch sends exactly two mails: the new guide ("a reservation is now yours", with
     * their own reservations page) and info@ (sites.email, same content, office wording,
     * admin dashboard link). Nobody else is mailed.
     */
    private static function send_switch_mails(Tour_reservation $r, ?int $from, int $to, ?User $by, ?string $note, bool $notify_client): void
    {
        $data = TourReservationService::mail_data($r);
        $new = self::contact($to);
        $old = self::contact($from);
        $by_name = $by ? trim($by->name . ' ' . $by->surname) : null;

        $send = function (callable $fn, string $kind) use ($r) {
            try { $fn(); } catch (\Throwable $e) {
                Log::warning('Tour guide switch mail failed', ['kind' => $kind, 'reservation_id' => $r->id, 'error' => $e->getMessage()]);
            }
        };

        if ($new && $new['email']) {
            $send(fn () => Notification::route('mail', $new['email'])->notify(new ReservationGuideAssignedNotification($data, $old, $by_name, $note, TourReservationService::guide_url())), 'assigned');
        }
        $site = \App\Models\Site::first();
        $office = ($site && $site->email) ? $site->email : config('mail.from.address');
        if ($office && strtolower($office) !== strtolower($new['email'] ?? '')) {
            $send(fn () => Notification::route('mail', $office)->notify(new ReservationGuideAssignedNotification($data, $old, $by_name, $note, TourReservationService::admin_url(), true)), 'office');
        }
    }
}
