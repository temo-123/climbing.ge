<?php

namespace App\Services;

use App\Mail\SaleCampaignMessage;
use App\Mail\UserNotificationMessage;
use App\Models\Shop\Product_option;
use App\Models\Shop\ProductOptionCombination;
use App\Models\Shop\SaleCampaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Big sales (shop sale campaigns). Docs: docs/FUNCTIONS_DOCS/shop/sale_campaigns.md
 *
 * Pricing rule for one variant (product option or option combination):
 *  1. Inside ONE campaign, the most specific matching group wins
 *     (options > products > subcategory > category > brand > all); same level → bigger %.
 *     So "everything −10%, Ropes −20%, this rope 0%" works like nested sets — a 0% group
 *     keeps those items out of the sale.
 *  2. Several running campaigns → the biggest % wins.
 *  3. The variant's own discount (product_options.discount / combination discount) stays:
 *     the customer gets max(own, campaign). Discounts never stack.
 *  Donation products are never in a sale.
 *
 * Everything that prices a variant goes through ProductService::option_discount_percent(),
 * which asks campaign_for_variant() — so the shop, cart, checkout preview, order placement,
 * manual orders and invoices all use the same number.
 */
class SaleCampaignService
{
    const TARGETS = ['all', 'category', 'subcategory', 'brand', 'products', 'options'];

    /** higher = more specific; the most specific matching group of a campaign wins */
    const SPECIFICITY = ['options' => 6, 'products' => 5, 'subcategory' => 4, 'category' => 3, 'brand' => 2, 'all' => 1];

    /** "sale is coming" mail goes out this many days before the start */
    const ANNOUNCE_DAYS_BEFORE = 7;

    /** per-request caches (refreshed after CACHE_SECONDS for long-running workers) */
    private static ?array $compiled = null;
    private static ?int $compiled_at = null;
    private static ?array $product_meta = null;
    const CACHE_SECONDS = 60;

    public static function flush(): void
    {
        self::$compiled = null;
        self::$compiled_at = null;
        self::$product_meta = null;
    }

    // ── compiled running campaigns ────────────────────────────────────────────

    /**
     * Running campaigns as plain arrays:
     * [campaign_id => ['campaign' => SaleCampaign, 'groups' => [['id','rank','discount','type','ids' => set]]]]
     */
    private static function compiled(): array
    {
        if (self::$compiled !== null && self::$compiled_at > time() - self::CACHE_SECONDS) {
            return self::$compiled;
        }
        self::$product_meta = null;   // refresh categories / brands together with the campaigns
        $out = [];
        foreach (SaleCampaign::running()->with('groups')->get() as $c) {
            $out[$c->id] = ['campaign' => $c, 'groups' => self::compile_groups($c->groups)];
        }
        self::$compiled = $out;
        self::$compiled_at = time();
        return $out;
    }

    /** groups (models or arrays with discount/target_type/target_ids) → matcher arrays */
    private static function compile_groups($groups): array
    {
        $out = [];
        foreach ($groups as $g) {
            $g = is_array($g) ? $g : $g->toArray();
            $type = $g['target_type'] ?? null;
            if (!isset(self::SPECIFICITY[$type])) continue;
            $ids = array_map('strval', array_values((array) ($g['target_ids'] ?? [])));
            if ($type !== 'all' && !$ids) continue;
            $out[] = [
                'id'       => $g['id'] ?? null,
                'name'     => $g['name'] ?? null,
                'rank'     => self::SPECIFICITY[$type],
                'discount' => max(0, min(100, (int) ($g['discount'] ?? 0))),
                'type'     => $type,
                'ids'      => array_flip($ids),
            ];
        }
        return $out;
    }

    public static function has_running(): bool
    {
        return (bool) self::compiled();
    }

    /** product id → [subcategory_id, category_id, brand_id, sale_type]; one query for all products */
    private static function product_meta(int $product_id): ?array
    {
        if (self::$product_meta === null) {
            self::$product_meta = self::meta_query()->get()->mapWithKeys(fn ($r) => [(int) $r->id => self::meta_row($r)])->all();
        }
        if ($product_id && !array_key_exists($product_id, self::$product_meta)) {
            // created after the map was loaded
            $r = self::meta_query()->where('p.id', $product_id)->first();
            self::$product_meta[$product_id] = $r ? self::meta_row($r) : null;
        }
        return self::$product_meta[$product_id] ?? null;
    }

    private static function meta_query()
    {
        return DB::table('products as p')
            ->leftJoin('product_subcategories as s', 's.id', '=', 'p.subcategory_id')
            ->select('p.id', 'p.subcategory_id', 's.category_id', 'p.brand_id', 'p.sale_type');
    }

    private static function meta_row($r): array
    {
        return [
            'subcategory_id' => $r->subcategory_id ? (string) $r->subcategory_id : null,
            'category_id'    => $r->category_id ? (string) $r->category_id : null,
            'brand_id'       => $r->brand_id ? (string) $r->brand_id : null,
            'sale_type'      => $r->sale_type,
        ];
    }

    // ── resolving ─────────────────────────────────────────────────────────────

    /** does a compiled group cover this variant? $variant_key = "12" (option) or "c5" (combination) */
    private static function group_matches(array $g, int $product_id, array $meta, string $variant_key): bool
    {
        switch ($g['type']) {
            case 'all':         return true;
            case 'category':    return $meta['category_id'] !== null && isset($g['ids'][$meta['category_id']]);
            case 'subcategory': return $meta['subcategory_id'] !== null && isset($g['ids'][$meta['subcategory_id']]);
            case 'brand':       return $meta['brand_id'] !== null && isset($g['ids'][$meta['brand_id']]);
            case 'products':    return isset($g['ids'][(string) $product_id]);
            case 'options':     return isset($g['ids'][$variant_key]);
        }
        return false;
    }

    /** the winning group of one campaign for a variant (most specific, then biggest %), or null */
    private static function best_group(array $groups, int $product_id, array $meta, string $variant_key): ?array
    {
        $best = null;
        foreach ($groups as $g) {
            if (!self::group_matches($g, $product_id, $meta, $variant_key)) continue;
            if (!$best || $g['rank'] > $best['rank'] || ($g['rank'] === $best['rank'] && $g['discount'] > $best['discount'])) {
                $best = $g;
            }
        }
        return $best;
    }

    /**
     * Running-campaign discount for one variant:
     * ['percent' => int, 'campaign_id' => int, 'group_id' => int] or null when no campaign gives > 0%.
     */
    public static function campaign_for(int $product_id, ?int $option_id, ?int $combination_id = null): ?array
    {
        $campaigns = self::compiled();
        if (!$campaigns || !$product_id) return null;
        $meta = self::product_meta($product_id);
        if (!$meta || $meta['sale_type'] === 'donation') return null;

        $key = $combination_id ? ProductService::combination_key($combination_id) : (string) $option_id;
        $best = null;
        foreach ($campaigns as $cid => $c) {
            $g = self::best_group($c['groups'], $product_id, $meta, $key);
            if ($g && $g['discount'] > 0 && (!$best || $g['discount'] > $best['percent'])) {
                $best = ['percent' => $g['discount'], 'campaign_id' => $cid, 'group_id' => $g['id']];
            }
        }
        return $best;
    }

    /** campaign_for() for a Product_option / ProductOptionCombination model */
    public static function campaign_for_variant($variant): ?array
    {
        if (!$variant) return null;
        if ($variant instanceof ProductOptionCombination) {
            return self::campaign_for((int) $variant->product_id, null, (int) $variant->id);
        }
        if ($variant instanceof Product_option) {
            return self::campaign_for((int) $variant->product_id, (int) $variant->id);
        }
        return null;
    }

    /** the variant's own discount, before any campaign (also after apply_to_variant()) */
    public static function own_discount($variant): float
    {
        $own = ($variant instanceof \Illuminate\Database\Eloquent\Model ? $variant->getAttribute('own_discount') : null)
            ?? $variant->discount ?? 0;
        return max(0.0, min(100.0, (float) $own));
    }

    /** short public info about a running campaign (for badges / checkout lines) */
    public static function public_info(?int $campaign_id, string $locale = 'en'): ?array
    {
        if (!$campaign_id) return null;
        $c = self::compiled()[$campaign_id]['campaign'] ?? null;
        if (!$c) return null;
        $loc = $locale === 'ka' ? 'ka' : 'us';
        return [
            'id'      => $c->id,
            'title'   => $c->title($loc),
            'color'   => $c->color,
            'end_at'  => optional($c->end_at)->toIso8601String(),
        ];
    }

    /**
     * Response-only: write the effective discount into the model so every existing
     * frontend formula (price − price × discount / 100) shows the sale price.
     * Keeps the real value in `own_discount` and adds `sale_campaign`.
     * NEVER save a model after this.
     */
    public static function apply_to_variant($variant, string $locale = 'en')
    {
        if (!$variant || $variant->getAttribute('own_discount') !== null) return $variant;
        $own = (float) ($variant->discount ?? 0);
        $camp = self::campaign_for_variant($variant);
        $variant->setAttribute('own_discount', $own);
        $variant->setAttribute('sale_campaign', null);
        if ($camp && $camp['percent'] > $own) {
            $variant->setAttribute('discount', $camp['percent']);
            $variant->setAttribute('sale_campaign', self::public_info($camp['campaign_id'], $locale));
        }
        return $variant;
    }

    public static function apply_to_variants($variants, string $locale = 'en')
    {
        foreach ($variants as $v) self::apply_to_variant($v, $locale);
        return $variants;
    }

    /**
     * Product ids that a running campaign may discount (for the sale page query);
     * null = every product (an "all" group exists). Exact per-variant check happens later.
     */
    public static function candidate_product_ids(?int $only_campaign = null): ?array
    {
        $campaigns = self::compiled();
        if ($only_campaign) $campaigns = array_intersect_key($campaigns, [$only_campaign => 1]);
        $groups = [];
        foreach ($campaigns as $c) foreach ($c['groups'] as $g) if ($g['discount'] > 0) $groups[] = $g;
        if (!$groups) return [];

        $ids = [];
        foreach ($groups as $g) {
            switch ($g['type']) {
                case 'all':
                    return null;
                case 'products':
                    foreach (array_keys($g['ids']) as $id) $ids[(int) $id] = true;
                    break;
                case 'options':
                    $opt = []; $combo = [];
                    foreach (array_keys($g['ids']) as $k) {
                        $p = ProductService::parse_variant_id((string) $k);
                        if (!$p) continue;
                        $p[0] === 'combination' ? $combo[] = $p[1] : $opt[] = $p[1];
                    }
                    if ($opt) foreach (Product_option::whereIn('id', $opt)->pluck('product_id') as $pid) $ids[(int) $pid] = true;
                    if ($combo) foreach (ProductOptionCombination::whereIn('id', $combo)->pluck('product_id') as $pid) $ids[(int) $pid] = true;
                    break;
                default:
                    $field = ['category' => 'category_id', 'subcategory' => 'subcategory_id', 'brand' => 'brand_id'][$g['type']];
                    self::product_meta(0); // load the map
                    foreach (self::$product_meta as $pid => $m) {
                        if ($m && $m[$field] !== null && isset($g['ids'][$m[$field]])) $ids[$pid] = true;
                    }
            }
        }
        return array_keys($ids);
    }

    // ── admin preview ─────────────────────────────────────────────────────────

    /**
     * What a (possibly unsaved) set of groups would do: every affected variant with
     * old / new price. Uses the same resolver as the shop, for this one campaign only
     * (other campaigns and own discounts are shown so the admin sees the final price).
     */
    public static function preview(array $groups): array
    {
        $compiled = self::compile_groups($groups);
        $rows = [];
        $summary = ['products' => 0, 'variants' => 0, 'excluded' => 0, 'own_bigger' => 0];
        if (!$compiled) return ['rows' => [], 'summary' => $summary];

        $products = \App\Models\Shop\Product::with(['us_product:id,title', 'product_options:id,product_id,name,price,currency,discount', 'combinations:id,product_id,name,price,currency,discount'])
            ->withoutDonations()
            ->get(['id', 'url_title', 'published', 'subcategory_id', 'brand_id', 'sale_type']);

        foreach ($products as $p) {
            $meta = self::product_meta((int) $p->id);
            if (!$meta) continue;
            $variants = [];
            $variant_list = $p->product_options->map(fn ($o) => [$o, (string) $o->id])
                ->concat($p->combinations->map(fn ($c) => [$c, ProductService::combination_key($c->id)]));
            foreach ($variant_list as [$v, $key]) {
                $g = self::best_group($compiled, (int) $p->id, $meta, $key);
                if (!$g) continue;
                $own = (float) ($v->discount ?? 0);
                $pct = $g['discount'];
                if ($pct <= 0) { $summary['excluded']++; }
                elseif ($own >= $pct) { $summary['own_bigger']++; }
                $final = max($own, $pct);
                $price = (float) $v->price;
                $variants[] = [
                    'id'         => $key,
                    'name'       => $v->name,
                    'price'      => $price,
                    'currency'   => $v->currency ?: '₾',
                    'own'        => $own,
                    'campaign'   => $pct,
                    'final'      => $final,
                    'new_price'  => round($price - $price * $final / 100, 2),
                    'group'      => $g['name'] ?: null,
                    'group_type' => $g['type'],
                ];
            }
            $affected = array_filter($variants, fn ($v) => $v['campaign'] > 0);
            if (!$variants) continue;
            if ($affected) { $summary['products']++; $summary['variants'] += count($affected); }
            $rows[] = [
                'id'        => $p->id,
                'title'     => optional($p->us_product)->title ?: $p->url_title,
                'url_title' => $p->url_title,
                'published' => (int) $p->published,
                'variants'  => $variants,
            ];
        }
        usort($rows, fn ($a, $b) => strcmp((string) $a['title'], (string) $b['title']));
        return ['rows' => $rows, 'summary' => $summary];
    }

    // ── announcement mail ─────────────────────────────────────────────────────

    /**
     * Who hears about a coming sale: confirmed e-mail, not banned, `shop_sales` alert not
     * switched off (missing = on) and the `all_off` master switch not on.
     */
    public static function audience_query(): Builder
    {
        return User::query()
            ->whereNotNull('email_verified_at')
            ->whereNotNull('email')
            ->whereDoesntHave('role', fn ($r) => $r->where('slug', 'ban'))
            ->where(function ($q) {
                // users without a preferences row get it too (defaults = on)
                $q->whereDoesntHave('notification_list')
                  ->orWhereHas('notification_list', function ($n) {
                      $n->where(fn ($w) => $w->whereNull('notification_type->shop_sales')
                          ->orWhere('notification_type->shop_sales', true));
                      $n->where(fn ($w) => $w->whereNull('notification_type->all_off')
                          ->orWhere('notification_type->all_off', false));
                  });
            });
    }

    /** campaigns whose announcement is due: published, notify on, not sent, starting within 7 days, not started */
    public static function due_announcements(): Collection
    {
        return SaleCampaign::where('published', 1)
            ->where('notify_subscribers', 1)
            ->whereNull('announced_at')
            ->where('start_at', '>', now())
            ->where('start_at', '<=', now()->addDays(self::ANNOUNCE_DAYS_BEFORE))
            ->get();
    }

    /** biggest % of a campaign (for "up to N% off") */
    public static function max_discount(SaleCampaign $c): int
    {
        return (int) ($c->relationLoaded('groups') ? $c->groups->max('discount') : $c->groups()->max('discount'));
    }

    /**
     * Queue the "sale is coming" mail to the whole audience (once per campaign:
     * content_notification_logs unique key + announced_at). Returns how many were queued.
     */
    public static function announce(SaleCampaign $c, bool $dry = false): int
    {
        $sent = 0;
        $products = [];   // the product grid, built once per language (not per person)
        self::audience_query()->select('id', 'name', 'email', 'lang', 'birthday')->lazyById(200)->each(function (User $u) use ($c, $dry, &$sent, &$products) {
            if ($u->isUnderage()) return;     // no marketing mail under 13 (docs/FUNCTIONS_DOCS/global/age_restriction.md)
            if ($dry) { $sent++; return; }
            $now = now();
            $inserted = DB::table('content_notification_logs')->insertOrIgnore([
                'user_id'          => $u->id,
                'notifiable_type'  => SaleCampaign::class,
                'notifiable_id'    => $c->id,
                'notification_key' => 'sale_announce',
                'sent_at'          => $now,
                'created_at'       => $now,
                'updated_at'       => $now,
            ]);
            if (!$inserted) return;
            self::send_mail($c, $u, $products[$u->lang === 'ka' ? 'ka' : 'us'] ??= self::mail_products($c, $u->lang === 'ka' ? 'ka' : 'us'));
            $sent++;
        });

        if (!$dry) {
            $c->forceFill(['announced_at' => now(), 'announced_count' => $sent])->save();
        }
        return $sent;
    }

    public static function send_mail(SaleCampaign $c, User $u, ?array $products = null): void
    {
        $loc = $u->lang === 'ka' ? 'ka' : 'us';
        $shop = self::shop_url($loc);
        // the shop's sale page is /sale_products (there is no /sale route)
        $sale_url = $shop . '/sale_products?campaign=' . $c->id . '&' . self::utm($c);
        $products ??= self::mail_products($c, $loc);
        Mail::to($u->email)->queue(new SaleCampaignMessage([
            'locale'      => $loc,
            'name'        => trim((string) $u->name),
            'title'       => $c->title($loc),
            'description' => $c->description($loc),
            'max_discount' => self::max_discount($c),
            'start_at'    => $c->start_at,
            'end_at'      => $c->end_at,
            'url'         => $sale_url,
            // "what will be on sale": photo, name, sale price / old price, −N% (mail_products)
            'products'    => $products['items'],
            'more_count'  => $products['more'],
            'manage_url'  => UserNotificationMessage::manage_alerts_url(),
            'unsubscribe_url' => NotificationPreferenceService::unsubscribe_url($u),
        ]));
    }

    private static function utm(SaleCampaign $c): string
    {
        return 'utm_source=climbing_email&utm_medium=email&utm_campaign=sale_' . $c->id;
    }

    /**
     * Products for the mail's "what will be on sale" grid: published products this sale
     * gives > 0% (the same resolver as the admin preview, so it works before the sale
     * starts), biggest discount first, ones with a photo first. Per product the cheapest
     * variant on sale: price → sale price (an own bigger discount stays, never stacks).
     * @return array{items: array, more: int}  items: [{title, url, image, price, old_price, percent}]
     */
    public static function mail_products(SaleCampaign $c, string $loc = 'us', int $limit = 6): array
    {
        $rows = collect(self::preview($c->groups()->get()->all())['rows'])
            ->filter(fn ($r) => (int) $r['published'] === 1)
            ->map(function ($r) {
                $on_sale = collect($r['variants'])->filter(fn ($v) => $v['campaign'] > 0 && $v['price'] > 0);
                if ($on_sale->isEmpty()) return null;
                $v = $on_sale->sortBy('new_price')->first();
                return ['id' => (int) $r['id'], 'url_title' => $r['url_title'], 'variant' => $v, 'percent' => (int) round($on_sale->max('final'))];
            })
            ->filter()->values();
        if ($rows->isEmpty()) return ['items' => [], 'more' => 0];

        // first photo per product (photos are on the options — Product::photo_urls)
        $photos = DB::table('option_images as i')->join('product_options as o', 'o.id', '=', 'i.option_id')
            ->whereIn('o.product_id', $rows->pluck('id'))->whereNotNull('i.image')->where('i.image', '!=', '')
            ->orderBy('o.price')->orderBy('o.id')->orderBy('i.id')
            ->get(['o.product_id', 'i.image'])->groupBy('product_id')->map(fn ($g) => $g->first()->image);

        $picked = $rows->sortBy([
            fn ($a, $b) => (int) !isset($photos[$a['id']]) <=> (int) !isset($photos[$b['id']]),
            fn ($a, $b) => $b['percent'] <=> $a['percent'],
            fn ($a, $b) => $a['id'] <=> $b['id'],
        ])->take($limit)->values();

        $titles = \App\Models\Shop\Product::with(['us_product:id,title', 'ka_product:id,title'])
            ->whereIn('id', $picked->pluck('id'))->get()->keyBy('id');
        $shop = self::shop_url($loc);
        // images: the shop host (absolute, mail clients need it); same public dir on every subdomain
        $img_base = self::shop_url('us') . '/images/product_option_img/';

        $items = $picked->map(function ($r) use ($titles, $photos, $shop, $img_base, $loc, $c) {
            $p = $titles->get($r['id']);
            $title = ($loc === 'ka' ? optional(optional($p)->ka_product)->title : null) ?: optional(optional($p)->us_product)->title ?: $r['url_title'];
            $v = $r['variant'];
            return [
                'title'     => $title,
                'url'       => $shop . '/product/' . rawurlencode($r['url_title']) . '?' . self::utm($c),
                'image'     => isset($photos[$r['id']]) ? $img_base . rawurlencode($photos[$r['id']]) : null,
                'price'     => self::money($v['new_price'], $v['currency']),
                'old_price' => self::money($v['price'], $v['currency']),
                'percent'   => (int) round($v['final']),
            ];
        })->all();

        return ['items' => $items, 'more' => max(0, $rows->count() - count($items))];
    }

    private static function money(float $v, ?string $currency): string
    {
        return MailProductService::money($v, $currency);
    }

    /** https://shop.climbing.ge (+ /ka) */
    public static function shop_url(string $loc = 'us'): string
    {
        return config('app.app_ssh') . rtrim((string) config('app.shop_url'), '/') . ($loc === 'ka' ? '/ka' : '');
    }
}
