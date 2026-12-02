<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A workout / training plan can belong to several paid categories at once (e.g. Pro AND
 * Gold): holding ANY of them opens it. No link rows = free.
 * docs/FUNCTIONS_DOCS/training/paid_categories.md#several-categories
 *
 *   training_category_group_training       training_id      × category_group_id
 *   training_category_group_training_plan  training_plan_id × category_group_id
 *
 * The link goes with its workout / plan (CASCADE); a category that is still linked can't
 * be deleted (RESTRICT) — same rule as the old single column, so paid never silently
 * becomes free. The old trainings / training_plans.category_group_id columns stay as a
 * mirror (lowest-tier linked category, NULL = free) for older app builds; they are
 * written only by TrainingAccessService. Existing single choices are copied over.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('training_category_group_training')) {
            Schema::create('training_category_group_training', function (Blueprint $table) {
                $table->foreignId('training_id')->constrained('trainings')->cascadeOnDelete();
                $table->foreignId('category_group_id')->constrained('training_category_groups')->restrictOnDelete();
                $table->timestamps();
                $table->primary(['training_id', 'category_group_id'], 'tcg_training_pk');
                $table->index('category_group_id', 'tcg_training_group_idx');
            });
            DB::statement('INSERT INTO training_category_group_training (training_id, category_group_id, created_at, updated_at)
                SELECT id, category_group_id, NOW(), NOW() FROM trainings WHERE category_group_id IS NOT NULL');
        }

        if (!Schema::hasTable('training_category_group_training_plan')) {
            Schema::create('training_category_group_training_plan', function (Blueprint $table) {
                $table->foreignId('training_plan_id')->constrained('training_plans')->cascadeOnDelete();
                $table->foreignId('category_group_id')->constrained('training_category_groups')->restrictOnDelete();
                $table->timestamps();
                $table->primary(['training_plan_id', 'category_group_id'], 'tcg_plan_pk');
                $table->index('category_group_id', 'tcg_plan_group_idx');
            });
            DB::statement('INSERT INTO training_category_group_training_plan (training_plan_id, category_group_id, created_at, updated_at)
                SELECT id, category_group_id, NOW(), NOW() FROM training_plans WHERE category_group_id IS NOT NULL');
        }
    }

    public function down(): void
    {
        // the mirror columns already hold one category each; extra links are dropped
        Schema::dropIfExists('training_category_group_training_plan');
        Schema::dropIfExists('training_category_group_training');
    }
};
