<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Controller;
use App\Models\Shop\Rental\Rental;
use App\Services\GearRentalService;
use Illuminate\Http\Request;

/**
 * "My gear rentals" — read-only list of the logged-in user's own rentals
 * (rentals.user_id). No booking: gear is taken and brought back at the shop.
 * Staff-only data (personal no., ID photo, notes, who made it) is never returned.
 * docs/FUNCTIONS_DOCS/shop/gear_rental.md#my-gear-rentals
 */
class MyRentalController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $rentals = Rental::with(['items.gear:id,us_name,ka_name', 'warehouse:id,name,address'])
            ->where('user_id', $user->id)
            ->orderByRaw("status = 'active' DESC")->orderByDesc('start_at')
            ->limit(100)->get();

        $lang = $user->lang === 'ka' ? 'ka' : 'us';
        return response()->json([
            'rentals' => $rentals->map(fn (Rental $r) => [
                'id' => $r->id,
                'status' => $r->status,
                'is_overdue' => $r->is_overdue,
                'start_at' => optional($r->start_at)->toDateTimeString(),
                'due_at' => optional($r->due_at)->toDateTimeString(),
                'returned_at' => optional($r->returned_at)->toDateTimeString(),
                'days' => $r->days,
                'place' => trim(optional($r->warehouse)->name . (optional($r->warehouse)->address ? ', ' . $r->warehouse->address : '')),
                'items' => $r->items->map(fn ($i) => [
                    'name' => $i->gear ? $i->gear->name_for($lang) : $i->gear_name,
                    'quantity' => $i->quantity,
                    'out' => $i->outstanding,
                    'line_total' => $i->line_total,
                ])->values(),
                'total' => $r->total,
                'late_fee' => $r->late_fee,
                'damage_charge' => $r->damage_charge,
                'grand_total' => $r->grand_total,
                'deposit' => $r->deposit,
                'deposit_returned' => $r->deposit_returned,
                'is_paid' => (bool) $r->paid_at,
            ])->values(),
            'currency' => GearRentalService::CURRENCY,
        ]);
    }
}
