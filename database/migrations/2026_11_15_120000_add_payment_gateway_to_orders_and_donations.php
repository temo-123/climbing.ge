<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Which online gateway (tbc / keepz) a payment was started with, so its status
// is always checked with that gateway even after PAYMENT_GATEWAY is switched.
// NULL = tbc (every payment before this column existed). tbc_pay_id /
// tbc_pay_status keep their names but hold the id / raw status of whichever
// gateway is stored here.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('payment_gateway', 20)->nullable()->after('payment');
        });
        Schema::table('donations', function (Blueprint $table) {
            $table->string('payment_gateway', 20)->nullable()->after('flitt_order_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('payment_gateway');
        });
        Schema::table('donations', function (Blueprint $table) {
            $table->dropColumn('payment_gateway');
        });
    }
};
