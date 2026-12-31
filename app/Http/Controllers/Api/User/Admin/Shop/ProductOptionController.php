<?php

namespace App\Http\Controllers\Api\User\Admin\Shop;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use Validator;
use Auth;

use App\Services\GetProductsService;
use App\Services\GetProductService;
use App\Services\URLTitleService;
use App\Services\Abstract\ImageControllService;
use App\Services\GalleryService;
use App\Services\PermissionService;

use App\Models\Shop\Product;
use App\Models\Shop\Product_option;
use App\Models\Shop\Option_image;
use App\Models\Shop\Cart;
use Illuminate\Support\Facades\DB;


// use Storage;
// use Carbon\Carbon;
// use App\Models\Article;

// use Illuminate\Support\Facades\File;
use Intervention\Image\ImageManagerStatic as Image;

class ProductOptionController extends Controller
{
    public function get_product_options($product_id)
    {
        if ($auth = PermissionService::authorize('product_option', 'show')) return $auth;
        
        $product = Product::where('id', '=', $product_id)->firstOrFail();
        $data = [
            'product' => $product,
            // + stock per warehouse (pivot quantity) for the options table's Stock column
            'options' => $product->product_options()->with(['images', 'warehouse:id,name,general'])->get(),
            'category' => $product->product_category,
            'us_product' => $product->us_product,
            // "new product" mail: sent / waiting for … (ProductAnnounceService)
            'new_product_mail' => \App\Services\ProductAnnounceService::state($product),
        ];
        return $data;
    }

    public function add_option(Request $request)
    {
        $auth = PermissionService::authorize('product_option', 'add');
        if ($auth) return $auth;
        
        $data = json_decode($request->data, true);
        
        $data_validation = $this->option_validation($data);

        if($data_validation != null){ 
            return response()->json([
                $data_validation
            ], 422);
        }
        else{
            $add_option = new Product_option;
            $add_option['name'] = $data['name'];
            $add_option['price'] = $data['price'];
            $add_option['currency'] = $data['currency'];
            $add_option['discount'] = (int)($data['discount'] ?? 0);
            $add_option['barcode'] = !empty($data['barcode']) ? $data['barcode'] : null;
            $add_option['product_id'] = $request['product_id'];
            $add_option->save();

            if($request->hasFile('images')){
                // $this->add_images($request->images, $add_option->id);
                    GalleryService::add_gallery_images(
                        $request->images, 
                        $add_option->id, 
                        Option_image::class, 
                        'image', 
                        'option_id', 
                        '/images/product_option_img/'
                    );
                
            }
            // the new id: the options page puts the starting stock on it right away
            return response()->json(['id' => $add_option->id]);
        }
    }

    public function get_editing_product_option(Request $request)
    {
        if ($auth = PermissionService::authorize('product_option', 'show')) return $auth;
        
        $option = Product_option::where('id', '=', $request->option_id)->first();
        
        $data = [
            'option' => $option,
            'option_images' => $option ? $option->images : null,
        ];
        // dd($data);
        return $data;
    }

    public function get_option_images(Request $request)
    {
        if ($auth = PermissionService::authorize('product_option', 'show')) return $auth;

        return Option_image::where('option_id', '=', $request->option_id)->get();
    }

    public function edit_option(Request $request)
    {
        $auth = PermissionService::authorize('product_option', 'edit');
        if ($auth) return $auth;
        
        $data = json_decode($request->data, true);
        
        $data_validation = $this->option_validation($data);

        if($data_validation != null){   
            return response()->json([
                $data_validation
            ], 422);
        }
        else{
            $edit_option = Product_option::where('id', '=', $request->option_id)->first();
            $edit_option['name'] = $data['name'];
            $edit_option['price'] = $data['price'];
            $edit_option['currency'] = $data['currency'];
            $edit_option['discount'] = (int)($data['discount'] ?? 0);
            $edit_option['barcode'] = !empty($data['barcode']) ? $data['barcode'] : null;
            $edit_option->save();

            if($request->hasFile('images')){
                // $this->add_images($request->images, $edit_option->id);
                GalleryService::add_gallery_images(
                    $request->images, 
                    $edit_option->id, 
                    Option_image::class, 
                    'image', 
                    'option_id', 
                    '/images/product_option_img/'
                );
            }
        }
    }

    public function del_option(Request $request)
    {
        $auth = PermissionService::authorize('product_option', 'del');
        if ($auth) return $auth;
        
        return DB::transaction(function () use ($request) {
            $option = Product_option::where('id', '=', $request->option_id)->first();
            
            if (!$option) {
                return response()->json(['error' => 'Product option not found'], 404);
            }
            
            // Order lines are company records: they keep their snapshot (title, option,
            // price) and only lose the link — order_products.product_option_id is SET NULL
            // Delete related cart records to avoid foreign key constraint violation
            Cart::where('option_id', '=', $option->id)->delete();
            
            $option_images_count = Option_image::where('option_id', '=', $option->id)->count();

            if($option_images_count > 0){
                $option_images = Option_image::where('option_id', '=', $option->id)->get();
                // dd($option_images);
                foreach ($option_images as $image) {
                    ImageControllService::image_delete('images/product_option_img/', $image, 'image');
                    $image ->delete();
                }
            }
            $option ->delete();
            
            return response()->json(['success' => true]);
        });
    }

    public function del_option_image(Request $request)
    {
        $auth = PermissionService::authorize('product_option', 'edit');
        if ($auth) return $auth;
        
        $option_image = Option_image::where('id', '=', $request->image_id)->first();
        if($option_image){
            ImageControllService::image_delete('images/product_option_img/', $option_image, 'image');
            $option_image ->delete();
        }
    }

    public function find_by_barcode(Request $request)
    {
        if ($auth = PermissionService::authorizeAny([['product_option', 'show'], ['warehouse', 'sell_own']])) return $auth;

        $barcode = trim($request->barcode ?? '');
        if (!$barcode) {
            return response()->json(['error' => 'Barcode is required'], 422);
        }

        $option = Product_option::where('barcode', $barcode)
            ->with(['product', 'images'])
            ->first();

        if (!$option) {
            return response()->json(['error' => 'No product option found with this barcode'], 404);
        }

        // A warehouse-restricted seller must only see/scan stock from their OWN
        // warehouse — everyone else keeps the existing "sum across all
        // warehouses" behavior unchanged.
        $user = Auth::user();
        if ($user->hasPermissionFor('warehouse', 'sell_own')) {
            $warehouseId = \App\Services\ProductService::resolveEffectiveWarehouseId($user);
            $totalStock  = \App\Services\ProductService::get_option_stock_quantity_for_warehouse($option, $warehouseId);
        } else {
            // Total stock across all warehouses
            $totalStock = $option->warehouse()->sum('quantity');
        }

        return response()->json([
            'option' => $option,
            'product' => $option->product,
            'quantity' => $totalStock,
            'image' => $option->images->first()?->image ?? null,
        ]);
    }

    public function option_validation($data)
    {
        $validator = Validator::make($data, [
            'name' => 'required',
            'price' => 'required | numeric',
            'currency' => 'required',
            'discount' => 'nullable | numeric | min:0 | max:100',
            'barcode' => 'nullable | string | max:255',
        ]);
        if ($validator->fails()) {
            return $validator->messages();
        }
    }
}