<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tours: guest & guide tools (docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md):
 * meeting point, daily capacity, emergency contact + health notes, reservation states
 * (cancelled / no-show / expired) with reason, reminder / review marks, guest requests,
 * tour reviews, guide days off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tours', function (Blueprint $table) {
            $table->string('meeting_point', 500)->nullable()->after('max_persons');      // EN
            $table->string('meeting_point_ka', 500)->nullable()->after('meeting_point');
            $table->time('meeting_time')->nullable()->after('meeting_point_ka');
            $table->string('meeting_map_url', 1000)->nullable()->after('meeting_time');
            $table->unsignedSmallInteger('daily_capacity')->nullable()->after('meeting_map_url'); // persons per day over all reservations; NULL = no limit
        });

        Schema::table('tour_reservations', function (Blueprint $table) {
            $table->string('emergency_name', 120)->nullable()->after('transfer');
            $table->string('emergency_phone', 50)->nullable()->after('emergency_name');
            $table->text('health_notes')->nullable()->after('emergency_phone');            // health, allergies, diet
            $table->string('status', 20)->nullable()->index()->after('verify_sent_count');  // NULL = normal | cancelled | no_show | expired
            $table->dateTime('status_at')->nullable()->after('status');
            $table->string('status_reason', 500)->nullable()->after('status_at');
            $table->string('status_by', 20)->nullable()->after('status_reason');            // guest | staff | system
            $table->dateTime('confirm_reminder_sent_at')->nullable();
            $table->dateTime('trip_reminder_sent_at')->nullable();
            $table->dateTime('review_requested_at')->nullable();
        });

        Schema::create('tour_reservation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained('tour_reservations')->cascadeOnDelete();
            $table->string('type', 20);                       // change | cancel | message
            $table->date('new_check_in')->nullable();
            $table->unsignedSmallInteger('new_days')->nullable();
            $table->unsignedSmallInteger('new_persons')->nullable();
            $table->text('message')->nullable();
            $table->string('state', 20)->default('open')->index();   // open | done | declined
            $table->string('answer', 1000)->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('handled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('tour_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tour_id')->nullable()->constrained('tours')->nullOnDelete();
            $table->foreignId('reservation_id')->nullable()->unique()->constrained('tour_reservations')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->unsignedTinyInteger('rating');            // 1–5 the trip
            $table->unsignedTinyInteger('guide_rating')->nullable();  // 1–5 the guide
            $table->text('text')->nullable();
            $table->string('lang', 2)->default('us');
            $table->boolean('published')->default(true);
            $table->timestamps();
            $table->index(['tour_id', 'published']);
        });

        Schema::create('guide_days_off', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('date_from');
            $table->date('date_to');
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'date_from', 'date_to']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guide_days_off');
        Schema::dropIfExists('tour_reviews');
        Schema::dropIfExists('tour_reservation_requests');
        Schema::table('tour_reservations', fn (Blueprint $t) => $t->dropColumn([
            'emergency_name', 'emergency_phone', 'health_notes', 'status', 'status_at', 'status_reason', 'status_by',
            'confirm_reminder_sent_at', 'trip_reminder_sent_at', 'review_requested_at',
        ]));
        Schema::table('tours', fn (Blueprint $t) => $t->dropColumn(['meeting_point', 'meeting_point_ka', 'meeting_time', 'meeting_map_url', 'daily_capacity']));
    }
};
