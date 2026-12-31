<?php

/**
 * One-time discount codes for the browser tests:
 * php sale_code.php create | use <code> | orders <email> | cleanup <code>
 * Only touches codes tagged E2E- and reads only test buyers (e2e-…@example.test).
 */

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__ . '/../../../vendor/autoload.php';
$app = require __DIR__ . '/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (!$app->environment('local')) {
    fwrite(STDERR, "E2E fixtures only run with APP_ENV=local.\n");
    exit(1);
}

$arg = $argv[2] ?? '';
$codes = fn () => DB::table('sale_codes')->where('code', 'like', 'E2E-%')->where('code', $arg);

$result = match ($argv[1] ?? '') {
    'create' => (function () {
        $code = 'E2E-' . Str::upper(Str::random(8));
        DB::table('sale_codes')->insert(['code' => $code, 'one_time_code' => 1, 'discount' => 20, 'created_at' => now(), 'updated_at' => now()]);
        return ['code' => $code];
    })(),
    // another buyer was faster
    'use' => ['used' => $codes()->update(['used_at' => now()])],
    'orders' => DB::table('orders')->join('users', 'users.id', '=', 'orders.user_id')
        ->where('users.email', 'like', 'e2e-%@example.test')->where('users.email', $arg)
        ->get(['orders.id', 'orders.discount', 'orders.sale_code_id'])
        ->map(fn ($o) => ['id' => $o->id, 'discount' => (float) $o->discount, 'has_code' => $o->sale_code_id !== null])->all(),
    'cleanup' => ['deleted' => $codes()->delete()],
    default => throw new InvalidArgumentException('create | use <code> | orders <email> | cleanup <code>'),
};

echo json_encode($result, JSON_UNESCAPED_UNICODE), "\n";
