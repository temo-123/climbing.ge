<?php

namespace Tests\Feature\Orders;

use App\Models\Shop\Order;
use App\Services\OrderService;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

/**
 * Staff-created orders: POST custom_order/store (custom-order modal + Quick
 * Sale) and the legacy POST set_order/add_custom_order — all through
 * OrderPlacementService::place_manual.
 */
class ManualOrderTest extends OrderTestCase
{
    public function test_self_pickup_order_from_general_warehouse(): void
    {
        $p = $this->product(45, 10);

        $res = $this->manual($this->admin(), [$this->manual_line($p, 2)], ['email' => 'walkin@example.test', 'phone' => '555 11 22 33']);

        $res->assertCreated();
        $order = Order::find($res->json('order_id'));
        $this->assertTrue((bool) $order->is_custom);
        $this->assertNull($order->user_id);
        $this->assertSame('self_delivery', $order->shiping);
        $this->assertNull($order->delivery_price);
        $this->assertEquals(1, $order->confirm);
        $this->assertSame('pending', $order->status);
        $this->assertEquals($this->general_wh, $order->warehouse_id);

        $line = DB::table('order_products')->where('order_id', $order->id)->first();
        $this->assertEquals(45, (float) $line->item_price, 'manual orders snapshot the price too');
        $this->assertEquals(90, (float) $line->total_price);
        $this->assertEquals($this->general_wh, $line->stock_warehouse_id);
        $this->assertSame(8, $this->stock($p['option_id']));

        $buyer = $order->buyerAddress()->first();
        $this->assertSame('Walk', $buyer->name);
        $this->assertSame('walkin@example.test', $buyer->email);
        $this->assertNull($buyer->address, 'pickup orders store no street address');

        $this->assertEquals(90, OrderService::totals($order)['total']);
    }

    public function test_sale_point_seller_sells_from_own_warehouse_only(): void
    {
        $wh = $this->warehouse();
        $p = $this->product(30, 10, 'online_order', [$wh => 4]);

        $res = $this->manual($this->seller($wh), [$this->manual_line($p, 3)]);

        $res->assertCreated();
        $this->assertSame(1, $this->stock($p['option_id'], $wh));
        $this->assertSame(10, $this->stock($p['option_id']), 'general warehouse untouched');
        $this->assertEquals($wh, Order::find($res->json('order_id'))->warehouse_id);

        $this->manual($this->seller($wh), [$this->manual_line($p, 2)])
            ->assertStatus(422)->assertJsonPath('code', 'out_of_stock');
    }

    public function test_seller_without_warehouse_is_refused(): void
    {
        $p = $this->product(30, 10);
        $before = $this->order_count();

        $this->manual($this->seller(null), [$this->manual_line($p, 1)])->assertStatus(422);
        $this->assertSame($before, $this->order_count());
    }

    public function test_plain_user_cannot_create_manual_orders(): void
    {
        $p = $this->product(30, 10);
        $this->manual($this->user(), [$this->manual_line($p, 1)])->assertForbidden();
    }

    public function test_option_not_stocked_in_warehouse_is_out_of_stock(): void
    {
        $wh = $this->warehouse();
        $p = $this->product(30, 10);   // nothing in $wh

        $this->manual($this->seller($wh), [$this->manual_line($p, 1)])
            ->assertStatus(422)->assertJsonPath('code', 'out_of_stock');
    }

    public function test_production_task_skips_stock(): void
    {
        $p = $this->product(30, 0);

        $res = $this->manual($this->admin(), [$this->manual_line($p, 5)], ['create_production_task' => true]);

        $res->assertCreated();
        $this->assertSame(0, $this->stock($p['option_id']));
        $this->assertNull(DB::table('order_products')->where('order_id', $res->json('order_id'))->value('stock_warehouse_id'));
    }

    public function test_out_of_stock_rolls_back_everything(): void
    {
        $ok = $this->product(30, 10);
        $short = $this->product(30, 1);
        $before = [$this->order_count(), DB::table('custom_order_addresses')->count()];

        $this->manual($this->admin(), [$this->manual_line($ok, 2), $this->manual_line($short, 3)])
            ->assertStatus(422)->assertJsonPath('code', 'out_of_stock');

        $this->assertSame($before, [$this->order_count(), DB::table('custom_order_addresses')->count()]);
        $this->assertSame(10, $this->stock($ok['option_id']));
    }

    // ───── delivery & region rule ─────

    public function test_delivery_uses_region_price(): void
    {
        $region = $this->region(10, 50, 150);
        $p = $this->product(60, 10);

        $res = $this->manual($this->admin(), [$this->manual_line($p, 1)], [
            'delivery_type' => 'delivery', 'region_id' => $region, 'address' => 'Chavchavadze 5', 'city' => 'Tbilisi',
        ]);

        $res->assertCreated();
        $order = Order::find($res->json('order_id'));
        $this->assertSame('delivery', $order->shiping);
        $this->assertEquals(10, (float) $order->delivery_price);
        $this->assertSame('Chavchavadze 5', $order->buyerAddress()->first()->address);
        $this->assertEquals(70, OrderService::totals($order)['total']);
        $this->assertEquals(10, OrderService::delivery($order)['cost']);
    }

    public function test_delivery_is_free_above_threshold(): void
    {
        $region = $this->region(10, 50, 150);
        $p = $this->product(80, 10);

        $res = $this->manual($this->admin(), [$this->manual_line($p, 2)], ['delivery_type' => 'delivery', 'region_id' => $region]);

        $this->assertEquals(0, (float) Order::find($res->json('order_id'))->delivery_price);
    }

    public function test_delivery_below_minimum_is_rejected(): void
    {
        $region = $this->region(10, 50, 150);
        $p = $this->product(20, 10);
        $before = $this->order_count();

        $this->manual($this->admin(), [$this->manual_line($p, 1)], ['delivery_type' => 'delivery', 'region_id' => $region])
            ->assertStatus(422)->assertJsonPath('code', 'below_min_order');

        $this->assertSame($before, $this->order_count());
        $this->assertSame(10, $this->stock($p['option_id']));
    }

    public function test_minimum_also_applies_with_manual_delivery_price(): void
    {
        $region = $this->region(10, 50, 150);
        $p = $this->product(20, 10);

        $this->manual($this->admin(), [$this->manual_line($p, 1)], [
            'delivery_type' => 'delivery', 'region_id' => $region, 'delivery_price' => 3, 'delivery_price_manual' => true,
        ])->assertStatus(422);
    }

    public function test_manual_delivery_price_only_counts_when_flagged(): void
    {
        $region = $this->region(10, 50, 150);
        $p = $this->product(60, 10);

        $auto = $this->manual($this->admin(), [$this->manual_line($p, 1)], ['delivery_type' => 'delivery', 'region_id' => $region, 'delivery_price' => 3]);
        $this->assertEquals(10, (float) Order::find($auto->json('order_id'))->delivery_price, 'unflagged price is ignored');

        $manual = $this->manual($this->admin(), [$this->manual_line($p, 1)], ['delivery_type' => 'delivery', 'region_id' => $region, 'delivery_price' => 3, 'delivery_price_manual' => true]);
        $this->assertEquals(3, (float) Order::find($manual->json('order_id'))->delivery_price);
    }

    public function test_delivery_requires_region(): void
    {
        $p = $this->product(60, 10);
        $this->manual($this->admin(), [$this->manual_line($p, 1)], ['delivery_type' => 'delivery'])->assertStatus(422);
    }

    public function test_pay_now_is_always_pickup_and_complete(): void
    {
        $region = $this->region(10, 50, 150);
        $p = $this->product(60, 10);

        $res = $this->manual($this->admin(), [$this->manual_line($p, 1)], [
            'payment_type' => 'online_payment', 'delivery_type' => 'delivery', 'region_id' => $region,
        ]);

        $res->assertCreated();
        $order = Order::find($res->json('order_id'));
        $this->assertSame('self_delivery', $order->shiping);
        $this->assertNull($order->delivery_price);
        $this->assertSame('Order Complete', $order->status);
    }

    public function test_invalid_payment_or_delivery_values_are_rejected(): void
    {
        $p = $this->product(60, 10);
        $this->manual($this->admin(), [$this->manual_line($p, 1)], ['payment_type' => 'bitcoin'])->assertStatus(422);
        $this->manual($this->admin(), [$this->manual_line($p, 1)], ['delivery_type' => 'drone'])->assertStatus(422);
    }

    public function test_option_from_another_product_is_rejected(): void
    {
        $a = $this->product(60, 10);
        $b = $this->product(60, 10);

        $this->manual($this->admin(), [['product_id' => $a['product_id'], 'product_option_id' => $b['option_id'], 'quantity' => 1]])
            ->assertStatus(422)->assertJsonPath('code', 'option_product_mismatch');
    }

    // ───── discounts ─────

    public function test_partner_discount_by_buyer_contact(): void
    {
        $this->partner(20, null, ['email' => 'club@example.test']);
        $p = $this->product(100, 10);

        $res = $this->manual($this->admin(), [$this->manual_line($p, 1)], ['email' => 'club@example.test']);

        $order = Order::find($res->json('order_id'));
        $this->assertEquals(20, (float) $order->discount);
        $this->assertEquals(80, OrderService::totals($order)['total']);
        $res->assertJsonPath('partner_discount.discount', 20);
    }

    public function test_partner_discount_from_linked_account(): void
    {
        $member = $this->user();
        $this->partner(12, $member);
        $p = $this->product(100, 10);

        $res = $this->manual($this->admin(), [$this->manual_line($p, 1)], ['name' => 'Other', 'surname' => 'Name', 'linked_user_id' => $member->id]);

        $this->assertEquals(12, (float) Order::find($res->json('order_id'))->discount);
    }

    // ───── staff pricing (line price, discount %, offer price) ─────

    public function test_staff_line_price_is_snapshotted_with_its_discount(): void
    {
        $p = $this->product(100, 10, 'online_order', [], 10);   // sale price 90

        $line = $this->manual_line($p, 2) + ['unit_price' => 75];
        $res = $this->manual($this->admin(), [$line]);

        $res->assertCreated();
        $row = DB::table('order_products')->where('order_id', $res->json('order_id'))->first();
        $this->assertEquals(75, (float) $row->item_price);
        $this->assertEquals(100, (float) $row->list_price);
        $this->assertEquals(25, (float) $row->item_discount, '% re-worked from the regular price');
        $this->assertEquals(150, (float) $row->total_price);
        $res->assertJsonPath('total', 150);
    }

    public function test_staff_line_price_equal_to_sale_price_changes_nothing(): void
    {
        $p = $this->product(100, 10, 'online_order', [], 10);

        $res = $this->manual($this->admin(), [$this->manual_line($p, 1) + ['unit_price' => 90]]);

        $row = DB::table('order_products')->where('order_id', $res->json('order_id'))->first();
        $this->assertEquals(90, (float) $row->item_price);
        $this->assertEquals(10, (float) $row->item_discount);
    }

    public function test_staff_discount_percent_replaces_partner_discount(): void
    {
        $this->partner(20, null, ['email' => 'club@example.test']);
        $p = $this->product(100, 10);

        $res = $this->manual($this->admin(), [$this->manual_line($p, 2)], ['email' => 'club@example.test', 'discount_percent' => 5]);

        $order = Order::find($res->json('order_id'));
        $this->assertEquals(5, (float) $order->discount);
        $this->assertEquals(190, OrderService::totals($order)['total']);
    }

    public function test_offer_price_sets_the_exact_total(): void
    {
        $p = $this->product(33.33, 10);

        // 3 × 33.33 = 99.99 → offer 77.77
        $res = $this->manual($this->admin(), [$this->manual_line($p, 3)], ['offer_total' => 77.77, 'discount_percent' => 50]);

        $res->assertCreated();
        $order = Order::find($res->json('order_id'));
        $totals = OrderService::totals($order);
        $this->assertEquals(77.77, $totals['total'], 'offer wins over a % sent with it');
        $this->assertEquals(22.22, $totals['discount_amount']);
        $this->assertEquals(22.22, $totals['discount_percent'], 'shown rounded');
    }

    public function test_offer_price_above_products_total_is_rejected(): void
    {
        $p = $this->product(50, 10);
        $before = $this->order_count();

        $this->manual($this->admin(), [$this->manual_line($p, 1)], ['offer_total' => 60])
            ->assertStatus(422)->assertJsonPath('code', 'invalid_offer');
        $this->assertSame($before, $this->order_count());
        $this->assertSame(10, $this->stock($p['option_id']));
    }

    public function test_same_option_twice_with_different_prices_is_rejected(): void
    {
        $p = $this->product(50, 10);

        $this->manual($this->admin(), [
            $this->manual_line($p, 1) + ['unit_price' => 40],
            $this->manual_line($p, 1),
        ])->assertStatus(422)->assertJsonPath('code', 'duplicate_line_price');
    }

    public function test_discount_over_100_is_rejected(): void
    {
        $p = $this->product(50, 10);
        $this->manual($this->admin(), [$this->manual_line($p, 1)], ['discount_percent' => 120])->assertStatus(422);
    }

    public function test_website_checkout_ignores_a_sent_unit_price(): void
    {
        $buyer = $this->user();
        $region = $this->region(10, null, null);
        $p = $this->product(100, 10);
        $line = $this->cart_line($p, 1) + ['unit_price' => 1];

        $this->checkout($buyer, $this->address($buyer, $region), [$line])->assertSuccessful();

        $row = DB::table('order_products')->where('order_id', $this->latest_order()->id)->first();
        $this->assertEquals(100, (float) $row->item_price);
    }

    // ───── order for an organization ─────

    public function test_order_for_an_organization_stores_it_and_shows_it(): void
    {
        $p = $this->product(100, 10);

        $res = $this->manual($this->admin(), [$this->manual_line($p, 1)], [
            'is_organization' => true, 'organization_name' => 'Alpine Club LLC', 'organization_code' => '404123456',
        ]);

        $res->assertCreated();
        $order = Order::find($res->json('order_id'));
        $buyer = $order->buyerAddress()->first();
        $this->assertSame('Alpine Club LLC', $buyer->organization_name);
        $this->assertSame('404123456', $buyer->organization_code);
        $this->assertSame('Walk', $buyer->name, 'name/surname = contact person');
        $this->assertSame('Alpine Club LLC', OrderService::delivery($order)['organization']);
        $this->assertEquals(0, (float) $order->discount);
    }

    public function test_picked_partner_organization_gives_its_discount(): void
    {
        $org = $this->partner(15);
        $p = $this->product(100, 10);

        $res = $this->manual($this->admin(), [$this->manual_line($p, 2)], [
            'is_organization' => true, 'organization_name' => '', 'partner_organization_id' => $org,
        ]);

        $res->assertCreated();
        $order = Order::find($res->json('order_id'));
        $this->assertEquals(15, (float) $order->discount);
        $this->assertEquals(170, OrderService::totals($order)['total']);
        $buyer = $order->buyerAddress()->first();
        $this->assertEquals($org, $buyer->partner_organization_id);
        $this->assertNotEmpty($buyer->organization_name, 'falls back to the partner organization name');
    }

    public function test_organization_name_required_when_ordering_for_one(): void
    {
        $p = $this->product(100, 10);
        $this->manual($this->admin(), [$this->manual_line($p, 1)], ['is_organization' => true])
            ->assertStatus(422)->assertJsonValidationErrors('organization_name');
    }

    public function test_organization_fields_ignored_when_switch_is_off(): void
    {
        $org = $this->partner(30);
        $p = $this->product(100, 10);

        $res = $this->manual($this->admin(), [$this->manual_line($p, 1)], [
            'organization_name' => 'Leftover', 'partner_organization_id' => $org,
        ]);

        $order = Order::find($res->json('order_id'));
        $this->assertNull($order->buyerAddress()->first()->organization_name);
        $this->assertEquals(0, (float) $order->discount);
    }

    public function test_preview_invoice_uses_staff_prices_offer_and_organization(): void
    {
        $p = $this->product(100, 10);
        Sanctum::actingAs($this->admin());

        $res = $this->post('/api/custom_order/export_invoice_pdf', [
            'name' => 'Walk', 'surname' => 'In', 'locale' => 'en',
            'is_organization' => true, 'organization_name' => 'Alpine Club LLC', 'organization_code' => '404123456',
            'order_product_list' => [$this->manual_line($p, 2) + ['unit_price' => 80]],
            'offer_total' => 150,
        ]);
        $res->assertOk();
        $this->assertStringContainsString('pdf', strtolower($res->headers->get('content-type')));

        Sanctum::actingAs($this->admin());
        $this->postJson('/api/custom_order/export_invoice_pdf', [
            'name' => 'Walk', 'surname' => 'In',
            'order_product_list' => [$this->manual_line($p, 2) + ['unit_price' => 80]],
            'offer_total' => 170,   // above 160
        ])->assertStatus(422)->assertJsonPath('code', 'invalid_offer');
    }

    public function test_out_of_stock_lines_are_sold_without_reserving_stock(): void
    {
        $ok = $this->product(30, 10);
        $short = $this->product(40, 1);
        $none = $this->product(50, 0);

        $res = $this->manual($this->admin(), [
            $this->manual_line($ok, 2), $this->manual_line($short, 3), $this->manual_line($none, 1),
        ], ['allow_out_of_stock' => true]);

        $res->assertCreated();
        $this->assertSame(8, $this->stock($ok['option_id']), 'lines with stock still take it');
        $this->assertSame(1, $this->stock($short['option_id']), 'a short line takes nothing');
        $this->assertSame(0, $this->stock($none['option_id']));
        $lines = DB::table('order_products')->where('order_id', $res->json('order_id'))->get()->keyBy('product_option_id');
        $this->assertEquals($this->general_wh, $lines[$ok['option_id']]->stock_warehouse_id);
        $this->assertNull($lines[$short['option_id']]->stock_warehouse_id);
        $this->assertNull($lines[$none['option_id']]->stock_warehouse_id);
        $this->assertCount(2, $res->json('without_stock'));
        $this->assertEquals(60 + 120 + 50, $res->json('total'));
    }

    public function test_out_of_stock_options_are_in_the_catalog(): void
    {
        $none = $this->product(50, 0);
        Sanctum::actingAs($this->admin());

        $products = collect($this->getJson('/api/custom_order/get_products')->assertOk()->json());
        $option = collect($products->firstWhere('id', $none['product_id'])['options'] ?? [])->firstWhere('id', $none['option_id']);
        $this->assertNotNull($option);
        $this->assertSame(0, $option['quantity']);
    }

    public function test_company_details_are_stored_and_found_again(): void
    {
        $p = $this->product(100, 10);
        $code = 'X' . random_int(100000000, 999999999);

        $this->manual($this->admin(), [$this->manual_line($p, 1)], [
            'is_organization' => true, 'organization_name' => 'Rock Gear LLC', 'organization_code' => $code,
            'organization_address' => 'Tbilisi, Rustaveli 1', 'organization_bank_account' => 'GE29TB0000000000000001',
            'phone' => '555000111',
        ])->assertCreated();

        $order = $this->latest_order();
        $d = OrderService::delivery($order);
        $this->assertSame('Tbilisi, Rustaveli 1', $d['organization_address']);
        $this->assertSame('GE29TB0000000000000001', $d['organization_bank_account']);

        Sanctum::actingAs($this->admin());
        $this->getJson('/api/custom_order/search_organizations?q=' . $code)->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.organization_name', 'Rock Gear LLC')
            ->assertJsonPath('0.organization_address', 'Tbilisi, Rustaveli 1')
            ->assertJsonPath('0.phone', '555000111');

        Sanctum::actingAs($this->user());
        $this->getJson('/api/custom_order/search_organizations?q=' . $code)->assertForbidden();
    }

    public function test_organization_list_for_the_picker(): void
    {
        $org = $this->partner(10);
        Sanctum::actingAs($this->admin());
        $this->getJson('/api/custom_order/get_organizations')->assertOk()->assertJsonFragment(['id' => $org]);

        Sanctum::actingAs($this->user());
        $this->getJson('/api/custom_order/get_organizations')->assertForbidden();
    }

    // ───── account linking ─────

    public function test_picked_account_is_linked(): void
    {
        $customer = $this->user();
        $p = $this->product(30, 10);

        $res = $this->manual($this->admin(), [$this->manual_line($p, 1)], ['linked_user_id' => $customer->id]);

        $this->assertEquals([$customer->id], Order::find($res->json('order_id'))->relatedUsers()->pluck('users.id')->all());
        $res->assertJsonPath('matched_users.0.id', $customer->id);
    }

    public function test_unknown_picked_account_is_rejected(): void
    {
        $p = $this->product(30, 10);
        $this->manual($this->admin(), [$this->manual_line($p, 1)], ['linked_user_id' => 999999999])->assertStatus(422);
    }

    public function test_exact_email_match_is_linked_automatically(): void
    {
        $customer = $this->user();
        $p = $this->product(30, 10);

        $res = $this->manual($this->admin(), [$this->manual_line($p, 1)], ['email' => $customer->email]);

        $this->assertEquals([$customer->id], Order::find($res->json('order_id'))->relatedUsers()->pluck('users.id')->all());
    }

    public function test_unique_phone_match_is_linked_whatever_the_formatting(): void
    {
        $customer = $this->user(['phone_number' => '+995 599 12 34 56']);
        $p = $this->product(30, 10);

        $res = $this->manual($this->admin(), [$this->manual_line($p, 1)], ['phone' => '599-123-456']);

        $this->assertEquals([$customer->id], Order::find($res->json('order_id'))->relatedUsers()->pluck('users.id')->all());
    }

    public function test_name_only_match_is_not_linked(): void
    {
        $namesake = $this->user(['name' => 'Giorgi', 'surname' => 'Namesake' . uniqid()]);
        $p = $this->product(30, 10);

        $res = $this->manual($this->admin(), [$this->manual_line($p, 1)], ['name' => $namesake->name, 'surname' => $namesake->surname]);

        $this->assertSame(0, Order::find($res->json('order_id'))->relatedUsers()->count());
    }

    public function test_picked_and_email_accounts_are_both_linked_once(): void
    {
        $picked = $this->user();
        $p = $this->product(30, 10);

        $res = $this->manual($this->admin(), [$this->manual_line($p, 1)], ['linked_user_id' => $picked->id, 'email' => $picked->email]);

        $this->assertSame(1, Order::find($res->json('order_id'))->relatedUsers()->count());
    }

    // ───── legacy endpoint ─────

    public function test_legacy_add_custom_order_endpoint_works_again(): void
    {
        $admin = $this->admin();
        $p = $this->product(30, 10);
        Sanctum::actingAs($admin);

        $res = $this->postJson('/api/set_order/add_custom_order', [
            'delivery_type' => 'self_delivery', 'payment_type' => 'deliverd_payment',
            'order_product_list' => [$this->manual_line($p, 2)],
        ]);

        $res->assertOk()->assertJsonStructure(['order_id']);
        $order = Order::find($res->json('order_id'));
        $this->assertTrue((bool) $order->is_custom);
        $this->assertSame($admin->name, $order->buyerAddress()->first()->name);
        $this->assertSame(8, $this->stock($p['option_id']));
    }
}
