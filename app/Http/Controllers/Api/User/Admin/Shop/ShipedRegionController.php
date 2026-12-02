<?php

namespace App\Http\Controllers\Api\User\Admin\Shop;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

use App\Models\Shop\Shiped_region;
use App\Services\PermissionService;

class ShipedRegionController extends Controller
{
    public function get_activ_region(Request $request)
    {
        if ($auth = PermissionService::authorize('shipping_region', 'show')) return $auth;
        return Shiped_region::where('id',strip_tags($request->region_id))->first();
    }

    public function add_region(Request $request)
    {
        $auth = PermissionService::authorize('shipping_region', 'add');
        if ($auth) return $auth;
        
        $adding_item = new Shiped_region;

        $adding_item['region'] = $request['adding_data']['region'];
        $adding_item['shiping_price'] = $request['adding_data']['shiping_price'];
        $adding_item['ship_min_price'] = $request['adding_data']['ship_min_price'];
        $adding_item['free_shiping_price_after'] = $request['adding_data']['free_shiping_price_after'];

        $adding_item->save();
    }

    public function edit_region(Request $request)
    {
        $auth = PermissionService::authorize('shipping_region', 'edit');
        if ($auth) return $auth;
        
        $editing_item = Shiped_region::where('id',strip_tags($request->region_id))->first();
        
        $editing_item['region'] = $request['editing_data']['region'];
        $editing_item['shiping_price'] = $request['editing_data']['shiping_price'];
        $editing_item['ship_min_price'] = $request['editing_data']['ship_min_price'];
        $editing_item['free_shiping_price_after'] = $request['editing_data']['free_shiping_price_after'];

        $editing_item->update();
    }

    public function del_region(Request $request)
    {
        $auth = PermissionService::authorize('shipping_region', 'del');
        if ($auth) return $auth;
        
        $deliting_item = Shiped_region::where('id',strip_tags($request->region_id))->first();
        if (!$deliting_item) return response()->json(['message' => 'Not found'], 404);
        if ($used = self::used_by_orders([$deliting_item->id])) return $used;
        $deliting_item ->delete();
    }

    /**
     * An order's delivery address names its region (invoice, shipping rule), so a
     * region some order was shipped to is never deleted — edit it instead.
     * Addresses that are on no order may lose their region: checkout then asks
     * the customer to pick one (OrderPlacementService, `address_region_missing`).
     * docs/BACKEND/DATA_DELETION.md
     */
    private static function used_by_orders(array $ids)
    {
        $user = DB::table('user_adreses as a')->whereIn('a.region_id', $ids)
            ->where(function ($q) {
                $q->whereExists(fn ($e) => $e->from('user_adrese_order as p')->whereColumn('p.user_adrese_id', 'a.id'))
                  ->orWhereExists(fn ($e) => $e->from('orders as o')->whereColumn('o.adres_id', 'a.id'));
            })->count();
        $custom = DB::table('custom_order_addresses as a')->whereIn('a.region_id', $ids)
            ->whereExists(fn ($e) => $e->from('custom_order_addresses_order as p')->whereColumn('p.custom_order_address_id', 'a.id'))
            ->count();
        $n = $user + $custom;
        return $n
            ? response()->json(['message' => "Orders were shipped to this region ($n order addresses). Edit the region instead of deleting it."], 422)
            : null;
    }

    /**
     * Bulk delete shipping regions — refused while orders were shipped to one of them.
     */
    public function bulk_delete(Request $request)
    {
        $auth = PermissionService::authorize('shipping_region', 'del');
        if ($auth) return $auth;

        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        if ($used = self::used_by_orders($request->ids)) return $used;
        $deleted_count = Shiped_region::destroy($request->ids);

        return response()->json(['success' => true, 'count' => $deleted_count]);
    }
}

