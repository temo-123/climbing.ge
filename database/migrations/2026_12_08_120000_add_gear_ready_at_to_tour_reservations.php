<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// "Gear prepared" mark for reservations whose guest needs to rent gear: until it is set,
// the reservation counts in the "Gear to prepare" alert (admin home Tours card + left menu).
// docs/FUNCTIONS_DOCS/shop/tour_gear.md
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tour_reservations', function (Blueprint $table) {
            if (!Schema::hasColumn('tour_reservations', 'gear_ready_at')) {
                $table->timestamp('gear_ready_at')->nullable()->after('gear_rent');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tour_reservations', function (Blueprint $table) {
            if (Schema::hasColumn('tour_reservations', 'gear_ready_at')) {
                $table->dropColumn('gear_ready_at');
            }
        });
    }
};
