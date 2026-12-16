<?php

namespace App\Services;

use App\Models\Shop\Locale_product;
use App\Models\Shop\Product;
use App\Models\Shop\Option_image;
use App\Models\Shop\Product_image;
use App\Models\Shop\Product_option;
use App\Models\Shop\ProductOptionCombination;
use App\Models\Shop\CombinateProductOptionImage;

use App\Services\Abstract\LocaleContentService;

use Carbon\Carbon;
use App\Models\User\Warehouse;

class ProductService extends LocaleContentService
{
    /**
     * What one unit of an option actually costs: its price minus its own sale
     * discount (product_options.discount, a percentage) — the same formula the
     * product page, merchant feed and SEO markup show. Every order flow prices
     * lines with this (OrderPlacementService, invoices, the custom-order modal).
     */
    public static function option_sale_price($option): float
    {
        if (!$option) return 0.0;
        $price = (float) $option->price;
        return round($price - $price * self::option_discount_percent($option) / 100, 2);
    }

    /**
     * The discount the customer gets on this option / combination, 0–100: its own
     * discount, or a running big sale's discount when that is bigger (they never stack).
     * Big sales: SaleCampaignService, docs/FUNCTIONS_DOCS/shop/sale_campaigns.md
     */
    public static function option_discount_percent($option): float
    {
        if (!$option) return 0.0;
        $own = SaleCampaignService::own_discount($option);
        $camp = SaleCampaignService::campaign_for_variant($option);
        return $camp ? max($own, (float) $camp['percent']) : $own;
    }

    /** id of the big sale that sets this variant's price right now (null = own discount / none) */
    public static function option_sale_campaign_id($option): ?int
    {
        if (!$option) return null;
        $camp = SaleCampaignService::campaign_for_variant($option);
        return ($camp && $camp['percent'] > SaleCampaignService::own_discount($option)) ? $camp['campaign_id'] : null;
    }

    /*
     * Option combinations (product_option_combinations) are sold like options: own price
     * and discount (option_sale_price() works on them too), stock = the scarcest component
     * option. In the product page, cart and checkout their id is "c<id>" so it never
     * collides with a product_options id. Docs: docs/FUNCTIONS_DOCS/shop/option_combinations.md
     */
    const COMBINATION_PREFIX = 'c';

    public static function combination_key($id): string
    {
        return self::COMBINATION_PREFIX . (int) $id;
    }

    /** "c12" → ['combination', 12]; 34 / "34" → ['option', 34]; anything else → null */
    public static function parse_variant_id($value): ?array
    {
        if (is_string($value) && preg_match('/^c(\d+)$/', $value, $m)) return ['combination', (int) $m[1]];
        if (is_numeric($value) && (int) $value == $value && (int) $value > 0) return ['option', (int) $value];
        return null;
    }

    /** The combination as an option-shaped array for the shop (id = "c<id>"). */
    public static function combination_option_data(ProductOptionCombination $combo): array
    {
        return [
            'id'             => self::combination_key($combo->id),
            'combination_id' => $combo->id,
            'product_id'     => $combo->product_id,
            'name'           => $combo->name,
            'price'          => $combo->price,
            'currency'       => $combo->currency ?: '₾',
            'discount'       => (int) ($combo->discount ?? 0),   // effective when apply_to_variant() ran
            'own_discount'   => $combo->getAttribute('own_discount'),
            'sale_campaign'  => $combo->getAttribute('sale_campaign'),
            'barcode'        => $combo->barcode,
            'is_combination' => true,
        ];
    }

    public static function is_combination_out_of_stock(ProductOptionCombination $combo, $sale_type = null): bool
    {
        if (self::get_combination_stock_quantity($combo) > 0) return false;
        $sale_type = $sale_type ?? optional($combo->product)->sale_type;
        return !in_array($sale_type, self::NEVER_OUT_OF_STOCK_SALE_TYPES, true);
    }

    /**
     * Stock of a combination in ONE warehouse: how many whole combinations the
     * scarcest component allows (component stock ÷ its quantity per combination).
     */
    public static function get_combination_stock_quantity_for_warehouse(ProductOptionCombination $combo, $warehouse_id): int
    {
        if ($combo->options->isEmpty() || !$warehouse_id) return 0;
        return (int) $combo->options->map(fn ($o) => intdiv(max(0, self::get_option_stock_quantity_for_warehouse($o, $warehouse_id)), ProductOptionCombination::per_unit($o)))->min();
    }

    /** Ids of products that have at least one combination (one query for a whole list). */
    public static function product_ids_with_combinations(): array
    {
        return ProductOptionCombination::distinct()->pluck('product_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * sale_types that aren't sold out of premade warehouse stock, so a
     * general-warehouse quantity of 0 doesn't mean "out of stock" for them —
     * produced_by_order ships on a made-to-order timeline, custom_production
     * is a fully bespoke request handled outside the cart entirely.
     */
    const NEVER_OUT_OF_STOCK_SALE_TYPES = ['produced_by_order', 'donation', 'custom_production'];

    /**
     * Made after the order when the general warehouse has none: delivery on the
     * made-to-order timeline, no stock cap, nothing taken from stock.
     * Donation products work the same way since Nov 2026 (docs/SHOP.md#made-to-order).
     */
    const MADE_TO_ORDER_SALE_TYPES = ['produced_by_order', 'donation'];

    public static function is_made_to_order($sale_type): bool
    {
        return in_array($sale_type, self::MADE_TO_ORDER_SALE_TYPES, true);
    }

    public static function get_locale_product_use_locale($global_product, $locale = 'en')
    {
        $reponce = array();

        // Everything the loop needs, loaded up front: was ~5 queries per product
        // (≈320–490 per shop page with 63 products).
        $global_product = $global_product instanceof \Illuminate\Database\Eloquent\Collection
            ? $global_product
            : \Illuminate\Database\Eloquent\Collection::make($global_product instanceof \Illuminate\Support\Collection ? $global_product->all() : (array) $global_product);
        $global_product->loadMissing(['product_options.warehouse', 'product_options.images']);

        $products = (new static)->get_locale_content_use_locale($global_product, Locale_product::class, '_product_id', $locale);

        $product_ids = $global_product->pluck('id')->map(fn ($id) => (int) $id)->all();
        $combos_by_product = $product_ids
            ? ProductOptionCombination::whereIn('product_id', $product_ids)->with(['options.warehouse', 'images', 'product'])->get()->groupBy('product_id')
            : collect();
        // published reviews for the stars — kept off the product model: $global->feedbacks used to
        // put every reviewer's name / e-mail into the public JSON of discounted products
        $feedbacks_by_product = $product_ids
            ? \App\Models\Shop\Product_feedback::whereIn('product_id', $product_ids)->where('published', 1)->get()->groupBy('product_id')
            : collect();

        foreach ($products as $product) {
            $global = $product['global_data'];
            // combinations of this product (only queried for products that have some)
            $combos = $combos_by_product->get($global->id, collect());

            // a product is listed when it has options OR combinations (a product made only
            // of combinations used to be left out of the shop)
            if ($global->product_options->count() === 0 && $combos->isEmpty()) continue;

            $options = $global->product_options;   // warehouses + images eager-loaded above
            $options->each->makeHidden('images');   // images are returned next to each option, as before
            $sale_type = $global->sale_type;

            // big sales: effective discount into the models (response only, never saved)
            SaleCampaignService::apply_to_variants($options, $locale);
            SaleCampaignService::apply_to_variants($combos, $locale);

            // prices from options AND combinations (both have price + discount)
            $priced = $options->concat($combos);
            $original_prices = $priced->map(fn ($o) => (float) $o->price)->all();
            $discounted_prices = $priced->map(fn ($o) => self::option_sale_price($o))->all();

            $old_min_price = min($original_prices);
            $old_max_price = max($original_prices);
            $new_min_price = min($discounted_prices);
            $new_max_price = max($discounted_prices);

            $has_discount = $priced->contains(fn ($o) => (float) $o->discount > 0);
            $max_discount = $has_discount ? $priced->max('discount') : 0;

            // Build product options array (combinations appended as "c<id>" variants)
            $product_options = [];
            foreach ($options as $option) {
                array_push($product_options, [
                    'option' => $option,
                    'images' => $option->images,
                    'stock_quantity' => self::get_option_stock_quantity($option),
                    'is_out_of_stock' => self::is_option_out_of_stock($option, $sale_type)
                ]);
            }
            foreach ($combos as $combo) {
                $product_options[] = self::combination_entry($combo, $sale_type);
            }

            // Out of stock only when every option AND every combination is
            $out_of_stock = collect($product_options)->every(fn ($o) => $o['is_out_of_stock']);

            $images = (new static)->get_product_images($global);
            foreach ($combos as $combo) {
                foreach ($combo->images as $image) $images[] = $image->image;
            }

            $row = [
                "global_product" => $global,
                "locale_product" => $product['locale_data'],
                "max_price" => $old_max_price,
                "min_price" => $old_min_price,
                "product_images" => $images,
                "has_discount" => $has_discount,
                "product_option" => $product_options,
                "out_of_stock" => $out_of_stock,
                "sale_campaign" => self::best_sale_campaign($priced),
            ];
            if ($has_discount) {
                $row["reviews"] = ReitingService::colculate_stars($feedbacks_by_product->get($global->id, collect()));
                $row["new_max_price"] = $new_max_price;
                $row["new_min_price"] = $new_min_price;
                $row["max_discount"] = $max_discount;
            }
            $reponce[] = $row;
        }

        // Sort: in-stock products first, out-of-stock products last
        $reponce = collect($reponce)->sortBy(function($product) {
            return $product['out_of_stock'] ? 1 : 0;
        })->values()->all();

        return $reponce;
    }

    /** the category's size guide text for a product, or null (docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md#size-guides) */
    public static function size_guide($product, $locale): ?string
    {
        $cat = \Illuminate\Support\Facades\DB::table('product_subcategories as s')->join('product_categories as c', 'c.id', '=', 's.category_id')
            ->where('s.id', $product->subcategory_id ?? 0)->first(['c.us_size_guide', 'c.ka_size_guide']);
        if (!$cat) return null;
        return $locale === 'ka' ? ($cat->ka_size_guide ?: $cat->us_size_guide) : ($cat->us_size_guide ?: $cat->ka_size_guide);
    }

    public static function get_locale_product_in_page_use_locale($product, $locale)
    {
        $product_data = [];
        $product_option = [];

        $product = (new static)->get_locale_content_in_page($product, Locale_product::class, '_product_id', $locale);

        $gallery_images = Product_image::where('product_id', '=', $product['global_data']->id)->get();

        $options = product_option::where('product_id', '=', $product['global_data']->id)->with('warehouse')->get();
        SaleCampaignService::apply_to_variants($options, $locale);

        $sale_type = $product['global_data']->sale_type;

        foreach($options as $option){
            $product_images = Option_image::where('option_id', '=', $option->id)->get();
            array_push($product_option, [
                'option' => $option,
                'images' => $product_images,
                'stock_quantity' => self::get_option_stock_quantity($option),
                'is_out_of_stock' => self::is_option_out_of_stock($option, $sale_type)
            ]);
        }

        // Append combinations as additional selectable variants
        foreach (self::get_combination_options($product['global_data']->id, $locale) as $combo_entry) {
            array_push($product_option, $combo_entry);
        }

        $options = $product['global_data']->product_options;
        $combos = ProductOptionCombination::where('product_id', $product['global_data']->id)->get();
        SaleCampaignService::apply_to_variants($options, $locale);
        SaleCampaignService::apply_to_variants($combos, $locale);

        // Out of stock only when every option AND every combination is
        $out_of_stock = $product_option ? collect($product_option)->every(fn ($o) => $o['is_out_of_stock']) : false;

        // prices from options AND combinations; a product with neither shows 0 instead of
        // crashing (min() of an empty list is a fatal error on PHP 8)
        $priced = $options->concat($combos);
        $original_prices = $priced->map(fn ($o) => (float) $o->price)->all() ?: [0];
        $discounted_prices = $priced->map(fn ($o) => self::option_sale_price($o))->all() ?: [0];

        $old_min_price = min($original_prices);
        $old_max_price = max($original_prices);
        $new_min_price = min($discounted_prices);
        $new_max_price = max($discounted_prices);

        $has_discount = $priced->contains(fn ($o) => (float) $o->discount > 0);
        $max_discount = $has_discount ? $priced->max('discount') : 0;

        // size guide of the product's category (lines "S | 86-90", first = header), page language first
        $size_guide = self::size_guide($product['global_data'], $locale);

        if($has_discount){
            array_push($product_data, [
                "global_product"=>$product['global_data'],
                "locale_product"=>$product['locale_data'],
                "max_price"=>$old_max_price,
                "min_price"=>$old_min_price,

                "reviews"=>ReitingService::colculate_stars($product['global_data']->feedbacks->where('published', 1)),

                "new_max_price"=>$new_max_price,
                "new_min_price"=>$new_min_price,

                'product_option' => $product_option,
                'gallery_images' => $gallery_images,
                'has_discount' => $has_discount,
                'max_discount' => $max_discount,
                'out_of_stock' => $out_of_stock,
                'size_guide' => $size_guide,
            ]);
        }
        else{
            array_push($product_data, [
                "global_product"=>$product['global_data'],
                "locale_product"=>$product['locale_data'],
                "max_price"=>$old_max_price,
                "min_price"=>$old_min_price,

                "reviews"=>ReitingService::colculate_stars($product['global_data']->feedbacks->where('published', 1)),

                'product_option' => $product_option,
                'gallery_images' => $gallery_images,
                'has_discount' => $has_discount,
                'out_of_stock' => $out_of_stock,
                'size_guide' => $size_guide,
            ]);
        }

        $product_data[0]['sale_campaign'] = self::best_sale_campaign($priced);

        // category + subcategory for the product page breadcrumb (links to the filtered catalog)
        $subcategory = $product['global_data']->product_subcategory;
        $category = $subcategory ? $subcategory->category : null;
        $name_field = $locale === 'ka' ? 'ka_name' : 'us_name';
        $product_data[0]['category'] = [
            'category'    => $category ? ['id' => $category->id, 'name' => $category->$name_field ?: $category->us_name] : null,
            'subcategory' => $subcategory ? ['id' => $subcategory->id, 'name' => $subcategory->$name_field ?: $subcategory->us_name] : null,
        ];

        return $product_data[0];
    }


    /**
     * The big sale behind the product's biggest discount (after apply_to_variants()),
     * with that discount as `percent` — for the card / page sale badge. null = no sale.
     */
    public static function best_sale_campaign($variants): ?array
    {
        $best = null;
        foreach ($variants as $v) {
            $c = $v->getAttribute('sale_campaign');
            if ($c && (!$best || (float) $v->discount > $best['percent'])) {
                $best = $c + ['percent' => (float) $v->discount];
            }
        }
        return $best;
    }

    public static function get_new_product_pin($global_product)
    {
        $time_array = array();

        foreach ($global_product as $product) {
            if ($product[0][0]->created_at->lt(Carbon::now()->subDays(30))){
                $time = 0;
                array_push($time_array, ['id'=>$product[0][0]->id, 'name'=>$product['url_title'], 'time'=>$time]);
            } else {
                $time = 1;
                array_push($time_array, ['id'=>$product[0][0]->id, 'name'=>$product['url_title'], 'time'=>$time]);
            }
        }
        
        return $time_array;
    }

    public static function colculate_product_discount($old_price, $discount)
    {
        $price_x_sale = $discount * $old_price;
        $var_1 = $price_x_sale/100;
        return $old_price - $var_1;
    }

    public static function get_product_price($product, $interval)
    {
        // dd($product->product_options->count());
        $options_count = $product->product_options->count();

        if($options_count){
            $options = $product->product_options;
            $prices = [];

            foreach ($options as $option) {
                array_push($prices, $option->price);
            }

            if ($interval == 'max') {
                return max($prices);
            }
            else if ($interval == 'min') {
                return min($prices);
            }
            else {
                return 'error';
            }
        }
    }

    public static function get_product_images($product)
    {
        $product_images = [];

        $options = $product->product_options;

        foreach ($options as $option) {
            foreach ($option->images as $image) {   // relation — eager-loaded on list pages
                array_push($product_images, $image->image);
            }

        }
        return $product_images;
    }
    

    public static function get_product_options_on_page($product_id)
    {
        $product_options = [];
        $product_images = [];

        $options = Product_option::where('product_id', '=', $product_id)->get();

        foreach ($options as $option) {
            $product_images = Option_image::where('option_id', '=', $option->id)->get();

            array_push($product_options, [
                'product_option' => $option,
                'product_images' => $product_images,
            ]);
        }

        return $product_options;
    }

    /**
     * Build combination entries in the same shape as product_option items so the
     * frontend can render them identically in the variant selector.
     */
    public static function get_combination_options($product_id, string $locale = 'en'): array
    {
        $combinations = ProductOptionCombination::where('product_id', $product_id)
            ->with(['options.warehouse', 'images', 'product'])
            ->get();
        SaleCampaignService::apply_to_variants($combinations, $locale);

        return $combinations->map(fn ($combo) => self::combination_entry($combo))->all();
    }

    /** One combination as a variant entry, same shape as an option entry. */
    public static function combination_entry(ProductOptionCombination $combo, $sale_type = null): array
    {
        return [
            'option'          => self::combination_option_data($combo),
            'images'          => $combo->images,
            'stock_quantity'  => self::get_combination_stock_quantity($combo),
            'is_out_of_stock' => self::is_combination_out_of_stock($combo, $sale_type),
            'is_combination'  => true,
            'combination_option_ids' => $combo->options->pluck('id')->toArray(),
            // component option id => how many of it one combination holds
            'combination_option_quantities' => $combo->options->mapWithKeys(fn ($o) => [$o->id => ProductOptionCombination::per_unit($o)])->toArray(),
        ];
    }

    public static function get_combination_stock_quantity(ProductOptionCombination $combo): int
    {
        $options = $combo->options;
        if ($options->isEmpty()) return 0;

        $min = PHP_INT_MAX;
        foreach ($options as $option) {
            // whole combinations this component allows: its general stock ÷ quantity per combination
            $general = $option->warehouse->where('general', 1)->first();
            $qty = intdiv(max(0, $general ? (int)($general->pivot->quantity ?? 0) : 0), ProductOptionCombination::per_unit($option));
            if ($qty < $min) $min = $qty;
        }
        return $min === PHP_INT_MAX ? 0 : $min;
    }

    /**
     * Get stock quantity for a product option from the general warehouse
     *
     * @param Product_option $option
     * @return int
     */
    public static function get_option_stock_quantity($option)
    {
        if (!$option) {
            return 0;
        }

        // Try to get from warehouse pivot table (general warehouse)
        $generalWarehouse = $option->warehouse->where('general', '=', 1)->first();
        if ($generalWarehouse && isset($generalWarehouse->pivot->quantity)) {
            return (int) $generalWarehouse->pivot->quantity;
        }

        // Fallback: check if option has direct quantity field
        if (isset($option->quantity)) {
            return (int) $option->quantity;
        }

        return 0;
    }

    /**
     * Get stock quantity for a product option from a SPECIFIC warehouse
     * (as opposed to get_option_stock_quantity(), which always reads the
     * general warehouse) — used by the warehouse-scoped custom-order flow.
     *
     * @param Product_option $option
     * @param int|null $warehouseId
     * @return int
     */
    public static function get_option_stock_quantity_for_warehouse($option, $warehouseId)
    {
        if (!$option || !$warehouseId) {
            return 0;
        }

        $warehouse = $option->warehouse->where('id', $warehouseId)->first();
        return $warehouse && isset($warehouse->pivot->quantity) ? (int) $warehouse->pivot->quantity : 0;
    }

    /**
     * Resolves which warehouse the CURRENTLY AUTHENTICATED user's sale should
     * be scoped to. A user carrying the 'warehouse'/'sell_own' permission is
     * restricted to their own assigned warehouse (or null if not yet
     * assigned — callers must handle that explicitly rather than silently
     * falling back to the general warehouse). Everyone else keeps today's
     * existing behavior: always the general warehouse.
     *
     * @param \App\Models\User $user
     * @return int|null
     */
    public static function resolveEffectiveWarehouseId($user)
    {
        if ($user && $user->hasPermissionFor('warehouse', 'sell_own')) {
            return optional($user->warehouseAssignment)->warehouse_id;
        }

        return Warehouse::where('general', 1)->value('id');
    }

    /**
     * Check if ALL options for a product are out of stock
     *
     * @param Product $product
     * @return bool
     */
    public static function is_all_options_out_of_stock($product)
    {
        $options = $product->product_options;

        if ($options->count() === 0) {
            // No options means product is not out of stock
            return false;
        }

        $sale_type = $product->sale_type;

        foreach ($options as $option) {
            if (!self::is_option_out_of_stock($option, $sale_type)) {
                // Found at least one option that is available, product is in stock
                return false;
            }
        }

        // All options have 0 or less quantity (and aren't made-to-order)
        return true;
    }

    /**
     * Whether a single option should be reported as out of stock.
     *
     * "produced_by_order" (made to order) and "custom_production" products are
     * never out of stock — zero general-warehouse quantity just means a
     * produced_by_order item ships on the made-to-order timeline instead of
     * immediately, and custom_production is a fully bespoke request that was
     * never backed by warehouse stock to begin with. If the general warehouse
     * DOES carry quantity for a produced_by_order option, it's available right
     * away just like a normal online_order option (the quantity check above
     * already covers that case, since a positive quantity is never "out of
     * stock").
     *
     * @param Product_option $option
     * @param string|null $sale_type
     * @return bool
     */
    public static function is_option_out_of_stock($option, $sale_type = null)
    {
        if (!$option) {
            return true;
        }

        if (self::get_option_stock_quantity($option) > 0) {
            return false;
        }

        $sale_type = $sale_type ?? optional($option->product)->sale_type;

        return !in_array($sale_type, self::NEVER_OUT_OF_STOCK_SALE_TYPES, true);
    }
}
