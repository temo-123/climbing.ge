<?php

/**
 * Test data for the browser tests: php fixtures.php seed | verify <email> | order <id> | cleanup
 *
 * A browser test can't run inside a rolled-back transaction, so everything it creates
 * carries the tag below and cleanup deletes only rows with that tag:
 * users e2e-…@example.test (+ their orders, addresses, cart), product e2e-…, region "E2E …".
 */

use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__ . '/../../../vendor/autoload.php';
$app = require __DIR__ . '/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (!$app->environment('local')) {
    fwrite(STDERR, "E2E fixtures only run with APP_ENV=local.\n");
    exit(1);
}

const TAG = 'e2e-';
const EMAIL = 'e2e-%@example.test';
const REGION = 'E2E %';

function cleanup(): array
{
    return DB::transaction(function () {
        $users = User::where('email', 'like', EMAIL)->get();
        $ids = $users->pluck('id');

        // Orders are company records and normally stay; these were placed by a test buyer.
        $orders = DB::table('orders')->whereIn('user_id', $ids)->delete();
        foreach ($users as $user) {
            DB::table('user_notifications')->where('user_id', $user->id)->delete();
            DB::table('user_role')->where('user_id', $user->id)->delete();
            AccountDeletionService::delete($user);
        }

        // product → options → stock / cart lines go with the CASCADE keys
        $products = DB::table('products')->where('url_title', 'like', TAG . '%')->get(['id', 'us_product_id', 'ka_product_id']);
        DB::table('products')->whereIn('id', $products->pluck('id'))->delete();
        DB::table('locale_products')->whereIn('id', $products->pluck('us_product_id')->merge($products->pluck('ka_product_id'))->filter())->delete();
        $regions = DB::table('shiped_regions')->where('region', 'like', REGION)->delete();

        return ['users' => $users->count(), 'orders' => $orders, 'products' => $products->count(), 'regions' => $regions];
    });
}

function seed(): array
{
    $now = ['created_at' => now(), 'updated_at' => now()];
    $tag = TAG . Str::lower(Str::random(8));

    $us = DB::table('locale_products')->insertGetId(['locale' => 'us', 'title' => "E2E rope $tag"] + $now);
    $ka = DB::table('locale_products')->insertGetId(['locale' => 'ka', 'title' => "E2E თოკი $tag"] + $now);
    $product = DB::table('products')->insertGetId([
        'url_title' => $tag, 'published' => 1, 'sale_type' => 'online_order', 'us_product_id' => $us, 'ka_product_id' => $ka,
    ] + $now);
    $option = DB::table('product_options')->insertGetId([
        'name' => "Option $tag", 'price' => 100, 'discount' => 0, 'currency' => '₾', 'product_id' => $product,
    ] + $now);
    $warehouse = DB::table('warehouses')->where('general', 1)->value('id');
    if (!$warehouse) throw new RuntimeException('The local database has no general warehouse.');
    DB::table('warehouses_product_options')->insert(['warehouse_id' => $warehouse, 'product_option_id' => $option, 'quantity' => 10] + $now);

    $region = "E2E region $tag";
    DB::table('shiped_regions')->insert(['region' => $region, 'shiping_price' => 10, 'ship_min_price' => null, 'free_shiping_price_after' => null] + $now);

    // an existing crag that has different English and Georgian titles
    $crag = DB::table('articles as a')
        ->join('locale_articles as us', 'us.id', '=', 'a.us_article_id')
        ->join('locale_articles as ka', 'ka.id', '=', 'a.ka_article_id')
        ->where('a.category', 'outdoor')->where('a.published', 1)
        ->whereNotNull('us.title')->whereNotNull('ka.title')->whereColumn('us.title', '!=', 'ka.title')
        ->orderBy('a.id')->first(['a.url_title as slug', 'us.title as title_us', 'ka.title as title_ka']);
    if (!$crag) throw new RuntimeException('The local database has no published crag with both languages.');

    return [
        'product' => ['slug' => $tag, 'title' => "E2E rope $tag", 'option' => "Option $tag", 'option_id' => $option],
        'region' => $region,
        'crag' => $crag,
    ];
}

/** Only test accounts: any other e-mail is refused. */
function test_user(string $email): User
{
    return User::where('email', 'like', EMAIL)->where('email', $email)->firstOrFail();
}

$arg = $argv[2] ?? '';
$result = match ($argv[1] ?? '') {
    'seed' => (function () { cleanup(); return seed(); })(),
    'cleanup' => cleanup(),
    'verify' => (function () use ($arg) {
        $user = test_user($arg);
        $user->forceFill(['email_verified_at' => now()])->save();
        return ['verified' => $user->email];
    })(),
    // what the database says about an order (test buyers only)
    'order' => (function () use ($arg) {
        $order = DB::table('orders')->where('id', (int) $arg)
            ->whereIn('user_id', User::where('email', 'like', EMAIL)->pluck('id'))->first();
        if (!$order) throw new RuntimeException("No test order $arg.");
        $line = DB::table('order_products')->where('order_id', $order->id)->first();
        return [
            'payment' => $order->payment, 'status' => $order->status, 'confirm' => (int) $order->confirm,
            'option_id' => $line->product_option_id, 'quantity' => (int) $line->quantity,
            'stock_left' => (int) DB::table('warehouses_product_options')->where('product_option_id', $line->product_option_id)->sum('quantity'),
        ];
    })(),
    default => throw new InvalidArgumentException('seed | verify <email> | order <id> | cleanup'),
};

echo json_encode($result, JSON_UNESCAPED_UNICODE), "\n";
