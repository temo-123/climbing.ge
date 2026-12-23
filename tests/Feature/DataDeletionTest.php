<?php

namespace Tests\Feature;

use App\Models\Shop\Order;
use App\Models\User;
use App\Services\Abstract\ImageControllService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Deleting one thing removes exactly what can't live without it — and never company
 * records (orders, order lines, reservations, payments). docs/BACKEND/DATA_DELETION.md
 */
class DataDeletionTest extends TestCase
{
    use DatabaseTransactions;

    private const H = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
    private string $public;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        \Illuminate\Support\Facades\Cache::setDefaultDriver('array');
        // never touch the real public/images
        $this->public = sys_get_temp_dir() . '/cg_deltest_' . Str::random(8);
        mkdir($this->public . '/images', 0777, true);
        app()->usePublicPath($this->public);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->public));
        parent::tearDown();
    }

    // ── fixtures ────────────────────────────────────────────────────────────

    private function user(bool $admin = false): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Del', 'surname' => 'T' . Str::random(4), 'email' => 'del-' . Str::random(10) . '@example.test',
            'password' => bcrypt('secret123'), 'email_verified_at' => now(), 'birthday' => '1990-01-01',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($admin) {
            DB::table('user_role')->insert(['user_id' => $id, 'role_id' => DB::table('roles')->where('slug', 'admin')->value('id'),
                'created_at' => now(), 'updated_at' => now()]);
        }
        return User::find($id);
    }

    private function admin(): User
    {
        $admin = $this->user(true);
        Sanctum::actingAs($admin);
        return $admin;
    }

    private function locale(string $table, array $extra = []): int
    {
        return DB::table($table)->insertGetId($extra + ['created_at' => now(), 'updated_at' => now()]);
    }

    private function product(array $extra = []): int
    {
        return DB::table('products')->insertGetId($extra + [
            'url_title' => 'del-test-' . Str::random(6),
            'us_product_id' => $this->locale('locale_products', ['title' => 'Test rope', 'locale' => 'us']),
            'ka_product_id' => $this->locale('locale_products', ['title' => 'საცდელი თოკი', 'locale' => 'ka']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function option(int $product_id): int
    {
        return DB::table('product_options')->insertGetId(['product_id' => $product_id, 'name' => '60 m', 'price' => 100, 'currency' => '₾',
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function order_with_line(int $product_id, int $option_id, ?int $user_id = null): Order
    {
        $order_id = DB::table('orders')->insertGetId(['user_id' => $user_id, 'status' => 'delivered', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('order_products')->insert(OrderService::line_snapshot($product_id, $option_id) + [
            'order_id' => $order_id, 'product_id' => $product_id, 'product_option_id' => $option_id,
            'quantity' => 2, 'item_price' => 100, 'total_price' => 200, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return Order::find($order_id);
    }

    // ── shop: orders survive products ───────────────────────────────────────

    public function test_deleting_a_product_keeps_its_order_lines(): void
    {
        $this->admin();
        $product = $this->product();
        $option = $this->option($product);
        $order = $this->order_with_line($product, $option);

        $this->deleteJson('api/set_product/del_product/' . $product, [], self::H)->assertOk();

        $this->assertDatabaseMissing('products', ['id' => $product]);
        $this->assertDatabaseMissing('product_options', ['id' => $option]);
        $line = DB::table('order_products')->where('order_id', $order->id)->first();
        $this->assertNotNull($line, 'the order line must survive');
        $this->assertNull($line->product_id);
        $this->assertNull($line->product_option_id);

        // the order still reads right: title, option, money
        $items = OrderService::line_items($order);
        $this->assertCount(1, $items);
        $this->assertSame('Test rope', $items[0]['title']);
        $this->assertSame('60 m', $items[0]['option_name']);
        $this->assertSame(200.0, $items[0]['total_price']);
        $this->assertTrue($items[0]['product_deleted']);
        $this->assertSame('საცდელი თოკი', OrderService::line_items($order, 'ka')[0]['title']);
        $this->assertSame(200.0, OrderService::totals($order)['subtotal']);
    }

    public function test_deleting_an_option_keeps_order_lines_and_the_rest_of_the_product(): void
    {
        $this->admin();
        $product = $this->product();
        $option = $this->option($product);
        $other = $this->option($product);
        $order = $this->order_with_line($product, $option);

        $this->deleteJson('api/set_product/set_product_option/del_option/' . $option, [], self::H)->assertOk();

        $this->assertDatabaseMissing('product_options', ['id' => $option]);
        $this->assertDatabaseHas('product_options', ['id' => $other]);
        $this->assertDatabaseHas('products', ['id' => $product]);
        $this->assertSame('60 m', OrderService::line_items($order)[0]['option_name']);
    }

    public function test_deleting_a_brand_or_subcategory_keeps_the_products(): void
    {
        $this->admin();
        $brand = DB::table('product_brands')->insertGetId([
            'us_brand_id' => $this->locale('locale_brands'), 'ka_brand_id' => $this->locale('locale_brands'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $category = DB::table('product_categories')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
        $sub = DB::table('product_subcategories')->insertGetId(['category_id' => $category, 'created_at' => now(), 'updated_at' => now()]);
        $product = $this->product(['brand_id' => $brand, 'subcategory_id' => $sub]);

        $this->deleteJson('api/set_product/set_brand/del_brand/' . $brand, [], self::H)->assertOk();
        $this->assertDatabaseHas('products', ['id' => $product, 'brand_id' => null, 'subcategory_id' => $sub]);

        $this->deleteJson('api/set_product/set_product_category/set_subcategory/del_subcategory/' . $sub, [], self::H)->assertOk();
        $this->assertDatabaseHas('products', ['id' => $product, 'subcategory_id' => null]);
    }

    public function test_deleting_a_product_category_takes_its_subcategories_not_its_products(): void
    {
        $this->admin();
        $category = DB::table('product_categories')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
        $sub = DB::table('product_subcategories')->insertGetId(['category_id' => $category, 'created_at' => now(), 'updated_at' => now()]);
        $product = $this->product(['subcategory_id' => $sub]);

        $this->deleteJson('api/set_product/set_product_category/del_product_category/' . $category, [], self::H)->assertOk();

        $this->assertDatabaseMissing('product_subcategories', ['id' => $sub]);
        $this->assertDatabaseHas('products', ['id' => $product, 'subcategory_id' => null]);
    }

    public function test_a_warehouse_with_stock_is_not_deleted(): void
    {
        $this->admin();
        $full = DB::table('warehouses')->insertGetId(['name' => 'Full', 'created_at' => now(), 'updated_at' => now()]);
        $empty = DB::table('warehouses')->insertGetId(['name' => 'Empty', 'created_at' => now(), 'updated_at' => now()]);
        $option = $this->option($this->product());
        DB::table('warehouses_product_options')->insert(['warehouse_id' => $full, 'product_option_id' => $option, 'quantity' => 3]);
        DB::table('warehouses_product_options')->insert(['warehouse_id' => $empty, 'product_option_id' => $option, 'quantity' => 0]);

        $this->deleteJson('api/set_warehouse/del_warehouse/' . $full, [], self::H)->assertStatus(422);
        $this->assertDatabaseHas('warehouses_product_options', ['warehouse_id' => $full, 'quantity' => 3]);

        $this->deleteJson('api/set_warehouse/del_warehouse/' . $empty, [], self::H)->assertOk();
        $this->assertDatabaseMissing('warehouses', ['id' => $empty]);
    }

    // ── tours ───────────────────────────────────────────────────────────────

    public function test_deleting_a_tour_or_its_category_keeps_reservations_and_tours(): void
    {
        $this->admin();
        $category = DB::table('tour_categories')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
        $tour = DB::table('tours')->insertGetId([
            'url_title' => 'del-tour-' . Str::random(5), 'category_id' => $category,
            'us_tour_id' => $this->locale('locale_tours', ['title' => 'Kazbek climb', 'locale' => 'us']),
            'ka_tour_id' => $this->locale('locale_tours', ['title' => 'ყაზბეგზე ასვლა', 'locale' => 'ka']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $reservation = \App\Services\TourReservationService::create(['name' => 'Guest', 'email' => 'g-' . Str::random(6) . '@example.test'], $tour, null, true);
        $this->assertSame('Kazbek climb', $reservation->fresh()->tour_title);

        $this->deleteJson('api/set_tour/set_category/del_category/' . $category, [], self::H)->assertOk();
        $this->assertDatabaseHas('tours', ['id' => $tour, 'category_id' => null]);

        $this->deleteJson('api/set_tour/del_tour/' . $tour, [], self::H)->assertOk();
        $this->assertDatabaseMissing('tours', ['id' => $tour]);
        $this->assertDatabaseHas('tour_reservations', ['id' => $reservation->id, 'tour_id' => null, 'tour_title' => 'Kazbek climb']);

        $row = collect($this->getJson('api/set_tour/get_reservation/get_all_reservations', self::H)->assertOk()->json())->firstWhere('id', $reservation->id);
        $this->assertSame('Kazbek climb', $row['tour_title']);
        $this->getJson('api/set_tour/get_reservation/get_reservation/' . $reservation->id, self::H)->assertOk()
            ->assertJsonPath('tour', null)->assertJsonPath('tour_title', 'Kazbek climb');
    }

    // ── guide ───────────────────────────────────────────────────────────────

    private function article(array $extra = []): int
    {
        return DB::table('articles')->insertGetId($extra + [
            'url_title' => 'del-article-' . Str::random(6), 'category' => 'outdoor',
            'us_article_id' => $this->locale('locale_articles', ['title' => 'Crag']),
            'ka_article_id' => $this->locale('locale_articles', ['title' => 'კლდე']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_deleting_a_crag_takes_its_sectors_routes_comments_and_photos(): void
    {
        $this->admin();
        $climber = $this->user();
        $article = $this->article();
        $sector = DB::table('sectors')->insertGetId(['article_id' => $article, 'created_at' => now(), 'updated_at' => now()]);
        $route = DB::table('routes')->insertGetId(['sector_id' => $sector, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('sport_route_reviews')->insert(['route_id' => $route, 'user_id' => $climber->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('route_ascents')->insert(['route_id' => $route, 'user_id' => $climber->id, 'ascent_date' => '2026-05-01',
            'ascent_style' => 'redpoint', 'photo' => 'asc.webp', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('article_comments')->insert(['article_id' => $article, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('sector_images')->insert(['sector_id' => $sector, 'image' => 'topo.webp', 'created_at' => now(), 'updated_at' => now()]);
        @mkdir($this->public . '/images/route_ascents_img', 0777, true);
        @mkdir($this->public . '/images/sector_img', 0777, true);
        touch($this->public . '/images/route_ascents_img/asc.webp');
        touch($this->public . '/images/sector_img/topo.webp');

        $this->deleteJson('api/set_article/del_article/' . $article, [], self::H)->assertOk();

        $this->assertDatabaseMissing('articles', ['id' => $article]);
        $this->assertDatabaseMissing('sectors', ['id' => $sector]);
        $this->assertDatabaseMissing('routes', ['id' => $route]);
        $this->assertSame(0, DB::table('sport_route_reviews')->where('route_id', $route)->count());
        $this->assertSame(0, DB::table('article_comments')->where('article_id', $article)->count());
        $this->assertFileDoesNotExist($this->public . '/images/route_ascents_img/asc.webp');
        $this->assertFileDoesNotExist($this->public . '/images/sector_img/topo.webp');
        $this->assertDatabaseHas('users', ['id' => $climber->id]);
    }

    public function test_deleting_a_tech_tip_category_keeps_its_tech_tips(): void
    {
        $this->admin();
        $category = DB::table('tech_tip_categories')->insertGetId(['us_name' => 'Knots', 'ka_name' => 'კვანძები', 'created_at' => now(), 'updated_at' => now()]);
        $tip = $this->article(['category' => 'techtip', 'tech_tip_category_id' => $category]);

        $this->deleteJson('api/set_tech_tip_category/del_category/' . $category, [], self::H)->assertOk();

        $this->assertDatabaseHas('articles', ['id' => $tip, 'tech_tip_category_id' => null]);
    }

    // ── users ───────────────────────────────────────────────────────────────

    public function test_deleting_a_user_keeps_orders_payments_and_posts(): void
    {
        $this->admin();
        $buyer = $this->user();
        $product = $this->product();
        $order = $this->order_with_line($product, $this->option($product), $buyer->id);
        DB::table('orders_user')->insert(['order_id' => $order->id, 'user_id' => $buyer->id, 'created_at' => now(), 'updated_at' => now()]);
        $address = DB::table('user_adreses')->insertGetId(['user_id' => $buyer->id, 'region_id' => '1', 'city' => 'Tbilisi', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('orders')->where('id', $order->id)->update(['adres_id' => $address]);
        $group = DB::table('training_category_groups')->insertGetId(['slug' => 'del-' . Str::random(6), 'us_name' => 'G', 'created_at' => now(), 'updated_at' => now()]);
        $payment = DB::table('user_training_payments')->insertGetId(['user_id' => $buyer->id, 'category_group_id' => $group, 'period' => 'month',
            'amount' => 10, 'currency' => 'GEL', 'status' => 'paid', 'provider' => 'manual', 'starts_at' => now(), 'expires_at' => now()->addMonth(), 'created_at' => now(), 'updated_at' => now()]);
        $post = DB::table('posts')->insertGetId(['user_id' => $buyer->id, 'us_post_id' => $this->locale('locale_posts'),
            'ka_post_id' => $this->locale('locale_posts'), 'created_at' => now(), 'updated_at' => now()]);

        $this->deleteJson('api/set_user/del_user/' . $buyer->id, [], self::H)->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $buyer->id]);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'user_id' => null, 'adres_id' => $address]);
        $this->assertDatabaseHas('order_products', ['order_id' => $order->id]);
        $this->assertDatabaseMissing('orders_user', ['order_id' => $order->id]);
        $this->assertDatabaseHas('user_adreses', ['id' => $address, 'user_id' => null]);
        $this->assertDatabaseHas('user_training_payments', ['id' => $payment, 'user_id' => null]);
        $this->assertDatabaseHas('posts', ['id' => $post, 'user_id' => null]);
    }

    public function test_an_address_used_by_an_order_is_only_removed_from_the_list(): void
    {
        $buyer = $this->user();
        Sanctum::actingAs($buyer);
        $used = DB::table('user_adreses')->insertGetId(['user_id' => $buyer->id, 'region_id' => '1', 'created_at' => now(), 'updated_at' => now()]);
        $unused = DB::table('user_adreses')->insertGetId(['user_id' => $buyer->id, 'region_id' => '1', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('orders')->insert(['user_id' => $buyer->id, 'adres_id' => $used, 'created_at' => now(), 'updated_at' => now()]);

        $this->deleteJson('api/del_user_adreses/' . $used, [], self::H)->assertOk();
        $this->deleteJson('api/del_user_adreses/' . $unused, [], self::H)->assertOk();

        $this->assertDatabaseHas('user_adreses', ['id' => $used, 'user_id' => null]);
        $this->assertDatabaseMissing('user_adreses', ['id' => $unused]);
    }

    public function test_a_shipping_region_orders_were_sent_to_is_not_deleted(): void
    {
        $this->admin();
        $used = DB::table('shiped_regions')->insertGetId(['region' => 'Del used', 'shiping_price' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $free = DB::table('shiped_regions')->insertGetId(['region' => 'Del free', 'shiping_price' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $addr = DB::table('user_adreses')->insertGetId(['region_id' => $used, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('orders')->insert(['adres_id' => $addr, 'created_at' => now(), 'updated_at' => now()]);

        $this->deleteJson('api/set_shiped_region/del_region/' . $used, [], self::H)->assertStatus(422);
        $this->postJson('api/set_shiped_region/bulk_delete', ['ids' => [$used, $free]], self::H)->assertStatus(422);
        $this->assertDatabaseHas('shiped_regions', ['id' => $used]);
        $this->assertDatabaseHas('shiped_regions', ['id' => $free]);

        $this->deleteJson('api/set_shiped_region/del_region/' . $free, [], self::H)->assertOk();
        $this->assertDatabaseMissing('shiped_regions', ['id' => $free]);
    }

    public function test_an_address_whose_region_is_gone_is_not_shipped_for_free(): void
    {
        $buyer = $this->user();
        DB::table('users')->where('id', $buyer->id)->update(['phone_number' => '555000111', 'country' => 'Georgia', 'city' => 'Tbilisi']);
        $buyer->refresh();
        $addr = DB::table('user_adreses')->insertGetId(['user_id' => $buyer->id, 'region_id' => 999999, 'created_at' => now(), 'updated_at' => now()]);

        $quote = \App\Services\OrderPlacementService::quote_website($buyer, $addr, []);
        $this->assertContains('address_region_missing', array_column($quote['issues'], 'code'));
        $this->assertFalse($quote['can_place']);

        try {
            \App\Services\OrderPlacementService::place_website($buyer, $addr, [], 'deliverd payment');
            $this->fail('order placed without a shipping region');
        } catch (\App\Services\OrderPlacementException $e) {
            $this->assertSame('address_region_missing', $e->reason);
        }
    }

    public function test_deleting_a_service_or_local_business_removes_its_texts(): void
    {
        $this->admin();
        $s_us = $this->locale('locale_services', ['locale' => 'us', 'title' => 'Del service']);
        $s_ka = $this->locale('locale_services', ['locale' => 'ka', 'title' => 'Del service ka']);
        $service = DB::table('services')->insertGetId(['url_title' => 'del-s-' . Str::random(5), 'us_service_id' => $s_us, 'ka_service_id' => $s_ka, 'created_at' => now(), 'updated_at' => now()]);
        $b_us = $this->locale('locale_bisneses', ['locale' => 'us', 'title' => 'Del shop']);
        $b_ka = $this->locale('locale_bisneses', ['locale' => 'ka', 'title' => 'Del shop ka']);
        $bisnes = DB::table('suport_local_bisneses')->insertGetId(['url_title' => 'del-b-' . Str::random(5), 'us_bisnes_id' => $b_us, 'ka_bisnes_id' => $b_ka, 'created_at' => now(), 'updated_at' => now()]);

        $this->deleteJson('api/set_service/del_service/' . $service, [], self::H)->assertOk();
        $this->deleteJson('api/set_bisnes/del_local_bisnes/' . $bisnes, [], self::H)->assertOk();
        $this->deleteJson('api/set_bisnes/del_local_bisnes/' . $bisnes, [], self::H)->assertNotFound();

        $this->assertDatabaseMissing('services', ['id' => $service]);
        $this->assertSame(0, DB::table('locale_services')->whereIn('id', [$s_us, $s_ka])->count());
        $this->assertDatabaseMissing('suport_local_bisneses', ['id' => $bisnes]);
        $this->assertSame(0, DB::table('locale_bisneses')->whereIn('id', [$b_us, $b_ka])->count());
    }

    // ── files ───────────────────────────────────────────────────────────────

    public function test_delete_file_removes_every_copy_and_nothing_outside_its_folder(): void
    {
        $dir = $this->public . '/images/t_img/';
        mkdir($dir . 'origin_img', 0777, true);
        foreach (['a.webp', 'b.gif', 'origin_img/a.webp', 'origin_img/c.jpg', 'c.webp'] as $f) touch($dir . $f);
        touch($this->public . '/images/keep.webp');

        ImageControllService::delete_file('images/t_img/', 'a.webp');
        ImageControllService::delete_file('images/t_img/', 'b.gif');          // animated upload
        ImageControllService::delete_file('images/t_img/', 'c.jpg');          // legacy original + webp
        ImageControllService::delete_file('images/t_img/', '../keep.webp');   // reduced to its basename
        ImageControllService::delete_file('images/t_img/', 'https://lh3.googleusercontent.com/x.webp');
        ImageControllService::delete_file('images/t_img/', '');

        $this->assertFileDoesNotExist($dir . 'a.webp');
        $this->assertFileDoesNotExist($dir . 'origin_img/a.webp');
        $this->assertFileDoesNotExist($dir . 'b.gif');
        $this->assertFileDoesNotExist($dir . 'c.webp');
        $this->assertFileDoesNotExist($dir . 'origin_img/c.jpg');
        $this->assertFileExists($this->public . '/images/keep.webp');
        $this->assertDirectoryExists($dir . 'origin_img');
    }

    public function test_files_stay_when_the_delete_is_rolled_back(): void
    {
        mkdir($this->public . '/images/t_img', 0777, true);
        touch($this->public . '/images/t_img/x.webp');

        try {
            DB::transaction(function () {
                ImageControllService::delete_file('images/t_img/', 'x.webp');
                throw new \RuntimeException('boom');
            });
        } catch (\RuntimeException $e) {
        }
        $this->assertFileExists($this->public . '/images/t_img/x.webp');

        DB::transaction(fn () => ImageControllService::delete_file('images/t_img/', 'x.webp'));
        $this->assertFileDoesNotExist($this->public . '/images/t_img/x.webp');
    }
}
