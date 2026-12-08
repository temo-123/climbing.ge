<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// the guest's site language when reserving (us | ka) — language of the trip reminder,
// review request and request-answer mails (docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tour_reservations', function (Blueprint $table) {
            $table->string('lang', 2)->nullable()->after('tour_language');
        });
    }

    public function down(): void
    {
        Schema::table('tour_reservations', fn (Blueprint $t) => $t->dropColumn('lang'));
    }
};
