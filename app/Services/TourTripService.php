<?php

namespace App\Services;

use App\Models\Shop\Tour;
use App\Models\Shop\Tour_reservation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tour guest & guide tools — docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md:
 * daily capacity ("places left"), reservation states (cancelled / no-show / expired),
 * the guest's manage page + requests, trip reminder / review / confirm-reminder timing,
 * tour reviews, trip sheet, transfer seats, guide days off + guide pick, fee statement.
 */
class TourTripService
{
    const STATES = ['cancelled', 'no_show', 'expired'];
    const REQUEST_TYPES = ['change', 'cancel', 'message'];

    // ───────────── dates ─────────────

    /** last day of the trip (check-in + days − 1) */
    public static function end_date(Tour_reservation $r): ?Carbon
    {
        if (!$r->check_in) return null;
        return Carbon::parse($r->check_in)->startOfDay()->addDays(max(1, (int) $r->days) - 1);
    }

    /** a reservation that still counts (not cancelled / no-show / expired) */
    public static function open_query()
    {
        return Tour_reservation::query()->whereNull('status');
    }

    // ───────────── capacity ─────────────

    /**
     * Persons booked per day for a tour (open reservations, confirmed or not),
     * 'Y-m-d' => persons, between $from and $to.
     */
    public static function booked_by_day(int $tour_id, $from, $to, ?int $except_id = null): array
    {
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->startOfDay();
        $rows = self::open_query()->where('tour_id', $tour_id)
            ->when($except_id, fn ($q) => $q->where('id', '!=', $except_id))
            ->whereDate('check_in', '<=', $to->toDateString())
            ->whereDate('check_in', '>=', $from->copy()->subDays(60)->toDateString())
            ->get(['id', 'check_in', 'days', 'persons']);

        $out = [];
        foreach ($rows as $r) {
            $d = Carbon::parse($r->check_in)->startOfDay();
            for ($i = 0; $i < max(1, (int) $r->days); $i++, $d->addDay()) {
                if ($d->lt($from) || $d->gt($to)) continue;
                $k = $d->toDateString();
                $out[$k] = ($out[$k] ?? 0) + (int) $r->persons;
            }
        }
        ksort($out);
        return $out;
    }

    /** for the reservation calendar: {daily, booked: {date: persons}} for the next year, or null without a limit */
    public static function capacity_info(Tour $tour): ?array
    {
        if (!$tour->daily_capacity) return null;
        return [
            'daily' => (int) $tour->daily_capacity,
            'booked' => (object) self::booked_by_day($tour->id, today(), today()->addDays(400)),
        ];
    }

    /** null when the group fits on every day of the trip, else ['field' => 'check_in', 'message', 'left'] */
    public static function capacity_problem(Tour $tour, $check_in, int $days, int $persons, ?int $except_id = null): ?array
    {
        if (!$tour->daily_capacity || !$check_in) return null;
        try { $start = Carbon::parse($check_in)->startOfDay(); } catch (\Throwable $e) { return null; }
        $booked = self::booked_by_day($tour->id, $start, $start->copy()->addDays(max(1, $days) - 1), $except_id);
        $left = (int) $tour->daily_capacity - (empty($booked) ? 0 : max($booked));
        if ($persons <= $left) return null;
        return [
            'field' => 'check_in',
            'left' => max(0, $left),
            'message' => $left > 0
                ? "Only {$left} place(s) left on these dates — choose other dates or a smaller group."
                : 'These dates are fully booked — please choose other dates.',
        ];
    }

    /**
     * Saves a reservation only if its dates still have room, with the tour row locked: two
     * guests taking the last places at the same moment can't both get them (the form request
     * checks too, but before the row exists).
     * @throws \Illuminate\Validation\ValidationException on form_data.check_in
     */
    public static function save_within_capacity(Tour_reservation $r, ?Tour $tour, bool $ignore_capacity = false): void
    {
        DB::transaction(function () use ($r, $tour, $ignore_capacity) {
            if ($tour && !$ignore_capacity) {
                $locked = Tour::whereKey($tour->id)->lockForUpdate()->first();
                $full = $locked ? self::capacity_problem($locked, $r->check_in, (int) $r->days, (int) $r->persons, $r->id) : null;
                if ($full) throw \Illuminate\Validation\ValidationException::withMessages(['form_data.check_in' => [$full['message']]]);
            }
            $r->save();
        });
    }

    // ───────────── states ─────────────

    /**
     * cancelled / no_show / expired (+ reason, by guest|staff|system), or null = reopen.
     * Returns an error message or null.
     */
    public static function set_state(Tour_reservation $r, ?string $state, ?string $reason = null, string $by = 'staff'): ?string
    {
        if ($state !== null && !in_array($state, self::STATES, true)) return 'Unknown state.';
        if ($state === 'no_show') {
            $start = $r->check_in ? Carbon::parse($r->check_in)->startOfDay() : null;
            if (!$start || $start->isFuture()) return 'A no-show can only be marked once the trip has started.';
        }
        if ($state !== null && $r->completed_at) return 'This trip is marked completed — undo that first.';
        if ($state === null && $r->status === null) return null;

        $r->forceFill([
            'status' => $state,
            'status_at' => $state ? now() : null,
            'status_reason' => $state && $reason ? mb_substr(trim($reason), 0, 500) : null,
            'status_by' => $state ? $by : null,
        ])->save();
        return null;
    }

    /** cancelled / no-show / expired in the last $days days + top reasons */
    public static function state_stats(int $days = 90, ?int $guide_id = null): array
    {
        $since = now()->subDays($days);
        $q = Tour_reservation::whereNotNull('status')->where('status_at', '>=', $since)->when($guide_id, fn ($w) => $w->where('guide_id', $guide_id));
        $counts = (clone $q)->groupBy('status')->selectRaw('status, COUNT(*) as n')->pluck('n', 'status');
        $reasons = (clone $q)->whereNotNull('status_reason')->where('status_reason', '!=', '')
            ->groupBy('status_reason')->selectRaw('status_reason as reason, COUNT(*) as n')->orderByDesc('n')->limit(5)->get();
        $all = Tour_reservation::where('created_at', '>=', $since)->when($guide_id, fn ($w) => $w->where('guide_id', $guide_id))->count();
        return [
            'days' => $days,
            'cancelled' => (int) ($counts['cancelled'] ?? 0),
            'no_show' => (int) ($counts['no_show'] ?? 0),
            'expired' => (int) ($counts['expired'] ?? 0),
            'made' => $all,
            'reasons' => $reasons,
        ];
    }

    // ───────────── guest links (manage page, review) ─────────────

    public static function token(Tour_reservation $r, string $purpose): string
    {
        return hash_hmac('sha256', $purpose . '|' . $r->id . '|' . strtolower((string) $r->email), config('app.key'));
    }

    public static function token_valid(Tour_reservation $r, string $purpose, $token): bool
    {
        return is_string($token) && $token !== '' && hash_equals(self::token($r, $purpose), $token);
    }

    private static function shop_base(?string $lang): string
    {
        return rtrim(config('app.app_ssh') . config('app.shop_url'), '/') . ($lang === 'ka' ? '/ka' : '');
    }

    public static function manage_url(Tour_reservation $r): string
    {
        return self::shop_base($r->lang) . '/my_reservation/' . $r->id . '/' . self::token($r, 'manage');
    }

    public static function review_url(Tour_reservation $r): string
    {
        return self::shop_base($r->lang) . '/tour_review/' . $r->id . '/' . self::token($r, 'review');
    }

    public static function meeting(?Tour $tour, string $lang): ?array
    {
        if (!$tour || (!$tour->meeting_point && !$tour->meeting_point_ka && !$tour->meeting_time)) return null;
        $point = $lang === 'ka' ? ($tour->meeting_point_ka ?: $tour->meeting_point) : ($tour->meeting_point ?: $tour->meeting_point_ka);
        return [
            'point' => $point,
            'time' => $tour->meeting_time ? substr((string) $tour->meeting_time, 0, 5) : null,
            'map_url' => $tour->meeting_map_url ?: null,
        ];
    }

    public static function tour_title(Tour_reservation $r, string $lang): string
    {
        return (string) ($lang === 'ka' ? ($r->tour_title_ka ?: $r->tour_title) : ($r->tour_title ?: $r->tour_title_ka));
    }

    /** the guest's manage page */
    public static function manage_data(Tour_reservation $r): array
    {
        $lang = $r->lang === 'ka' ? 'ka' : 'us';
        $tour = Tour::find($r->tour_id);
        $verified = (int) $r->verificate === 1;
        $end = self::end_date($r);
        return [
            'id' => $r->id,
            'tour' => self::tour_title($r, $lang),
            'tour_url' => $tour ? self::shop_base($lang) . '/tour/' . $tour->url_title : null,
            'check_in' => $r->check_in ? Carbon::parse($r->check_in)->toDateString() : null,
            'end_date' => $end?->toDateString(),
            'days' => (int) $r->days,
            'persons' => (int) $r->persons,
            'name' => $r->name,
            'price' => TourReservationService::price_lines($r),
            // raw codes — the page translates them (shop.tour.trip.*)
            'climbing_experience' => $r->climbing_experience,
            'gear_choice' => $r->gear_choice,
            'gear_rent' => $r->gear_rent,
            'gear_price_total' => $r->gear_price_total,
            'transfer' => $r->transfer,
            'verified' => $verified,
            'confirm_url' => $verified ? null : TourReservationService::confirm_url($r),
            'status' => $r->status,
            'status_reason' => $r->status === 'cancelled' ? $r->status_reason : null,
            'completed' => (bool) $r->completed_at,
            'past' => $end ? $end->lt(today()) : false,
            'meeting' => self::meeting($tour, $lang),
            // the guide's contact only once the guest confirmed
            'guide' => $verified ? TourGuideService::contact($r->guide_id) : null,
            'requests' => DB::table('tour_reservation_requests')->where('reservation_id', $r->id)->orderByDesc('id')->limit(20)
                ->get(['id', 'type', 'new_check_in', 'new_days', 'new_persons', 'message', 'state', 'answer', 'created_at', 'handled_at']),
            'review_url' => ($end && $end->lt(today()) && $verified && !$r->status) ? self::review_url($r) : null,
            'can_request' => !$r->status && !$r->completed_at && (!$end || $end->gte(today())),
        ];
    }

    /**
     * A guest request from the manage page (change dates / cancel / message). Mails the
     * guide in charge + the site address. Max 10 open requests per reservation.
     */
    public static function add_request(Tour_reservation $r, array $data): array
    {
        $open = DB::table('tour_reservation_requests')->where('reservation_id', $r->id)->where('state', 'open')->count();
        if ($open >= 10) return ['error' => 'You already have several open requests — we will answer them soon.'];

        $id = DB::table('tour_reservation_requests')->insertGetId([
            'reservation_id' => $r->id,
            'type' => $data['type'],
            'new_check_in' => $data['type'] === 'change' ? ($data['new_check_in'] ?? null) : null,
            'new_days' => $data['type'] === 'change' ? ($data['new_days'] ?? null) : null,
            'new_persons' => $data['type'] === 'change' ? ($data['new_persons'] ?? null) : null,
            'message' => isset($data['message']) ? mb_substr(trim((string) $data['message']), 0, 2000) : null,
            'state' => 'open',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $to = [];
        $guide = TourGuideService::contact($r->guide_id);
        if (!empty($guide['email'])) $to[strtolower($guide['email'])] = TourReservationService::guide_url();
        $site = \App\Models\Site::first();
        $site_email = ($site && $site->email) ? $site->email : config('mail.from.address');
        if ($site_email) $to[strtolower($site_email)] = TourReservationService::admin_url();
        foreach ($to as $email => $url) {
            try {
                \Illuminate\Support\Facades\Notification::route('mail', $email)
                    ->notify(new \App\Notifications\tour\TourGuestRequestNotification($r->id, $id, $url));
            } catch (\Throwable $e) {
                report($e);
            }
        }
        return ['id' => $id];
    }

    /** staff answer: done / declined (+ answer mailed to the guest); a done cancel request cancels the reservation */
    public static function handle_request(int $request_id, string $state, ?string $answer, ?User $by): ?string
    {
        $req = DB::table('tour_reservation_requests')->where('id', $request_id)->first();
        if (!$req) return 'Request not found.';
        if ($req->state !== 'open') return 'This request is already answered.';
        $r = Tour_reservation::find($req->reservation_id);
        if (!$r) return 'Reservation not found.';

        DB::table('tour_reservation_requests')->where('id', $request_id)->update([
            'state' => $state, 'answer' => $answer ? mb_substr(trim($answer), 0, 1000) : null,
            'handled_by' => $by?->id, 'handled_at' => now(), 'updated_at' => now(),
        ]);
        if ($state === 'done' && $req->type === 'cancel' && !$r->status) {
            self::set_state($r, 'cancelled', $req->message ?: 'Cancelled at the guest\'s request', 'guest');
        }
        if ($r->email) {
            try {
                \Illuminate\Support\Facades\Notification::route('mail', $r->email)
                    ->notify(new \App\Notifications\tour\TourRequestAnswerNotification($r->id, $request_id));
            } catch (\Throwable $e) {
                report($e);
            }
        }
        return null;
    }

    public static function requests_of(Tour_reservation $r): array
    {
        return DB::table('tour_reservation_requests as q')->leftJoin('users as u', 'u.id', '=', 'q.handled_by')
            ->where('q.reservation_id', $r->id)->orderByDesc('q.id')
            ->get(['q.*', DB::raw("TRIM(CONCAT(COALESCE(u.name, ''), ' ', COALESCE(u.surname, ''))) as handled_by_name")])->all();
    }

    // ───────────── reviews ─────────────

    public static function review_of(Tour_reservation $r)
    {
        return DB::table('tour_reviews')->where('reservation_id', $r->id)->first();
    }

    /** guest review from the review link — one per reservation, editable */
    public static function save_review(Tour_reservation $r, array $data): void
    {
        $user_id = DB::table('tour_reservations_users')->where('reservation_id', $r->id)->value('user_id');
        DB::table('tour_reviews')->updateOrInsert(['reservation_id' => $r->id], [
            'tour_id' => $r->tour_id,
            'user_id' => $user_id,
            'name' => mb_substr(trim((string) ($data['name'] ?? $r->name ?? 'Guest')), 0, 120),
            'rating' => (int) $data['rating'],
            'guide_rating' => isset($data['guide_rating']) && $data['guide_rating'] !== '' ? (int) $data['guide_rating'] : null,
            'text' => isset($data['text']) ? mb_substr(trim((string) $data['text']), 0, 3000) : null,
            'lang' => $r->lang === 'ka' ? 'ka' : 'us',
            'updated_at' => now(),
            'created_at' => DB::raw('COALESCE(created_at, NOW())'),
        ]);
    }

    /** published reviews of a tour for the tour page: avg, count, stars breakdown, latest 30 */
    public static function public_reviews(int $tour_id): array
    {
        $q = DB::table('tour_reviews')->where('tour_id', $tour_id)->where('published', true);
        $count = (clone $q)->count();
        $avg = $count ? round((float) (clone $q)->avg('rating'), 1) : null;
        $stars = (clone $q)->groupBy('rating')->selectRaw('rating, COUNT(*) as n')->pluck('n', 'rating');
        $list = (clone $q)->orderByDesc('created_at')->limit(30)->get(['id', 'name', 'rating', 'guide_rating', 'text', 'lang', 'created_at'])
            ->map(function ($x) {
                // first name + initial only
                $parts = preg_split('/\s+/', trim((string) $x->name));
                $x->name = ($parts[0] ?? 'Guest') . (isset($parts[1]) ? ' ' . mb_substr($parts[1], 0, 1) . '.' : '');
                return $x;
            });
        return [
            'count' => $count,
            'average' => $avg,
            'stars' => collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($s) => [$s => (int) ($stars[$s] ?? 0)]),
            'reviews' => $list,
        ];
    }

    public static function rating_summary(int $tour_id): ?array
    {
        $row = DB::table('tour_reviews')->where('tour_id', $tour_id)->where('published', true)->selectRaw('COUNT(*) as n, AVG(rating) as a')->first();
        return $row && $row->n ? ['count' => (int) $row->n, 'average' => round((float) $row->a, 1)] : null;
    }

    // ───────────── trip sheet & transfers ─────────────

    /**
     * Everyone on a trip on $date (check-in ≤ date ≤ last day), open reservations,
     * grouped per tour: guests, phones, experience, gear needs, transfer, emergency
     * contact, health notes, meeting point. $guide_id: only that guide's reservations.
     */
    public static function trip_sheet(string $date, ?int $guide_id = null): array
    {
        $day = Carbon::parse($date)->startOfDay();
        $rows = self::open_query()
            ->when($guide_id, fn ($q) => $q->where('guide_id', $guide_id))
            ->whereDate('check_in', '<=', $day->toDateString())
            ->whereDate('check_in', '>=', $day->copy()->subDays(60)->toDateString())
            ->orderBy('tour_id')->orderBy('check_in')->get()
            ->filter(fn ($r) => self::end_date($r)->gte($day))->values();

        $tours = Tour::whereIn('id', $rows->pluck('tour_id')->filter()->unique())->get()->keyBy('id');
        $guides = User::whereIn('id', $rows->pluck('guide_id')->filter()->unique())->get(['id', 'name', 'surname', 'phone_number'])->keyBy('id');

        $groups = $rows->groupBy(fn ($r) => (int) $r->tour_id)->map(function ($list, $tour_id) use ($tours, $guides, $day) {
            $tour = $tours->get($tour_id);
            $first = $list->first();
            return [
                'tour_id' => $tour_id ?: null,
                'tour' => $first->tour_title ?: optional($tour)->url_title,
                'meeting' => self::meeting($tour, 'us'),
                'meeting_ka' => self::meeting($tour, 'ka'),
                'persons' => (int) $list->sum('persons'),
                'transfer_seats' => (int) $list->where('transfer', 'tbilisi')->sum('persons'),
                'gear_to_prepare' => $list->filter(fn ($r) => in_array($r->gear_choice, ['rent', 'partial'], true) && !$r->gear_ready_at)->count(),
                'reservations' => $list->map(function ($r) use ($guides, $day) {
                    $g = $guides->get($r->guide_id);
                    return [
                        'id' => $r->id,
                        'name' => $r->name, 'phone' => $r->phone, 'email' => $r->email,
                        'persons' => (int) $r->persons,
                        'check_in' => Carbon::parse($r->check_in)->toDateString(),
                        'end_date' => self::end_date($r)->toDateString(),
                        'day_n' => Carbon::parse($r->check_in)->startOfDay()->diffInDays($day) + 1,
                        'days' => (int) $r->days,
                        'tour_language' => TourReservationService::language_label($r->tour_language),
                        'verified' => (int) $r->verificate === 1,
                        'trip' => TourReservationService::trip_lines($r),
                        'gear_ready' => (bool) $r->gear_ready_at,
                        'gear_choice' => $r->gear_choice,
                        'transfer' => $r->transfer,
                        'emergency_name' => $r->emergency_name, 'emergency_phone' => $r->emergency_phone,
                        'health_notes' => $r->health_notes,
                        'text' => $r->text,
                        'guide' => $g ? ['name' => trim($g->name . ' ' . $g->surname), 'phone' => $g->phone_number] : null,
                    ];
                })->values(),
            ];
        })->values();

        return ['date' => $day->toDateString(), 'groups' => $groups, 'persons' => (int) $rows->sum('persons'), 'reservations' => $rows->count()];
    }

    /** transfer seats from Tbilisi per check-in date, the next $days days (open, confirmed reservations) */
    public static function transfer_seats(int $days = 30, ?int $guide_id = null): array
    {
        return self::open_query()->where('transfer', 'tbilisi')->where('verificate', 1)->whereNull('completed_at')
            ->when($guide_id, fn ($q) => $q->where('guide_id', $guide_id))
            ->whereBetween('check_in', [today()->toDateString(), today()->addDays($days)->toDateString()])
            ->get(['check_in', 'persons', 'tour_title'])
            ->groupBy(fn ($r) => Carbon::parse($r->check_in)->toDateString())
            ->map(fn ($g, $date) => ['date' => $date, 'seats' => (int) $g->sum('persons'), 'groups' => $g->count(), 'tours' => $g->pluck('tour_title')->filter()->unique()->values()])
            ->sortKeys()->values()->all();
    }

    // ───────────── guides: days off, pick, fee statement ─────────────

    public static function days_off($user_id, bool $future_only = true): array
    {
        return DB::table('guide_days_off')->where('user_id', $user_id)
            ->when($future_only, fn ($q) => $q->where('date_to', '>=', today()->toDateString()))
            ->orderBy('date_from')->get(['id', 'date_from', 'date_to', 'note'])->all();
    }

    public static function is_off($user_id, Carbon $from, Carbon $to): bool
    {
        return DB::table('guide_days_off')->where('user_id', $user_id)
            ->where('date_from', '<=', $to->toDateString())->where('date_to', '>=', $from->toDateString())->exists();
    }

    /** guide in charge of another open, not completed reservation during these dates */
    public static function is_busy($user_id, Carbon $from, Carbon $to, ?int $except_id = null): bool
    {
        return self::open_query()->where('guide_id', $user_id)->whereNull('completed_at')
            ->when($except_id, fn ($q) => $q->where('id', '!=', $except_id))
            ->whereDate('check_in', '<=', $to->toDateString())
            ->whereDate('check_in', '>=', $from->copy()->subDays(60)->toDateString())
            ->get(['check_in', 'days'])
            ->contains(fn ($r) => self::end_date($r)->gte($from));
    }

    /**
     * Who takes a new reservation: the general guide, unless they're off (days off)
     * on these dates — then the first tour guide who is neither off nor busy, then one
     * who is only busy. Nobody free → the general guide anyway (staff can switch).
     */
    public static function pick_guide($tour_id, $check_in, $days): ?int
    {
        $main = TourGuideService::main_guide_id($tour_id);
        if (!$check_in) return $main;
        try { $from = Carbon::parse($check_in)->startOfDay(); } catch (\Throwable $e) { return $main; }
        $to = $from->copy()->addDays(max(1, (int) $days) - 1);
        if ($main && !self::is_off($main, $from, $to)) return $main;

        $others = TourGuideService::relations($tour_id)->pluck('user_id')->map(fn ($v) => (int) $v)->filter(fn ($id) => $id !== $main)->values();
        $not_off = $others->filter(fn ($id) => !self::is_off($id, $from, $to))->values();
        $free = $not_off->first(fn ($id) => !self::is_busy($id, $from, $to));
        return $free ?: ($not_off->first() ?: $main);
    }

    /**
     * A guide's climbing.ge fees for a month: completed reservations in charge with a fee
     * (completed_at in the month), paid / unpaid totals, and everything still unpaid.
     */
    public static function fee_statement($guide_id, string $month): array
    {
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $rows = Tour_reservation::where('guide_id', $guide_id)->whereNotNull('completed_at')->where('commission_percent', '>', 0)
            ->whereBetween('completed_at', [$start, $end])->orderBy('completed_at')->get();
        $line = fn ($r) => [
            'id' => $r->id, 'tour' => $r->tour_title, 'name' => $r->name, 'persons' => (int) $r->persons,
            'check_in' => $r->check_in ? Carbon::parse($r->check_in)->toDateString() : null,
            'completed_at' => optional($r->completed_at)->toDateString(),
            // the fee base: tour price + gear rent
            'price' => TourReservationService::amount($r->price_total, $r->gear_price_total), 'percent' => $r->commission_percent, 'amount' => (float) $r->commission_amount,
            'currency' => $r->price_currency, 'paid' => (bool) $r->commission_paid_at, 'paid_at' => optional($r->commission_paid_at)->toDateString(),
        ];
        $unpaid_all = Tour_reservation::where('guide_id', $guide_id)->whereNotNull('completed_at')->where('commission_percent', '>', 0)->whereNull('commission_paid_at');
        $sum = fn ($c) => $c->groupBy('currency')->map(fn ($g) => round($g->sum('amount'), 2))->all();
        $lines = $rows->map($line);
        return [
            'month' => $start->format('Y-m'),
            'lines' => $lines->values(),
            'total' => $sum($lines),
            'paid' => $sum($lines->where('paid', true)),
            'unpaid' => $sum($lines->where('paid', false)),
            'unpaid_all' => $sum((clone $unpaid_all)->get()->map($line)),
            'unpaid_all_count' => (clone $unpaid_all)->count(),
        ];
    }
}
