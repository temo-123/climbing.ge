<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Selling product option combinations (product_option_combinations): a cart row and an
 * order line are now EITHER a product option OR a combination.
 *  - carts.option_id becomes nullable, carts.combination_id added (cascade: a deleted
 *    combination leaves the cart)
 *  - order_products.combination_id (null on delete: the line keeps its snapshotted
 *    price) + combination_options: the component option ids whose stock was taken,
 *    so release_stock() gives back exactly those even if the combination is edited later
 * Docs: docs/FUNCTIONS_DOCS/shop/option_combinations.md
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('carts', function (Blueprint $table) {
            $table->unsignedBigInteger('option_id')->nullable()->change();
            $table->unsignedBigInteger('combination_id')->nullable()->after('option_id');
            $table->foreign('combination_id')->references('id')->on('product_option_combinations')->cascadeOnDelete();
        });

        Schema::table('order_products', function (Blueprint $table) {
            $table->unsignedBigInteger('combination_id')->nullable()->after('product_option_id');
            $table->json('combination_options')->nullable()->after('combination_id');
            $table->foreign('combination_id')->references('id')->on('product_option_combinations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('order_products', function (Blueprint $table) {
            $table->dropForeign(['combination_id']);
            $table->dropColumn(['combination_id', 'combination_options']);
        });

        Schema::table('carts', function (Blueprint $table) {
            $table->dropForeign(['combination_id']);
            $table->dropColumn('combination_id');
            // option_id stays nullable: combination rows would break NOT NULL
        });
    }
};
