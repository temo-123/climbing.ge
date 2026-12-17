<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "New product" mail waits until the product can be bought
 * (docs/FUNCTIONS_DOCS/shop/new_product_mail.md):
 *  - new_mail_pending_at: the product was published, the mail is waiting for
 *    an option with a photo + price and stock (or made-to-order);
 *  - new_mail_sent_at: the mail went out (never twice automatically).
 * Old products have both NULL, so they are never announced by this.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'new_mail_pending_at')) $table->timestamp('new_mail_pending_at')->nullable()->after('published');
            if (!Schema::hasColumn('products', 'new_mail_sent_at')) $table->timestamp('new_mail_sent_at')->nullable()->after('new_mail_pending_at');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['new_mail_pending_at', 'new_mail_sent_at']);
        });
    }
};
