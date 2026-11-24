<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Extra info a buyer gives for an order with donation products (asked after checkout).
 * One row per order; deleted with the order.
 * Docs: docs/FUNCTIONS_DOCS/shop/donation_products.md
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_donation_infos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->unique();
            $table->string('display_name', 100)->nullable();   // name for the supporters list / thank-you
            $table->boolean('is_anonymous')->default(false);   // don't name the donor publicly
            $table->string('dedication', 255)->nullable();     // "in honour / memory of …"
            $table->text('message')->nullable();               // note to the team
            $table->boolean('wants_receipt')->default(false);  // donation receipt by e-mail
            $table->timestamps();

            $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_donation_infos');
    }
};
