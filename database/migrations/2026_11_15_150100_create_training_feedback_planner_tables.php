<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Post-training feedback + the deterministic next-session planner
// (App\Services\Training\NextSessionPlanner). training_id / plan_id columns hold the
// public string ids (trainings.slug / training_plans.slug) the app uses — no FK on
// purpose, so deleting a training never erases a user's history.
// Docs: docs/FUNCTIONS_DOCS/training/adaptive_planner.md
return new class extends Migration
{
    public function up(): void
    {
        // (B1) planner metadata — NULL = default from trainings.type
        Schema::table('trainings', function (Blueprint $table) {
            $table->unsignedTinyInteger('intensity')->nullable()->after('difficulty');          // 1..5
            $table->json('stress_areas')->nullable()->after('intensity');                       // ["fingers","elbow"]
            $table->unsignedSmallInteger('min_rest_hours')->nullable()->after('stress_areas');
            $table->json('progression')->nullable()->after('min_rest_hours');                   // caps
            $table->decimal('min_experience_years', 3, 1)->nullable()->after('progression');
        });

        // (B2) profile snapshot sent by the app with every feedback
        Schema::create('user_training_profiles', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->unsignedTinyInteger('age')->nullable();
            $table->enum('sex', ['male', 'female', 'other'])->nullable();
            $table->decimal('weight_kg', 5, 1)->nullable();
            $table->unsignedSmallInteger('height_cm')->nullable();
            $table->decimal('experience_years', 3, 1)->nullable();
            $table->string('climbing_grade', 16)->nullable();
            $table->json('equipment')->nullable();
            $table->json('products')->nullable();
            $table->string('timezone', 64)->nullable();
            $table->timestamps();
            $table->foreign('user_id', 'user_training_profiles_user_id_foreign')->references('id')->on('users')->cascadeOnDelete();
        });

        // (B3) one row per finished / stopped session; client_id = app idempotency key
        Schema::create('training_feedback', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('client_id', 64);
            $table->string('training_id', 191)->nullable();
            $table->enum('training_type', ['fingerboard', 'campus', 'flexibility', 'strength', 'endurance']);
            $table->string('training_name');
            $table->boolean('is_custom')->default(0);
            $table->string('plan_id', 191)->nullable();
            $table->unsignedBigInteger('recommendation_id')->nullable();
            $table->enum('status', ['completed', 'stopped']);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->useCurrent();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->unsignedSmallInteger('reps_completed')->default(0);
            $table->unsignedSmallInteger('sets_completed')->default(0);
            $table->unsignedSmallInteger('steps_completed')->nullable();
            $table->unsignedSmallInteger('steps_total')->nullable();
            $table->json('params');

            $table->unsignedTinyInteger('rpe');
            $table->enum('difficulty', ['too_easy', 'just_right', 'too_hard']);
            $table->enum('pain_level', ['none', 'mild', 'sharp'])->default('none');
            $table->json('pain_areas')->nullable();
            $table->enum('energy', ['drained', 'ok', 'fresh'])->default('ok');
            $table->unsignedTinyInteger('enjoyment')->nullable();
            $table->enum('stop_reason', ['too_hard', 'pain', 'no_time', 'equipment', 'other'])->nullable();
            $table->text('note')->nullable();

            $table->unsignedInteger('session_load');
            $table->string('app_version', 32)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'client_id'], 'training_feedback_user_client_unique');
            $table->index(['user_id', 'completed_at'], 'training_feedback_user_completed_index');
            $table->index('training_id', 'training_feedback_training_index');
            $table->foreign('user_id', 'training_feedback_user_id_foreign')->references('id')->on('users')->cascadeOnDelete();
        });
        DB::statement('ALTER TABLE training_feedback ADD CONSTRAINT training_feedback_rpe_check CHECK (rpe BETWEEN 1 AND 10)');
        DB::statement('ALTER TABLE training_feedback ADD CONSTRAINT training_feedback_enjoyment_check CHECK (enjoyment IS NULL OR enjoyment BETWEEN 1 AND 5)');

        // (B4) personal load per training
        Schema::create('user_training_progressions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('training_id', 191);
            $table->smallInteger('level')->default(0);              // −5 .. +12
            $table->json('params');
            $table->decimal('step_scale', 4, 2)->default(1.00);
            $table->unsignedTinyInteger('consecutive_ok')->default(0);
            $table->unsignedBigInteger('last_feedback_id')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'training_id'], 'user_training_progressions_user_training_unique');
            $table->foreign('user_id', 'user_training_progressions_user_id_foreign')->references('id')->on('users')->cascadeOnDelete();
        });

        // (B5) every recommendation produced and what happened to it; one 'active' per user
        Schema::create('training_recommendations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('based_on_feedback_id')->nullable();
            $table->string('training_id', 191)->nullable();
            $table->enum('action', ['progress', 'repeat', 'deload', 'rest', 'switch_type', 'recover']);
            $table->date('recommended_date');
            $table->unsignedTinyInteger('rest_days')->default(0);
            $table->unsignedTinyInteger('readiness');
            $table->json('adjustments')->nullable();
            $table->json('adjusted_params')->nullable();
            $table->decimal('step_scale', 4, 2)->nullable();
            $table->string('reason_code', 64);
            $table->json('warnings')->nullable();
            $table->json('inputs')->nullable();
            $table->string('algorithm_version', 32);
            $table->enum('status', ['active', 'superseded', 'started', 'completed', 'dismissed', 'expired'])->default('active');
            $table->timestamp('started_at')->nullable();
            $table->unsignedBigInteger('completed_feedback_id')->nullable();
            // context the row was computed for — GET next_recommendation recomputes when it changes
            $table->string('context_hash', 64)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status'], 'training_recommendations_user_status_index');
            $table->foreign('user_id', 'training_recommendations_user_id_foreign')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('based_on_feedback_id', 'training_recommendations_feedback_foreign')
                ->references('id')->on('training_feedback')->nullOnDelete();
        });

        // §9: history rows from /user_training/sync carry the session's ids, linking to training_feedback
        Schema::table('user_training_history', function (Blueprint $table) {
            $table->string('session_id', 64)->nullable()->after('plan_id');
            $table->string('training_id', 191)->nullable()->after('session_id');
        });
    }

    public function down(): void
    {
        Schema::table('user_training_history', function (Blueprint $table) {
            $table->dropColumn(['session_id', 'training_id']);
        });
        Schema::dropIfExists('training_recommendations');
        Schema::dropIfExists('user_training_progressions');
        Schema::dropIfExists('training_feedback');
        Schema::dropIfExists('user_training_profiles');
        Schema::table('trainings', function (Blueprint $table) {
            $table->dropColumn(['intensity', 'stress_areas', 'min_rest_hours', 'progression', 'min_experience_years']);
        });
    }
};
