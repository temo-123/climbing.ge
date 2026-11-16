<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Google Play: one row per paid order (provider_payment_id = order id, new on every
// renewal — the audit trail the contract asks for); purchase_token links all renewals
// of one subscription and is how RTDN notifications find the user.
// Older google_play rows used the token as provider_payment_id — GooglePlayBillingService
// still matches those and moves them to this layout on their next sync (no data migration).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_training_payments', function (Blueprint $table) {
            $table->string('purchase_token', 512)->nullable()->after('provider_payment_id');
            $table->index('purchase_token', 'user_training_payments_purchase_token_index');
        });
    }

    public function down(): void
    {
        Schema::table('user_training_payments', function (Blueprint $table) {
            $table->dropIndex('user_training_payments_purchase_token_index');
            $table->dropColumn('purchase_token');
        });
    }
};
