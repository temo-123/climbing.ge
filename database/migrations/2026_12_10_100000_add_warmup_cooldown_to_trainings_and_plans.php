<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Warm-up / cool-down (docs/FUNCTIONS_DOCS/training/warmup_cooldown.md):
 * - trainings.role: what a training is used as — workout (default) | warmup | cooldown | both (warm-up and cool-down);
 * - trainings.suits: categories a warm-up / cool-down fits (fingerboard, yoga, …); NULL = general, fits any;
 * - plan_session_trainings.block: where it sits in a plan day — warmup | main (default) | cooldown.
 * Existing rows stay normal workouts in the main block, so nothing changes for current plans or the app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trainings', function (Blueprint $table) {
            $table->string('role', 12)->default('workout')->after('type')->index();
            $table->json('suits')->nullable()->after('role');
        });

        Schema::table('plan_session_trainings', function (Blueprint $table) {
            $table->string('block', 8)->default('main')->after('training_id');
        });
    }

    public function down(): void
    {
        Schema::table('plan_session_trainings', fn (Blueprint $t) => $t->dropColumn('block'));
        Schema::table('trainings', function (Blueprint $t) {
            $t->dropIndex(['role']);
            $t->dropColumn(['role', 'suits']);
        });
    }
};
