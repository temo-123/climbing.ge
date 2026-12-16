<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Option combinations: how many of each component option one combination holds
 * (e.g. option A ×2 + option B ×10). Ordering one combination takes this many of
 * each component from the warehouse. Existing rows keep 1 (old behaviour).
 * Docs: docs/FUNCTIONS_DOCS/shop/option_combinations.md
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_option_combination_items', function (Blueprint $table) {
            $table->unsignedInteger('quantity')->default(1)->after('product_option_id');
        });
    }

    public function down(): void
    {
        Schema::table('product_option_combination_items', function (Blueprint $table) {
            $table->dropColumn('quantity');
        });
    }
};
