<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Site global data: one map embed per service, shown on that service's
 * "About us" page (guide, shop, blog, summit, films). The old `map` column
 * stays as it is. The unused `ad` block is removed.
 */
return new class extends Migration
{
    const MAPS = ['guide_map', 'shop_map', 'blog_map', 'summit_map', 'films_map'];

    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            foreach (self::MAPS as $col) {
                if (!Schema::hasColumn('sites', $col)) {
                    $table->text($col)->nullable();
                }
            }
        });

        if (Schema::hasColumn('sites', 'ad')) {
            Schema::table('sites', function (Blueprint $table) {
                $table->dropColumn('ad');
            });
        }
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            foreach (self::MAPS as $col) {
                if (Schema::hasColumn('sites', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        if (!Schema::hasColumn('sites', 'ad')) {
            Schema::table('sites', function (Blueprint $table) {
                $table->text('ad')->nullable()->after('map');
            });
        }
    }
};
