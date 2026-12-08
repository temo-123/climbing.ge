<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tour gear list + trip details asked in the reservation form.
 * docs/FUNCTIONS_DOCS/shop/tour_gear.md
 *
 * - tour_gears: shared gear catalogue (one item can be on many tours)
 * - tour_gear_relations: which gear a tour needs (CASCADE both ways: a link can't live alone)
 * - tour_reservations: climbing_experience (default first_time), gear_choice + gear_rent
 *   (what the guest needs to rent, names kept), transfer (tbilisi / self)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tour_gears')) {
            Schema::create('tour_gears', function (Blueprint $table) {
                $table->id();
                $table->string('us_name', 150);
                $table->string('ka_name', 150)->nullable();
                $table->string('us_description', 500)->nullable();
                $table->string('ka_description', 500)->nullable();
                // the guide / climbing.ge can rent it out to the guest
                $table->boolean('rentable')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('tour_gear_relations')) {
            Schema::create('tour_gear_relations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tour_id')->constrained('tours')->cascadeOnDelete();
                $table->foreignId('tour_gear_id')->constrained('tour_gears')->cascadeOnDelete();
                // must have (true) or recommended (false)
                $table->boolean('required')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
                $table->unique(['tour_id', 'tour_gear_id']);
            });
        }

        Schema::table('tour_reservations', function (Blueprint $table) {
            if (!Schema::hasColumn('tour_reservations', 'climbing_experience')) {
                $table->string('climbing_experience', 20)->nullable()->after('tour_language');
            }
            if (!Schema::hasColumn('tour_reservations', 'gear_choice')) {
                $table->string('gear_choice', 20)->nullable()->after('climbing_experience');
            }
            if (!Schema::hasColumn('tour_reservations', 'gear_rent')) {
                $table->json('gear_rent')->nullable()->after('gear_choice');
            }
            if (!Schema::hasColumn('tour_reservations', 'transfer')) {
                $table->string('transfer', 20)->nullable()->after('gear_rent');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tour_reservations', function (Blueprint $table) {
            foreach (['transfer', 'gear_rent', 'gear_choice', 'climbing_experience'] as $col) {
                if (Schema::hasColumn('tour_reservations', $col)) $table->dropColumn($col);
            }
        });
        Schema::dropIfExists('tour_gear_relations');
        Schema::dropIfExists('tour_gears');
    }
};
