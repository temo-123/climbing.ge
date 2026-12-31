<?php

namespace App\Http\Controllers\Api\User\Admin\Shop;

use App\Http\Controllers\Controller;
use App\Models\Shop\Tour_reservation;
use App\Services\PermissionService;
use App\Services\TourGuideService;
use App\Services\TourReservationService;
use App\Services\TourTripService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Tour trip tools for staff and guides (docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md):
 * reservation states, guest requests, trip sheet, guide days off, fee statement, reviews.
 * A guide may act on the reservations in their charge; everything else needs tour_reservation permissions.
 */
class TourTripController extends Controller
{
    /** staff with $action, or the guide in charge */
    private function can(Tour_reservation $r, string $action): bool
    {
        return PermissionService::checkPermission('tour_reservation', $action)
            || TourGuideService::can_see_reservation($r, Auth::id());
    }

    private function details(Tour_reservation $r): array
    {
        return PermissionService::checkPermission('tour_reservation', 'show')
            ? TourReservationService::admin_details($r)
            : TourGuideService::guide_reservation_details($r, Auth::user());
    }

    /** cancelled / no_show / expired, or state = null → back to normal */
    public function set_state(Request $request, $reservation_id)
    {
        $r = Tour_reservation::find((int) $reservation_id);
        if (!$r) return response()->json(['message' => 'Reservation not found.'], 404);
        if (!$this->can($r, 'edit')) return response()->json(['error' => 'Unauthorized'], 403);
        $request->validate([
            'state' => 'nullable|in:cancelled,no_show',   // "expired" is only set by the system
            'reason' => 'nullable|string|max:500',
        ]);
        // reopening needs free places again
        if (!$request->input('state') && $r->status && ($tour = \App\Models\Shop\Tour::find($r->tour_id))) {
            $full = TourTripService::capacity_problem($tour, $r->check_in, (int) $r->days, (int) $r->persons, $r->id);
            if ($full) return response()->json(['message' => $full['message']], 422);
        }
        $error = TourTripService::set_state($r, $request->input('state'), $request->input('reason'), 'staff');
        if ($error) return response()->json(['message' => $error], 422);
        return response()->json(['success' => true] + $this->details($r->fresh()));
    }

    public function handle_request(Request $request, $request_id)
    {
        $req = DB::table('tour_reservation_requests')->where('id', (int) $request_id)->first();
        $r = $req ? Tour_reservation::find($req->reservation_id) : null;
        if (!$r) return response()->json(['message' => 'Request not found.'], 404);
        if (!$this->can($r, 'edit')) return response()->json(['error' => 'Unauthorized'], 403);
        $request->validate(['state' => 'required|in:done,declined', 'answer' => 'nullable|string|max:1000']);
        $error = TourTripService::handle_request((int) $request_id, $request->input('state'), $request->input('answer'), Auth::user());
        if ($error) return response()->json(['message' => $error], 422);
        return response()->json(['success' => true] + $this->details($r->fresh()));
    }

    /** open guest requests (staff: all; guide: own reservations) */
    public function open_requests()
    {
        $all = PermissionService::checkPermission('tour_reservation', 'show');
        return response()->json(DB::table('tour_reservation_requests as q')->join('tour_reservations as r', 'r.id', '=', 'q.reservation_id')
            ->where('q.state', 'open')->when(!$all, fn ($w) => $w->where('r.guide_id', Auth::id()))
            ->orderBy('q.created_at')->limit(100)
            ->get(['q.id', 'q.reservation_id', 'q.type', 'q.new_check_in', 'q.new_days', 'q.new_persons', 'q.message', 'q.created_at', 'r.name', 'r.tour_title', 'r.check_in', 'r.persons']));
    }

    /** printable trip sheet for a date; staff see all (or ?guide_id=), guides their own */
    public function trip_sheet(Request $request)
    {
        $request->validate(['date' => 'nullable|date', 'guide_id' => 'nullable|integer']);
        $all = PermissionService::checkPermission('tour_reservation', 'show');
        $guide = $all ? ($request->filled('guide_id') ? (int) $request->guide_id : null) : (int) Auth::id();
        return response()->json(TourTripService::trip_sheet($request->input('date', today()->toDateString()), $guide));
    }

    // ── guide days off: own, or any guide's with tour_reservation edit ──

    private function off_user(Request $request): ?int
    {
        if ($request->filled('user_id') && (int) $request->user_id !== (int) Auth::id()) {
            return PermissionService::checkPermission('tour_reservation', 'edit') ? (int) $request->user_id : null;
        }
        return (int) Auth::id();
    }

    public function days_off(Request $request)
    {
        $uid = $this->off_user($request);
        if (!$uid) return response()->json(['error' => 'Unauthorized'], 403);
        return response()->json(['user_id' => $uid, 'days_off' => TourTripService::days_off($uid, !$request->boolean('all'))]);
    }

    public function add_day_off(Request $request)
    {
        $uid = $this->off_user($request);
        if (!$uid) return response()->json(['error' => 'Unauthorized'], 403);
        $data = $request->validate([
            'date_from' => 'required|date|after_or_equal:today',
            'date_to' => 'required|date|after_or_equal:date_from',
            'note' => 'nullable|string|max:255',
        ]);
        if (DB::table('guide_days_off')->where('user_id', $uid)->where('date_to', '>=', today())->count() >= 50) {
            return response()->json(['message' => 'Too many periods — delete old ones first.'], 422);
        }
        DB::table('guide_days_off')->insert($data + ['user_id' => $uid, 'created_at' => now(), 'updated_at' => now()]);
        // reservations already in this guide's charge on those days — staff may want to switch them
        $from = \Carbon\Carbon::parse($data['date_from']); $to = \Carbon\Carbon::parse($data['date_to']);
        $clash = TourTripService::open_query()->where('guide_id', $uid)->whereNull('completed_at')
            ->whereDate('check_in', '<=', $to->toDateString())->whereDate('check_in', '>=', $from->copy()->subDays(60)->toDateString())
            ->get()->filter(fn ($r) => TourTripService::end_date($r)->gte($from))
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'tour' => $r->tour_title, 'check_in' => $r->check_in])->values();
        return response()->json(['days_off' => TourTripService::days_off($uid), 'clashes' => $clash], 201);
    }

    public function del_day_off(Request $request, $id)
    {
        $row = DB::table('guide_days_off')->where('id', (int) $id)->first();
        if (!$row) return response()->json(['message' => 'Not found.'], 404);
        if ((int) $row->user_id !== (int) Auth::id() && !PermissionService::checkPermission('tour_reservation', 'edit')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }
        DB::table('guide_days_off')->where('id', $row->id)->delete();
        return response()->json(['days_off' => TourTripService::days_off($row->user_id)]);
    }

    /** a guide's fees for a month: own, or any guide's with tour_reservation show */
    public function fee_statement(Request $request)
    {
        $request->validate(['month' => 'nullable|date_format:Y-m', 'guide_id' => 'nullable|integer']);
        $gid = (int) Auth::id();
        if ($request->filled('guide_id') && (int) $request->guide_id !== $gid) {
            if (!PermissionService::checkPermission('tour_reservation', 'show')) return response()->json(['error' => 'Unauthorized'], 403);
            $gid = (int) $request->guide_id;
        }
        $data = TourTripService::fee_statement($gid, $request->input('month', now()->format('Y-m')));
        $data['guide'] = TourGuideService::contact($gid);
        return response()->json($data);
    }

    // ── reviews (moderation) ──

    public function reviews(Request $request)
    {
        if ($auth = PermissionService::authorize('tour_reservation', 'show')) return $auth;
        return response()->json(DB::table('tour_reviews as v')->leftJoin('tour_reservations as r', 'r.id', '=', 'v.reservation_id')
            ->when($request->filled('tour_id'), fn ($q) => $q->where('v.tour_id', (int) $request->tour_id))
            ->orderByDesc('v.created_at')->limit(300)
            ->get(['v.*', 'r.tour_title', 'r.guide_id', 'r.email']));
    }

    public function set_review(Request $request, $id)
    {
        if ($auth = PermissionService::authorize('tour_reservation', 'edit')) return $auth;
        $request->validate(['published' => 'required|boolean']);
        $n = DB::table('tour_reviews')->where('id', (int) $id)->update(['published' => $request->boolean('published'), 'updated_at' => now()]);
        return $n ? response()->json(['success' => true]) : response()->json(['message' => 'Not found.'], 404);
    }

    public function del_review($id)
    {
        if ($auth = PermissionService::authorize('tour_reservation', 'del')) return $auth;
        DB::table('tour_reviews')->where('id', (int) $id)->delete();
        return response()->json(['success' => true]);
    }
}
