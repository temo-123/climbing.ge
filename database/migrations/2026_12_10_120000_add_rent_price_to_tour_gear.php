<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Tour gear rent price: tour_gears.rent_price (per person per day, NULL = free / included)
// and the gear cost of a reservation (tour_reservations.gear_price_total, kept apart from
// the tour price). docs/FUNCTIONS_DOCS/shop/tour_gear.md#gear-prices
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tour_gears', function (Blueprint $table) {
            if (!Schema::hasColumn('tour_gears', 'rent_price')) {
                $table->decimal('rent_price', 10, 2)->nullable()->after('rentable');
            }
        });
        Schema::table('tour_reservations', function (Blueprint $table) {
            if (!Schema::hasColumn('tour_reservations', 'gear_price_total')) {
                $table->decimal('gear_price_total', 10, 2)->nullable()->after('gear_rent');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tour_reservations', function (Blueprint $table) {
            if (Schema::hasColumn('tour_reservations', 'gear_price_total')) $table->dropColumn('gear_price_total');
        });
        Schema::table('tour_gears', function (Blueprint $table) {
            if (Schema::hasColumn('tour_gears', 'rent_price')) $table->dropColumn('rent_price');
        });
    }
};
