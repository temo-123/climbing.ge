<?php

namespace App\Services;

use App\Models\PartnerOrganization\PartnerOrganization;
use App\Models\PartnerOrganization\PartnerOrganizationMember;
use App\Models\Shop\CustomOrderAddress;
use App\Models\Shop\Order;
use App\Models\Shop\Order_products;
use App\Models\Shop\ProductOptionCombination;
use App\Models\Shop\Product_option;
use App\Models\Shop\Sale_code;
use App\Models\Shop\Shiped_region;
use App\Models\User;
use App\Models\User\User_adreses;
use App\Models\User\Warehouse;
use App\Services\Payment\PaymentGateways;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The ONE way an order is created — website checkout (OrderController::
 * create_order), manual / quick-sale orders (CustomOrderController::store)
 * and the legacy OrderController::add_custom_order all go through place(),
 * so every order gets the same validation, price snapshot, shipping rule,
 * stock reservation and buyer linking (docs/FUNCTIONS_DOCS/shop/order_placement.md).
 *
 * Reading an order back (totals, delivery, labels) is OrderService.
 *
 * place() runs in a single DB transaction: any failure throws
 * OrderPlacementException and nothing is written — no order, no lines, no
 * stock taken, no sale code used up. Notifications are the caller's job
 * (after commit), because who gets mailed depends on the flow.
 */
class OrderPlacementService
{
    const KIND_WEBSITE = 'website';
    const KIND_MANUAL  = 'manual';

    // Stored payment codes per flow (legacy spellings kept — existing rows and
    // the checkout UI use them). OrderService::payment_method() normalises them.
    const WEBSITE_PAYMENTS = ['deliverd payment', 'online payment'];
    const MANUAL_PAYMENTS  = ['deliverd_payment', 'mony_transfer', 'online_payment'];
    const DELIVERY_METHODS = ['delivery', 'self_delivery'];

    // most pieces of one item in a website order
    const WEBSITE_MAX_QTY = 1000;

    // users.phone_number with the usual formatting stripped, so "+995 599 12-34-56"
    // matches a typed "599123456".
    const PHONE_DIGITS_SQL = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone_number, ' ', ''), '-', ''), '+', ''), '(', ''), ')', ''), '.', '')";

    /**
     * Customer checkout from the cart.
     *
     * @param array $items [['product_id', 'product_option_id', 'quantity'], ...]
     */
    public static function place_website(User $buyer, int $address_id, array $items, string $payment, ?string $sale_code = null): Order
    {
        // name, surname, birthday, phone, country, city go on the order / invoice and the courier's call
        if ($missing = ProfileCompletionService::missing($buyer)) {
            throw new OrderPlacementException('Please complete your profile before ordering: ' . implode(', ', $missing), 'profile_incomplete');
        }

        $address = User_adreses::where('id', $address_id)->where('user_id', $buyer->id)->first();
        if (!$address) {
            throw new OrderPlacementException('Invalid delivery address', 'invalid_address');
        }
        if (!in_array($payment, self::WEBSITE_PAYMENTS, true)) {
            throw new OrderPlacementException('Invalid payment method', 'invalid_payment');
        }
        // Online payment only when the shop's gateway is configured — otherwise the
        // order could never be paid (the checkout hides the option too)
        if ($payment === 'online payment' && !PaymentGateways::active('shop')->isConfigured()) {
            throw new OrderPlacementException('Online payment is currently unavailable. Please choose cash on delivery.', 'online_payment_unavailable');
        }

        // The address's shipping region was deleted: never ship it for free.
        $region = Shiped_region::find($address->region_id);
        if (!$region) {
            throw new OrderPlacementException('Your address has no shipping region. Edit the address and choose one.', 'address_region_missing');
        }

        $code = $sale_code ? self::valid_sale_code($sale_code) : null;
        // never charge the full price silently to a buyer who counts on the discount
        if ($sale_code && !$code) {
            throw new OrderPlacementException('This discount code is no longer valid. The order was not placed.', 'sale_code_invalid');
        }
        // Discounts don't stack — whichever benefits the customer most.
        $partner_discount = (float) (self::partner_for_user($buyer->id)['discount'] ?? 0);
        $discount = max($partner_discount, (float) ($code->discount ?? 0));
        // the partner discount won → the code isn't used, so a one-time code stays valid
        if ($code && (float) $code->discount <= $partner_discount) $code = null;

        return self::place([
            'kind'            => self::KIND_WEBSITE,
            'user_id'         => $buyer->id,
            'adres_id'        => $address->id,
            'delivery_method' => 'delivery',
            'region'          => $region,
            'payment'         => $payment,
            'items'           => $items,
            'warehouse_id'    => Warehouse::where('general', 1)->value('id'),
            'made_to_order_without_stock' => true,
            'discount'        => $discount,
            'status'          => 'pending',
            'confirm'         => 0,
            'sale_code'       => $code,
        ]);
    }

    /**
     * Staff-created order (admin panel / sale point / quick sale).
     *
     * @param array $buyer   name, surname, email, phone, address, city, country, map, region_id,
     *                       organization_name, organization_code, organization_address,
     *                       organization_bank_account, partner_organization_id (an order
     *                       for a company; if it's also a partner organization, its discount applies)
     * @param array $options delivery_method, payment, items, warehouse_id, skip_stock,
     *                       delivery_price (manual override or null), linked_user_id,
     *                       discount_percent (staff-set order discount %, replaces the
     *                       partner one; null = automatic), offer_total (staff-set
     *                       products total after discount — the % is worked out from it).
     *                       Items may carry unit_price: a staff-set price for that line.
     *                       allow_out_of_stock: a line without enough stock is still sold,
     *                       it just reserves nothing (the others take stock as usual).
     * @return array{order: Order, linked_users: \Illuminate\Support\Collection, partner: ?array}
     */
    public static function place_manual(array $buyer, array $options): array
    {
        $method  = $options['delivery_method'] ?? 'self_delivery';
        $payment = $options['payment'] ?? null;

        if (!in_array($method, self::DELIVERY_METHODS, true)) {
            throw new OrderPlacementException('Invalid delivery method', 'invalid_delivery_method');
        }
        if (!in_array($payment, self::MANUAL_PAYMENTS, true)) {
            throw new OrderPlacementException('Invalid payment method', 'invalid_payment');
        }
        // Pay Now is settled on the spot — always picked up / arranged directly.
        if ($payment === 'online_payment') {
            $method = 'self_delivery';
        }

        $region = null;
        if ($method === 'delivery') {
            $region = !empty($buyer['region_id']) ? Shiped_region::find($buyer['region_id']) : null;
            if (!$region) {
                throw new OrderPlacementException('Please select a shipping region for delivery orders.', 'region_required');
            }
        }

        $linked_user = null;
        if (!empty($options['linked_user_id'])) {
            $linked_user = User::find($options['linked_user_id']);
            if (!$linked_user) {
                throw new OrderPlacementException('Linked user account not found', 'linked_user_not_found');
            }
        }

        // Partner discount: from the buyer's contact details, or the linked
        // account's organization — the bigger one, never from the client.
        $partner = self::partner_for_contact($buyer['email'] ?? null, $buyer['name'] ?? null, $buyer['surname'] ?? null, $buyer['phone'] ?? null);
        if ($linked_user) {
            $by_user = self::partner_for_user($linked_user->id);
            if ($by_user && (float) $by_user['discount'] > (float) ($partner['discount'] ?? 0)) {
                $partner = $by_user;
            }
        }

        // Order for a picked partner organization → its discount (and name, if none typed).
        if (!empty($buyer['partner_organization_id'])) {
            $org = PartnerOrganization::find($buyer['partner_organization_id']);
            if (!$org) {
                throw new OrderPlacementException('Partner organization not found', 'organization_not_found');
            }
            $partner = ['discount' => (float) $org->discount, 'organization_name' => $org->name];
            if (empty($buyer['organization_name'])) $buyer['organization_name'] = $org->name;
        }

        // A discount / offer price the staff member typed wins over the partner one.
        $discount = (float) ($partner['discount'] ?? 0);
        if (isset($options['discount_percent']) && $options['discount_percent'] !== '') {
            if (!is_numeric($options['discount_percent']) || $options['discount_percent'] < 0 || $options['discount_percent'] > 100) {
                throw new OrderPlacementException('Discount must be between 0 and 100%', 'invalid_discount');
            }
            $discount = (float) $options['discount_percent'];
        }

        $order = self::place([
            'kind'            => self::KIND_MANUAL,
            'user_id'         => null,
            'buyer'           => $buyer,
            'delivery_method' => $method,
            'region'          => $region,
            'payment'         => $payment,
            'items'           => $options['items'] ?? [],
            'warehouse_id'    => $options['warehouse_id'] ?? null,
            'skip_stock'      => !empty($options['skip_stock']),
            'allow_out_of_stock' => !empty($options['allow_out_of_stock']),
            'delivery_price'  => $options['delivery_price'] ?? null,
            'discount'        => $discount,
            'offer_total'     => $options['offer_total'] ?? null,
            'status'          => $payment === 'online_payment' ? 'Order Complete' : 'pending',
            'confirm'         => 1,
            'link_user_ids'   => self::accounts_to_link($buyer, $linked_user),
        ]);

        return [
            'order'        => $order,
            'linked_users' => $order->relatedUsers()->get(['users.id', 'name', 'surname', 'email']),
            'partner'      => $partner,
        ];
    }

    /**
     * Shared core. $d keys: kind, user_id, adres_id, buyer, delivery_method,
     * region, payment, items, warehouse_id, skip_stock, made_to_order_without_stock,
     * delivery_price, discount, offer_total (manual only), status, confirm,
     * sale_code, link_user_ids. Manual lines may carry unit_price (staff price).
     */
    public static function place(array $d): Order
    {
        $lines = self::normalise_items($d['items'] ?? []);
        $is_website = $d['kind'] === self::KIND_WEBSITE;

        return DB::transaction(function () use ($d, $lines, $is_website) {
            // Options + prices from the DB, never from the client.
            $options = Product_option::with(['warehouse', 'product'])
                ->whereIn('id', array_filter(array_column($lines, 'product_option_id')))
                ->get()->keyBy('id');
            $combos = ProductOptionCombination::with(['options.warehouse', 'options.product', 'product'])
                ->whereIn('id', array_filter(array_column($lines, 'combination_id')))
                ->get()->keyBy('id');

            // Customers can only order what the shop shows, in a sane amount.
            if ($is_website) {
                foreach ($lines as $line) {
                    if ($line['quantity'] > self::WEBSITE_MAX_QTY) {
                        throw new OrderPlacementException('At most ' . self::WEBSITE_MAX_QTY . ' pieces per item — contact us for a bigger order', 'invalid_quantity');
                    }
                    $product = ($line['combination_id'] ? $combos->get($line['combination_id']) : $options->get($line['product_option_id']))?->product;
                    if ($product && (int) $product->published === 0) {
                        throw new OrderPlacementException('This product is no longer available', 'product_unavailable');
                    }
                }
            }

            // A one-time code is locked, so two orders at the same moment can't both use it.
            if (!empty($d['sale_code']) && $d['sale_code']->one_time_code) {
                $locked_code = Sale_code::whereKey($d['sale_code']->id)->lockForUpdate()->first();
                if (!$locked_code || $locked_code->used_at) {
                    throw new OrderPlacementException('This discount code was already used', 'sale_code_used');
                }
            }

            $subtotal = 0.0;
            foreach ($lines as $i => $line) {
                // option combination: its own price + discount (docs/FUNCTIONS_DOCS/shop/option_combinations.md)
                if ($line['combination_id']) {
                    $combo = $combos->get($line['combination_id']);
                    if (!$combo || $combo->options->isEmpty()) {
                        throw new OrderPlacementException('Product option c' . $line['combination_id'] . ' not found', 'option_not_found');
                    }
                    if ((int) $combo->product_id !== $line['product_id']) {
                        throw new OrderPlacementException('Option c' . $combo->id . ' does not belong to product ' . $line['product_id'], 'option_product_mismatch');
                    }
                    $price = ProductService::option_sale_price($combo);
                    $lines[$i]['item_price']    = $price;
                    $lines[$i]['list_price']    = round((float) $combo->price, 2);
                    $lines[$i]['item_discount'] = ProductService::option_discount_percent($combo);
                    $lines[$i]['sale_campaign_id'] = ProductService::option_sale_campaign_id($combo);   // big sale that priced it
                    if (!$is_website) self::apply_staff_price($lines[$i]);
                    $price = $lines[$i]['item_price'];
                    $lines[$i]['total_price']   = round($price * $line['quantity'], 2);
                    $subtotal += $lines[$i]['total_price'];
                    continue;
                }

                $option = $options->get($line['product_option_id']);
                if (!$option) {
                    throw new OrderPlacementException('Product option ' . $line['product_option_id'] . ' not found', 'option_not_found');
                }
                if ((int) $option->product_id !== $line['product_id']) {
                    throw new OrderPlacementException('Option ' . $option->id . ' does not belong to product ' . $line['product_id'], 'option_product_mismatch');
                }
                // The option's own sale discount applies first (same price the
                // shop shows); order-level discounts (partner / code) then apply
                // to this subtotal.
                $price = ProductService::option_sale_price($option);
                $lines[$i]['item_price']    = $price;
                $lines[$i]['list_price']    = round((float) $option->price, 2);
                $lines[$i]['item_discount'] = ProductService::option_discount_percent($option);
                $lines[$i]['sale_campaign_id'] = ProductService::option_sale_campaign_id($option);
                // Staff orders: a price the staff member set for this line (never on website orders).
                if (!$is_website) self::apply_staff_price($lines[$i]);
                $price = $lines[$i]['item_price'];
                $lines[$i]['total_price']   = round($price * $line['quantity'], 2);
                $subtotal += $lines[$i]['total_price'];
            }

            // Staff offer price for the products → the order discount % that gives it.
            if (!$is_website && isset($d['offer_total']) && $d['offer_total'] !== '' && $d['offer_total'] !== null) {
                $d['discount'] = self::discount_for_offer($subtotal, $d['offer_total']);
            }

            // Shipping: region rule (minimum order / free above threshold).
            $shipping = 0.0;
            if ($d['delivery_method'] === 'delivery' && !empty($d['region'])) {
                $rule = OrderService::region_shipping($d['region'], $subtotal);
                if ($rule['below_min']) {
                    throw new OrderPlacementException(OrderService::below_min_message($rule), 'below_min_order');
                }
                $shipping = $rule['cost'];
                $override = $d['delivery_price'] ?? null;
                if (!$is_website && $override !== null && $override !== '') {
                    if (!is_numeric($override) || $override < 0) {
                        throw new OrderPlacementException('Invalid delivery price', 'invalid_delivery_price');
                    }
                    $shipping = round((float) $override, 2);
                }
            }

            // Stock: atomic conditional decrement per line; remember where it came from.
            foreach ($lines as $i => $line) {
                $lines[$i]['stock_warehouse_id'] = null;
                $lines[$i]['combination_options'] = null;
                if (!empty($d['skip_stock'])) continue;

                $warehouse_id = $d['warehouse_id'] ?? null;

                // combination: each component's quantity-per-combination × ordered units
                // (A ×2 + B ×10, 3 ordered → 6 A + 30 B); a made-to-order product's
                // component with no stock is produced on demand (nothing taken).
                // What was taken ({id, qty per unit}) is kept so release_stock() gives back exactly that.
                if ($line['combination_id']) {
                    $combo = $combos->get($line['combination_id']);
                    $made_to_order = ProductService::is_made_to_order(optional($combo->product)->sale_type);
                    // Staff selling without stock: a combination is taken whole or not at all.
                    if (!empty($d['allow_out_of_stock']) && !self::combination_in_stock($combo, $warehouse_id, $line['quantity'])) {
                        continue;
                    }
                    $taken = [];
                    foreach ($combo->options as $component) {
                        if (!empty($d['made_to_order_without_stock']) && $made_to_order
                            && ProductService::get_option_stock_quantity_for_warehouse($component, $warehouse_id) <= 0) {
                            continue;
                        }
                        $per_unit = ProductOptionCombination::per_unit($component);
                        if (!$warehouse_id || !self::take_stock($warehouse_id, $component->id, $line['quantity'] * $per_unit)) {
                            throw new OrderPlacementException('Not enough stock for: ' . ($combo->name ?: 'c' . $combo->id), 'out_of_stock');
                        }
                        $taken[] = ['id' => $component->id, 'qty' => $per_unit];
                    }
                    if ($taken) {
                        $lines[$i]['stock_warehouse_id'] = $warehouse_id;
                        $lines[$i]['combination_options'] = $taken;
                    }
                    continue;
                }

                $option = $options->get($line['product_option_id']);

                if (!empty($d['made_to_order_without_stock'])
                    && ProductService::is_made_to_order(optional($option->product)->sale_type)
                    && ProductService::get_option_stock_quantity_for_warehouse($option, $warehouse_id) <= 0) {
                    continue; // produced on demand — nothing to take
                }

                if (!$warehouse_id || !self::take_stock($warehouse_id, $option->id, $line['quantity'])) {
                    // Staff selling without stock (custom-order modal): the line is sold
                    // but reserves nothing (stock_warehouse_id stays NULL).
                    if (!empty($d['allow_out_of_stock'])) continue;
                    throw new OrderPlacementException('Not enough stock for: ' . ($option->name ?: $option->id), 'out_of_stock');
                }
                $lines[$i]['stock_warehouse_id'] = $warehouse_id;
            }

            $order = new Order;
            $order->forceFill([
                'is_custom'            => !$is_website,
                'user_id'              => $d['user_id'] ?? null,
                'adres_id'             => $d['adres_id'] ?? null,
                'warehouse_id'         => $is_website ? null : ($d['warehouse_id'] ?? null),
                // Website rows keep the cost in `shiping`, manual rows the method
                // (+ delivery_price) — see OrderService.
                'shiping'              => $is_website ? $shipping : $d['delivery_method'],
                'delivery_price'       => $is_website ? null : ($d['delivery_method'] === 'delivery' ? $shipping : null),
                'payment'              => $d['payment'],
                'discount'             => self::discount_string($d['discount'] ?? 0),
                'sale_code_id'         => $d['sale_code']->id ?? null,
                'status'               => $d['status'] ?? 'pending',
                'confirm'              => $d['confirm'] ?? 0,
                'status_updating_data' => now(),
            ])->save();

            foreach ($lines as $line) {
                Order_products::create(OrderService::line_snapshot(
                    $line['product_id'] ?? null, $line['product_option_id'] ?? null, $line['combination_id'] ?? null
                ) + [
                    'order_id'           => $order->id,
                    'product_id'         => $line['product_id'],
                    'product_option_id'  => $line['product_option_id'],
                    'combination_id'     => $line['combination_id'] ?? null,
                    'combination_options' => $line['combination_options'] ?? null,
                    'quantity'           => $line['quantity'],
                    'item_price'         => $line['item_price'],
                    'list_price'         => $line['list_price'],
                    'item_discount'      => $line['item_discount'],
                    'sale_campaign_id'   => $line['sale_campaign_id'] ?? null,
                    'total_price'        => $line['total_price'],
                    'stock_warehouse_id' => $line['stock_warehouse_id'],
                ]);
            }

            if (!$is_website) {
                $b = $d['buyer'] ?? [];
                $address = CustomOrderAddress::create([
                    'name'      => $b['name'] ?? null,
                    'surname'   => $b['surname'] ?? null,
                    'email'     => $b['email'] ?? null,
                    'phone'     => $b['phone'] ?? null,
                    'address'   => $d['delivery_method'] === 'delivery' ? ($b['address'] ?? null) : null,
                    'city'      => $b['city'] ?? null,
                    'country'   => $b['country'] ?? null,
                    'map'       => $b['map'] ?? null,
                    'region_id' => $d['delivery_method'] === 'delivery' ? ($d['region']->id ?? null) : null,
                    'organization_name'       => ($b['organization_name'] ?? null) ?: null,
                    'organization_code'       => ($b['organization_code'] ?? null) ?: null,
                    'organization_address'    => ($b['organization_address'] ?? null) ?: null,
                    'organization_bank_account' => ($b['organization_bank_account'] ?? null) ?: null,
                    'partner_organization_id' => ($b['partner_organization_id'] ?? null) ?: null,
                ]);
                $order->buyerAddress()->attach($address->id);
            }

            if (!empty($d['link_user_ids'])) {
                $order->relatedUsers()->sync(array_values(array_unique($d['link_user_ids'])));
            }

            if (!empty($d['sale_code']) && $d['sale_code']->one_time_code) {
                $d['sale_code']->used_at = now();
                $d['sale_code']->save();
            }

            return $order;
        });
    }

    /**
     * Give back the stock place() took for this order (failed / abandoned online
     * payment). Only lines with a recorded stock_warehouse_id, and each only
     * once — the column is cleared as it's returned.
     */
    public static function release_stock(Order $order): int
    {
        return DB::transaction(function () use ($order) {
            $released = 0;
            $lines = Order_products::where('order_id', $order->id)->whereNotNull('stock_warehouse_id')->lockForUpdate()->get();
            foreach ($lines as $line) {
                // a combination line gives back each component it took (combination_options):
                // [{id, qty per combination}]; older lines hold bare ids (1 per combination)
                $parts = $line->combination_options ?: [$line->product_option_id];
                foreach ($parts as $part) {
                    $option_id = is_array($part) ? (int) ($part['id'] ?? 0) : (int) $part;
                    $per_unit  = is_array($part) ? max(1, (int) ($part['qty'] ?? 1)) : 1;
                    if (!$option_id) continue;
                    self::return_stock((int) $line->stock_warehouse_id, $option_id, $line->quantity * $per_unit);
                }
                $line->released_warehouse_id = $line->stock_warehouse_id;   // retake_stock() needs it
                $line->stock_warehouse_id = null;
                $line->save();
                $released += $line->quantity;
            }
            return $released;
        });
    }

    /** +$quantity; the row is made again when the warehouse page deleted it (stock set to 0). */
    private static function return_stock(int $warehouse_id, int $option_id, int $quantity): void
    {
        $rows = DB::table('warehouses_product_options')->where('warehouse_id', $warehouse_id)->where('product_option_id', $option_id);
        if ((clone $rows)->increment('quantity', $quantity)) return;
        if (!Warehouse::whereKey($warehouse_id)->exists() || !Product_option::whereKey($option_id)->exists()) return;   // deleted meanwhile
        DB::table('warehouses_product_options')->insert([
            'warehouse_id' => $warehouse_id, 'product_option_id' => $option_id, 'quantity' => $quantity,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Take the stock release_stock() gave back once more (payment retry, late payment,
     * reopened order). All or nothing — unless $force: then every line that still fits
     * is taken and the names of the others are returned.
     * @return string[]
     * @throws OrderPlacementException out_of_stock
     */
    public static function retake_stock(Order $order, bool $force = false): array
    {
        return DB::transaction(function () use ($order, $force) {
            $short = [];
            $lines = Order_products::where('order_id', $order->id)->whereNull('stock_warehouse_id')->lockForUpdate()->get();
            foreach ($lines as $line) {
                $warehouse_id = $line->released_warehouse_id;
                // released before that column existed: a website line that isn't made to order had stock
                if (!$warehouse_id && !$order->is_custom && $line->product_option_id && !ProductService::is_made_to_order($line->sale_type)) {
                    $warehouse_id = Warehouse::where('general', 1)->value('id');
                }
                if (!$warehouse_id) continue;   // never reserved anything

                $parts = $line->combination_options ?: [$line->product_option_id];
                try {
                    DB::transaction(function () use ($parts, $line, $warehouse_id) {
                        foreach ($parts as $part) {
                            $option_id = is_array($part) ? (int) ($part['id'] ?? 0) : (int) $part;
                            $per_unit  = is_array($part) ? max(1, (int) ($part['qty'] ?? 1)) : 1;
                            if (!$option_id || !self::take_stock((int) $warehouse_id, $option_id, $line->quantity * $per_unit)) {
                                throw new OrderPlacementException('Not enough stock for: ' . ($line->product_title ?: $line->option_name ?: '#' . $line->id), 'out_of_stock');
                            }
                        }
                    });
                } catch (OrderPlacementException $e) {
                    if (!$force) throw $e;
                    $short[] = $line->quantity . ' × ' . trim(($line->product_title ?: '#' . $line->id) . ' ' . $line->option_name);
                    continue;
                }
                $line->stock_warehouse_id = $warehouse_id;
                $line->released_warehouse_id = null;
                $line->save();
            }
            return $short;
        });
    }

    /**
     * Read-only preview of what place_website() would charge — the checkout
     * pages show this instead of re-doing the maths in the browser
     * (POST set_order/checkout_quote). Same rules: DB prices, region rule,
     * bigger of partner / sale-code discount, general-warehouse stock.
     * Nothing is written; problems come back in `issues` instead of throwing.
     */
    public static function quote_website(User $buyer, ?int $address_id, array $items, ?string $sale_code = null, string $locale = 'en'): array
    {
        $issues = [];
        try {
            $lines = $items ? self::normalise_items($items) : [];
        } catch (OrderPlacementException $e) {
            $lines = [];
            $issues[] = ['code' => $e->reason, 'message' => $e->getMessage()];
        }
        if (!$lines && !$issues) $issues[] = ['code' => 'empty'];
        if ($missing = ProfileCompletionService::missing($buyer)) {
            $issues[] = ['code' => 'profile_incomplete', 'missing' => $missing];   // checkout opens the profile form
        }

        $general_wh = Warehouse::where('general', 1)->value('id');
        $options = Product_option::with(['warehouse', 'product.us_product:id,title', 'product.ka_product:id,title'])
            ->whereIn('id', array_filter(array_column($lines, 'product_option_id')))->get()->keyBy('id');
        $combos = ProductOptionCombination::with(['options.warehouse', 'images', 'product.us_product:id,title', 'product.ka_product:id,title'])
            ->whereIn('id', array_filter(array_column($lines, 'combination_id')))->get()->keyBy('id');
        $images = DB::table('option_images')->whereIn('option_id', $options->keys())->orderBy('id')->get(['option_id', 'image'])
            ->groupBy('option_id')->map(fn($g) => $g->first()->image);

        $out_lines = [];
        $subtotal = 0.0;
        foreach ($lines as $line) {
            // option combination: own price, stock = scarcest component in the general warehouse
            if ($line['combination_id']) {
                $combo = $combos->get($line['combination_id']);
                $key = ProductService::combination_key($line['combination_id']);
                if (!$combo || $combo->options->isEmpty() || (int) $combo->product_id !== $line['product_id']) {
                    $issues[] = ['code' => 'option_not_found', 'option_id' => $key];
                    continue;
                }
                $product   = $combo->product;
                $price     = ProductService::option_sale_price($combo);
                $total     = round($price * $line['quantity'], 2);
                $stock     = ProductService::get_combination_stock_quantity_for_warehouse($combo, $general_wh);
                $made      = ProductService::is_made_to_order(optional($product)->sale_type);
                $on_demand = $made && $stock <= 0;
                $short     = !$on_demand && $stock < $line['quantity'];
                if ($short) $issues[] = ['code' => 'out_of_stock', 'option_id' => $key, 'available' => max(0, $stock)];

                $title = $locale === 'ka'
                    ? ($product?->ka_product?->title ?: $product?->us_product?->title)
                    : ($product?->us_product?->title ?: $product?->ka_product?->title);

                $out_lines[] = [
                    'product_id'     => $line['product_id'],
                    'option_id'      => $key,
                    'title'          => $title ?: ($product->url_title ?? '—'),
                    'url_title'      => $product->url_title ?? null,
                    'option_name'    => $combo->name,
                    'image'          => optional($combo->images->first())->image,
                    'quantity'       => $line['quantity'],
                    'unit_price'     => $price,
                    'list_price'     => round((float) $combo->price, 2),
                    'item_discount'  => ProductService::option_discount_percent($combo),
                    'sale_campaign'  => SaleCampaignService::public_info(ProductService::option_sale_campaign_id($combo), $locale),
                    'line_total'     => $total,
                    'made_to_order'  => $made,
                    'is_donation'    => optional($product)->sale_type === 'donation',
                    'available'      => $on_demand ? null : max(0, $stock),
                    'stock_ok'       => !$short,
                    'is_combination' => true,
                ];
                $subtotal += $total;
                continue;
            }

            $option = $options->get($line['product_option_id']);
            if (!$option || (int) $option->product_id !== $line['product_id']) {
                $issues[] = ['code' => 'option_not_found', 'option_id' => $line['product_option_id']];
                continue;
            }
            $product   = $option->product;
            $price     = ProductService::option_sale_price($option);
            $total     = round($price * $line['quantity'], 2);
            $stock     = ProductService::get_option_stock_quantity_for_warehouse($option, $general_wh);
            $made      = ProductService::is_made_to_order(optional($product)->sale_type);
            $on_demand = $made && $stock <= 0;
            $short     = !$on_demand && $stock < $line['quantity'];
            if ($short) $issues[] = ['code' => 'out_of_stock', 'option_id' => $option->id, 'available' => max(0, $stock)];

            $title = $locale === 'ka'
                ? ($product?->ka_product?->title ?: $product?->us_product?->title)
                : ($product?->us_product?->title ?: $product?->ka_product?->title);

            $out_lines[] = [
                'product_id'     => $line['product_id'],
                'option_id'      => $option->id,
                'title'          => $title ?: ($product->url_title ?? '—'),
                'url_title'      => $product->url_title ?? null,
                'option_name'    => $option->name,
                'image'          => $images[$option->id] ?? null,
                'quantity'       => $line['quantity'],
                'unit_price'     => $price,
                'list_price'     => round((float) $option->price, 2),
                'item_discount'  => ProductService::option_discount_percent($option),
                'sale_campaign'  => SaleCampaignService::public_info(ProductService::option_sale_campaign_id($option), $locale),
                'line_total'     => $total,
                'made_to_order'  => $made,
                'is_donation'    => optional($product)->sale_type === 'donation',   // checkout shows the donation sign
                'available'      => $on_demand ? null : max(0, $stock),
                'stock_ok'       => !$short,
            ];
            $subtotal += $total;
        }
        $subtotal = round($subtotal, 2);

        // Discount: the bigger of partner / sale code (they don't stack).
        $partner = self::partner_for_user($buyer->id);
        $code    = $sale_code ? self::valid_sale_code($sale_code) : null;
        $partner_pct = (float) ($partner['discount'] ?? 0);
        $code_pct    = (float) ($code->discount ?? 0);
        $discount_pct = max($partner_pct, $code_pct);
        $source = $discount_pct <= 0 ? null : ($code_pct > $partner_pct ? 'code' : 'partner');
        $code_status = !$sale_code ? null : (!$code ? 'invalid' : ($code_pct > $partner_pct ? 'applied' : 'not_better'));
        if ($code_status === 'invalid') $issues[] = ['code' => 'sale_code_invalid'];
        $discount_amount = $discount_pct > 0 ? round($subtotal * $discount_pct / 100, 2) : 0.0;

        // Shipping: region rule of the chosen address.
        $address = $address_id ? User_adreses::where('id', $address_id)->where('user_id', $buyer->id)->first() : null;
        $shipping = null; $region = null;
        if ($address_id && !$address) $issues[] = ['code' => 'invalid_address'];
        if (!$address_id) $issues[] = ['code' => 'no_address'];
        if ($address) {
            $r = Shiped_region::find($address->region_id);
            if (!$r) $issues[] = ['code' => 'address_region_missing'];
            $rule = OrderService::region_shipping($r, $subtotal);
            $shipping = $rule['cost'];
            $region = [
                'id'             => $r->id ?? null,
                'name'           => $rule['region'],
                'price'          => $r ? (float) $r->shiping_price : 0.0,
                'min_order'      => $rule['min_order'],
                'free_after'     => $rule['free_after'],
                'is_free'        => $rule['is_free'],
                'below_min'      => $rule['below_min'],
                'missing_for_min'  => $rule['below_min'] ? round($rule['min_order'] - $subtotal, 2) : 0.0,
                'missing_for_free' => ($rule['free_after'] && !$rule['is_free'] && $rule['cost'] > 0) ? round($rule['free_after'] - $subtotal, 2) : 0.0,
            ];
            if ($rule['below_min']) $issues[] = ['code' => 'below_min_order', 'missing' => $region['missing_for_min']];
        }

        return [
            'lines'    => $out_lines,
            'items_count' => array_sum(array_column($out_lines, 'quantity')),
            'currency' => '₾',
            'subtotal' => $subtotal,
            // What the options' own sale discounts already took off (shown as "you save").
            'sale_savings' => round(array_sum(array_map(fn($l) => ($l['list_price'] - $l['unit_price']) * $l['quantity'], $out_lines)), 2),
            'discount' => [
                'percent'      => $discount_pct,
                'amount'       => $discount_amount,
                'source'       => $source,
                'partner'      => $partner,
                'code'         => $sale_code ? ['code' => $sale_code, 'status' => $code_status, 'percent' => $code_pct] : null,
            ],
            'shipping' => $shipping,
            'region'   => $region,
            'total'    => round($subtotal - $discount_amount + (float) $shipping, 2),
            'made_to_order' => (bool) array_filter(array_column($out_lines, 'made_to_order')),
            'issues'   => $issues,
            'can_place' => !$issues,
        ];
    }

    // ───────────── helpers (also used by the controllers' preview endpoints) ─────────────

    /**
     * Accepts both payload shapes: checkout's [{product:{id}, option:{id}, quantity}]
     * and manual [{product_id, product_option_id, quantity}]. A checkout option id of
     * "c<id>" (or a combination_id key) is an option combination: such lines carry
     * combination_id and product_option_id = null. Same option / combination twice is merged.
     */
    public static function normalise_items(array $items): array
    {
        $merged = [];
        foreach ($items as $item) {
            $raw_option = $item['product_option_id'] ?? ($item['option']['id'] ?? null);
            if (!empty($item['combination_id'])) $raw_option = ProductService::combination_key($item['combination_id']);
            $variant    = ProductService::parse_variant_id($raw_option);
            $product_id = (int) ($item['product_id'] ?? ($item['product']['id'] ?? 0));
            $quantity   = $item['quantity'] ?? 0;

            if (!$variant || !$product_id) {
                throw new OrderPlacementException('Every item needs a product and an option', 'invalid_item');
            }
            if (!is_numeric($quantity) || (int) $quantity != $quantity || (int) $quantity < 1) {
                throw new OrderPlacementException('Quantity must be a whole number of at least 1', 'invalid_quantity');
            }

            // Staff-set unit price (manual orders only — place() ignores it on website orders).
            $unit_price = $item['unit_price'] ?? null;
            if ($unit_price === '') $unit_price = null;
            if ($unit_price !== null && (!is_numeric($unit_price) || $unit_price < 0)) {
                throw new OrderPlacementException('Price must be a number of at least 0', 'invalid_price');
            }
            $unit_price = $unit_price !== null ? round((float) $unit_price, 2) : null;

            [$kind, $id] = $variant;
            $key = ($kind === 'combination' ? 'c' : 'o') . $id;
            if (isset($merged[$key])) {
                if ($merged[$key]['unit_price'] !== $unit_price) {
                    throw new OrderPlacementException('The same option is listed twice with different prices — merge the lines', 'duplicate_line_price');
                }
                $merged[$key]['quantity'] += (int) $quantity;
            } else {
                $merged[$key] = [
                    'product_id'        => $product_id,
                    'product_option_id' => $kind === 'option' ? $id : null,
                    'combination_id'    => $kind === 'combination' ? $id : null,
                    'quantity'          => (int) $quantity,
                    'unit_price'        => $unit_price,
                ];
            }
        }
        if (!$merged) {
            throw new OrderPlacementException('Cart is empty', 'empty');
        }
        return array_values($merged);
    }

    /**
     * A staff-set unit price on a manual order line ($line['unit_price']): it
     * becomes item_price, and item_discount is re-worked from the regular price
     * so the order still shows "was X, −Y%". A price equal to the normal sale
     * price changes nothing; any other price isn't the big sale's, so
     * sale_campaign_id is dropped. Expects item_price / list_price set.
     */
    public static function apply_staff_price(array &$line): void
    {
        $unit = $line['unit_price'] ?? null;
        if ($unit === null || round((float) $unit, 2) === round((float) $line['item_price'], 2)) return;

        $unit = round((float) $unit, 2);
        $list = (float) $line['list_price'];
        $line['item_price']       = $unit;
        $line['item_discount']    = $list > 0 && $unit < $list ? round(($list - $unit) / $list * 100, 2) : 0.0;
        $line['sale_campaign_id'] = null;
    }

    /**
     * Order discount % that turns $subtotal into the staff's offer price for the
     * products. Kept with 6 decimals so subtotal × % gives the offer to the cent.
     */
    public static function discount_for_offer(float $subtotal, $offer): float
    {
        if (!is_numeric($offer) || $offer < 0) {
            throw new OrderPlacementException('Offer price must be a number of at least 0', 'invalid_offer');
        }
        $offer = round((float) $offer, 2);
        if ($offer > round($subtotal, 2)) {
            throw new OrderPlacementException('The offer price can\'t be higher than the products total (' . number_format($subtotal, 2, '.', '') . ')', 'invalid_offer');
        }
        return $subtotal > 0 ? round(($subtotal - $offer) / $subtotal * 100, 6) : 0.0;
    }

    /** orders.discount is a string column: "10", "12.5", "33.333333". */
    public static function discount_string($percent): string
    {
        $percent = round(max(0, min(100, (float) $percent)), 6);
        return rtrim(rtrim(number_format($percent, 6, '.', ''), '0'), '.') ?: '0';
    }

    /** Every component of the combination has enough stock for $quantity units. */
    private static function combination_in_stock(ProductOptionCombination $combo, ?int $warehouse_id, int $quantity): bool
    {
        if (!$warehouse_id) return false;
        foreach ($combo->options as $component) {
            $need = $quantity * ProductOptionCombination::per_unit($component);
            if (ProductService::get_option_stock_quantity_for_warehouse($component, $warehouse_id) < $need) return false;
        }
        return true;
    }

    private static function take_stock(int $warehouse_id, int $option_id, int $quantity): bool
    {
        return DB::table('warehouses_product_options')
            ->where('warehouse_id', $warehouse_id)
            ->where('product_option_id', $option_id)
            ->where('quantity', '>=', $quantity)
            ->decrement('quantity', $quantity) > 0;
    }

    /**
     * Accounts a manual order is linked to (orders_user): the one the staff
     * member picked, plus an account whose e-mail or phone matches exactly
     * (unique). Name + surname alone is NOT enough — namesakes would get
     * linked — those only show up as suggestions in the buyer search.
     */
    public static function accounts_to_link(array $buyer, ?User $picked = null): array
    {
        $ids = [];
        if ($picked) $ids[] = $picked->id;

        if (!empty($buyer['email'])) {
            $id = User::where('email', trim($buyer['email']))->value('id');
            if ($id) $ids[] = $id;
        }
        $phone = self::digits($buyer['phone'] ?? null);
        if ($phone && strlen($phone) >= 6) {
            $matches = User::whereNotNull('phone_number')->whereRaw(self::PHONE_DIGITS_SQL . ' like ?', ['%' . substr($phone, -9)])->limit(2)->pluck('phone_number', 'id')
                ->filter(fn($p) => substr(self::digits($p), -9) === substr($phone, -9));
            if ($matches->count() === 1) $ids[] = $matches->keys()->first();
        }
        return array_values(array_unique($ids));
    }

    public static function digits(?string $v): string
    {
        return preg_replace('/\D+/', '', (string) $v);
    }

    public static function valid_sale_code(?string $code): ?Sale_code
    {
        if (!$code) return null;
        $sale_code = Sale_code::where('code', $code)->first();
        if (!$sale_code) return null;
        if ($sale_code->one_time_code && $sale_code->used_at) return null;
        if (!$sale_code->one_time_code && $sale_code->action_data && Carbon::parse($sale_code->action_data)->isPast()) return null;
        return $sale_code;
    }

    /** ['discount', 'organization_name'] for the user's partner organization, or null. */
    public static function partner_for_user(?int $user_id): ?array
    {
        if (!$user_id) return null;
        $member = PartnerOrganizationMember::with('organization')->where('user_id', $user_id)->first();
        return $member && $member->organization
            ? ['discount' => (float) $member->organization->discount, 'organization_name' => $member->organization->name]
            : null;
    }

    /** Partner organization by buyer contact: e-mail, then phone, then name + surname. */
    public static function partner_member_by_contact(?string $email, ?string $name, ?string $surname, ?string $phone = null): ?PartnerOrganizationMember
    {
        $q = fn() => PartnerOrganizationMember::with('organization');
        if ($email && ($m = $q()->where('email', $email)->first())) return $m;
        if ($phone && ($m = $q()->where('phone_number', $phone)->first())) return $m;
        if ($name && $surname) return $q()->where('name', $name)->where('surname', $surname)->first();
        return null;
    }

    public static function partner_for_contact(?string $email, ?string $name, ?string $surname, ?string $phone = null): ?array
    {
        $member = self::partner_member_by_contact($email, $name, $surname, $phone);
        return $member && $member->organization
            ? ['discount' => (float) $member->organization->discount, 'organization_name' => $member->organization->name]
            : null;
    }

    /**
     * Buyer search for the manual-order form: users matching any typed
     * field. Public-safe columns only, plus partner org and order count.
     */
    public static function search_buyers(array $q, int $limit = 8): array
    {
        $name    = trim((string) ($q['name'] ?? ''));
        $surname = trim((string) ($q['surname'] ?? ''));
        $email   = trim((string) ($q['email'] ?? ''));
        $phone   = self::digits($q['phone'] ?? null);

        if (mb_strlen($name) < 2 && mb_strlen($surname) < 2 && mb_strlen($email) < 3 && strlen($phone) < 4) {
            return [];
        }

        $users = User::query()
            ->where(function ($w) use ($name, $surname, $email, $phone) {
                if (mb_strlen($email) >= 3)   $w->orWhere('email', 'like', '%' . addcslashes($email, '%_\\') . '%');
                if (strlen($phone) >= 4)      $w->orWhereRaw(self::PHONE_DIGITS_SQL . ' like ?', ['%' . substr($phone, -9) . '%']);
                if (mb_strlen($name) >= 2 && mb_strlen($surname) >= 2) {
                    $w->orWhere(fn($n) => $n->where('name', 'like', addcslashes($name, '%_\\') . '%')->where('surname', 'like', addcslashes($surname, '%_\\') . '%'));
                } elseif (mb_strlen($name) >= 2) {
                    $w->orWhere('name', 'like', addcslashes($name, '%_\\') . '%');
                } elseif (mb_strlen($surname) >= 2) {
                    $w->orWhere('surname', 'like', addcslashes($surname, '%_\\') . '%');
                }
            })
            ->with('partner_organization_member.organization:id,name,discount')
            ->limit(30)
            ->get(['id', 'name', 'surname', 'email', 'phone_number', 'image', 'city']);

        // Rank: exact e-mail / phone first, then full-name match, then partial.
        $ranked = $users->map(function ($u) use ($name, $surname, $email, $phone) {
            $score = 0; $reasons = [];
            if ($email && strcasecmp($u->email, $email) === 0) { $score += 100; $reasons[] = 'email'; }
            elseif ($email && stripos((string) $u->email, $email) !== false) { $score += 20; $reasons[] = 'email'; }
            $up = self::digits($u->phone_number);
            if ($phone && $up && substr($up, -9) === substr($phone, -9)) { $score += 90; $reasons[] = 'phone'; }
            elseif ($phone && $up && str_contains($up, substr($phone, -9))) { $score += 15; $reasons[] = 'phone'; }
            if ($name && mb_strtolower($u->name) === mb_strtolower($name)) { $score += 30; $reasons[] = 'name'; }
            if ($surname && mb_strtolower($u->surname) === mb_strtolower($surname)) { $score += 30; $reasons[] = 'surname'; }
            if (!$reasons) { $score += 5; $reasons[] = 'partial'; }

            $org = optional($u->partner_organization_member)->organization;
            return [
                'id'           => $u->id,
                'name'         => $u->name,
                'surname'      => $u->surname,
                'email'        => $u->email,
                'phone_number' => $u->phone_number,
                'city'         => $u->city,
                'image'        => $u->image,
                'organization' => $org ? ['name' => $org->name, 'discount' => (float) $org->discount] : null,
                'matched_by'   => array_values(array_unique($reasons)),
                'exact'        => $score >= 90,
                'score'        => $score,
            ];
        })->sortByDesc('score')->take($limit)->values();

        $counts = DB::table('orders')->whereIn('user_id', $ranked->pluck('id'))->selectRaw('user_id, count(*) n')->groupBy('user_id')->pluck('n', 'user_id');
        $linked = DB::table('orders_user')->whereIn('user_id', $ranked->pluck('id'))->selectRaw('user_id, count(*) n')->groupBy('user_id')->pluck('n', 'user_id');

        return $ranked->map(fn($u) => $u + ['orders_count' => (int) ($counts[$u['id']] ?? 0) + (int) ($linked[$u['id']] ?? 0)])->all();
    }
}
