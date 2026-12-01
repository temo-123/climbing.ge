<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Big sales (shop sale campaigns): a campaign has a date range, banner text and
 * one or more groups; each group gives a % off to a target (all products, categories,
 * subcategories, brands, chosen products or chosen options / combinations).
 * order_products.sale_campaign_id records which campaign priced a line.
 * Docs: docs/FUNCTIONS_DOCS/shop/sale_campaigns.md
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('us_title');
            $table->string('ka_title')->nullable();
            $table->text('us_description')->nullable();
            $table->text('ka_description')->nullable();
            $table->string('color', 16)->nullable();          // banner colour (#rrggbb), null = shop accent
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->boolean('published')->default(false);
            $table->boolean('show_banner')->default(true);
            $table->boolean('notify_subscribers')->default(false);
            $table->timestamp('announced_at')->nullable();    // when the "sale is coming" mail went out
            $table->unsignedInteger('announced_count')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['published', 'start_at', 'end_at']);
        });

        Schema::create('sale_campaign_groups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_campaign_id');
            $table->foreign('sale_campaign_id')->references('id')->on('sale_campaigns')->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->unsignedTinyInteger('discount');           // 0–100 %, 0 = keep these out of the sale
            $table->string('target_type', 20);                 // all | category | subcategory | brand | products | options
            $table->json('target_ids')->nullable();            // ids; for options: option ids and "c<id>" combinations
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('order_products', function (Blueprint $table) {
            $table->unsignedBigInteger('sale_campaign_id')->nullable()->after('item_discount');
            $table->foreign('sale_campaign_id')->references('id')->on('sale_campaigns')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('order_products', function (Blueprint $table) {
            $table->dropForeign(['sale_campaign_id']);
            $table->dropColumn('sale_campaign_id');
        });
        Schema::dropIfExists('sale_campaign_groups');
        Schema::dropIfExists('sale_campaigns');
    }
};
