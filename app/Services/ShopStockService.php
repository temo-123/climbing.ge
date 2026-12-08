<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Low stock & demand (docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md#low-stock):
 * an option is "low" when its general-warehouse stock is at or below its minimum
 * (product_options.min_quantity, else config shop.low_stock_default; 0 / NULL = no alert).
 * Demand = buyers waiting for a back-in-stock mail (stock_notifications.notified_at NULL).
 * Made-to-order products (is_manufacturing) and unpublished products are left out.
 */
class ShopStockService
{
    private static function base()
    {
        $general = DB::table('warehouses')->where('general', 1)->value('id');
        $default = max(0, (int) config('shop.low_stock_default', 0));
        return DB::table('product_options as o')
            ->join('products as p', 'p.id', '=', 'o.product_id')
            ->leftJoin('locale_products as lp', 'lp.id', '=', 'p.us_product_id')
            ->leftJoin('warehouses_product_options as w', fn ($j) => $j->on('w.product_option_id', '=', 'o.id')->where('w.warehouse_id', '=', $general ?: 0))
            ->leftJoinSub(
                DB::table('stock_notifications')->whereNull('notified_at')->groupBy('option_id')->selectRaw('option_id, COUNT(*) as waiting'),
                'sn', 'sn.option_id', '=', 'o.id'
            )
            ->where(fn ($q) => $q->whereNull('p.is_manufacturing')->orWhere('p.is_manufacturing', 0))
            ->where('p.published', 1)
            ->selectRaw('o.id, o.name, o.barcode, o.min_quantity, o.product_id, p.url_title, lp.title as product_title,
                COALESCE(w.quantity, 0) as quantity, COALESCE(sn.waiting, 0) as waiting,
                COALESCE(o.min_quantity, ?) as min_used', [$default]);
    }

    /** low (stock ≤ minimum > 0) or wanted (waiting buyers), out of stock first, then most wanted */
    public static function alerts(?string $filter = null): array
    {
        $rows = DB::query()->fromSub(self::base(), 'x')
            ->where(function ($q) use ($filter) {
                if ($filter !== 'wanted') $q->orWhere(fn ($w) => $w->where('min_used', '>', 0)->whereColumn('quantity', '<=', 'min_used'));
                if ($filter !== 'low') $q->orWhere('waiting', '>', 0);
            })
            ->orderByRaw('quantity > 0')->orderByDesc('waiting')->orderBy('quantity')->limit(500)->get();
        return $rows->map(function ($r) {
            $r->is_low = (int) $r->min_used > 0 && (int) $r->quantity <= (int) $r->min_used;
            $r->suggest = $r->is_low ? max(1, (int) $r->min_used * 2 - (int) $r->quantity + (int) $r->waiting) : (int) $r->waiting;
            return $r;
        })->all();
    }

    /** urgent tile: options at or below their minimum */
    public static function low_count(): int
    {
        return DB::query()->fromSub(self::base(), 'x')->where('min_used', '>', 0)->whereColumn('quantity', '<=', 'min_used')->count();
    }

    /** one option's minimum (NULL = shop default) */
    public static function set_min(int $option_id, ?int $min): bool
    {
        return (bool) DB::table('product_options')->where('id', $option_id)->update(['min_quantity' => $min, 'updated_at' => now()]);
    }
}
