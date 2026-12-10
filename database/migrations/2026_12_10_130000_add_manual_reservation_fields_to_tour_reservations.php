<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Manual (custom) tour reservations — added by staff for guests who booked by phone,
// WhatsApp, Facebook… (docs/FUNCTIONS_DOCS/shop/tour_manual_reservations.md)
//   source        where the booking came from (NULL = the website form)
//   source_note   e.g. "WhatsApp +995 …", "via partner agency"
//   created_by    the staff member / guide who added it (NULLed when that user is deleted)
//   price_manual  the price was agreed by hand, not taken from the tour's price rules
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tour_reservations', function (Blueprint $table) {
            if (!Schema::hasColumn('tour_reservations', 'source')) {
                $table->string('source', 20)->nullable()->after('lang');
            }
            if (!Schema::hasColumn('tour_reservations', 'source_note')) {
                $table->string('source_note', 255)->nullable()->after('source');
            }
            if (!Schema::hasColumn('tour_reservations', 'created_by')) {
                $table->unsignedBigInteger('created_by')->nullable()->after('source_note');
                $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('tour_reservations', 'price_manual')) {
                $table->boolean('price_manual')->default(false)->after('price_details');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tour_reservations', function (Blueprint $table) {
            if (Schema::hasColumn('tour_reservations', 'created_by')) {
                $table->dropForeign(['created_by']);
                $table->dropColumn('created_by');
            }
            foreach (['source', 'source_note', 'price_manual'] as $col) {
                if (Schema::hasColumn('tour_reservations', $col)) $table->dropColumn($col);
            }
        });
    }
};
