<?php

namespace App\Services;

use App\Models\Shop\Product;
use App\Models\Shop\Product_option;
use Illuminate\Support\Facades\DB;

/**
 * The "new product" mail (subscribers with `add_new_product` + people who
 * favourited it) waits until the product can really be bought. Publishing a
 * product only marks it pending; `app:announce-new-products` (every 5 minutes)
 * sends the mail once the product is:
 *  - published,
 *  - titled,
 *  - has an option with a price above 0 and a photo,
 *  - has an option that can be ordered: stock in the general warehouse, or a
 *    sale type that never runs out (made to order / donation / custom production),
 *  - and nobody touched its options / photos for QUIET_MINUTES (so the mail shows
 *    the product as the admin finished it, not the first half-filled option).
 *
 * Before this, the mail left the moment the product was saved as published:
 * no photo, no price, and a product page where nothing could be ordered.
 *
 * Docs: docs/FUNCTIONS_DOCS/shop/new_product_mail.md
 */
class ProductAnnounceService
{
    public const QUIET_MINUTES = 10;

    /**
     * Called instead of mailing right away when a product goes live (and when an admin
     * picks "notify as new" on a live product — $force: sent now if it is ready,
     * otherwise it waits like a new one).
     */
    public static function defer(int $product_id, bool $force = false): void
    {
        $p = Product::find($product_id);
        if (!$p) return;

        if ($force) {
            if (self::missing($p) === []) {
                self::mark_sent($p->id);
                NotificationDispatchService::notifyNewContent(Product::class, $p->id, true, true);
            } else {
                DB::table('products')->where('id', $p->id)->update(['new_mail_pending_at' => now(), 'new_mail_sent_at' => null]);
            }
            return;
        }

        // announced once already: unpublish → publish again mails nobody
        if ($p->new_mail_sent_at || $p->new_mail_pending_at) return;
        DB::table('products')->where('id', $p->id)->update(['new_mail_pending_at' => now()]);
    }

    /**
     * What the product still lacks before it can be announced (empty = ready):
     * 'published' | 'title' | 'option' | 'price' | 'photo' | 'stock'
     */
    public static function missing(Product $p): array
    {
        $missing = [];
        if ((int) $p->published !== 1) $missing[] = 'published';

        $titles = DB::table('locale_products')->whereIn('id', array_filter([$p->us_product_id, $p->ka_product_id]))->pluck('title')->filter(fn ($t) => trim((string) $t) !== '');
        if ($titles->isEmpty()) $missing[] = 'title';

        $options = Product_option::with('warehouse')->where('product_id', $p->id)->get();
        if ($options->isEmpty()) {
            return array_merge($missing, ['option', 'price', 'photo', 'stock']);
        }

        if (!$options->contains(fn ($o) => (float) $o->price > 0)) $missing[] = 'price';

        $has_photo = DB::table('option_images')->whereIn('option_id', $options->pluck('id'))
            ->whereNotNull('image')->where('image', '!=', '')->exists();
        if (!$has_photo) $missing[] = 'photo';

        if (!$options->contains(fn ($o) => !ProductService::is_option_out_of_stock($o, $p->sale_type))) $missing[] = 'stock';

        return $missing;
    }

    /** last change to the product's options / photos (stock moves have no timestamp) */
    public static function last_change(Product $p): ?\Carbon\Carbon
    {
        $option_ids = Product_option::where('product_id', $p->id)->pluck('id');
        $times = array_filter([
            $p->updated_at,
            Product_option::where('product_id', $p->id)->max('updated_at'),
            $option_ids->isEmpty() ? null : DB::table('option_images')->whereIn('option_id', $option_ids)->max('created_at'),
        ]);
        if (!$times) return null;
        return collect($times)->map(fn ($t) => \Carbon\Carbon::parse($t))->max();
    }

    /**
     * For the admin product page: 'sent' | 'waiting' (+ what is missing) | 'none'
     * (old product, never announced automatically).
     */
    public static function state(Product $p): array
    {
        if ($p->new_mail_sent_at) return ['state' => 'sent', 'at' => (string) $p->new_mail_sent_at, 'missing' => []];
        if ($p->new_mail_pending_at) return ['state' => 'waiting', 'at' => (string) $p->new_mail_pending_at, 'missing' => self::missing($p)];
        return ['state' => 'none', 'at' => null, 'missing' => []];
    }

    /** the scheduled pass: mail every pending product that became ready. Returns how many were announced. */
    public static function run(): int
    {
        $sent = 0;
        $quiet_since = now()->subMinutes(self::QUIET_MINUTES);

        Product::whereNotNull('new_mail_pending_at')->whereNull('new_mail_sent_at')->where('published', 1)
            ->orderBy('id')->get()
            ->each(function (Product $p) use (&$sent, $quiet_since) {
                if (self::missing($p) !== []) return;
                $last = self::last_change($p);
                if ($last && $last->gt($quiet_since)) return;   // the admin is still filling it in

                // claim first: two overlapping runs never mail twice
                if (!self::mark_sent($p->id)) return;
                try {
                    NotificationDispatchService::notifyNewContent(Product::class, $p->id, false, true);
                    $sent++;
                } catch (\Throwable $e) {
                    // try again next run (sendOnce() keeps anyone already mailed from a second copy)
                    DB::table('products')->where('id', $p->id)->update(['new_mail_sent_at' => null, 'new_mail_pending_at' => now()]);
                    report($e);
                }
            });

        return $sent;
    }

    private static function mark_sent(int $id): bool
    {
        return DB::table('products')->where('id', $id)->whereNull('new_mail_sent_at')
            ->update(['new_mail_sent_at' => now(), 'new_mail_pending_at' => null]) > 0;
    }
}
