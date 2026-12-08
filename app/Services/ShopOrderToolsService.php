<?php

namespace App\Services;

use App\Models\Shop\Order;
use App\Models\Shop\Product;
use App\Models\Shop\Product_option;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Orders & cart tools (docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md):
 * pick list + packing marks, unconfirmed cash-on-delivery orders (reminder, auto-cancel),
 * abandoned carts (one reminder per cart change).
 */
class ShopOrderToolsService
{
    // free-text statuses from several flows: the ones that are already on the way / done
    const SENT_STATUSES = ['Order has been sent', 'sent', 'Sent', 'shipped', 'Shipped'];
    const CANCELLED = 'cancelled';

    /** confirmed, open (not sent / delivered / cancelled / failed) */
    public static function open_query()
    {
        $closed = array_merge(OrderStatisticsService::DONE_STATUSES, OrderStatisticsService::FAILED_STATUSES, OrderStatisticsService::CANCELLED_STATUSES, self::SENT_STATUSES);
        return Order::where('confirm', 1)->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', $closed));
    }

    public static function to_pack_count(): int
    {
        return self::open_query()->whereNull('packed_at')->count();
    }

    /**
     * Pick list: every open order (packed ones too, flagged) with its lines + barcode +
     * stock in the order's warehouse, oldest first; and the same lines summed per variant.
     */
    public static function pick_list(bool $with_packed = false): array
    {
        $orders = self::open_query()->when(!$with_packed, fn ($q) => $q->whereNull('packed_at'))->orderBy('created_at')->limit(200)->get();
        $general = DB::table('warehouses')->where('general', 1)->value('id');
        $rows = DB::table('order_products')->whereIn('order_id', $orders->pluck('id'))->get();
        $options = Product_option::whereIn('id', $rows->pluck('product_option_id')->filter())->get(['id', 'name', 'barcode', 'product_id'])->keyBy('id');
        $combos = DB::table('product_option_combinations')->whereIn('id', $rows->pluck('combination_id')->filter())->get(['id', 'name', 'barcode'])->keyBy('id');
        $stock = DB::table('warehouses_product_options')->whereIn('product_option_id', $options->keys())->get()->groupBy('product_option_id');
        $titles = Product::with('us_product:id,title')->whereIn('id', $rows->pluck('product_id')->merge($options->pluck('product_id'))->filter()->unique())->get()
            ->mapWithKeys(fn ($p) => [$p->id => optional($p->us_product)->title ?: $p->url_title]);

        $sum = [];
        $list = $orders->map(function (Order $o) use ($rows, $options, $combos, $stock, $titles, $general, &$sum) {
            $wh = $o->warehouse_id ?: $general;
            $lines = $rows->where('order_id', $o->id)->map(function ($l) use ($options, $combos, $stock, $titles, $wh, &$sum) {
                $opt = $options->get($l->product_option_id);
                $combo = $l->combination_id ? $combos->get($l->combination_id) : null;
                $pid = $l->product_id ?: optional($opt)->product_id;
                $key = $combo ? 'c' . $combo->id : ($opt ? (string) $opt->id : 'l' . $l->id);
                $line = [
                    'id' => $l->id, 'key' => $key,
                    'title' => $titles[$pid] ?? ($l->product_title ?: '—'),
                    'variant' => $combo->name ?? (optional($opt)->name ?: $l->option_name),
                    'barcode' => $combo->barcode ?? optional($opt)->barcode,
                    'quantity' => (int) $l->quantity,
                    'stock' => $opt ? (int) optional(($stock[$opt->id] ?? collect())->firstWhere('warehouse_id', $wh))->quantity : null,
                ];
                $sum[$key] = $sum[$key] ?? ['key' => $key, 'title' => $line['title'], 'variant' => $line['variant'], 'barcode' => $line['barcode'], 'quantity' => 0, 'orders' => 0, 'stock' => $line['stock']];
                $sum[$key]['quantity'] += $line['quantity'];
                $sum[$key]['orders']++;
                return $line;
            })->values();
            $d = OrderService::delivery($o);
            return [
                'id' => $o->id,
                'created_at' => $o->created_at,
                'status' => $o->status,
                'buyer' => $d['recipient'], 'phone' => $d['phone'],
                'method' => $d['method'], 'city' => $d['city'], 'pickup_from' => $d['pickup_from'],
                'payment' => OrderService::payment_method($o),
                'is_custom' => (bool) $o->is_custom,
                'packed_at' => $o->packed_at,
                'lines' => $lines,
                'pieces' => $lines->sum('quantity'),
            ];
        })->values();

        $sum = array_values($sum);
        usort($sum, fn ($a, $b) => strcmp($a['title'] . $a['variant'], $b['title'] . $b['variant']));
        return ['orders' => $list, 'totals' => $sum, 'count' => $list->count()];
    }

    public static function set_packed(Order $o, bool $packed, ?User $by): void
    {
        $o->forceFill(['packed_at' => $packed ? ($o->packed_at ?: now()) : null, 'packed_by' => $packed ? ($o->packed_by ?: $by?->id) : null])->save();
    }

    // ───────────── unconfirmed cash-on-delivery orders ─────────────

    public static function unconfirmed_cod_query()
    {
        return Order::where(fn ($q) => $q->whereNull('confirm')->orWhere('confirm', 0))
            ->where(fn ($q) => $q->where('is_custom', 0)->orWhereNull('is_custom'))
            ->whereIn('payment', ['deliverd payment', 'deliverd_payment'])
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', OrderStatisticsService::CANCELLED_STATUSES));
    }

    /** cancel an unconfirmed order: stock back, status cancelled */
    public static function auto_cancel(Order $o): void
    {
        DB::transaction(function () use ($o) {
            OrderPlacementService::release_stock($o);
            $o->forceFill(['status' => self::CANCELLED, 'auto_cancelled_at' => now(), 'status_updating_data' => now()])->save();
        });
    }

    // ───────────── abandoned carts ─────────────

    /**
     * Users whose cart hasn't changed for $hours (but less than 14 days), who weren't
     * reminded about this cart state yet, aren't muted and have a verified e-mail.
     * @return array<int, array{user: User, changed_at: Carbon}>
     */
    public static function carts_to_remind(int $hours): array
    {
        $rows = DB::table('carts as c')->join('users as u', 'u.id', '=', 'c.user_id')
            ->leftJoin('cart_reminders as r', 'r.user_id', '=', 'c.user_id')
            ->whereNotNull('u.email_verified_at')
            ->groupBy('c.user_id', 'r.cart_changed_at')
            ->selectRaw('c.user_id, MAX(GREATEST(c.created_at, COALESCE(c.updated_at, c.created_at))) as changed_at, r.cart_changed_at')
            ->havingRaw('changed_at <= ? AND changed_at >= ?', [now()->subHours($hours), now()->subDays(14)])
            ->havingRaw('(r.cart_changed_at IS NULL OR changed_at > r.cart_changed_at)')
            ->limit(200)->get();
        $muted = NotificationPreferenceService::muted_emails();   // [lower e-mail => true]
        $out = [];
        foreach ($rows as $row) {
            $u = User::find($row->user_id);
            if (!$u || !$u->email || isset($muted[strtolower(trim($u->email))])) continue;
            // nothing left to buy (all deleted / out of stock) → skip
            if (!self::cart_cards($u)) continue;
            $out[] = ['user' => $u, 'changed_at' => Carbon::parse($row->changed_at)];
        }
        return $out;
    }

    /** cart rows as mail product cards (max 6), in-stock / made-to-order products only */
    public static function cart_cards(User $u, ?string $loc = null): array
    {
        $loc = $loc ?: MailProductService::buyer_locale($u);
        $cards = [];
        foreach (DB::table('carts')->where('user_id', $u->id)->orderByDesc('updated_at')->limit(12)->get() as $c) {
            if (!$c->option_id) continue;   // combinations: shown by their product card in the cart page, skip in mails
            $opt = Product_option::find($c->option_id);
            $p = $opt ? Product::find($opt->product_id) : null;
            if (!$p || (int) $p->published !== 1) continue;
            if (!$p->is_manufacturing && ProductService::get_option_stock_quantity($opt) < 1) continue;
            $cards[] = MailProductService::product_card($p, $opt, $loc, 'cart_reminder');
            if (count($cards) >= 6) break;
        }
        return $cards;
    }

    public static function mark_cart_reminded(User $u, Carbon $changed_at): void
    {
        DB::table('cart_reminders')->updateOrInsert(['user_id' => $u->id], ['cart_changed_at' => $changed_at, 'sent_at' => now(), 'updated_at' => now(), 'created_at' => DB::raw('COALESCE(created_at, NOW())')]);
    }
}
