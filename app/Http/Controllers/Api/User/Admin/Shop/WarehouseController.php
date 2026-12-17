<?php

namespace App\Http\Controllers\Api\User\Admin\Shop;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

use App\Models\User\Warehouse;
use App\Models\User\Warehouse_user;
use App\Models\Shop\Product_option;
use App\Models\Shop\ProductOptionCombination;

use App\Services\PermissionService;
use App\Services\WarehouseStockService;
use App\Models\Shop\Product;

class WarehouseController extends Controller
{
    public function get_warehouses () {
        $auth = PermissionService::authorize('warehouse', 'show');
        if ($auth) return $auth;
        return Warehouse::all();
    }

    public function add_warehouse (Request $request) {
        $auth = PermissionService::authorize('warehouse', 'add');
        if ($auth) return $auth;
        $warehouse = Warehouse::create($request->all('data')['data']);
        return response()->json($warehouse, 201);
    }

    public function edit_warehouse (Request $request) {
        $auth = PermissionService::authorize('warehouse', 'edit');
        if ($auth) return $auth;
        $warehouse = Warehouse::find($request->id);
        if (!$warehouse) {
            return response()->json(['error' => 'Not found'], 400);
        }
        $warehouse->update($request->all('data')['data']);
        return response()->json($warehouse);
    }

    public function get_editing_warehouse (Request $request) {
        $auth = PermissionService::authorize('warehouse', 'show');
        if ($auth) return $auth;
        return Warehouse::find($request->id);
    }

    public function get_warehouse_data(Request $request) {
        $auth = PermissionService::authorize('warehouse', 'show');
        if ($auth) return $auth;
        return Warehouse::find($request->id);
    }

    public function get_activ_warehouse (Request $request) {
        $auth = PermissionService::authorize('warehouse', 'show');
        if ($auth) return $auth;
        return Warehouse::find($request->id);
    }

    public function del_warehouse (Request $request) {
        $auth = PermissionService::authorize('warehouse', 'del');
        if ($auth) return $auth;
        if ($blocked = self::stock_left([(int) $request->id])) return $blocked;
        $deleted = Warehouse::where('id', $request->id)->delete();
        return response()->json(['deleted' => $deleted > 0], $deleted ? 200 : 400);
    }

    /**
     * A warehouse that still holds stock is not deleted — the stock rows would go
     * with it (warehouses_product_options cascades). Empty stock rows are fine.
     * Orders keep their history (orders.warehouse_id → NULL).
     */
    private static function stock_left(array $ids)
    {
        $left = DB::table('warehouses_product_options')->whereIn('warehouse_id', $ids)->where('quantity', '>', 0)->count();
        return $left
            ? response()->json(['message' => "This warehouse still holds stock ($left product options). Move or write off the stock first."], 422)
            : null;
    }

    /**
     * Bulk delete warehouses. No cascading side effects handled here (pivot rows
     * are managed by the DB / warehouse relation code paths elsewhere), so a
     * plain destroy() is safe.
     */
    public function bulk_delete (Request $request) {
        $auth = PermissionService::authorize('warehouse', 'del');
        if ($auth) return $auth;

        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        if ($blocked = self::stock_left($request->ids)) return $blocked;
        $deleted_count = Warehouse::destroy($request->ids);

        return response()->json(['success' => true, 'count' => $deleted_count]);
    }

    // --- Warehouse ↔ User (restricted "shop manager" sale-point assignment) ---

    // Warehouses eligible to be assigned to a warehouse-restricted seller.
    public function get_sale_point_warehouses() {
        $auth = PermissionService::authorize('warehouse', 'show');
        if ($auth) return $auth;
        return Warehouse::where('is_sale_point', 1)->get(['id', 'name']);
    }

    public function get_user_warehouse($user_id) {
        $auth = PermissionService::authorize('warehouse', 'edit');
        if ($auth) return $auth;
        return Warehouse_user::with('warehouse')->where('user_id', $user_id)->first();
    }

    public function assign_user_warehouse(Request $request, $user_id) {
        $auth = PermissionService::authorize('warehouse', 'edit');
        if ($auth) return $auth;

        if (!$request->warehouse_id) {
            Warehouse_user::where('user_id', $user_id)->delete();
            return response()->json(['assigned' => false]);
        }

        $warehouse = Warehouse::where('id', $request->warehouse_id)->where('is_sale_point', 1)->first();
        if (!$warehouse) {
            return response()->json(['error' => 'Not a valid sale-point warehouse'], 422);
        }

        $assignment = Warehouse_user::updateOrCreate(
            ['user_id' => $user_id],
            ['warehouse_id' => $warehouse->id]
        );

        return response()->json($assignment);
    }

    // --- Stock screens (WarehouseStockService, docs/FUNCTIONS_DOCS/shop/warehouse_stock.md) ---

    // GET get_warehouse/stock_overview/{id}?missing=1 — flat rows for the warehouse page
    // (search / filters / sort run in the browser); missing=1 adds options not stocked here.
    public function stock_overview(Request $request) {
        if ($auth = PermissionService::authorize('warehouse', 'show')) return $auth;
        $warehouse = Warehouse::find($request->id);
        if (!$warehouse) return response()->json(['error' => 'Warehouse not found'], 404);

        return response()->json([
            'warehouse' => $warehouse->only(['id', 'name', 'general', 'is_sale_point']),
            'rows'      => WarehouseStockService::overview($warehouse, (bool) $request->boolean('missing')),
        ]);
    }

    // GET get_warehouse/product_stock/{product_id} — options × warehouses
    public function product_stock(Request $request) {
        if ($auth = PermissionService::authorize('warehouse', 'show')) return $auth;
        $product = Product::find($request->product_id);
        if (!$product) return response()->json(['error' => 'Product not found'], 404);
        return response()->json(WarehouseStockService::product_matrix($product));
    }

    // POST set_warehouse/product_stock/{product_id} {mode: set|add, changes: [{option_id, warehouse_id, quantity}]}
    public function save_product_stock(Request $request) {
        if ($auth = PermissionService::authorize('warehouse', 'edit')) return $auth;
        $product = Product::find($request->product_id);
        if (!$product) return response()->json(['error' => 'Product not found'], 404);
        $changes = $request->input('changes');
        if (!is_array($changes) || !$changes || count($changes) > 500) return response()->json(['error' => 'Nothing to save'], 422);

        $res = WarehouseStockService::save_product_stock($product, $changes, $request->input('mode') === 'add' ? 'add' : 'set');
        if (!$res['ok']) return response()->json(['error' => $res['error']], 422);

        return response()->json(['changed' => $res['changed']] + WarehouseStockService::product_matrix($product));
    }

    // --- Warehouse-ProductOption Relations ---

    public function add_product_option_to_warehouse(Request $request) {
        $auth = PermissionService::authorize('warehouse', 'edit');
        if ($auth) return $auth;
        $warehouse = Warehouse::find($request->id);
        if (!$warehouse) {
            return response()->json(['error' => 'Warehouse not found'], 400);
        }

        $productOption = Product_option::find($request->product_option_id);
        if (!$productOption) {
            return response()->json(['error' => 'Product option not found'], 400);
        }

        if($warehouse->productOptions()->where('product_option_id', $request->product_option_id)->exists()){
            $warehouse->productOptions()->where('product_option_id', $request->product_option_id)->first();
            $existing = $warehouse->productOptions()->where('product_option_id', $request->product_option_id)->first();
            $quantity = $request->quantity ?? 0;
            $warehouse->productOptions()->updateExistingPivot($request->product_option_id, [
                'quantity' => $quantity + $existing->pivot->quantity
            ]);

            return response()->json(['success' => true, 'message' => 'Product option quantity updated in warehouse']);
        }
        else{
            // Attach with quantity (default to 0 if not provided)
            $quantity = $request->quantity ?? 0;
            $warehouse->productOptions()->attach($request->product_option_id, ['quantity' => $quantity]);
            
            return response()->json(['success' => true, 'message' => 'Product option added to warehouse']);
        }
    }

    public function remove_product_option_from_warehouse(Request $request) {
        $auth = PermissionService::authorize('warehouse', 'edit');
        if ($auth) return $auth;
        $warehouse = Warehouse::find($request->id);
        if (!$warehouse) {
            return response()->json(['error' => 'Warehouse not found'], 400);
        }
        $warehouse->productOptions()->detach($request->product_option_id);
        return response()->json(['success' => true]);
    }

    public function get_warehouse_product_options(Request $request) {
        $auth = PermissionService::authorize('warehouse', 'show');
        if ($auth) return $auth;
        $warehouse = Warehouse::find($request->id);
        if (!$warehouse) {
            return response()->json(['error' => 'Warehouse not found'], 400);
        }
        return $warehouse->productOptions()->with(['images', 'product.brand.us_brand', 'product.product_subcategory.category'])->get();
    }

    public function get_warehouse_product_options_grouped_by_product(Request $request) {
        $auth = PermissionService::authorize('warehouse', 'show');
        if ($auth) return $auth;
        $warehouse = Warehouse::find($request->id);
        if (!$warehouse) {
            return response()->json(['error' => 'Warehouse not found'], 400);
        }

        $productOptions = $warehouse->productOptions()->with(['images', 'product.brand.us_brand', 'product.product_subcategory.category'])->get();

        // Group options by product
        $groupedOptions = $productOptions->groupBy('product_id')->map(function ($options) {
            $firstOption = $options->first();
            return [
                'product_id' => $firstOption->product_id,
                'product_name' => $firstOption->product->url_title ?? 'Unknown Product',
                'product' => $firstOption->product,
                'options' => $options
            ];
        })->values();

        return response()->json($groupedOptions);
    }

    /**
     * Option combinations with at least one part in this warehouse: each part's
     * quantity per combination and stock here, and how many whole combinations
     * (sets) the warehouse can make = min(floor(stock ÷ per set)).
     * Docs: docs/FUNCTIONS_DOCS/shop/option_combinations.md
     */
    public function get_warehouse_combinations(Request $request) {
        $auth = PermissionService::authorize('warehouse', 'show');
        if ($auth) return $auth;
        $warehouse = Warehouse::find($request->id);
        if (!$warehouse) {
            return response()->json(['error' => 'Warehouse not found'], 400);
        }

        $stock = DB::table('warehouses_product_options')->where('warehouse_id', $warehouse->id)
            ->pluck('quantity', 'product_option_id');
        $combo_ids = DB::table('product_option_combination_items')
            ->whereIn('product_option_id', $stock->keys())->distinct()->pluck('combination_id');

        $combinations = ProductOptionCombination::with(['options.product:id,url_title', 'product:id,url_title'])
            ->whereIn('id', $combo_ids)->orderBy('name')->get()
            ->map(function ($combo) use ($stock) {
                $parts = $combo->options->map(function ($opt) use ($stock) {
                    $per_set = ProductOptionCombination::per_unit($opt);
                    $qty = max(0, (int) ($stock[$opt->id] ?? 0));
                    return [
                        'option_id'    => $opt->id,
                        'option_name'  => $opt->name,
                        'product_name' => $opt->product->url_title ?? null,
                        'per_set'      => $per_set,
                        'stock'        => $qty,
                        'sets'         => intdiv($qty, $per_set),
                    ];
                })->values();
                return [
                    'id'           => $combo->id,
                    'name'         => $combo->name,
                    'product_id'   => $combo->product_id,
                    'product_name' => $combo->product->url_title ?? null,
                    'parts'        => $parts,
                    'sets'         => $parts->isEmpty() ? 0 : (int) $parts->min('sets'),
                ];
            })->values();

        return response()->json(['combinations' => $combinations]);
    }

    public function edit_product_option_quantity(Request $request) {
        $auth = PermissionService::authorize('warehouse', 'edit');
        if ($auth) return $auth;
        $warehouse = Warehouse::find($request->id);
        if (!$warehouse) {
            return response()->json(['error' => 'Warehouse not found'], 400);
        }

        $productOption = Product_option::find($request->product_option_id);
        if (!$productOption) {
            return response()->json(['error' => 'Product option not found'], 400);
        }

        $quantity = $request->quantity ?? 0;

        if ($quantity <= 0) {
            // If quantity is 0 or negative, remove the product option from warehouse
            $warehouse->productOptions()->detach($request->product_option_id);
            return response()->json(['success' => true, 'message' => 'Product option removed from warehouse due to zero quantity']);
        }

        // Update the quantity in the pivot table
        $warehouse->productOptions()->updateExistingPivot($request->product_option_id, [
            'quantity' => $quantity
        ]);

        return response()->json(['success' => true, 'message' => 'Quantity updated successfully']);
    }

    public function delete_product_option_from_warehouse(Request $request) {
        $auth = PermissionService::authorize('warehouse', 'edit');
        if ($auth) return $auth;
        $warehouse = Warehouse::find($request->id);
        if (!$warehouse) {
            return response()->json(['error' => 'Warehouse not found'], 400);
        }

        $productOption = Product_option::find($request->product_option_id);
        if (!$productOption) {
            return response()->json(['error' => 'Product option not found'], 400);
        }

        $warehouse->productOptions()->detach($request->product_option_id);
        return response()->json(['success' => true, 'message' => 'Product option removed from warehouse']);
    }

    public function get_product_option_details(Request $request) {
        $auth = PermissionService::authorize('warehouse', 'show');
        if ($auth) return $auth;
        $warehouse = Warehouse::find($request->id);
        if (!$warehouse) {
            return response()->json(['error' => 'Warehouse not found'], 400);
        }

        $productOption = Product_option::find($request->product_option_id);
        if (!$productOption) {
            return response()->json(['error' => 'Product option not found'], 400);
        }

        // Get the pivot data for this warehouse and product option
        $pivotData = $warehouse->productOptions()->where('product_option_id', $request->product_option_id)->first();
        return response()->json([
            'product_option' => $productOption,
            'warehouse_quantity' => $pivotData ? $pivotData->pivot->quantity : 0
        ]);
    }

    public function scan_barcode_to_warehouse(Request $request) {
        $auth = PermissionService::authorize('warehouse', 'edit');
        if ($auth) return $auth;

        $warehouse = Warehouse::find($request->id);
        if (!$warehouse) {
            return response()->json(['error' => 'Warehouse not found'], 400);
        }

        $barcode = trim($request->barcode ?? '');
        if (!$barcode) {
            return response()->json(['error' => 'Barcode is required'], 422);
        }

        $productOption = Product_option::where('barcode', $barcode)->first();
        if (!$productOption) {
            return response()->json(['error' => 'No product option found with this barcode'], 404);
        }

        $quantity = (int)($request->quantity ?? 1);
        if ($quantity < 1) $quantity = 1;

        if ($warehouse->productOptions()->where('product_option_id', $productOption->id)->exists()) {
            $existing = $warehouse->productOptions()->where('product_option_id', $productOption->id)->first();
            $warehouse->productOptions()->updateExistingPivot($productOption->id, [
                'quantity' => $existing->pivot->quantity + $quantity
            ]);
        } else {
            $warehouse->productOptions()->attach($productOption->id, ['quantity' => $quantity]);
        }

        return response()->json([
            'success' => true,
            'product_option' => $productOption->load('product'),
            'message' => 'Product added to warehouse'
        ]);
    }

    public function migrate_product_option(Request $request) {
        $auth = PermissionService::authorize('warehouse', 'edit');
        if ($auth) return $auth;
        $fromWarehouse = Warehouse::find($request->id);

        if (!$fromWarehouse) {
            return response()->json(['error' => 'From warehouse not found'], 400);
        }

        $toWarehouse = Warehouse::find($request->to_warehouse_id);
        if (!$toWarehouse) {
            return response()->json(['error' => 'To warehouse not found'], 400);
        }

        if ($fromWarehouse->id == $toWarehouse->id) {
            return response()->json(['error' => 'Cannot migrate to the same warehouse'], 400);
        }

        $productOption = Product_option::find($request->product_option_id);
        if (!$productOption) {
            return response()->json(['error' => 'Product option not found'], 400);
        }

        $pivotData = $fromWarehouse->productOptions()->where('product_option_id', $request->product_option_id)->first();
        if (!$pivotData) {
            return response()->json(['error' => 'Product option not in from warehouse'], 400);
        }

        $currentQuantity = $pivotData->pivot->quantity;
        $quantity = $request->quantity ?? 0;

        if($currentQuantity < $quantity){
            return response()->json(['error' => 'You can not migrate less than you have in stock'], 400);
        }

        if($currentQuantity > $quantity){
            $updatedFromWarehouse = $fromWarehouse->productOptions()->updateExistingPivot($request->product_option_id, [
                'quantity' => $currentQuantity - $quantity
            ]);

            $existing = $toWarehouse->productOptions()->where('product_option_id', $request->product_option_id)->first();

            if ($existing) {
                $toWarehouse->productOptions()->updateExistingPivot($request->product_option_id, [
                    'quantity' => $quantity + $existing->pivot->quantity
                ]);
            } else {
                $toWarehouse->productOptions()->attach($request->product_option_id, ['quantity' => $quantity]);
            }
        }

        if($currentQuantity == $quantity){
            $fromWarehouse->productOptions()->detach($request->product_option_id);

            $existing = $toWarehouse->productOptions()->where('product_option_id', $request->product_option_id)->first();

            if ($existing) {
                $toWarehouse->productOptions()->updateExistingPivot($request->product_option_id, [
                    'quantity' => $quantity + $existing->pivot->quantity
                ]);
            } else {
                $toWarehouse->productOptions()->attach($request->product_option_id, ['quantity' => $quantity]);
            }
        }
    }
}
