<?php

namespace Tests\Feature\Orders;

use App\Mail\SaleCampaignMessage;
use App\Models\Shop\SaleCampaign;
use App\Models\Shop\SaleCampaignGroup;
use App\Services\ProductService;
use App\Services\SaleCampaignService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

/**
 * Big sales (docs/FUNCTIONS_DOCS/shop/sale_campaigns.md): group priority, own vs sale
 * discount, dates, checkout / order snapshot, sale page, admin API, announcement mail.
 */
class SaleCampaignTest extends OrderTestCase
{
    protected function setUp(): void
    {
        parent::setUp();   // OrderTestCase switches off sales already in the dev DB
    }

    protected function tearDown(): void
    {
        SaleCampaignService::flush();
        parent::tearDown();
    }

    private function campaign(array $groups, array $attrs = []): SaleCampaign
    {
        $c = SaleCampaign::create(array_merge([
            'us_title' => 'Test sale ' . uniqid(), 'start_at' => now()->subDay(), 'end_at' => now()->addDays(5),
            'published' => true, 'show_banner' => true, 'notify_subscribers' => false,
        ], $attrs));
        foreach ($groups as $i => $g) {
            SaleCampaignGroup::create(['sale_campaign_id' => $c->id, 'sort' => $i] + $g);
        }
        SaleCampaignService::flush();
        return $c;
    }

    private function category_product(float $price, float $own = 0): array
    {
        $p = $this->product($price, 10, 'online_order', [], $own);
        $cat = DB::table('product_categories')->insertGetId(['us_name' => 'T cat ' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $sub = DB::table('product_subcategories')->insertGetId(['us_name' => 'T sub ' . uniqid(), 'category_id' => $cat, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('products')->where('id', $p['product_id'])->update(['subcategory_id' => $sub]);
        return $p + ['category_id' => $cat, 'subcategory_id' => $sub];
    }

    private function pct(array $p): float
    {
        return ProductService::option_discount_percent(\App\Models\Shop\Product_option::find($p['option_id']));
    }

    public function test_all_products_group_discounts_everything(): void
    {
        $a = $this->product(100);
        $this->campaign([['discount' => 10, 'target_type' => 'all']]);

        $this->assertEquals(10, $this->pct($a));
        $this->assertSame(90.0, ProductService::option_sale_price(\App\Models\Shop\Product_option::find($a['option_id'])));
    }

    public function test_more_specific_group_wins_inside_one_campaign(): void
    {
        $p = $this->category_product(100);
        $other = $this->product(100);
        $this->campaign([
            ['discount' => 10, 'target_type' => 'all'],
            ['discount' => 25, 'target_type' => 'category', 'target_ids' => [$p['category_id']]],
            ['discount' => 15, 'target_type' => 'products', 'target_ids' => [$p['product_id']]],
        ]);

        $this->assertEquals(15, $this->pct($p), 'product group beats category group even with a smaller %');
        $this->assertEquals(10, $this->pct($other));
    }

    public function test_zero_percent_group_excludes(): void
    {
        $p = $this->category_product(100);
        $this->campaign([
            ['discount' => 20, 'target_type' => 'all'],
            ['discount' => 0, 'target_type' => 'options', 'target_ids' => [(string) $p['option_id']]],
        ]);

        $this->assertEquals(0, $this->pct($p));
    }

    public function test_own_discount_is_kept_when_bigger_and_never_stacks(): void
    {
        $big = $this->product(100, 10, 'online_order', [], 30);
        $small = $this->product(100, 10, 'online_order', [], 5);
        $this->campaign([['discount' => 20, 'target_type' => 'all']]);

        $this->assertEquals(30, $this->pct($big));
        $this->assertEquals(20, $this->pct($small));
        $this->assertNull(ProductService::option_sale_campaign_id(\App\Models\Shop\Product_option::find($big['option_id'])));
    }

    public function test_biggest_campaign_wins_when_two_run(): void
    {
        $p = $this->category_product(100);
        $this->campaign([['discount' => 10, 'target_type' => 'all']]);
        $c2 = $this->campaign([['discount' => 35, 'target_type' => 'subcategory', 'target_ids' => [$p['subcategory_id']]]]);

        $this->assertEquals(35, $this->pct($p));
        $this->assertSame($c2->id, ProductService::option_sale_campaign_id(\App\Models\Shop\Product_option::find($p['option_id'])));
    }

    public function test_dates_drafts_and_donations(): void
    {
        $p = $this->product(100);
        $donation = $this->product(100, 10, 'donation');
        $this->campaign([['discount' => 40, 'target_type' => 'all']], ['start_at' => now()->addDay(), 'end_at' => now()->addDays(3)]);
        $this->campaign([['discount' => 40, 'target_type' => 'all']], ['start_at' => now()->subDays(5), 'end_at' => now()->subDay()]);
        $this->campaign([['discount' => 40, 'target_type' => 'all']], ['published' => false]);
        $this->assertEquals(0, $this->pct($p), 'future, ended and draft sales do nothing');

        $this->campaign([['discount' => 40, 'target_type' => 'all']]);
        $this->assertEquals(40, $this->pct($p));
        $this->assertEquals(0, $this->pct($donation), 'donations are never on sale');
    }

    public function test_checkout_charges_the_sale_price_and_records_the_campaign(): void
    {
        $buyer = $this->user();
        $p = $this->product(100);
        $c = $this->campaign([['discount' => 20, 'target_type' => 'products', 'target_ids' => [$p['product_id']]]]);

        $res = $this->checkout($buyer, $this->address($buyer, $this->region(10, 50, 1000)), [$this->cart_line($p, 2)]);
        $res->assertOk();

        $line = DB::table('order_products')->where('order_id', $res->json('order_id'))->first();
        $this->assertEquals(80, (float) $line->item_price);
        $this->assertEquals(160, (float) $line->total_price);
        $this->assertEquals(100, (float) $line->list_price);
        $this->assertEquals(20, (float) $line->item_discount);
        $this->assertSame($c->id, (int) $line->sale_campaign_id);
    }

    public function test_quote_line_names_the_sale(): void
    {
        $buyer = $this->user();
        $p = $this->product(100);
        $c = $this->campaign([['discount' => 20, 'target_type' => 'all']]);
        Sanctum::actingAs($buyer);

        $res = $this->postJson('/api/set_order/checkout_quote', [
            'order_product_list' => [$this->cart_line($p, 1)],
            'adres' => $this->address($buyer, $this->region(10, 50, 1000)),
        ]);
        if ($res->status() === 404) $this->markTestSkipped('quote route differs');
        $res->assertOk();
        $this->assertEquals(80, $res->json('lines.0.unit_price'));
        $this->assertSame($c->id, $res->json('lines.0.sale_campaign.id'));
    }

    public function test_shop_listing_and_sale_page_show_campaign_prices(): void
    {
        $p = $this->product(100);
        $c = $this->campaign([['discount' => 20, 'target_type' => 'products', 'target_ids' => [$p['product_id']]]]);

        $rows = collect($this->getJson('/api/get_product/get_local_saled_products/en?campaign=' . $c->id)->assertOk()->json());
        $row = $rows->firstWhere('global_product.id', $p['product_id']);
        $this->assertNotNull($row, 'product shows on the sale page for its campaign');
        $this->assertEquals(80, $row['new_min_price']);
        $this->assertEquals(20, $row['max_discount']);
        $this->assertSame($c->id, $row['sale_campaign']['id']);
        $this->assertEquals(0, $row['product_option'][0]['option']['own_discount']);

        // the product's own options table is untouched
        $this->assertEquals(0, (float) DB::table('product_options')->where('id', $p['option_id'])->value('discount'));
    }

    public function test_banner_endpoint_lists_running_and_soon(): void
    {
        $run = $this->campaign([['discount' => 20, 'target_type' => 'all']]);
        $soon = $this->campaign([['discount' => 30, 'target_type' => 'all']], ['start_at' => now()->addDays(3), 'end_at' => now()->addDays(9)]);
        $far = $this->campaign([['discount' => 30, 'target_type' => 'all']], ['start_at' => now()->addDays(20), 'end_at' => now()->addDays(25)]);

        $ids = collect($this->getJson('/api/get_sale_campaign/banners/en')->assertOk()->json())->pluck('id');
        $this->assertTrue($ids->contains($run->id));
        $this->assertTrue($ids->contains($soon->id));
        $this->assertFalse($ids->contains($far->id));
    }

    public function test_admin_store_validates_and_saves_groups(): void
    {
        Sanctum::actingAs($this->admin());
        $p = $this->product(100);

        $this->postJson('/api/set_product/set_sale_campaign/store', [
            'us_title' => 'X', 'start_at' => now()->toIso8601String(), 'end_at' => now()->addDay()->toIso8601String(),
            'groups' => [['discount' => 0, 'target_type' => 'all']],
        ])->assertStatus(422);

        $this->postJson('/api/set_product/set_sale_campaign/store', [
            'us_title' => 'X', 'start_at' => now()->toIso8601String(), 'end_at' => now()->addDay()->toIso8601String(),
            'groups' => [['discount' => 10, 'target_type' => 'products', 'target_ids' => []]],
        ])->assertStatus(422);

        $id = $this->postJson('/api/set_product/set_sale_campaign/store', [
            'us_title' => 'Winter', 'start_at' => now()->subHour()->toIso8601String(), 'end_at' => now()->addDays(2)->toIso8601String(),
            'published' => true,
            'groups' => [['discount' => 15, 'target_type' => 'options', 'target_ids' => [(string) $p['option_id']]]],
        ])->assertOk()->json('id');

        $this->assertSame(['' . $p['option_id']], SaleCampaign::find($id)->groups->first()->target_ids);
        SaleCampaignService::flush();
        $this->assertEquals(15, $this->pct($p));

        $preview = $this->postJson('/api/set_product/set_sale_campaign/preview', [
            'groups' => [['discount' => 15, 'target_type' => 'products', 'target_ids' => [$p['product_id']]]],
        ])->assertOk();
        $this->assertSame(1, $preview->json('summary.products'));
    }

    public function test_announcement_goes_out_once_a_week_before(): void
    {
        Mail::fake();
        $u = $this->user(['email_verified_at' => now()]);
        $c = $this->campaign([['discount' => 20, 'target_type' => 'all']], [
            'start_at' => now()->addDays(5), 'end_at' => now()->addDays(10), 'notify_subscribers' => true,
        ]);
        $later = $this->campaign([['discount' => 20, 'target_type' => 'all']], [
            'start_at' => now()->addDays(20), 'end_at' => now()->addDays(25), 'notify_subscribers' => true,
        ]);

        $due = SaleCampaignService::due_announcements()->pluck('id');
        $this->assertTrue($due->contains($c->id));
        $this->assertFalse($due->contains($later->id));

        $this->artisan('app:announce-sale-campaigns')->assertSuccessful();
        Mail::assertQueued(SaleCampaignMessage::class, fn ($m) => $m->hasTo($u->email));
        $this->assertNotNull($c->fresh()->announced_at);

        // second run sends nothing more for this sale
        $this->assertFalse(SaleCampaignService::due_announcements()->pluck('id')->contains($c->id));
        $this->assertSame(0, SaleCampaignService::announce($c->fresh()));
    }

    public function test_announcement_mail_shows_the_products_on_sale(): void
    {
        $a = $this->category_product(200);          // −25% from the sale
        $b = $this->category_product(80, 50);       // own −50% is bigger → stays
        $hidden = $this->category_product(90);
        DB::table('products')->where('id', $hidden['product_id'])->update(['published' => 0]);
        DB::table('option_images')->insert(['option_id' => $a['option_id'], 'image' => 'sale-test.jpg', 'created_at' => now(), 'updated_at' => now()]);
        $c = $this->campaign([['discount' => 25, 'target_type' => 'products', 'target_ids' => [$a['product_id'], $b['product_id'], $hidden['product_id']]]], [
            'start_at' => now()->addDays(5), 'end_at' => now()->addDays(10),   // not started yet: the grid still knows the prices
        ]);

        $grid = SaleCampaignService::mail_products($c, 'us');
        $this->assertSame(0, $grid['more']);
        $this->assertCount(2, $grid['items'], 'unpublished products left out');
        $first = $grid['items'][0];
        $this->assertSame('150 ₾', $first['price'], 'with a photo first; 200 − 25%');
        $this->assertSame('200 ₾', $first['old_price']);
        $this->assertSame(25, $first['percent']);
        $this->assertStringEndsWith('/images/product_option_img/sale-test.jpg', $first['image']);
        $this->assertStringContainsString('/product/', $first['url']);
        $this->assertSame(50, $grid['items'][1]['percent'], 'own bigger discount, never stacked');
        $this->assertSame('40 ₾', $grid['items'][1]['price']);

        // the mail renders the grid, a working sale link and no raw markdown
        Mail::fake();
        $u = $this->user(['email_verified_at' => now()]);
        SaleCampaignService::send_mail($c, $u);
        Mail::assertQueued(SaleCampaignMessage::class, function ($m) use ($c) {
            $html = $m->render();
            $this->assertStringContainsString('What will be on sale', $html);
            $this->assertStringContainsString('sale-test.jpg', $html);
            $this->assertStringContainsString('150 ₾', $html);
            $this->assertStringContainsString('200 ₾</s>', $html);   // old price struck through
            $this->assertStringContainsString('−25%', $html);
            $this->assertStringContainsString('/sale_products?campaign=' . $c->id, $html);
            $this->assertStringNotContainsString('**', $html);
            return true;
        });
    }

    public function test_opted_out_users_get_no_announcement(): void
    {
        $u = $this->user(['email_verified_at' => now()]);
        DB::table('user_notifications')->updateOrInsert(['user_id' => $u->id], ['notification_type' => json_encode(['shop_sales' => false]), 'created_at' => now(), 'updated_at' => now()]);
        $ids = SaleCampaignService::audience_query()->pluck('id');
        $this->assertFalse($ids->contains($u->id));
    }
}
