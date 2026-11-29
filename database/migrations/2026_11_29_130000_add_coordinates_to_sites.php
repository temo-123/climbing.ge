<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The site's general map (`sites.map`, the guidebook home "Climbing map of Georgia")
 * gets the same own geometry as articles / regions: main pin + map_features
 * (docs/FUNCTIONS_DOCS/guide/map_geometry.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            if (!Schema::hasColumn('sites', 'latitude')) {
                $table->decimal('latitude', 10, 7)->nullable()->after('map');
            }
            if (!Schema::hasColumn('sites', 'longitude')) {
                $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude']);
        });
    }
};
