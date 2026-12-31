<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Transfer from Tbilisi, per person, for the price rule's duration + group size
// (NULL = no price set, 0 = free). docs/FUNCTIONS_DOCS/shop/tour_price_calculator.md#transfer-price
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tour_prices', function (Blueprint $table) {
            if (!Schema::hasColumn('tour_prices', 'transfer_price')) {
                $table->decimal('transfer_price', 10, 2)->nullable()->after('price_type');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tour_prices', function (Blueprint $table) {
            if (Schema::hasColumn('tour_prices', 'transfer_price')) $table->dropColumn('transfer_price');
        });
    }
};
