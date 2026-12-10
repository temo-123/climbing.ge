<?php

namespace App\Http\Controllers\Api\User\Admin\Shop;

use App\Http\Controllers\Controller;
use App\Models\Shop\Order;
use App\Services\PermissionService;
use App\Services\ShopOrderToolsService;
use App\Services\ShopStockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Stock alerts (low stock + "notify me" demand) and the pick list for open orders.
 * docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md
 */
class ShopToolsController extends Controller
{
    public function stock_alerts(Request $request)
    {
        if ($auth = PermissionService::authorize('product', 'show')) return $auth;
        $filter = in_array($request->query('filter'), ['low', 'wanted'], true) ? $request->query('filter') : null;
        return response()->json([
            'rows' => ShopStockService::alerts($filter),
            'default_min' => (int) config('shop.low_stock_default', 0),
            // badge of the Warehouses page → Stock alerts tab (same number as the menu badge)
            'low_count' => ShopStockService::low_count(),
        ]);
    }

    public function set_min(Request $request, $option_id)
    {
        if ($auth = PermissionService::authorize('product_option', 'edit')) return $auth;
        $request->validate(['min_quantity' => 'nullable|integer|min:0|max:100000']);
        $min = $request->input('min_quantity');
        $ok = ShopStockService::set_min((int) $option_id, $min === null || $min === '' ? null : (int) $min);
        return $ok ? response()->json(['success' => true]) : response()->json(['message' => 'Option not found.'], 404);
    }

    public function pick_list(Request $request)
    {
        if ($auth = PermissionService::authorize('order', 'show')) return $auth;
        return response()->json(ShopOrderToolsService::pick_list($request->boolean('with_packed')));
    }

    public function set_packed(Request $request, $order_id)
    {
        if ($auth = PermissionService::authorize('order', 'edit')) return $auth;
        $request->validate(['packed' => 'required|boolean']);
        $o = Order::find((int) $order_id);
        if (!$o) return response()->json(['message' => 'Order not found.'], 404);
        if ((int) $o->confirm !== 1) return response()->json(['message' => 'This order is not confirmed yet.'], 422);
        ShopOrderToolsService::set_packed($o, $request->boolean('packed'), Auth::user());
        return response()->json(['success' => true, 'packed_at' => $o->fresh()->packed_at]);
    }

    /** staff "Today" page — each block only with its permission (TodayService) */
    public function today()
    {
        $any = collect([['order'], ['gear_rental'], ['tour_reservation'], ['tour_guide'], ['product']])->contains(fn ($p) => PermissionService::checkPermission($p[0], 'show'));
        if (!$any) return response()->json(['error' => 'Unauthorized'], 403);
        return response()->json(\App\Services\TodayService::build());
    }
}
