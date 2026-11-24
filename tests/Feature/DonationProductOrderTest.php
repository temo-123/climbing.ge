<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OrderPlacementService;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Donation products: made-to-order stock rules + donation details after checkout.
 * docs/FUNCTIONS_DOCS/shop/donation_products.md
 */
class DonationProductOrderTest extends TestCase
{
    use DatabaseTransactions;

    private const H = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::setDefaultDriver('array');
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    }

    private function user(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Don', 'surname' => 'T' . Str::random(4), 'email' => 'don-' . Str::random(10) . '@example.test',
            'password' => bcrypt('secret'), 'email_verified_at' => now(), 'birthday' => '1990-01-01',
            'phone_number' => '+995 599 123456', 'country' => 'Georgia', 'city' => 'Tbilisi',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return User::find($id);
    }

    /** a published product of $sale_type with one option and no stock anywhere */
    private function product(string $sale_type): array
    {
        $locale = DB::table('products')->whereNotNull('us_product_id')->whereNotNull('ka_product_id')->first(['us_product_id', 'ka_product_id']);
        $pid = DB::table('products')->insertGetId(['url_title' => 'don_test_' . Str::random(6), 'published' => 1, 'sale_type' => $sale_type,
            'us_product_id' => $locale->us_product_id, 'ka_product_id' => $locale->ka_product_id, 'created_at' => now(), 'updated_at' => now()]);
        $oid = DB::table('product_options')->insertGetId(['product_id' => $pid, 'name' => 'one', 'price' => 50, 'created_at' => now(), 'updated_at' => now()]);
        return [$pid, $oid];
    }

    private function order_with(User $user, int $product_id, int $option_id): int
    {
        $order_id = DB::table('orders')->insertGetId(['user_id' => $user->id, 'status' => 'pending', 'confirm' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('order_products')->insert(['order_id' => $order_id, 'product_id' => $product_id, 'product_option_id' => $option_id, 'quantity' => 1, 'total_price' => 50, 'item_price' => 50, 'created_at' => now(), 'updated_at' => now()]);
        return $order_id;
    }

    public function test_donation_products_are_made_to_order(): void
    {
        $this->assertTrue(ProductService::is_made_to_order('donation'));
        $this->assertTrue(ProductService::is_made_to_order('produced_by_order'));
        $this->assertFalse(ProductService::is_made_to_order('online_order'));

        [$pid, $oid] = $this->product('donation');
        $quote = OrderPlacementService::quote_website($this->user(), null, [['product_id' => $pid, 'product_option_id' => $oid, 'quantity' => 3]]);

        $line = $quote['lines'][0];
        $this->assertTrue($line['made_to_order']);
        $this->assertTrue($line['stock_ok']);           // no stock, still orderable
        $this->assertNull($line['available']);
        $this->assertNotContains('out_of_stock', array_column($quote['issues'], 'code'));
        $this->assertTrue($quote['made_to_order']);     // made-to-order delivery time

        [$pid2, $oid2] = $this->product('online_order');
        $quote2 = OrderPlacementService::quote_website($this->user(), null, [['product_id' => $pid2, 'product_option_id' => $oid2, 'quantity' => 1]]);
        $this->assertContains('out_of_stock', array_column($quote2['issues'], 'code'));
    }

    public function test_buyer_saves_donation_details_and_admin_sees_them(): void
    {
        $buyer = $this->user();
        [$pid, $oid] = $this->product('donation');
        $order_id = $this->order_with($buyer, $pid, $oid);

        Sanctum::actingAs($buyer);
        $this->getJson("api/get_order/my_donation_info/$order_id", self::H)->assertOk()
            ->assertJsonPath('has_donation', true)->assertJsonPath('info', null);

        $this->postJson("api/set_order/donation_info/$order_id", [
            'display_name' => 'Nino B.', 'dedication' => 'For the crag', 'message' => 'Keep going', 'wants_receipt' => true,
        ], self::H)->assertOk()->assertJsonPath('info.display_name', 'Nino B.');

        // anonymous drops the name
        $this->postJson("api/set_order/donation_info/$order_id", ['is_anonymous' => true, 'display_name' => 'x'], self::H)
            ->assertOk()->assertJsonPath('info.display_name', null)->assertJsonPath('info.is_anonymous', true);
        $this->assertSame(1, DB::table('order_donation_infos')->where('order_id', $order_id)->count());

        // someone else's order → 404
        Sanctum::actingAs($this->user());
        $this->postJson("api/set_order/donation_info/$order_id", ['message' => 'hi'], self::H)->assertStatus(404);

        // admin list + order details
        $admin = User::whereHas('role', fn ($q) => $q->where('slug', 'admin'))->first();
        $this->assertNotNull($admin, 'needs an admin user in the dev DB');
        Sanctum::actingAs($admin);
        $row = collect($this->getJson('api/get_order/get_donation_infos', self::H)->assertOk()->json())->firstWhere('order_id', $order_id);
        $this->assertTrue($row['has_info']);
        $this->assertTrue($row['is_anonymous']);
        $this->assertSame(50.0, (float) $row['donation_total']);

        $this->getJson("api/get_order/get_order_detals/$order_id", self::H)->assertOk()
            ->assertJsonPath('has_donation', true)->assertJsonPath('donation_info.is_anonymous', true);
    }

    public function test_order_without_donation_products_refuses_details(): void
    {
        $buyer = $this->user();
        [$pid, $oid] = $this->product('online_order');
        $order_id = $this->order_with($buyer, $pid, $oid);

        Sanctum::actingAs($buyer);
        $this->getJson("api/get_order/my_donation_info/$order_id", self::H)->assertOk()->assertJsonPath('has_donation', false);
        $this->postJson("api/set_order/donation_info/$order_id", ['message' => 'hi'], self::H)
            ->assertStatus(422)->assertJsonPath('code', 'no_donation');
    }

    public function test_non_admin_cannot_list_donations(): void
    {
        Sanctum::actingAs($this->user());
        $this->getJson('api/get_order/get_donation_infos', self::H)->assertStatus(403);
    }
}
