<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Order lifecycle (OrderLifecycleService, docs/FUNCTIONS_DOCS/shop/order_lifecycle.md):
 * - order_products.released_warehouse_id: where a cancelled / failed order's stock went back to,
 *   so a late payment or a retry can take it again
 * - orders.sale_code_id: the one-time code the order used (given back when it is cancelled)
 * - orders.payment_url: the open payment page, returned again when the buyer comes back
 * Plus lookup indexes that were missing, and one stock row per warehouse + option.
 */
return new class extends Migration
{
    private const INDEXES = [
        'orders'            => ['user_id', 'tbc_pay_id'],
        'donations'         => ['tbc_pay_id'],
        'products'          => ['url_title'],
        'tours'             => ['url_title'],
        'events'            => ['url_title'],
        'tour_reservations' => ['email'],
        'map_features'      => ['mappable_id'],
    ];

    public function up(): void
    {
        if (!Schema::hasColumn('order_products', 'released_warehouse_id')) {
            Schema::table('order_products', function (Blueprint $table) {
                $table->unsignedBigInteger('released_warehouse_id')->nullable()->after('stock_warehouse_id');
            });
        }
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'sale_code_id')) $table->unsignedBigInteger('sale_code_id')->nullable()->after('discount');
            if (!Schema::hasColumn('orders', 'payment_url')) $table->text('payment_url')->nullable()->after('tbc_pay_status');
        });

        foreach (self::INDEXES as $name => $columns) {
            foreach ($columns as $column) {
                if ($this->has_index($name, $column)) continue;
                Schema::table($name, fn (Blueprint $table) => $table->index($column));
            }
        }

        // only when the data allows it: duplicates have to be merged by hand first
        $duplicates = DB::table('warehouses_product_options')->select('warehouse_id', 'product_option_id')
            ->groupBy('warehouse_id', 'product_option_id')->havingRaw('COUNT(*) > 1')->exists();
        if (!$duplicates && !Schema::hasIndex('warehouses_product_options', 'wpo_warehouse_option_unique')) {
            Schema::table('warehouses_product_options', fn (Blueprint $table) => $table->unique(['warehouse_id', 'product_option_id'], 'wpo_warehouse_option_unique'));
        }
    }

    public function down(): void
    {
        // the unique key may be the one MySQL uses for the warehouse_id foreign key → it stays
        foreach (self::INDEXES as $name => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasIndex($name, "{$name}_{$column}_index")) {
                    Schema::table($name, fn (Blueprint $table) => $table->dropIndex([$column]));
                }
            }
        }
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['sale_code_id', 'payment_url']));
        Schema::table('order_products', fn (Blueprint $table) => $table->dropColumn('released_warehouse_id'));
    }

    /** an index that starts with this column */
    private function has_index(string $table, string $column): bool
    {
        return collect(Schema::getIndexes($table))->contains(fn ($i) => ($i['columns'][0] ?? null) === $column);
    }
};
