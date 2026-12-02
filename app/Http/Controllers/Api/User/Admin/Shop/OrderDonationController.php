<?php

namespace App\Http\Controllers\Api\User\Admin\Shop;

use App\Http\Controllers\Controller;
use App\Models\Shop\Order;
use App\Models\Shop\OrderDonationInfo;
use App\Services\PermissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Donation details of orders with donation products (sale_type = donation):
 * the buyer fills them after checkout, admins see them in Orders → Donations
 * and in the order details. Docs: docs/FUNCTIONS_DOCS/shop/donation_products.md
 */
class OrderDonationController extends Controller
{
    public static function has_donation(int $order_id): bool
    {
        return self::donation_lines()->where('order_products.order_id', $order_id)->exists();
    }

    /**
     * Donation lines — by the product's sale type, or by the line's snapshot when the
     * product has been deleted since (order_products.product_id is then NULL).
     */
    private static function donation_lines()
    {
        return DB::table('order_products')
            ->leftJoin('products', 'products.id', '=', 'order_products.product_id')
            ->where(fn ($q) => $q->where('products.sale_type', 'donation')
                ->orWhere(fn ($q) => $q->whereNull('products.id')->where('order_products.sale_type', 'donation')));
    }

    private function own_order(Request $request, $order_id): ?Order
    {
        return Order::where('id', $order_id)->where('user_id', $request->user()->id)->first();
    }

    /** GET get_order/my_donation_info/{order_id} → { has_donation, info } (buyer's own order) */
    public function my_info(Request $request, $order_id): JsonResponse
    {
        $order = $this->own_order($request, $order_id);
        if (!$order) return response()->json(['error' => 'Order not found'], 404);

        return response()->json([
            'has_donation' => self::has_donation($order->id),
            'info'         => $order->donation_info,
        ]);
    }

    /** POST set_order/donation_info/{order_id} — create or update (buyer's own order with donation products) */
    public function save(Request $request, $order_id): JsonResponse
    {
        $order = $this->own_order($request, $order_id);
        if (!$order) return response()->json(['error' => 'Order not found'], 404);
        if (!self::has_donation($order->id)) {
            return response()->json(['error' => 'This order has no donation products', 'code' => 'no_donation'], 422);
        }

        $validator = Validator::make($request->all(), [
            'display_name'  => 'nullable|string|max:100',
            'is_anonymous'  => 'boolean',
            'dedication'    => 'nullable|string|max:255',
            'message'       => 'nullable|string|max:1000',
            'wants_receipt' => 'boolean',
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();
        $data['is_anonymous'] = (bool) ($data['is_anonymous'] ?? false);
        $data['wants_receipt'] = (bool) ($data['wants_receipt'] ?? false);
        if ($data['is_anonymous']) $data['display_name'] = null;   // anonymous → no name kept

        $info = OrderDonationInfo::updateOrCreate(['order_id' => $order->id], $data);

        return response()->json(['success' => true, 'info' => $info]);
    }

    /** GET get_order/get_donation_infos — admin: every order with donation products, with or without info */
    public function admin_list(): JsonResponse
    {
        if ($auth = PermissionService::authorize('order', 'show')) return $auth;

        $order_ids = self::donation_lines()->distinct()->pluck('order_products.order_id');

        $lines = self::donation_lines()
            ->leftJoin('locale_products as lp', 'lp.id', '=', 'products.us_product_id')
            ->whereIn('order_products.order_id', $order_ids)
            ->get(['order_products.order_id', 'order_products.quantity', 'order_products.total_price', 'products.url_title',
                DB::raw('COALESCE(lp.title, order_products.product_title) as title')])
            ->groupBy('order_id');

        $orders = Order::whereIn('id', $order_ids)
            ->with(['donation_info', 'user:id,name,surname,email'])
            ->latest('id')
            ->get();

        return response()->json($orders->map(function (Order $o) use ($lines) {
            $l = $lines->get($o->id, collect());
            $i = $o->donation_info;
            return [
                'id'             => $o->id,
                'order_id'       => $o->id,
                'status'         => $o->status,
                'created_at'     => (string) $o->created_at,
                'buyer_name'     => $o->user ? trim($o->user->name . ' ' . $o->user->surname) : null,
                'buyer_email'    => $o->user->email ?? null,
                'products_label' => $l->map(fn ($x) => ($x->title ?: ($x->url_title ?: '—')) . ' × ' . $x->quantity)->implode(', '),
                'donation_total' => round((float) $l->sum('total_price'), 2),
                'has_info'       => (bool) $i,
                'display_name'   => $i->display_name ?? null,
                'is_anonymous'   => (bool) ($i->is_anonymous ?? false),
                'dedication'     => $i->dedication ?? null,
                'message'        => $i->message ?? null,
                'wants_receipt'  => (bool) ($i->wants_receipt ?? false),
            ];
        })->values());
    }
}
