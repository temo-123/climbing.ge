<?php

namespace App\Http\Controllers\Api\User\Admin\Shop;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Shop\Product_category;
use App\Models\Shop\Product_subcategory;
use App\Models\Shop\product_options;

use App\Services\PermissionService;

use Illuminate\Support\Facades\DB;
use Validator;

class ProductCategoryController extends Controller
{

    public function add_product_category(Request $request)
    {
        $auth = PermissionService::authorize('product_category', 'add');
        if ($auth) return $auth;
        $validate = $this->validation($request);

        if ($validate != null) {
            return($validate);
        }
        else{
            $new_product_category = new Product_category;

            $new_product_category['us_name'] = $request->data['us_name'];
            $new_product_category['ka_name'] = $request->data['ka_name'];
            // size guide: lines "S | 86-90 | 70" — first line = header (docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md#size-guides)
            foreach (['us_size_guide', 'ka_size_guide'] as $k) {
                if (array_key_exists($k, (array) $request->data)) $new_product_category[$k] = mb_substr(trim((string) $request->data[$k]), 0, 5000) ?: null;
            }
            // $new_product_category['ru_name'] = $request->data['ru_name'];

            $new_product_category -> save();
        }
    }

    public function get_editing_product_category(Request $request){
        if ($auth = PermissionService::authorize('product_category', 'show')) return $auth;
        $editing_product_category = Product_category::where("id", "=", request()->id)->first();

        return response()->json($editing_product_category);
    }

    public function edit_product_category(Request $request, $id)
    {
        $auth = PermissionService::authorize('product_category', 'edit');
        if ($auth) return $auth;
        $validate = $this->validation($request);

        if ($validate != null) {
            return($validate);
        }
        else{
            // dd($request->editing_data['us_name']);
            $editing_product_category = Product_category::where("id", "=", $id)->first();

            $editing_product_category['us_name'] = $request->data['us_name'];
            $editing_product_category['ka_name'] = $request->data['ka_name'];
            // size guide: lines "S | 86-90 | 70" — first line = header (docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md#size-guides)
            foreach (['us_size_guide', 'ka_size_guide'] as $k) {
                if (array_key_exists($k, (array) $request->data)) $editing_product_category[$k] = mb_substr(trim((string) $request->data[$k]), 0, 5000) ?: null;
            }
            // $editing_product_category['ru_name'] = $request->data['ru_name'];

            $editing_product_category -> save();
        }
    }

    public function del_product_category($id)
    {
        $auth = PermissionService::authorize('product_category', 'del');
        if ($auth) return $auth;
        $deleted_product_category = Product_category::where("id", "=", $id)->first();
        if (!$deleted_product_category) return response()->json(['error' => 'Not found'], 404);

        // its subcategories go with it; their products stay, without a subcategory
        // (products.subcategory_id → NULL), so they can be filed again
        DB::transaction(function () use ($id, $deleted_product_category) {
            Product_subcategory::where('category_id', $id)->delete();
            $deleted_product_category->delete();
        });
    }

    public function bulk_delete(Request $request)
    {
        $auth = PermissionService::authorize('product_category', 'del');
        if ($auth) return $auth;

        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        DB::transaction(function () use ($request) {
            // Delete all subcategories first to avoid foreign key constraint violation
            Product_subcategory::whereIn('category_id', $request->ids)->delete();
            Product_category::destroy($request->ids);
        });

        return response()->json(['success' => true, 'count' => count($request->ids)]);
    }

    public function validation($request)
    {
        $validator = validator($data = $request->data, [
            'us_name' => 'required',
            'ka_name' => 'required',
        ]);
    
        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->messages(),
            ], 422);
        }
    }
}
