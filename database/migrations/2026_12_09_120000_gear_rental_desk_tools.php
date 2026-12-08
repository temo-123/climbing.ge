<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gear rental desk tools (docs/FUNCTIONS_DOCS/shop/gear_rental.md):
 * partial return / lost pieces / damage, late fee, renter mail language + reminder
 * marks, ID photo clean-up mark, gear lifecycle (age, lifespan, inspections).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rental_items', function (Blueprint $table) {
            $table->unsignedInteger('returned_quantity')->default(0)->after('quantity');   // pieces back at the shop
            $table->unsignedInteger('lost_quantity')->default(0)->after('returned_quantity'); // lost / broken beyond repair (taken off the stock)
            $table->string('damage_note', 500)->nullable()->after('line_total');
        });

        Schema::table('rentals', function (Blueprint $table) {
            $table->string('lang', 2)->default('ka')->after('id_number');                  // renter mails: ka | us
            $table->decimal('late_fee', 10, 2)->default(0)->after('total');
            $table->decimal('damage_charge', 10, 2)->default(0)->after('late_fee');
            $table->decimal('deposit_kept', 10, 2)->default(0)->after('deposit_returned'); // part of the deposit kept for late fee / damage
            $table->text('return_note')->nullable()->after('notes');
            $table->dateTime('reminder_sent_at')->nullable();      // "due back tomorrow" mail
            $table->dateTime('overdue_mail_sent_at')->nullable();  // "overdue" mail
            $table->dateTime('id_card_deleted_at')->nullable();    // ID photo removed by the clean-up
        });

        Schema::table('rental_gear', function (Blueprint $table) {
            $table->date('purchased_at')->nullable()->after('deposit');
            $table->unsignedTinyInteger('lifespan_years')->nullable()->after('purchased_at');        // retire after (ropes, harnesses…)
            $table->unsignedSmallInteger('inspect_every_days')->nullable()->after('lifespan_years'); // check interval
        });

        Schema::create('rental_gear_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_gear_id')->constrained('rental_gear')->cascadeOnDelete();
            $table->foreignId('rental_warehouse_id')->nullable()->constrained('rental_warehouses')->nullOnDelete();
            $table->date('inspected_at');
            $table->string('result', 20);                          // ok | repair | retired
            $table->unsignedInteger('pieces')->default(0);         // pieces sent to repair / retired (retired come off the stock)
            $table->string('note', 1000)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['rental_gear_id', 'inspected_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_gear_inspections');
        Schema::table('rental_gear', fn (Blueprint $t) => $t->dropColumn(['purchased_at', 'lifespan_years', 'inspect_every_days']));
        Schema::table('rentals', fn (Blueprint $t) => $t->dropColumn(['lang', 'late_fee', 'damage_charge', 'deposit_kept', 'return_note', 'reminder_sent_at', 'overdue_mail_sent_at', 'id_card_deleted_at']));
        Schema::table('rental_items', fn (Blueprint $t) => $t->dropColumn(['returned_quantity', 'lost_quantity', 'damage_note']));
    }
};
