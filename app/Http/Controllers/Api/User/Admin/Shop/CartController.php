<?php

namespace App\Http\Controllers\Api\User\Admin\Shop;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Shop\Cart;
use App\Models\Shop\Product;
use App\Models\Shop\Option_image;
use App\Models\Shop\Product_option;
use App\Models\Shop\ProductOptionCombination;
use App\Models\Shop\Favorite_product;
use App\Models\User\User_adreses;
use App\Services\PermissionService;
use App\Services\ProductService;

class CartController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        if (!$user) return [];
        $cart_items = Cart::where('user_id', $user->id)->get();
        $products = [];

        foreach ($cart_items as $cart_item) {
            // combination row: same shape, option = the combination with id "c<id>"
            if ($cart_item->combination_id) {
                $combo = ProductOptionCombination::with(['options.warehouse', 'images', 'product'])->find($cart_item->combination_id);
                if (!$combo) continue;
                $products[] = [
                    "id"              => $cart_item->id,
                    "user_id"         => $cart_item->user_id,
                    "product"         => $combo->product,
                    "option"          => ProductService::combination_option_data($combo),
                    "stock_quantity"  => ProductService::get_combination_stock_quantity($combo),
                    "is_out_of_stock" => ProductService::is_combination_out_of_stock($combo),
                    "quantity"        => $cart_item->quantity,
                    "unit_price"      => ProductService::option_sale_price($combo),
                    "list_price"      => round((float) $combo->price, 2),
                    "item_discount"   => ProductService::option_discount_percent($combo),
                    "sale_campaign"   => \App\Services\SaleCampaignService::public_info(ProductService::option_sale_campaign_id($combo), $user->lang === 'ka' ? 'ka' : 'en'),
                    "product_image"   => optional($combo->images->first())->image ?? '',
                    "is_combination"  => true,
                ];
                continue;
            }

            $option = Product_option::with('warehouse')->find($cart_item->option_id);
            if (!$option) continue;

            $product = Product::find($option->product_id);

            $product_image = Option_image::where('option_id', $option->id)->value('image') ?? '';

            $products[] = [
                "id"            => $cart_item->id,
                "user_id"       => $cart_item->user_id,
                "product"       => $product,
                "option"        => $option,
                "stock_quantity"=> ProductService::get_option_stock_quantity($option),
                "is_out_of_stock" => ProductService::is_option_out_of_stock($option, $product->sale_type ?? null),
                "quantity"      => $cart_item->quantity,
                // What one unit is charged at checkout (option's own sale discount applied).
                "unit_price"    => ProductService::option_sale_price($option),
                "list_price"    => round((float) $option->price, 2),
                "item_discount" => ProductService::option_discount_percent($option),
                // big sale behind item_discount (docs/FUNCTIONS_DOCS/shop/sale_campaigns.md)
                "sale_campaign" => \App\Services\SaleCampaignService::public_info(ProductService::option_sale_campaign_id($option), $user->lang === 'ka' ? 'ka' : 'en'),
                "product_image" => $product_image,
            ];
        }

        return $products;
    }

    public function update_quantity(Request $request, $item_id)
    {
        $cart_item = Cart::where('id', $item_id)->where('user_id', $request->user()->id)->first();
        if (!$cart_item) {
            return response()->json(['error' => 'Cart item not found'], 404);
        }

        $requested_quantity = (int) $request->quantity;
        if ($requested_quantity < 1) {
            return response()->json(['error' => 'Invalid quantity'], 400);
        }

        $option = $cart_item->combination_id
            ? ProductOptionCombination::with(['options.warehouse', 'product'])->find($cart_item->combination_id)
            : Product_option::with(['warehouse', 'product'])->find($cart_item->option_id);
        if ($option) {
            $stock = $cart_item->combination_id
                ? ProductService::get_combination_stock_quantity($option)
                : ProductService::get_option_stock_quantity($option);
            $is_unlimited_made_to_order = $stock <= 0
                && ProductService::is_made_to_order(optional($option->product)->sale_type);

            if (!$is_unlimited_made_to_order && $requested_quantity > $stock) {
                return response()->json([
                    'error' => 'Not enough stock available',
                    'code' => 'not_enough_stock',
                    'available' => $stock,
                    'in_cart' => 0,
                    'can_add' => max(0, $stock),
                ], 400);
            }
        }

        $cart_item->quantity = $requested_quantity;
        $cart_item->save();

        return response()->json(['status' => 'ok']);
    }

    public function add_to_favorite(Request $request, $product_id)
    {
        $userId = $request->user()->id;

        if (!Favorite_product::where('user_id', $userId)->where('product_id', $product_id)->exists()) {
            $faworit = new Favorite_product();
            $faworit['user_id'] = $userId;
            $faworit['product_id'] = $product_id;
            $faworit->save();
        }
    }

    // ids of the user's favourite products — hearts on product cards
    public function get_favorite_product_ids(Request $request)
    {
        return Favorite_product::where('user_id', $request->user()->id)->pluck('product_id');
    }

    public function del_from_favorite(Request $request, $product_id)
    {
        $product = Favorite_product::where('user_id', $request->user()->id)
            ->where('product_id', $product_id)
            ->first();

        if ($product) {
            $product->delete();
        }
    }
    
    public function update(Request $request, $id)
    {
        // modification_id: a product option id, or "c<id>" for an option combination
        $variant = ProductService::parse_variant_id($request->modification_id);
        if (!$variant) {
            return response()->json(['error' => 'Product option not found'], 404);
        }
        [$kind, $variant_id] = $variant;

        if ($kind === 'combination') {
            $option_item = ProductOptionCombination::with(['options.warehouse', 'product'])->find($variant_id);
            if (!$option_item || $option_item->options->isEmpty()) {
                return response()->json(['error' => 'Product option not found'], 404);
            }
            $stock = ProductService::get_combination_stock_quantity($option_item);
        } else {
            $option_item = Product_option::with(['warehouse', 'product'])->where('id', '=', $variant_id)->first();
            if (!$option_item) {
                return response()->json(['error' => 'Product option not found'], 404);
            }
            $stock = ProductService::get_option_stock_quantity($option_item);
        }

        $requested_quantity = (int) $request->quantity;
        if ($requested_quantity < 1) {
            return response()->json(['error' => 'Invalid quantity'], 400);
        }

        // Made-to-order products with no general-warehouse stock are produced
        // on demand, so the stock cap doesn't apply — if the warehouse DOES
        // carry quantity, they're bought like a normal online_order option
        // and the usual stock cap below still applies.
        $is_unlimited_made_to_order = $stock <= 0
            && ProductService::is_made_to_order(optional($option_item->product)->sale_type);

        $column = $kind === 'combination' ? 'combination_id' : 'option_id';
        $cart_item = Cart::where('user_id', '=', $request->user()->id)->where($column, '=', $variant_id)->first();
        if ($cart_item) {
            $new_total = $cart_item->quantity + $requested_quantity;
            if (!$is_unlimited_made_to_order && $new_total > $stock) {
                // `available` stays total stock (older clients / mobile app read it);
                // in_cart + can_add tell the page how many MORE fit — "available: 2" while
                // 2 were already in the cart made the pages offer 2 more and fail again
                return response()->json([
                    'error' => 'Not enough stock available',
                    'code' => 'not_enough_stock',
                    'available' => $stock,
                    'in_cart' => (int) $cart_item->quantity,
                    'can_add' => max(0, $stock - (int) $cart_item->quantity),
                ], 400);
            }
            $cart_item->quantity = $new_total;
            $cart_item->save();
        } else {
            if (!$is_unlimited_made_to_order && $requested_quantity > $stock) {
                return response()->json([
                    'error' => 'Not enough stock available',
                    'code' => 'not_enough_stock',
                    'available' => $stock,
                    'in_cart' => 0,
                    'can_add' => max(0, $stock),
                ], 400);
            }
            $cart = new Cart;
            $cart[$column] = $variant_id;
            $cart['quantity'] = $requested_quantity;
            $cart['user_id'] = $request->user()->id;
            $cart->save();
        }
    }

    public function destroy($id, Request $request)
    {
        $item = Cart::where('id', '=', $id)->where('user_id', '=', $request->user()->id)->first();
        if ($item) {
            $item->delete();
        }
    }
}
