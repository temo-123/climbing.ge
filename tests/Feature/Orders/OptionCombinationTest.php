<?php

namespace Tests\Feature\Orders;

use App\Models\Shop\Order;
use App\Models\Shop\Order_products;
use App\Models\Shop\Product;
use App\Services\OrderPlacementService;
use App\Services\ProductService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/**
 * Option combinations (product_option_combinations) sold as variants: a product made
 * ONLY of combinations is listed, its page works, the combination goes into the cart
 * as "c<id>", is priced by its own price, takes one of each component from stock and
 * gives it back on release. docs/FUNCTIONS_DOCS/shop/option_combinations.md
 */
class OptionCombinationTest extends OrderTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::setDefaultDriver('array');
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    }

    /** a product with NO own options and one combination made of two other products' options */
    private function combo_product(float $price = 60, float $discount = 0, string $sale_type = 'online_order', int $stock_a = 5, int $stock_b = 3, int $qty_a = 1, int $qty_b = 1): array
    {
        $a = $this->product(40, $stock_a);
        $b = $this->product(35, $stock_b);

        $tag = 'combo-' . Str::random(8);
        $us = DB::table('locale_products')->insertGetId(['locale' => 'us', 'title' => 'EN ' . $tag, 'created_at' => now(), 'updated_at' => now()]);
        $ka = DB::table('locale_products')->insertGetId(['locale' => 'ka', 'title' => 'KA ' . $tag, 'created_at' => now(), 'updated_at' => now()]);
        $product_id = DB::table('products')->insertGetId([
            'url_title' => $tag, 'published' => 1, 'sale_type' => $sale_type,
            'us_product_id' => $us, 'ka_product_id' => $ka, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $combo_id = DB::table('product_option_combinations')->insertGetId([
            'product_id' => $product_id, 'name' => 'Set ' . $tag, 'price' => $price, 'currency' => '₾', 'discount' => $discount,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('product_option_combination_items')->insert([
            ['combination_id' => $combo_id, 'product_option_id' => $a['option_id'], 'quantity' => $qty_a],
            ['combination_id' => $combo_id, 'product_option_id' => $b['option_id'], 'quantity' => $qty_b],
        ]);

        return ['product_id' => $product_id, 'combo_id' => $combo_id, 'key' => 'c' . $combo_id, 'a' => $a, 'b' => $b, 'url_title' => $tag];
    }

    public function test_product_with_only_combinations_is_listed_with_combination_price(): void
    {
        $c = $this->combo_product(60, 10);

        $list = ProductService::get_locale_product_use_locale(Product::whereKey($c['product_id'])->get(), 'en');
        $this->assertCount(1, $list, 'a product made only of combinations must be listed');
        $row = $list[0];
        $this->assertEquals(60, $row['min_price']);
        $this->assertEquals(54, $row['new_min_price']);   // 10 % off
        $this->assertFalse($row['out_of_stock']);
        $this->assertSame($c['key'], $row['product_option'][0]['option']['id']);
        $this->assertTrue($row['product_option'][0]['is_combination']);
        $this->assertSame(3, $row['product_option'][0]['stock_quantity']);   // scarcest component
    }

    public function test_product_page_works_without_own_options(): void
    {
        $c = $this->combo_product(60);
        $page = ProductService::get_locale_product_in_page_use_locale(Product::find($c['product_id']), 'en');

        $this->assertEquals(60, $page['min_price']);
        $this->assertSame($c['key'], $page['product_option'][0]['option']['id']);
    }

    public function test_combination_goes_through_cart_quote_and_order(): void
    {
        $c = $this->combo_product(60, 10);
        $buyer = $this->user();
        $address = $this->address($buyer, $this->region(10, null, null));

        // add to cart with the "c<id>" key the product page sends
        Sanctum::actingAs($buyer);
        $this->putJson('/api/cart/' . $c['key'], ['modification_id' => $c['key'], 'quantity' => 2])->assertOk();
        $this->assertSame(1, DB::table('carts')->where('user_id', $buyer->id)->where('combination_id', $c['combo_id'])->count());

        // over the scarcest component's stock (3) → refused
        $this->putJson('/api/cart/' . $c['key'], ['modification_id' => $c['key'], 'quantity' => 2])
            ->assertStatus(400)->assertJsonPath('available', 3);

        $cart = $this->getJson('/api/cart')->assertOk()->json();
        $this->assertSame($c['key'], $cart[0]['option']['id']);
        $this->assertEquals(54, $cart[0]['unit_price']);

        // quote
        $quote = OrderPlacementService::quote_website($buyer, $address, $cart);
        $this->assertTrue($quote['can_place'], json_encode($quote['issues']));
        $this->assertEquals(108, $quote['subtotal']);
        $this->assertSame($c['key'], $quote['lines'][0]['option_id']);

        // order
        $res = $this->checkout($buyer, $address, $cart)->assertOk();
        $line = Order_products::where('order_id', $res->json('order_id'))->sole();
        $this->assertSame($c['combo_id'], (int) $line->combination_id);
        $this->assertNull($line->product_option_id);
        $this->assertEquals(54, $line->item_price);
        $this->assertEquals(108, $line->total_price);
        $this->assertEqualsCanonicalizing([
            ['id' => $c['a']['option_id'], 'qty' => 1],
            ['id' => $c['b']['option_id'], 'qty' => 1],
        ], $line->combination_options);

        // one of each component per unit
        $this->assertSame(3, $this->stock($c['a']['option_id']));
        $this->assertSame(1, $this->stock($c['b']['option_id']));

        // order details name the combination
        $items = \App\Services\OrderService::line_items(Order::find($res->json('order_id')));
        $this->assertStringStartsWith('Set ', $items[0]['option_name']);

        // failed payment → every component back, once
        OrderPlacementService::release_stock(Order::find($res->json('order_id')));
        OrderPlacementService::release_stock(Order::find($res->json('order_id')));
        $this->assertSame(5, $this->stock($c['a']['option_id']));
        $this->assertSame(3, $this->stock($c['b']['option_id']));
    }

    public function test_component_quantities_drive_stock_order_and_release(): void
    {
        // one set = 2 × A + 10 × B; stock A 7, B 35 → 3 whole sets (A allows 3, B allows 3)
        $c = $this->combo_product(60, 0, 'online_order', 7, 35, 2, 10);
        $buyer = $this->user();
        $address = $this->address($buyer, $this->region(10, null, null));

        $list = ProductService::get_locale_product_use_locale(Product::whereKey($c['product_id'])->get(), 'en');
        $this->assertSame(3, $list[0]['product_option'][0]['stock_quantity']);

        // 4 sets would need 8 A → refused, nothing taken
        $line = ['product' => ['id' => $c['product_id']], 'option' => ['id' => $c['key']], 'quantity' => 4];
        $this->checkout($buyer, $address, [$line])->assertStatus(400)->assertJsonPath('code', 'out_of_stock');
        $this->assertSame(7, $this->stock($c['a']['option_id']));
        $this->assertSame(35, $this->stock($c['b']['option_id']));

        // 3 sets → 6 A and 30 B taken
        $line['quantity'] = 3;
        $res = $this->checkout($buyer, $address, [$line])->assertOk();
        $this->assertSame(1, $this->stock($c['a']['option_id']));
        $this->assertSame(5, $this->stock($c['b']['option_id']));

        // release gives back exactly that
        OrderPlacementService::release_stock(Order::find($res->json('order_id')));
        $this->assertSame(7, $this->stock($c['a']['option_id']));
        $this->assertSame(35, $this->stock($c['b']['option_id']));
    }

    public function test_component_with_less_stock_than_one_combination_needs_is_out_of_stock(): void
    {
        // one set needs 10 × B, only 9 in stock → no set can be sold
        $c = $this->combo_product(60, 0, 'online_order', 50, 9, 1, 10);
        $buyer = $this->user();
        $address = $this->address($buyer, $this->region(10, null, null));

        $list = ProductService::get_locale_product_use_locale(Product::whereKey($c['product_id'])->get(), 'en');
        $this->assertSame(0, $list[0]['product_option'][0]['stock_quantity']);
        $this->assertTrue($list[0]['product_option'][0]['is_out_of_stock']);
        $this->assertTrue($list[0]['out_of_stock']);

        Sanctum::actingAs($buyer);
        $this->putJson('/api/cart/' . $c['key'], ['modification_id' => $c['key'], 'quantity' => 1])->assertStatus(400);

        $line = ['product' => ['id' => $c['product_id']], 'option' => ['id' => $c['key']], 'quantity' => 1];
        $this->checkout($buyer, $address, [$line])->assertStatus(400)->assertJsonPath('code', 'out_of_stock');
        $this->assertSame(50, $this->stock($c['a']['option_id']));
        $this->assertSame(9, $this->stock($c['b']['option_id']));
    }

    public function test_warehouse_page_shows_sets_per_combination(): void
    {
        // set = 1 × A + 10 × B; general stock A 50, B 19 → 1 set
        $c = $this->combo_product(60, 0, 'online_order', 50, 19, 1, 10);
        Sanctum::actingAs($this->admin());

        $combos = collect($this->getJson('/api/get_warehouse/get_warehouse_combinations/' . $this->general_wh)->assertOk()->json('combinations'));
        $row = $combos->firstWhere('id', $c['combo_id']);
        $this->assertNotNull($row);
        $this->assertSame(1, $row['sets']);
        $b = collect($row['parts'])->firstWhere('option_id', $c['b']['option_id']);
        $this->assertSame(10, $b['per_set']);
        $this->assertSame(19, $b['stock']);
        $this->assertSame(1, $b['sets']);

        // a plain user may not read it
        Sanctum::actingAs($this->user());
        $this->getJson('/api/get_warehouse/get_warehouse_combinations/' . $this->general_wh)->assertStatus(403);
    }

    public function test_release_of_line_with_old_bare_ids_gives_back_one_each(): void
    {
        $c = $this->combo_product(60, 0, 'online_order', 5, 3);
        $buyer = $this->user();
        $address = $this->address($buyer, $this->region(10, null, null));
        $line = ['product' => ['id' => $c['product_id']], 'option' => ['id' => $c['key']], 'quantity' => 2];
        $res = $this->checkout($buyer, $address, [$line])->assertOk();

        // lines written before quantities existed hold bare option ids
        DB::table('order_products')->where('order_id', $res->json('order_id'))
            ->update(['combination_options' => json_encode([$c['a']['option_id'], $c['b']['option_id']])]);
        OrderPlacementService::release_stock(Order::find($res->json('order_id')));
        $this->assertSame(5, $this->stock($c['a']['option_id']));
        $this->assertSame(3, $this->stock($c['b']['option_id']));
    }

    public function test_out_of_stock_component_blocks_the_order_and_writes_nothing(): void
    {
        $c = $this->combo_product(60, 0, 'online_order', 5, 0);
        $buyer = $this->user();
        $address = $this->address($buyer, $this->region(10, null, null));
        $before = $this->order_count();

        $line = ['product' => ['id' => $c['product_id']], 'option' => ['id' => $c['key']], 'quantity' => 1];
        $this->checkout($buyer, $address, [$line])->assertStatus(400)->assertJsonPath('code', 'out_of_stock');

        $this->assertSame($before, $this->order_count());
        $this->assertSame(5, $this->stock($c['a']['option_id']));   // first component rolled back
    }

    public function test_made_to_order_combination_without_stock_is_orderable(): void
    {
        $c = $this->combo_product(60, 0, 'produced_by_order', 0, 0);
        $buyer = $this->user();
        $address = $this->address($buyer, $this->region(10, null, null));

        $line = ['product' => ['id' => $c['product_id']], 'option' => ['id' => $c['key']], 'quantity' => 2];
        $res = $this->checkout($buyer, $address, [$line])->assertOk();
        $this->assertNull(Order_products::where('order_id', $res->json('order_id'))->value('stock_warehouse_id'));
    }

    public function test_combination_id_never_mixes_with_an_option_id(): void
    {
        $c = $this->combo_product(60);
        // a real option whose id equals the combination id must not be picked by "c<id>"
        $this->assertSame(['combination', $c['combo_id']], ProductService::parse_variant_id($c['key']));
        $this->assertSame(['option', 7], ProductService::parse_variant_id('7'));
        $this->assertNull(ProductService::parse_variant_id('x7'));

        $lines = OrderPlacementService::normalise_items([
            ['product' => ['id' => $c['product_id']], 'option' => ['id' => $c['key']], 'quantity' => 1],
            ['product' => ['id' => $c['a']['product_id']], 'option' => ['id' => $c['a']['option_id']], 'quantity' => 1],
        ]);
        $this->assertCount(2, $lines);
        $this->assertSame($c['combo_id'], $lines[0]['combination_id']);
        $this->assertNull($lines[0]['product_option_id']);
    }

    public function test_combination_of_another_product_is_rejected(): void
    {
        $c = $this->combo_product(60);
        $other = $this->product(10);
        $buyer = $this->user();
        $address = $this->address($buyer, $this->region(10, null, null));

        $line = ['product' => ['id' => $other['product_id']], 'option' => ['id' => $c['key']], 'quantity' => 1];
        $this->checkout($buyer, $address, [$line])->assertStatus(400)->assertJsonPath('code', 'option_product_mismatch');
    }
}
