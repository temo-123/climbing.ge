<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Categories for tech tips (articles.category = 'tech_tip').
 * A tip has at most one category; deleting a category leaves its tips uncategorised.
 * See docs/FUNCTIONS_DOCS/guide/tech_tip_categories.md
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tech_tip_categories', function (Blueprint $table) {
            $table->id();
            $table->string('us_name');
            $table->string('ka_name');
            $table->unsignedInteger('sort_num')->default(0);
            $table->timestamps();
        });

        Schema::table('articles', function (Blueprint $table) {
            $table->foreignId('tech_tip_category_id')
                ->nullable()
                ->constrained('tech_tip_categories')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tech_tip_category_id');
        });

        Schema::dropIfExists('tech_tip_categories');
    }
};
