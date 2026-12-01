<?php

namespace App\Http\Controllers\Api\Shop;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use Validator;
use Auth;

use App\Services\ProductService;
use App\Services\SaleCampaignService;
use App\Services\URLTitleService;

use App\Models\Shop\Product;
use App\Models\Shop\Locale_product;
use App\Models\Shop\Favorite_product;
use App\Models\Shop\Cart;
use App\Models\Shop\Product_option;
use App\Models\Shop\Option_image;
use App\Models\Shop\Product_image;
use App\Models\Shop\Product_category;
use App\Models\User\User_product;

class ProductController extends Controller
{
    public function get_all_products()
    {
        $products = Product::latest('id')->get();
        $returned_array = [];
        foreach($products as $product){
            array_push($returned_array, [
                'product' => $product,
                'user' => $product->user->first(),
                'options' => $product->product_options->count()
            ]);
        }
        return $returned_array;
    }

    public function get_products_for_index(Request $request)
    {
        $global_products = Product::latest('id')->where('published', '=', 1)->withoutDonations()->get();
        $products = ProductService::get_locale_product_use_locale($global_products, $request->lang);

        return $products;
    }

    public function get_user_products()
    {
        $products = auth('sanctum')->user()->products;
        $returned_array = [];
        foreach($products as $product){
            array_push($returned_array, [
                'product' => $product,
                'options' => $product->product_options->count()
            ]);
        }
        return $returned_array;
    }

    public function get_product_options(Request $request, $product_id)
    {
        $product = Product::where('id', '=', $product_id)->first();
        if ($product) {
            $product_options = $product->product_options;
            $product_option = $product_options->map(function($option) {
                return [
                    'id' => $option->id,
                    'name' => $option->name ?? 'Option ' . $option->id,
                    'price' => $option->price,
                    'quantity' => $option->warehouse->where('general', '=', 1)->first()->pivot->quantity ?? 0,
                    'image' => $option->images->first()->image ?? null,
                ];
            });
            return $product_option;
        } else {
            return response()->json(['error' => 'Product not found'], 400);
        }
    }

    public function get_trainable_products(Request $request)
    {
        $global_products = Product::latest('id')
            ->where('published', '=', 1)
            ->whereNotNull('equipment_type')
            ->get();
        $products = ProductService::get_locale_product_use_locale($global_products, $request->lang);

        $byId = $global_products->keyBy('id');
        foreach ($products as &$p) {
            $p['equipment_type'] = $byId[$p['global_product']->id]->equipment_type ?? null;
        }

        return $products;
    }

    public function get_products_by_ids(Request $request)
    {
        $ids = array_filter(array_map('intval', explode(',', (string) $request->query('ids', ''))));

        if (empty($ids)) {
            return [];
        }

        $global_products = Product::whereIn('id', $ids)->where('published', '=', 1)->get();

        return ProductService::get_locale_product_use_locale($global_products, $request->query('lang', 'en'));
    }

    public function get_local_products(Request $request)
    {
        // Outlet products are exclusive to the dedicated outlet page — kept
        // out of the main catalog (see get_outlet_products below). Donation
        // products have their own block on the shop home (get_donation_products).
        $global_products = Product::latest('id')
            ->where('published', '=', 1)
            ->withoutDonations()
            ->where(function ($query) {
                $query->where('sale_type', '!=', 'outlet')->orWhereNull('sale_type');
            })
            ->get();
        $products = ProductService::get_locale_product_use_locale($global_products, $request->lang);

        return $products;
    }

    public function get_donation_products(Request $request)
    {
        $global_products = Product::latest('id')->where('published', '=', 1)->where('sale_type', '=', 'donation')->get();
        $products = ProductService::get_locale_product_use_locale($global_products, $request->lang);

        return $products;
    }

    public function get_outlet_products(Request $request)
    {
        $global_products = Product::latest('id')->where('published', '=', 1)->where('sale_type', '=', 'outlet')->get();
        $products = ProductService::get_locale_product_use_locale($global_products, $request->lang);

        return $products;
    }

    public function get_current_products()
    {
        $products = Product::where('published', '=', 1)->whereHas('product_options')->with('product_options')->get();
        $returned_products = [];
        foreach($products as $product){
            $locale_product = ProductService::get_locale_product_in_page_use_locale($product, 'en'); // assuming english for admin
            array_push($returned_products, [
                'id' => $product->id,
                'title' => $locale_product['locale_product']->title ?? 'No title',
                'options' => $product->product_options->map(function($option) {
                    return [
                        'id' => $option->id,
                        'name' => $option->name ?? 'Option ' . $option->id,
                        'price' => $option->price,
                        'quantity' => $option->quantity,
                        'images' => $option->images->map(function($image) {
                            return [
                                'id' => $image->id,
                                'image' => $image->image
                            ];
                        })
                    ];
                })
            ]);
        }
        return $returned_products;
    }
    public function get_local_saled_products(Request $request)
    {
        // Products with an own option / combination discount, plus everything a running
        // big sale covers (SaleCampaignService). ?campaign=ID → only that sale's products.
        $campaign_id = (int) $request->query('campaign', 0) ?: null;
        $candidates  = SaleCampaignService::candidate_product_ids($campaign_id);   // null = all products

        $query = Product::where('published', '=', 1)->withoutDonations()->latest('id');
        if ($campaign_id) {
            if ($candidates !== null) $query->whereIn('id', $candidates ?: [0]);
        } elseif ($candidates !== null) {
            $query->where(fn ($q) => $q
                ->whereHas('product_options', fn ($o) => $o->where('discount', '>', 0))
                ->orWhereHas('combinations', fn ($c) => $c->where('discount', '>', 0))   // discounted combinations too
                ->orWhereIn('id', $candidates ?: [0]));
        }

        $rows = ProductService::get_locale_product_use_locale($query->get(), $request->lang);

        // exact check per variant (0 % groups, own discount bigger, other sale …)
        return array_values(array_filter($rows, function ($row) use ($campaign_id) {
            if (empty($row['has_discount'])) return false;
            if (!$campaign_id) return true;
            foreach ($row['product_option'] as $entry) {
                $camp = is_array($entry['option']) ? ($entry['option']['sale_campaign'] ?? null) : $entry['option']->getAttribute('sale_campaign');
                if ($camp && (int) $camp['id'] === $campaign_id) return true;
            }
            return false;
        }));
    }

    public function get_local_product_in_page(Request $request)
    {
        $global_product_count = Product::latest('id')->where('url_title',strip_tags($request->url_title))
                                                                ->where(
                                                                function($query) {
                                                                    return $query
                                                                            ->where('published', '=', 2)
                                                                            ->orWhere('published', '=', 1);
                                                                    })
                                                                ->count();

        if ($global_product_count > 0) {
            $global_product = Product::latest('id')->where('url_title',strip_tags($request->url_title))
                                                                ->where(
                                                                function($query) {
                                                                    return $query
                                                                            ->where('published', '=', 2)
                                                                            ->orWhere('published', '=', 1);
                                                                    })
                                                                ->with(['product_options.warehouse'])
                                                                ->first();
            return $product = ProductService::get_locale_product_in_page_use_locale($global_product, $request->lang);
        }
        else{
            return abort(404);
            // return redirect()->away('https://google.com/');
        }
    }

    public function get_user_favorite_products()
    {
        if (auth('sanctum')->user()) {
            $fav_products = Favorite_product::where('user_id', '=', auth('sanctum')->id())->get();
            $products = array();
            foreach ($fav_products as $fav_product) {
                $global_product = Product::where('id', '=', $fav_product->product_id)->where('published', '=', 1)->get();
                if ($global_product->isEmpty()) continue;
                $product = ProductService::get_locale_product_use_locale($global_product, 'en');
                array_push($products, $product[0]);
            }
            return $products;
        }
        else{
            return 'Plees login!';
        }
    }

    public function get_quick_product(Request $request)
    {
        // no published filter: the admin quick view (ProductAdminQuickViewModal) uses it for drafts too
        $global_product = Product::where('id', '=', $request->product_id)->get();
        $rows = ProductService::get_locale_product_use_locale($global_product, $request->lang);

        // extra facts for the quick view: brand, category, rating
        $loc = $request->lang === 'ka' ? 'ka' : 'us';
        foreach ($rows as &$row) {
            $g = $row['global_product'];
            $brand = $g->brand;
            $row['brand'] = $brand ? (optional($brand->{$loc . '_brand'})->title ?: optional($brand->us_brand)->title) : null;
            $sub = $g->product_subcategory;
            $cat = $sub ? $sub->category : null;
            $row['category'] = [
                'category'    => $cat ? ['id' => $cat->id, 'name' => $cat->{$loc . '_name'} ?: $cat->us_name] : null,
                'subcategory' => $sub ? ['id' => $sub->id, 'name' => $sub->{$loc . '_name'} ?: $sub->us_name] : null,
            ];
            $row['reviews'] = $row['reviews'] ?? \App\Services\ReitingService::colculate_stars($g->feedbacks->where('published', 1));
            // keep the payload small: relations loaded above aren't needed in the JSON
            $g->unsetRelation('brand')->unsetRelation('product_subcategory')->unsetRelation('feedbacks');
        }
        unset($row);
        return $rows;
    }

    public function get_similar_product(Request $request)
    {
        $target  = 4;
        $lang    = $request->lang;
        $current = (int) $request->product_id;

        $this_product = Product::where('published', 1)->where('id', $current)->first();
        if (!$this_product) return [];

        $excluded = collect([$current]);
        $pool     = collect();

        // 1 — same subcategory
        if ($this_product->subcategory_id) {
            $sub = Product::where('published', 1)->withoutDonations()
                ->where('subcategory_id', $this_product->subcategory_id)
                ->whereNotIn('id', $excluded)
                ->inRandomOrder()
                ->limit($target)
                ->get();
            $pool     = $pool->merge($sub);
            $excluded = $excluded->merge($sub->pluck('id'));
        }

        // 2 — same brand (fill remaining slots)
        if ($pool->count() < $target && $this_product->brand_id) {
            $need  = $target - $pool->count();
            $brand = Product::where('published', 1)->withoutDonations()
                ->where('brand_id', $this_product->brand_id)
                ->whereNotIn('id', $excluded)
                ->inRandomOrder()
                ->limit($need)
                ->get();
            $pool     = $pool->merge($brand);
            $excluded = $excluded->merge($brand->pluck('id'));
        }

        // 3 — random published (final fallback)
        if ($pool->count() < $target) {
            $need   = $target - $pool->count();
            $latest = Product::where('published', 1)->withoutDonations()
                ->whereNotIn('id', $excluded)
                ->inRandomOrder()
                ->limit($need)
                ->get();
            $pool = $pool->merge($latest);
        }

        return ProductService::get_locale_product_use_locale(
            $pool->take($target)->all(),
            $lang
        );
    }

    public function get_product_gallery($product_id)
    {
        return Product_image::where('product_id', $product_id)->get();
    }

    public function get_product_price_interval()
    {
        $options = Product_colors::get();

        $option_price = [];
        foreach($options as $option){
            array_push($option_price, $option->price);
        }
        // max(array(28, 36, 87, 12));
        // return $min_price = min($option_price);
        return $max_price = max($option_price);
    }

}
