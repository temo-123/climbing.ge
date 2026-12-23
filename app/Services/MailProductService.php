<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

use App\Models\Shop\Order;
use App\Models\Shop\Product;
use App\Models\Shop\Product_option;

/**
 * Product cards for the mails (docs/FUNCTIONS_DOCS/global/mail_design.md#product-cards):
 * photo, name, variant, price — sale price + old price struck through + "−N%" when
 * discounted. Partials: emails/shop/partials/product_card (one big card),
 * product_grid (3 per row) and order_lines (an order's items + totals).
 *
 * Every URL is absolute (mail clients); images come from the shop host, the same
 * public dir serves every subdomain.
 */
class MailProductService
{
    /** "17.5" + "GEL" → "17.50 ₾", whole prices without decimals: "175 ₾" */
    public static function money($v, ?string $currency = null): string
    {
        $v = (float) $v;
        $sign = in_array(strtoupper((string) $currency), ['', 'GEL', '₾'], true) ? '₾' : $currency;
        $n = fmod($v, 1.0) == 0.0 ? number_format($v, 0, '.', ' ') : number_format($v, 2, '.', ' ');
        return $n . ' ' . $sign;
    }

    /**
     * The order buyer's mail language: the notified user's `lang`, else the order's
     * buyer (custom orders: the account with the buyer address e-mail). 'ka' | 'us'
     */
    public static function buyer_locale($notifiable = null, ?Order $order = null): string
    {
        $lang = $notifiable instanceof \App\Models\User ? $notifiable->lang : null;
        if (!$lang && $order) $lang = OrderReviewService::buyer($order)['lang'] ?? null;
        return $lang === 'ka' ? 'ka' : 'us';
    }

    /** an order status in the mail's language (any spelling / case — OrderStatusService::label) */
    public static function order_status_label(?string $status, string $loc = 'us'): string
    {
        return OrderStatusService::label($status, $loc);
    }

    /** https://shop.climbing.ge (+ /ka) */
    public static function shop_url(string $loc = 'us'): string
    {
        return config('app.app_ssh') . rtrim((string) config('app.shop_url'), '/') . ($loc === 'ka' ? '/ka' : '');
    }

    public static function product_url(string $url_title, string $loc = 'us', ?string $utm = null, ?int $option_id = null): string
    {
        $q = array_filter(['option' => $option_id ?: null]);
        $url = self::shop_url($loc) . '/product/' . rawurlencode($url_title);
        $qs = http_build_query($q);
        if ($utm) $qs = $qs ? $qs . '&' . $utm : $utm;
        return $qs ? $url . '?' . $qs : $url;
    }

    public static function image_url(?string $file): ?string
    {
        return $file ? self::shop_url('us') . '/images/product_option_img/' . rawurlencode($file) : null;
    }

    /** the photo file is on disk — a row whose file is gone would put a broken image in the mail */
    public static function photo_exists(?string $file): bool
    {
        return $file !== null && $file !== '' && is_file(public_path('images/product_option_img/' . $file));
    }

    /**
     * First photo per product whose file exists (photos are on the options — Product::photo_urls),
     * a given option's own photo first when $prefer_options is set.
     * @return array<int, string> product_id => file
     */
    public static function photos(array $product_ids, array $prefer_options = []): array
    {
        $product_ids = array_values(array_unique(array_filter(array_map('intval', $product_ids))));
        if (!$product_ids) return [];
        $rows = DB::table('option_images as i')->join('product_options as o', 'o.id', '=', 'i.option_id')
            ->whereIn('o.product_id', $product_ids)->whereNotNull('i.image')->where('i.image', '!=', '')
            ->orderBy('o.price')->orderBy('o.id')->orderBy('i.id')
            ->get(['o.product_id', 'o.id as option_id', 'i.image'])
            ->filter(fn ($r) => self::photo_exists($r->image));
        $out = [];
        foreach ($rows->groupBy('product_id') as $pid => $g) {
            $want = $prefer_options[$pid] ?? null;
            $own = $want ? $g->firstWhere('option_id', (int) $want) : null;
            $out[(int) $pid] = ($own ?: $g->first())->image;
        }
        return $out;
    }

    /** each option's first photo whose file exists: option_id => file */
    public static function option_photos(array $option_ids): array
    {
        $option_ids = array_values(array_unique(array_filter(array_map('intval', $option_ids))));
        if (!$option_ids) return [];
        return DB::table('option_images')->whereIn('option_id', $option_ids)->whereNotNull('image')->where('image', '!=', '')
            ->orderBy('id')->get(['option_id', 'image'])->filter(fn ($r) => self::photo_exists($r->image))->groupBy('option_id')
            ->map(fn ($g) => $g->first()->image)->all();
    }

    /** each combination's own first photo whose file exists (combinate_product_option_images): combination_id => file */
    public static function combination_photos(array $combination_ids): array
    {
        $combination_ids = array_values(array_unique(array_filter(array_map('intval', $combination_ids))));
        if (!$combination_ids) return [];
        return DB::table('combinate_product_option_images')->whereIn('combination_id', $combination_ids)->whereNotNull('image')->where('image', '!=', '')
            ->orderBy('id')->get(['combination_id', 'image'])->filter(fn ($r) => self::photo_exists($r->image))->groupBy('combination_id')
            ->map(fn ($g) => $g->first()->image)->all();
    }

    /** title in the mail's language (KA → EN fallback) */
    public static function title(?Product $p, string $loc = 'us', ?string $fallback = null): string
    {
        if (!$p) return (string) $fallback;
        $p->loadMissing(['us_product:id,title', 'ka_product:id,title']);
        $title = $loc === 'ka' ? (optional($p->ka_product)->title ?: optional($p->us_product)->title) : (optional($p->us_product)->title ?: optional($p->ka_product)->title);
        return $title ?: ($fallback ?: (string) $p->url_title);
    }

    /**
     * One product as a card. $option: the variant the mail is about (back in stock, a
     * custom-production request); without it the cheapest variant gives the price.
     * Prices follow the shop: own discount or a running big sale, whichever is bigger.
     * @return array{title, variant, url, image, price, old_price, percent}
     */
    public static function product_card(Product $p, ?Product_option $option = null, string $loc = 'us', ?string $utm = null): array
    {
        $variant_shown = (bool) $option;
        $option = $option ?: Product_option::where('product_id', $p->id)->orderBy('price')->orderBy('id')->first();
        $photos = self::photos([$p->id], $option ? [$p->id => $option->id] : []);

        $price = $old = null;
        $percent = 0;
        if ($option && (float) $option->price > 0) {
            $percent = (int) round(ProductService::option_discount_percent($option));
            $sale = ProductService::option_sale_price($option);
            $price = self::money($sale, $option->currency);
            $old = $percent > 0 ? self::money($option->price, $option->currency) : null;
        }

        return [
            'title'     => self::title($p, $loc),
            'variant'   => $variant_shown ? $option->name : null,
            'url'       => self::product_url((string) $p->url_title, $loc, $utm, $variant_shown ? (int) $option->id : null),
            'image'     => self::image_url($photos[$p->id] ?? null),
            'price'     => $price,
            'old_price' => $old,
            'percent'   => $percent,
        ];
    }

    /**
     * An order's items for the order mails + the totals (OrderService, same numbers as
     * the order screens). Prices are the order's snapshot, not today's prices.
     * @return array{items: array, totals: array}
     *   items:  [{title, variant, parts, made_to_order, url, image, quantity, price, old_price, percent, total}]
     *   image = the ordered option's own photo (a combination: its own photo, else its first part with
     *   one, else a part the order took), else the product's first — only photos whose file exists
     *   totals: {subtotal, discount, discount_percent, shipping, total} (formatted; discount / shipping null when 0)
     *   labels: {products, discount, delivery, total} in the mail's language
     */
    public static function order_lines(?Order $order, string $loc = 'us'): array
    {
        $labels = $loc === 'ka'
            ? ['products' => 'პროდუქტები', 'discount' => 'ფასდაკლება', 'delivery' => 'მიწოდება', 'total' => 'სულ', 'includes' => 'შედის', 'made_to_order' => 'მზადდება შეკვეთით']
            : ['products' => 'Products', 'discount' => 'Discount', 'delivery' => 'Delivery', 'total' => 'Total', 'includes' => 'Includes', 'made_to_order' => 'Made to order'];
        if (!$order) return ['items' => [], 'totals' => null, 'labels' => $labels];
        $lines = OrderService::line_items($order, $loc === 'ka' ? 'ka' : 'en');
        if (!$lines) return ['items' => [], 'totals' => null, 'labels' => $labels];

        // the order's own rows: the ordered option / combination and, for a combination,
        // the parts it took (combination_options snapshot — survives a later edit / delete)
        $rows = DB::table('order_products')->where('order_id', $order->id)
            ->get(['id', 'product_option_id', 'combination_id', 'combination_options'])->keyBy('id');
        $row_of = fn ($l) => $rows->get($l['id'] ?? 0);
        // a deleted combination NULLs combination_id (FK SET NULL); its parts snapshot stays
        $is_combo = fn ($l) => !empty($l['is_combination']) || !empty(optional($row_of($l))->combination_id)
            || (!optional($row_of($l))->product_option_id && !empty(json_decode((string) optional($row_of($l))->combination_options, true)));
        $option_of = fn ($l) => (int) (optional($row_of($l))->product_option_id ?: (empty($l['is_combination']) ? ($l['option']['id'] ?? 0) : 0));
        $combo_of = fn ($l) => (int) (optional($row_of($l))->combination_id ?: ($l['option']['combination_id'] ?? 0));

        $prefer = [];
        foreach ($lines as $l) {
            if (!empty($l['product']['id']) && !$is_combo($l) && $option_of($l)) $prefer[$l['product']['id']] ??= $option_of($l);
        }
        $photos = self::photos(array_map(fn ($l) => $l['product']['id'] ?? 0, $lines), $prefer);

        // combinations: their own photos, their parts (names + photos) from the live combination
        $combo_ids = array_values(array_unique(array_filter(array_map(fn ($l) => $is_combo($l) ? $combo_of($l) : 0, $lines))));
        $combo_photos = self::combination_photos($combo_ids);
        $parts = $combo_ids ? DB::table('product_option_combination_items as ci')->join('product_options as o', 'o.id', '=', 'ci.product_option_id')
            ->whereIn('ci.combination_id', $combo_ids)->orderBy('ci.id')->get(['ci.combination_id', 'o.id', 'o.name', 'ci.quantity'])->groupBy('combination_id') : collect();
        // the parts the order took (snapshot): option ids
        $taken = fn ($l) => collect(json_decode((string) optional($row_of($l))->combination_options, true) ?: [])
            ->map(fn ($t) => (int) (is_array($t) ? ($t['id'] ?? 0) : $t))->filter()->values()->all();
        // each ordered option's (and each part's) own first photo
        $option_ids = array_merge(
            array_map(fn ($l) => $is_combo($l) ? 0 : $option_of($l), $lines),
            $parts->flatten(1)->pluck('id')->map(fn ($id) => (int) $id)->all(),
            ...array_map(fn ($l) => $is_combo($l) ? $taken($l) : [], $lines)
        );
        $option_photos = self::option_photos($option_ids);

        $items = array_map(function ($l) use ($photos, $option_photos, $combo_photos, $parts, $loc, $is_combo, $option_of, $combo_of, $taken) {
            $pid = $l['product']['id'] ?? null;
            $cur = $l['currency'] ?? '₾';
            $was = $l['list_price'] !== null && $l['list_price'] > $l['item_price'] ? $l['list_price'] : null;
            $combo = $is_combo($l);
            $combo_parts = $combo ? $parts->get($combo_of($l), collect()) : collect();
            // photo: the ordered option's own → (a combination: its own → its parts' → the
            // parts the order took) → the product's first; only files that exist
            $file = $combo
                ? ($combo_photos[$combo_of($l)]
                    ?? $combo_parts->map(fn ($p) => $option_photos[(int) $p->id] ?? null)->filter()->first()
                    ?? collect($taken($l))->map(fn ($id) => $option_photos[$id] ?? null)->filter()->first())
                : ($option_photos[$option_of($l)] ?? null);
            $file = $file ?: ($pid ? ($photos[$pid] ?? null) : null);
            return [
                'title'     => $l['title'],
                'variant'   => $l['option_name'] ?: null,
                // "Rope ×2" when one combination holds more than one of a part
                'parts'     => $combo_parts->filter(fn ($p) => $p->name)->map(fn ($p) => $p->name . ((int) $p->quantity > 1 ? ' ×' . (int) $p->quantity : ''))->values()->all(),
                'made_to_order' => ($l['product']['sale_type'] ?? null) === 'custom_production',
                'url'       => ($pid && !empty($l['product']['url_title'])) ? self::product_url($l['product']['url_title'], $loc, null, (!$combo && !empty($l['option']['id'])) ? (int) $l['option']['id'] : null) : null,
                'image'     => self::image_url($file),
                'quantity'  => (int) $l['quantity'],
                'price'     => self::money($l['item_price'], $cur),
                'old_price' => $was !== null ? self::money($was, $cur) : null,
                'percent'   => $was !== null && $was > 0 ? (int) round(100 - $l['item_price'] / $was * 100) : 0,
                'total'     => self::money($l['total_price'], $cur),
            ];
        }, $lines);

        $t = OrderService::totals($order, $lines);
        $cur = $t['currency'];
        return [
            'labels' => $labels,
            'items'  => $items,
            'totals' => [
                'subtotal'         => self::money($t['subtotal'], $cur),
                'discount'         => $t['discount_amount'] > 0 ? '−' . self::money($t['discount_amount'], $cur) : null,
                'discount_percent' => $t['discount_percent'] > 0 ? rtrim(rtrim(number_format($t['discount_percent'], 2, '.', ''), '0'), '.') : null,
                'shipping'         => $t['shipping'] > 0 ? self::money($t['shipping'], $cur) : null,
                'total'            => self::money($t['total'], $cur),
            ],
        ];
    }
}
