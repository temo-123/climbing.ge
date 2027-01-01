<?php

namespace Tests\Feature\Orders;

use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

/**
 * Warehouse page rows + the product "Stock in warehouses" modal
 * (docs/FUNCTIONS_DOCS/shop/warehouse_stock.md).
 */
class WarehouseStockTest extends OrderTestCase
{
    private function second_warehouse(): int
    {
        return DB::table('warehouses')->insertGetId(['name' => 'T store', 'general' => 0, 'is_sale_point' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_overview_lists_this_warehouse_and_optionally_the_missing_options(): void
    {
        $in = $this->product(40, 7);
        $out = $this->product(25, 0);
        DB::table('warehouses_product_options')->where('product_option_id', $out['option_id'])->delete();
        Sanctum::actingAs($this->admin());

        $rows = collect($this->getJson('/api/get_warehouse/stock_overview/' . $this->general_wh)->assertOk()->json('rows'));
        $row = $rows->firstWhere('id', $in['option_id']);
        $this->assertSame(7, $row['quantity']);
        $this->assertTrue($row['in_warehouse']);
        $this->assertStringStartsWith('EN test-', $row['product']['title']);   // the real title, not the url slug
        $this->assertNull($rows->firstWhere('id', $out['option_id']));

        $all = collect($this->getJson('/api/get_warehouse/stock_overview/' . $this->general_wh . '?missing=1')->assertOk()->json('rows'));
        $this->assertFalse($all->firstWhere('id', $out['option_id'])['in_warehouse']);
    }

    public function test_product_stock_set_add_and_zero_removes(): void
    {
        $p = $this->product(30, 5);
        $store = $this->second_warehouse();
        Sanctum::actingAs($this->admin());
        $url = '/api/set_warehouse/product_stock/' . $p['product_id'];

        // set: general 5 → 9, store nothing → 3
        $this->postJson($url, ['mode' => 'set', 'changes' => [
            ['option_id' => $p['option_id'], 'warehouse_id' => $this->general_wh, 'quantity' => 9],
            ['option_id' => $p['option_id'], 'warehouse_id' => $store, 'quantity' => 3],
        ]])->assertOk()->assertJson(['changed' => 2]);
        $this->assertSame(9, $this->stock($p['option_id']));
        $this->assertSame(3, $this->stock($p['option_id'], $store));

        // add a delivery: +4 on top
        $this->postJson($url, ['mode' => 'add', 'changes' => [['option_id' => $p['option_id'], 'warehouse_id' => $store, 'quantity' => 4]]])->assertOk();
        $this->assertSame(7, $this->stock($p['option_id'], $store));

        // 0 removes the row
        $this->postJson($url, ['mode' => 'set', 'changes' => [['option_id' => $p['option_id'], 'warehouse_id' => $store, 'quantity' => 0]]])->assertOk();
        $this->assertNull($this->stock($p['option_id'], $store));

        // the matrix the modal reads
        $m = $this->getJson('/api/get_warehouse/product_stock/' . $p['product_id'])->assertOk()->json();
        $this->assertSame(9, $m['options'][0]['total']);
    }

    public function test_product_stock_refuses_bad_input_and_plain_users(): void
    {
        $p = $this->product(30, 5);
        $other = $this->product(10, 1);
        $url = '/api/set_warehouse/product_stock/' . $p['product_id'];

        Sanctum::actingAs($this->user());
        $this->postJson($url, ['changes' => [['option_id' => $p['option_id'], 'warehouse_id' => $this->general_wh, 'quantity' => 1]]])->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->postJson($url, ['changes' => [['option_id' => $other['option_id'], 'warehouse_id' => $this->general_wh, 'quantity' => 1]]])->assertStatus(422);
        $this->postJson($url, ['changes' => [['option_id' => $p['option_id'], 'warehouse_id' => $this->general_wh, 'quantity' => -2]]])->assertStatus(422);
        $this->postJson($url, ['changes' => [['option_id' => $p['option_id'], 'warehouse_id' => 99999999, 'quantity' => 1]]])->assertStatus(422);
        $this->postJson($url, ['changes' => []])->assertStatus(422);
        $this->assertSame(5, $this->stock($p['option_id']));
    }

    public function test_add_option_returns_the_new_id(): void
    {
        $p = $this->product(30, 5);
        Sanctum::actingAs($this->admin());
        $res = $this->post('/api/set_product/set_product_option/add_option', [
            'product_id' => $p['product_id'],
            'data' => json_encode(['name' => '70 m', 'price' => 99, 'currency' => '₾', 'discount' => 0, 'barcode' => '']),
        ])->assertOk();
        $this->assertSame($p['product_id'], (int) DB::table('product_options')->where('id', $res->json('id'))->value('product_id'));
    }

    public function test_add_product_returns_the_new_id_for_the_options_tab(): void
    {
        Sanctum::actingAs($this->admin());
        $sub = DB::table('product_subcategories')->value('id');
        $brand = DB::table('product_brands')->value('id');
        $title = 'Rope test ' . uniqid();
        $locale = ['title' => $title, 'short_description' => '<p>x</p>', 'text' => '<p>x</p>', 'material' => ''];
        $res = $this->post('/api/set_product/add_product', ['data' => json_encode([
            'global_product' => ['published' => 0, 'subcategory_id' => $sub, 'brand_id' => $brand, 'sale_type' => 'online_order', 'condition' => null, 'equipment_type' => null, 'made_in_georgia' => 0],
            'us_product' => $locale,
            'ka_product' => $locale,
        ])])->assertOk();
        $id = $res->json('id');
        $this->assertIsInt($id);
        $this->assertSame('online_order', DB::table('products')->where('id', $id)->value('sale_type'));
    }

    public function test_set_is_refused_when_an_order_changed_the_stock_meanwhile(): void
    {
        $p = $this->product(30, 5);
        $store = $this->second_warehouse();
        Sanctum::actingAs($this->admin());
        DB::table('warehouses_product_options')->where('product_option_id', $p['option_id'])->update(['quantity' => 3]);   // two sold, the page still shows 5

        $url = '/api/set_warehouse/product_stock/' . $p['product_id'];
        $line = ['option_id' => $p['option_id'], 'warehouse_id' => $this->general_wh, 'quantity' => 8];
        $this->postJson($url, ['mode' => 'set', 'changes' => [
            ['option_id' => $p['option_id'], 'warehouse_id' => $store, 'quantity' => 4, 'was' => 0],
            $line + ['was' => 5],
        ]])->assertStatus(409);
        $this->assertSame(3, $this->stock($p['option_id']));
        $this->assertNull($this->stock($p['option_id'], $store), 'nothing of the request is saved');
        $this->postJson($url, ['mode' => 'set', 'changes' => [$line + ['was' => 3]]])->assertOk();
        $this->assertSame(8, $this->stock($p['option_id']));

        $one = '/api/set_warehouse/edit_product_option_quantity/' . $this->general_wh . '/' . $p['option_id'];
        $this->postJson($one, ['quantity' => 1, 'was' => 5])->assertStatus(409);
        $this->postJson($one, ['quantity' => 6, 'was' => 8])->assertOk();
        $this->assertSame(6, $this->stock($p['option_id']));
    }

    public function test_add_and_move_stock(): void
    {
        $p = $this->product(30, 5);
        $store = $this->second_warehouse();
        Sanctum::actingAs($this->admin());

        $add = '/api/set_warehouse/add_product_option_to_warehouse/' . $store;
        $this->postJson($add, ['product_option_id' => $p['option_id'], 'quantity' => 2])->assertOk();
        $this->postJson($add, ['product_option_id' => $p['option_id'], 'quantity' => 1])->assertOk();
        $this->assertSame(3, $this->stock($p['option_id'], $store));
        $this->postJson($add, ['product_option_id' => $p['option_id'], 'quantity' => -3])->assertStatus(422);

        $move = '/api/set_warehouse/migrate_product_option/' . $this->general_wh . '/' . $p['option_id'];
        $this->postJson($move, ['to_warehouse_id' => $store, 'quantity' => 6])->assertStatus(400);
        $this->postJson($move, ['to_warehouse_id' => $store, 'quantity' => -2])->assertStatus(422);   // used to move stock backwards
        $this->postJson($move, ['to_warehouse_id' => $store, 'quantity' => 2])->assertOk();
        $this->assertSame([3, 5], [$this->stock($p['option_id']), $this->stock($p['option_id'], $store)]);
        $this->postJson($move, ['to_warehouse_id' => $store, 'quantity' => 3])->assertOk();
        $this->assertNull($this->stock($p['option_id']));
        $this->assertSame(8, $this->stock($p['option_id'], $store));
    }
}
