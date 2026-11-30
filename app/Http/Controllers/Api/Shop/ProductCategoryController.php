<?php

namespace App\Http\Controllers\Api\Shop;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Shop\Product_category;
use App\Models\Shop\product_options;
use App\Models\Shop\Product;
use App\Models\Shop\Product_subcategory;
use Illuminate\Support\Facades\DB;

use Validator;

class ProductCategoryController extends Controller
{
    public function get_all_product_category()
    {
        return $categories = Product_category::latest('id')->get();
    }

    /**
     * Category tree for the shop header mega menu: every category with its
     * subcategories, how many products each has (same set as the catalog:
     * published, no donation products) and one cover photo per category
     * (its newest product's main photo). Public: names + counts only.
     */
    public function get_category_menu()
    {
        $products = Product::where('published', '=', 1)
            ->withoutDonations()
            ->whereNotNull('subcategory_id')
            ->orderByDesc('id')
            ->get(['id', 'subcategory_id']);

        $count_by_sub = $products->countBy('subcategory_id');
        $subcategories = Product_subcategory::orderBy('id')->get(['id', 'us_name', 'ka_name', 'category_id'])->groupBy('category_id');

        // newest product id per subcategory (products are sorted newest first)
        $newest_by_sub = $products->unique('subcategory_id')->pluck('id', 'subcategory_id');

        $menu = [];
        foreach (Product_category::orderBy('id')->get(['id', 'us_name', 'ka_name']) as $category) {
            $subs = ($subcategories[$category->id] ?? collect())->map(fn ($sub) => [
                'id' => $sub->id,
                'us_name' => $sub->us_name,
                'ka_name' => $sub->ka_name,
                'count' => (int) ($count_by_sub[$sub->id] ?? 0),
            ])->values();

            $newest_id = $subs->pluck('id')->map(fn ($id) => $newest_by_sub[$id] ?? null)->filter()->max();

            $menu[] = [
                'id' => $category->id,
                'us_name' => $category->us_name,
                'ka_name' => $category->ka_name,
                'count' => $subs->sum('count'),
                'image' => $newest_id ? $this->category_cover($newest_id) : null,
                'subcategories' => $subs,
            ];
        }

        return response()->json([
            'total' => $products->count(),
            'categories' => $menu,
        ]);
    }

    // main photo of a product (cheapest option first), same rule as Product::photo_urls()
    private function category_cover($product_id)
    {
        $file = DB::table('option_images as i')
            ->join('product_options as o', 'o.id', '=', 'i.option_id')
            ->where('o.product_id', $product_id)
            ->whereNotNull('i.image')
            ->orderBy('o.price')->orderBy('o.id')->orderBy('i.id')
            ->value('i.image');

        return $file ?: null;
    }

    public function get_category($id)
    {
        return Product_category::where("id", "=", $id)->first();
    }

}
