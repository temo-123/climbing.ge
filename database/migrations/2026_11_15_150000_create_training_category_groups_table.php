<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Paid training categories (Pro, Elite…). Free = trainings.category_group_id NULL,
// so "Free" is not a row. Seed data: docs/BACKEND/sql-imports/training_category_groups_seed.sql
// Docs: docs/FUNCTIONS_DOCS/training/paid_categories.md
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_category_groups', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 64)->unique('training_category_groups_slug_unique');
            $table->string('us_name');
            $table->string('ka_name')->nullable();
            $table->text('us_description')->nullable();
            $table->text('ka_description')->nullable();
            $table->json('us_features')->nullable();
            $table->json('ka_features')->nullable();
            // a payment for a group with includes_lower_tiers = 1 also unlocks every lower tier
            $table->unsignedTinyInteger('tier')->default(1);
            $table->boolean('includes_lower_tiers')->default(1);
            $table->char('color', 7)->nullable();
            $table->string('icon', 64)->nullable();
            $table->char('currency', 3)->default('GEL');
            // NULL = that period is not offered
            $table->decimal('price_month', 10, 2)->nullable();
            $table->decimal('price_quarter', 10, 2)->nullable();
            $table->decimal('price_year', 10, 2)->nullable();
            $table->decimal('price_lifetime', 10, 2)->nullable();
            $table->json('store_product_ids')->nullable();          // {"month":"pro_monthly","year":"pro_yearly"}
            $table->unsignedTinyInteger('trial_days')->default(0);  // once per user per group, 0 = none
            $table->integer('sort_order')->default(0);
            $table->boolean('is_published')->default(0);
            $table->timestamps();
            $table->index(['is_published', 'sort_order'], 'training_category_groups_published_sort_index');
        });

        DB::statement('ALTER TABLE training_category_groups ADD CONSTRAINT training_category_groups_price_check CHECK (
            (price_month IS NULL OR price_month >= 0) AND (price_quarter IS NULL OR price_quarter >= 0) AND
            (price_year IS NULL OR price_year >= 0) AND (price_lifetime IS NULL OR price_lifetime >= 0))');

        // ON DELETE RESTRICT: deleting a group must never silently make its trainings free
        Schema::table('trainings', function (Blueprint $table) {
            $table->unsignedBigInteger('category_group_id')->nullable()->after('product_id');
            $table->index('category_group_id', 'trainings_category_group_id_index');
            $table->foreign('category_group_id', 'trainings_category_group_id_foreign')
                ->references('id')->on('training_category_groups')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        // One row per purchase / renewal / trial. amount = price snapshot, never changed after 'paid'.
        Schema::create('user_training_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('category_group_id');
            $table->enum('period', ['month', 'quarter', 'year', 'lifetime', 'trial']);
            $table->decimal('amount', 10, 2);
            $table->char('currency', 3)->default('GEL');
            $table->enum('status', ['pending', 'paid', 'failed', 'canceled', 'refunded'])->default('pending');
            $table->string('provider', 32);                    // tbc | keepz | google_play | app_store | manual | trial
            $table->string('provider_payment_id')->nullable(); // gateway pay id / purchase token
            $table->boolean('auto_renew')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();       // NULL only for lifetime
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_payment_id'], 'user_training_payments_provider_payment_unique');
            $table->index(['user_id', 'status', 'expires_at'], 'user_training_payments_entitlement_index');
            $table->index('category_group_id', 'user_training_payments_group_index');
            $table->foreign('user_id', 'user_training_payments_user_id_foreign')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('category_group_id', 'user_training_payments_category_group_id_foreign')
                ->references('id')->on('training_category_groups')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE user_training_payments ADD CONSTRAINT user_training_payments_amount_check CHECK (amount >= 0)');
        DB::statement("ALTER TABLE user_training_payments ADD CONSTRAINT user_training_payments_lifetime_check CHECK (
            status <> 'paid' OR period = 'lifetime' OR expires_at IS NOT NULL)");
    }

    public function down(): void
    {
        Schema::dropIfExists('user_training_payments');
        Schema::table('trainings', function (Blueprint $table) {
            $table->dropForeign('trainings_category_group_id_foreign');
            $table->dropIndex('trainings_category_group_id_index');
            $table->dropColumn('category_group_id');
        });
        Schema::dropIfExists('training_category_groups');
    }
};
