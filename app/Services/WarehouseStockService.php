<?php

namespace App\Services;

use App\Models\Shop\Product;
use App\Models\Shop\Product_option;
use App\Models\User\Warehouse;
use Illuminate\Support\Facades\DB;

/**
 * Stock screens of the admin panel (docs/FUNCTIONS_DOCS/shop/warehouse_stock.md):
 *  - overview(): one warehouse's options as flat rows (product title, brand, category,
 *    photo, price, stock, value, low flag) for the warehouse page filters / search / sort;
 *    with $missing also every option NOT in this warehouse (stock 0), to add it in one click;
 *  - product_matrix() / save_product_stock(): one product's options × every warehouse,
 *    the "Stock in warehouses" modal on the product options page.
 * Stock lives in warehouses_product_options (no row = 0; a 0 quantity removes the row).
 */
class WarehouseStockService
{
    public const MAX_QTY = 1000000;
    public const CONFLICT = 'The stock changed while this page was open (probably a new order). Nothing was saved: check the new numbers and save again.';

    public static function overview(Warehouse $w, bool $missing = false): array
    {
        $default_min = max(0, (int) config('shop.low_stock_default', 0));

        $q = DB::table('product_options as o')
            ->join('products as p', 'p.id', '=', 'o.product_id')
            ->leftJoin('locale_products as lp', 'lp.id', '=', 'p.us_product_id')
            ->leftJoin('locale_products as lk', 'lk.id', '=', 'p.ka_product_id')
            ->leftJoin('product_brands as b', 'b.id', '=', 'p.brand_id')
            ->leftJoin('locale_brands as lb', 'lb.id', '=', 'b.us_brand_id')
            ->leftJoin('product_subcategories as sc', 'sc.id', '=', 'p.subcategory_id')
            ->leftJoin('product_categories as c', 'c.id', '=', 'sc.category_id');

        if ($missing) {
            $q->leftJoin('warehouses_product_options as w', fn ($j) => $j->on('w.product_option_id', '=', 'o.id')->where('w.warehouse_id', '=', $w->id));
        } else {
            $q->join('warehouses_product_options as w', fn ($j) => $j->on('w.product_option_id', '=', 'o.id')->where('w.warehouse_id', '=', $w->id));
        }

        $rows = $q->selectRaw('o.id, o.name, o.barcode, o.price, o.currency, o.discount, o.min_quantity, o.product_id,
                p.url_title, p.published, p.sale_type, lp.title as title_us, lk.title as title_ka,
                p.brand_id, lb.title as brand, sc.id as subcategory_id, sc.us_name as subcategory, c.id as category_id, c.us_name as category,
                w.quantity, w.updated_at as stock_updated_at')
            ->orderBy('lp.title')->orderBy('o.id')
            ->get();

        $photos = MailProductService::option_photos($rows->pluck('id')->all());
        // stock of the same option in the other warehouses (to move / compare)
        $elsewhere = DB::table('warehouses_product_options as x')->join('warehouses as wh', 'wh.id', '=', 'x.warehouse_id')
            ->whereIn('x.product_option_id', $rows->pluck('id'))->where('x.warehouse_id', '!=', $w->id)->where('x.quantity', '>', 0)
            ->get(['x.product_option_id', 'wh.name', 'x.quantity'])->groupBy('product_option_id');

        return $rows->map(function ($r) use ($photos, $elsewhere, $default_min) {
            $qty = $r->quantity === null ? null : (int) $r->quantity;
            $min = $r->min_quantity !== null ? (int) $r->min_quantity : $default_min;
            $price = (float) $r->price;
            return [
                'id'           => (int) $r->id,
                'name'         => $r->name,
                'barcode'      => $r->barcode,
                'price'        => $price,
                'sale_price'   => round($price * (1 - max(0, min(100, (int) $r->discount)) / 100), 2),
                'currency'     => $r->currency ?: '₾',
                'image'        => $photos[(int) $r->id] ?? null,
                'in_warehouse' => $qty !== null,
                'quantity'     => max(0, (int) $qty),
                'min'          => $min,
                'is_low'       => $qty !== null && $min > 0 && $qty <= $min,
                'value'        => round($price * max(0, (int) $qty), 2),
                'stock_updated_at' => $r->stock_updated_at,
                'elsewhere'    => ($elsewhere->get($r->id) ?? collect())->map(fn ($e) => ['name' => $e->name, 'quantity' => (int) $e->quantity])->values(),
                'product'      => [
                    'id'          => (int) $r->product_id,
                    'title'       => $r->title_us ?: ($r->title_ka ?: $r->url_title),
                    'title_ka'    => $r->title_ka,
                    'url_title'   => $r->url_title,
                    'published'   => (int) $r->published === 1,
                    'sale_type'   => $r->sale_type,
                    'brand_id'    => $r->brand_id ? (int) $r->brand_id : null,
                    'brand'       => $r->brand,
                    'category_id' => $r->category_id ? (int) $r->category_id : null,
                    'category'    => $r->category,
                    'subcategory' => $r->subcategory,
                ],
            ];
        })->values()->all();
    }

    /** one product: its options (with photo) × every warehouse, quantities filled in */
    public static function product_matrix(Product $p): array
    {
        $warehouses = Warehouse::orderByDesc('general')->orderBy('name')->get(['id', 'name', 'general', 'is_sale_point']);
        $options = Product_option::where('product_id', $p->id)->orderBy('id')->get(['id', 'name', 'barcode', 'price', 'currency']);
        $stock = DB::table('warehouses_product_options')->whereIn('product_option_id', $options->pluck('id'))
            ->get(['product_option_id', 'warehouse_id', 'quantity']);
        $photos = MailProductService::option_photos($options->pluck('id')->all());

        return [
            'product_id' => $p->id,
            'sale_type'  => $p->sale_type,
            'warehouses' => $warehouses->map(fn ($w) => [
                'id' => $w->id, 'name' => $w->name, 'general' => (bool) $w->general, 'is_sale_point' => (bool) $w->is_sale_point,
            ])->values(),
            'options' => $options->map(function ($o) use ($stock, $photos) {
                $mine = $stock->where('product_option_id', $o->id);
                $q = [];
                foreach ($mine as $s) $q[$s->warehouse_id] = max(0, (int) $s->quantity);
                return [
                    'id' => $o->id, 'name' => $o->name, 'barcode' => $o->barcode,
                    'price' => (float) $o->price, 'currency' => $o->currency ?: '₾',
                    'image' => $photos[$o->id] ?? null,
                    'stock' => (object) $q,   // warehouse_id => quantity
                    'total' => array_sum($q),
                ];
            })->values(),
        ];
    }

    /**
     * $changes: [{option_id, warehouse_id, quantity, was?}] — mode 'set': the new stock,
     * mode 'add': added to the current stock (a delivery). A result of 0 removes the row.
     * Only this product's options; unknown warehouses are refused. One transaction.
     * `was` (mode set) = the number the user saw; if it changed meanwhile nothing is saved.
     * @return array{ok: bool, error?: string, conflict?: bool, changed?: int}
     */
    public static function save_product_stock(Product $p, array $changes, string $mode = 'set'): array
    {
        $option_ids = Product_option::where('product_id', $p->id)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $warehouse_ids = Warehouse::pluck('id')->map(fn ($id) => (int) $id)->all();

        $clean = [];
        foreach ($changes as $c) {
            $o = (int) ($c['option_id'] ?? 0);
            $w = (int) ($c['warehouse_id'] ?? 0);
            $qty = $c['quantity'] ?? null;
            if (!in_array($o, $option_ids, true)) return ['ok' => false, 'error' => 'Option does not belong to this product'];
            if (!in_array($w, $warehouse_ids, true)) return ['ok' => false, 'error' => 'Warehouse not found'];
            if (!is_numeric($qty) || (int) $qty != $qty) return ['ok' => false, 'error' => 'Quantity must be a whole number'];
            $qty = (int) $qty;
            if ($mode === 'set' && ($qty < 0 || $qty > self::MAX_QTY)) return ['ok' => false, 'error' => 'Quantity must be between 0 and ' . self::MAX_QTY];
            if ($mode === 'add' && abs($qty) > self::MAX_QTY) return ['ok' => false, 'error' => 'Quantity is too big'];
            $clean[$o . ':' . $w] = ['o' => $o, 'w' => $w, 'qty' => $qty, 'was' => isset($c['was']) ? (int) $c['was'] : null];
        }

        try {
            $changed = DB::transaction(function () use ($clean, $mode) {
                $changed = 0;
                foreach ($clean as $c) {
                    $current = self::locked_quantity($c['w'], $c['o']);
                    if ($mode === 'set' && $c['was'] !== null && $c['was'] !== (int) $current) throw new \DomainException(self::CONFLICT);
                    $new = min($mode === 'add' ? max(0, (int) $current + $c['qty']) : $c['qty'], self::MAX_QTY);
                    if ($new === (int) $current) continue;
                    self::write($c['w'], $c['o'], $current, $new);
                    $changed++;
                }
                return $changed;
            }, 3);
        } catch (\DomainException $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'conflict' => true];   // nothing was saved
        }

        return ['ok' => true, 'changed' => $changed];
    }

    /**
     * New stock of one option. $was = the number the user saw: when an order changed it
     * meanwhile nothing is saved and the answer is false.
     */
    public static function set_quantity(int $warehouse_id, int $option_id, int $quantity, ?int $was = null): bool
    {
        return DB::transaction(function () use ($warehouse_id, $option_id, $quantity, $was) {
            $current = self::locked_quantity($warehouse_id, $option_id);
            if ($was !== null && $was !== (int) $current) return false;
            self::write($warehouse_id, $option_id, $current, $quantity);
            return true;
        }, 3);
    }

    public static function add_quantity(int $warehouse_id, int $option_id, int $quantity): void
    {
        DB::transaction(function () use ($warehouse_id, $option_id, $quantity) {
            $current = self::locked_quantity($warehouse_id, $option_id);
            self::write($warehouse_id, $option_id, $current, (int) $current + $quantity);
        }, 3);
    }

    /** False when the first warehouse doesn't have that many. */
    public static function move(int $from_id, int $to_id, int $option_id, int $quantity): bool
    {
        return DB::transaction(function () use ($from_id, $to_id, $option_id, $quantity) {
            // always the same lock order, so two opposite moves can't block each other
            $current = [];
            foreach ([min($from_id, $to_id), max($from_id, $to_id)] as $id) $current[$id] = self::locked_quantity($id, $option_id);
            if ((int) $current[$from_id] < $quantity) return false;
            self::write($from_id, $option_id, $current[$from_id], $current[$from_id] - $quantity);
            self::write($to_id, $option_id, $current[$to_id], (int) $current[$to_id] + $quantity);
            return true;
        }, 3);
    }

    private static function row(int $warehouse_id, int $option_id)
    {
        return DB::table('warehouses_product_options')->where('warehouse_id', $warehouse_id)->where('product_option_id', $option_id);
    }

    /** null = no row. Call inside a transaction: an order can't take stock until it ends. */
    private static function locked_quantity(int $warehouse_id, int $option_id): ?int
    {
        $quantity = self::row($warehouse_id, $option_id)->lockForUpdate()->value('quantity');
        return $quantity === null ? null : (int) $quantity;
    }

    private static function write(int $warehouse_id, int $option_id, ?int $current, int $new): void
    {
        if ($new <= 0) {
            self::row($warehouse_id, $option_id)->delete();
        } elseif ($current !== null) {
            self::row($warehouse_id, $option_id)->update(['quantity' => $new, 'updated_at' => now()]);
        } else {
            DB::table('warehouses_product_options')->insert(['product_option_id' => $option_id, 'warehouse_id' => $warehouse_id, 'quantity' => $new, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
