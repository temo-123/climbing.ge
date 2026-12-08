<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Products & orders tools (docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md):
 * low-stock minimum per option, size guide per category, abandoned-cart reminder marks,
 * unconfirmed-order reminder / auto-cancel marks, packing (pick list) marks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_options', function (Blueprint $table) {
            $table->unsignedInteger('min_quantity')->nullable()->after('barcode');   // low-stock alert at or below; NULL = shop default
        });
        Schema::table('product_categories', function (Blueprint $table) {
            $table->text('us_size_guide')->nullable();
            $table->text('ka_size_guide')->nullable();
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dateTime('confirm_reminder_sent_at')->nullable();
            $table->dateTime('auto_cancelled_at')->nullable();
            $table->dateTime('packed_at')->nullable();
            $table->foreignId('packed_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::create('cart_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->dateTime('cart_changed_at');   // newest cart row when the mail went out — a changed cart may be reminded again
            $table->dateTime('sent_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_reminders');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('packed_by');
            $table->dropColumn(['confirm_reminder_sent_at', 'auto_cancelled_at', 'packed_at']);
        });
        Schema::table('product_categories', fn (Blueprint $t) => $t->dropColumn(['us_size_guide', 'ka_size_guide']));
        Schema::table('product_options', fn (Blueprint $t) => $t->dropColumn('min_quantity'));
    }
};
