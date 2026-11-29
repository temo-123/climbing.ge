<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Own map geometry (docs/FUNCTIONS_DOCS/guide/map_geometry.md):
 * - latitude / longitude = the record's main pin on articles, events, mounts, regions
 * - map_features = polymorphic points / lines / areas, imported from the Google
 *   embeds (`php artisan maps:import-google`) or drawn in the admin editor.
 * Coordinates are [lat, lng] everywhere (Leaflet order).
 */
return new class extends Migration
{
    const TABLES = ['articles', 'events', 'mounts', 'regions'];

    public function up(): void
    {
        foreach (self::TABLES as $t) {
            Schema::table($t, function (Blueprint $table) use ($t) {
                if (!Schema::hasColumn($t, 'latitude')) {
                    $table->decimal('latitude', 10, 7)->nullable()->after('map');
                }
                if (!Schema::hasColumn($t, 'longitude')) {
                    $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
                }
            });
        }

        Schema::create('map_features', function (Blueprint $table) {
            $table->id();
            $table->string('mappable_type');
            $table->unsignedBigInteger('mappable_id');
            $table->enum('kind', ['point', 'line', 'area']);
            // crag, sector, parking, bus_stop, approach, camp, water, hut, viewpoint, danger, other
            $table->string('type', 30)->nullable();
            $table->string('title', 255)->nullable();
            $table->string('ka_title', 255)->nullable();
            $table->text('note')->nullable();
            // [[lat, lng], …] — 1 pair point, ≥ 2 line, ≥ 3 area (open ring)
            $table->json('coords');
            $table->string('color', 7)->nullable();
            $table->foreignId('link_article_id')->nullable()->constrained('articles')->nullOnDelete();
            $table->unsignedInteger('sort')->default(0);
            // manual / google_kml / google_pb — a re-import replaces only non-manual rows
            $table->string('source', 20)->default('manual');
            $table->timestamps();

            $table->index(['mappable_type', 'mappable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('map_features');
        foreach (self::TABLES as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->dropColumn(['latitude', 'longitude']);
            });
        }
    }
};
