<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A training plan can belong to a paid category (Pro / Elite…), like a training:
 * NULL = free. RESTRICT like trainings.category_group_id — a category in use can't
 * be deleted, so a paid plan never silently becomes free.
 * docs/FUNCTIONS_DOCS/training/paid_categories.md
 *
 * Adds a nullable column only — no existing row changes (all plans stay free).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('training_plans', 'category_group_id')) return;

        Schema::table('training_plans', function (Blueprint $table) {
            $table->foreignId('category_group_id')->nullable()->after('slug')
                ->constrained('training_category_groups')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('training_plans', 'category_group_id')) return;

        Schema::table('training_plans', function (Blueprint $table) {
            $table->dropForeign(['category_group_id']);
            $table->dropColumn('category_group_id');
        });
    }
};
