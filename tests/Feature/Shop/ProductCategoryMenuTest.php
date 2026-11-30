<?php

namespace Tests\Feature\Shop;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Shop header mega menu data. docs/FUNCTIONS_DOCS/shop/products_mega_menu.md
 */
class ProductCategoryMenuTest extends TestCase
{
    use DatabaseTransactions;

    private function product(int $subcategory_id, array $attrs = []): int
    {
        $locale = DB::table('products')->whereNotNull('us_product_id')->first(['us_product_id', 'ka_product_id']);
        return DB::table('products')->insertGetId(array_merge([
            'url_title' => 'menu_test_' . Str::random(6), 'published' => 1, 'sale_type' => null,
            'subcategory_id' => $subcategory_id,
            'us_product_id' => $locale->us_product_id, 'ka_product_id' => $locale->ka_product_id,
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
    }

    public function test_menu_counts_catalog_products_and_picks_newest_cover(): void
    {
        $cat = DB::table('product_categories')->insertGetId(['us_name' => 'Menu test', 'ka_name' => 'მენიუ', 'created_at' => now(), 'updated_at' => now()]);
        $sub_a = DB::table('product_subcategories')->insertGetId(['us_name' => 'A', 'ka_name' => 'ა', 'category_id' => $cat, 'created_at' => now(), 'updated_at' => now()]);
        $sub_empty = DB::table('product_subcategories')->insertGetId(['us_name' => 'Empty', 'ka_name' => 'ცარიელი', 'category_id' => $cat, 'created_at' => now(), 'updated_at' => now()]);

        $this->product($sub_a);
        $newest = $this->product($sub_a);
        $this->product($sub_a, ['published' => 0]);          // not counted
        $this->product($sub_a, ['sale_type' => 'donation']); // not counted

        $option = DB::table('product_options')->insertGetId(['product_id' => $newest, 'name' => 'one', 'price' => 10, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('option_images')->insert(['option_id' => $option, 'image' => 'menu_cover.webp', 'created_at' => now(), 'updated_at' => now()]);

        $res = $this->getJson('/api/get_product/get_product_category/get_category_menu')->assertOk();
        $row = collect($res->json('categories'))->firstWhere('id', $cat);

        $this->assertSame(2, $row['count']);
        $this->assertSame('menu_cover.webp', $row['image']);
        $subs = collect($row['subcategories'])->keyBy('id');
        $this->assertSame(2, $subs[$sub_a]['count']);
        $this->assertSame(0, $subs[$sub_empty]['count']);
        $this->assertGreaterThanOrEqual(2, $res->json('total'));
    }
}
