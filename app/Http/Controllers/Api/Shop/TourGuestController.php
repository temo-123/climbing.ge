<?php

namespace App\Http\Controllers\Api\Shop;

use App\Http\Controllers\Controller;
use App\Models\Shop\Tour;
use App\Models\Shop\Tour_reservation;
use App\Services\TourTripService;
use Illuminate\Http\Request;

/**
 * Public guest pages of a tour reservation — the token in the link is the access
 * (HMAC of purpose + id + e-mail, TourTripService::token):
 * - manage page  /my_reservation/{id}/{token}: status, trip, meeting point, guide, requests
 * - review page  /tour_review/{id}/{token}:    one review per reservation, editable
 * - tour page reviews (published only)
 * docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md
 */
class TourGuestController extends Controller
{
    private function find(Request $request, $id, string $purpose): ?Tour_reservation
    {
        $r = Tour_reservation::find((int) $id);
        return ($r && TourTripService::token_valid($r, $purpose, (string) $request->input('token', $request->query('token')))) ? $r : null;
    }

    public function manage(Request $request, $id)
    {
        $r = $this->find($request, $id, 'manage');
        if (!$r) return response()->json(['message' => 'This link is not valid.'], 404);
        return response()->json(TourTripService::manage_data($r));
    }

    public function add_request(Request $request, $id)
    {
        $r = $this->find($request, $id, 'manage');
        if (!$r) return response()->json(['message' => 'This link is not valid.'], 404);
        $data = $request->validate([
            'type' => 'required|in:' . implode(',', TourTripService::REQUEST_TYPES),
            'new_check_in' => 'required_if:type,change|nullable|date|after_or_equal:today',
            'new_days' => 'nullable|integer|min:1|max:60',
            'new_persons' => 'nullable|integer|min:1|max:100',
            'message' => 'required_unless:type,change|nullable|string|max:2000',
        ], [
            'new_check_in.required_if' => 'Choose the new date.',
            'message.required_unless' => 'Please write a few words.',
        ]);
        $m = TourTripService::manage_data($r);
        if (!$m['can_request']) return response()->json(['message' => 'This reservation can\'t be changed any more — contact us by e-mail.'], 422);

        $res = TourTripService::add_request($r, $data);
        if (!empty($res['error'])) return response()->json(['message' => $res['error']], 422);
        return response()->json(TourTripService::manage_data($r->fresh()), 201);
    }

    public function review_form(Request $request, $id)
    {
        $r = $this->find($request, $id, 'review');
        if (!$r) return response()->json(['message' => 'This link is not valid.'], 404);
        $lang = $r->lang === 'ka' ? 'ka' : 'us';
        $end = TourTripService::end_date($r);
        return response()->json([
            'id' => $r->id,
            'tour' => TourTripService::tour_title($r, $lang),
            'tour_url' => ($t = Tour::find($r->tour_id)) ? rtrim(config('app.app_ssh') . config('app.shop_url'), '/') . ($lang === 'ka' ? '/ka' : '') . '/tour/' . $t->url_title : null,
            'name' => $r->name,
            'guide' => \App\Services\TourGuideService::contact($r->guide_id)['name'] ?? null,
            'dates' => $r->check_in,
            // a review is possible once the trip has started, for confirmed, not cancelled reservations
            'can_review' => (int) $r->verificate === 1 && !$r->status && $r->check_in && \Carbon\Carbon::parse($r->check_in)->startOfDay()->lte(today()),
            'trip_ended' => $end ? $end->lt(today()) : false,
            'review' => TourTripService::review_of($r),
        ]);
    }

    public function save_review(Request $request, $id)
    {
        $r = $this->find($request, $id, 'review');
        if (!$r) return response()->json(['message' => 'This link is not valid.'], 404);
        if ((int) $r->verificate !== 1 || $r->status || !$r->check_in || \Carbon\Carbon::parse($r->check_in)->startOfDay()->gt(today())) {
            return response()->json(['message' => 'You can review the trip once it has started.'], 422);
        }
        $data = $request->validate([
            'name' => 'nullable|string|max:120',
            'rating' => 'required|integer|min:1|max:5',
            'guide_rating' => 'nullable|integer|min:1|max:5',
            'text' => 'nullable|string|max:3000',
        ]);
        TourTripService::save_review($r, $data);
        return response()->json(['saved' => true, 'review' => TourTripService::review_of($r)]);
    }

    public function tour_reviews($tour_id)
    {
        return response()->json(TourTripService::public_reviews((int) $tour_id));
    }
}
