<?php

namespace App\Http\Controllers\Api\User\Admin\Shop;

use App\Http\Controllers\Controller;
use App\Http\Requests\TourManualReservationRequest;
use App\Models\Shop\Tour;
use App\Models\Shop\Tour_reservation;
use App\Services\PermissionService;
use App\Services\TourManualReservationService;
use Illuminate\Http\Request;

/**
 * Manual (custom) tour reservations — a guest booked by phone / WhatsApp / Facebook…
 * Staff with tour_reservation › add book any tour; a guide (tour_guide › show) books
 * their own tours, in their own charge. docs/FUNCTIONS_DOCS/shop/tour_manual_reservations.md
 */
class TourManualReservationController extends Controller
{
    private function allowed_to_add(): bool
    {
        return PermissionService::checkPermission('tour_reservation', 'add')
            || PermissionService::checkPermission('tour_guide', 'show');
    }

    function form_data(Request $request)
    {
        if (!$this->allowed_to_add()) return response()->json(['error' => 'Unauthorized'], 403);
        return response()->json(TourManualReservationService::form_data($request->user()));
    }

    function add(TourManualReservationRequest $request)
    {
        $tour = Tour::find((int) $request->route('tour_id'));
        if (!$tour) return response()->json(['message' => 'Tour not found.'], 404);
        if (!TourManualReservationService::can_add($request->user(), $tour)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }
        $r = TourManualReservationService::create($request->validated()['form_data'], $tour, $request->user());
        return response()->json(['message' => 'Reservation added.', 'id' => $r->id, 'verificate' => (int) $r->verificate]);
    }

    function edit(TourManualReservationRequest $request)
    {
        $r = Tour_reservation::find((int) $request->route('reservation_id'));
        if (!$r) return response()->json(['message' => 'Reservation not found.'], 404);
        if (!TourManualReservationService::can_edit($request->user(), $r)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }
        $r = TourManualReservationService::update($r, $request->validated()['form_data']);
        return response()->json(['message' => 'Reservation saved.', 'id' => $r->id]);
    }
}
