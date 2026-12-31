<?php

namespace App\Http\Controllers\Api\Shop;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use App\Http\Requests\TourReservationRequest;

use App\Services\ReCaptchaV3Service;
use App\Services\TourReservationService;
use App\Services\TourScheduleService;

use App\Models\Shop\Tour;
use App\Models\Shop\Tour_reservation;

/**
 * Public tour reservation (shop tour page form) + email confirmation page.
 * Every reservation must be confirmed from the link mailed to its email —
 * docs/FUNCTIONS_DOCS/shop/tour_reservation_verification.md
 */
class UserTourReservationController extends Controller
{
    // Visitors whose reCAPTCHA check fails (script blocked by an ad blocker / privacy
    // browser, low score on a VPN…) may still reserve, within these limits — every
    // reservation must be confirmed from its e-mail anyway. Bots are stopped by the
    // limits, the bot-trap field and the e-mail confirmation.
    // docs/FUNCTIONS_DOCS/shop/tour_reservation_verification.md#recaptcha
    const UNVERIFIED_PER_IP_HOUR    = 3;
    const UNVERIFIED_PER_EMAIL_DAY  = 3;
    const UNVERIFIED_SITE_PER_HOUR  = 20;

    function create_reservation(TourReservationRequest $request){
        $captcha = app(ReCaptchaV3Service::class); // container, so tests can fake it
        $passed = true;
        if ($captcha->isConfigured()) {
            $token = $request->input('recaptcha_token');
            $passed = $token && $captcha->verify($token, $request->ip(), 0.5);
        }
        // bot trap (hidden "website" field): a person never fills it; with a passed
        // reCAPTCHA it is ignored (browser autofill), otherwise the request is refused
        $trap = trim((string) $request->input('website', '')) !== '';

        if (!$passed) {
            $refused = $trap ? 'bot_trap' : $this->unverified_limit($request);
            Log::warning('Tour reservation without a passed reCAPTCHA', [
                'tour_id' => (int) $request->route('tour_id'),
                'client_reason' => substr((string) $request->input('recaptcha_reason', ''), 0, 30) ?: null,
                'had_token' => (bool) $request->input('recaptcha_token'),
                'result' => $refused ?: 'allowed',
            ]);
            if ($refused) {
                return response()->json([
                    'code' => 'captcha_required',
                    'message' => 'We could not verify that you are not a robot. Please turn off ad blockers or VPN for this page, reload it and try again.',
                ], 422);
            }
        }

        $tour = Tour::where('id', $request->tour_id)->first();
        if (!$tour) {
            return response()->json(['message' => 'Tour not found.'], 404);
        }
        // 0 = not public (1 = public, 2 = public by URL only — both bookable)
        if ((int) $tour->published === 0) {
            return response()->json(['message' => 'This tour is not open for reservations.'], 422);
        }

        $validated = $request->validated();

        // season, duration, start weekday, lead time (TourScheduleService)
        $problem = TourScheduleService::check_trip($tour, $validated['form_data']['check_in'], (int) $validated['form_data']['days'], (int) $validated['form_data']['persons']);
        if ($problem) {
            return response()->json([
                'message' => $problem['message'],
                'errors' => ['form_data.' . $problem['field'] => [$problem['message']]],
            ], 422);
        }

        // logged in → linked to the account at once; the email still has to be confirmed
        $user = auth('sanctum')->user();

        $reservation = TourReservationService::create($validated['form_data'], $tour->id, $user ?: null);
        if (!$passed) {
            $this->count_unverified($request);
            Log::info('Tour reservation created without a passed reCAPTCHA', ['reservation_id' => $reservation->id]);
        }

        return response()->json([
            'status' => 'verify_email',
            'email' => $reservation->email,
            // the price saved with the reservation (server calculation, null total = on request)
            'price' => [
                'days' => $reservation->days,
                'persons' => $reservation->persons,
                'total' => $reservation->price_total,
                // transfer from Tbilisi, already in total (0 = free, null = none)
                'transfer_total' => $reservation->price_details['transfer_total'] ?? null,
                // gear rent on top (TourGearService::gear_price), null = none
                'gear_total' => $reservation->gear_price_total,
                'currency' => $reservation->price_currency,
            ],
            'message' => 'The reservation has been received! Please open the email we sent to ' . $reservation->email . ' and confirm the reservation.',
        ]);
    }

    /**
     * Limits for reservations without a passed reCAPTCHA: per IP / hour, per e-mail / day,
     * whole site / hour. [name => [cache key, max, seconds]]
     */
    private function unverified_limits(Request $request): array
    {
        $email = strtolower(trim((string) $request->input('form_data.email', '')));
        return [
            'ip'    => ['tour_res_unverified:ip:' . $request->ip(), self::UNVERIFIED_PER_IP_HOUR, 3600],
            'email' => ['tour_res_unverified:email:' . sha1($email), self::UNVERIFIED_PER_EMAIL_DAY, 86400],
            'site'  => ['tour_res_unverified:site', self::UNVERIFIED_SITE_PER_HOUR, 3600],
        ];
    }

    /** null = one more unverified reservation is allowed, else the limit that is used up. */
    private function unverified_limit(Request $request): ?string
    {
        foreach ($this->unverified_limits($request) as $name => [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) return 'limit_' . $name;
        }
        return null;
    }

    /** Counts a created unverified reservation (only created ones, not refused attempts). */
    private function count_unverified(Request $request): void
    {
        foreach ($this->unverified_limits($request) as [$key, , $decay]) {
            RateLimiter::hit($key, $decay);
        }
    }

    /** Confirmation page: what is being confirmed (and is it already done). */
    function reservation_status(Request $request){
        $reservation = $this->find_with_token($request);
        if (!$reservation) {
            return response()->json(['error' => 'invalid_link'], 404);
        }

        return response()->json(TourReservationService::public_summary($reservation));
    }

    /** Confirmation page button. */
    function verify_reservation(Request $request){
        $reservation = $this->find_with_token($request);
        if (!$reservation) {
            return response()->json(['error' => 'invalid_link'], 404);
        }

        // closed reservations (TourTripService): a cancelled one stays closed; an expired one
        // comes back when the trip is still ahead and the dates still have room
        if ($reservation->status === 'expired') {
            $tour = Tour::find($reservation->tour_id);
            $ahead = $reservation->check_in && \Carbon\Carbon::parse($reservation->check_in)->startOfDay()->gte(today());
            $full = $tour ? \App\Services\TourTripService::capacity_problem($tour, $reservation->check_in, (int) $reservation->days, (int) $reservation->persons, $reservation->id) : null;
            if (!$ahead || $full) {
                return response()->json(['status' => 'expired', 'reservation' => TourReservationService::public_summary($reservation)], 409);
            }
            \App\Services\TourTripService::set_state($reservation, null);
        } elseif ($reservation->status) {
            return response()->json(['status' => 'closed', 'reservation' => TourReservationService::public_summary($reservation)], 409);
        }

        $changed = TourReservationService::verify($reservation, 'email');

        return response()->json([
            'status' => $changed ? 'verified' : 'already_verified',
            'reservation' => TourReservationService::public_summary($reservation->fresh()),
        ]);
    }

    private function find_with_token(Request $request){
        $reservation = Tour_reservation::where('id', (int) $request->reservation_id)->first();
        if (!$reservation || !TourReservationService::token_valid($reservation, $request->input('token'))) {
            return null;
        }
        return $reservation;
    }
}
