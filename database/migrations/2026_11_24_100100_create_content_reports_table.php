<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Content reports (App Store guideline 1.2): anyone — guest or user — reports a
 * piece of user-generated content; moderators act on it in the admin panel.
 * Docs: docs/FUNCTIONS_DOCS/user/content_reports.md
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reporter_user_id')->nullable();
            $table->string('reporter_email')->nullable();
            $table->string('reporter_ip', 45)->nullable();      // guest de-duplication only
            $table->string('type', 32);
            $table->unsignedBigInteger('content_id');
            $table->unsignedBigInteger('content_user_id')->nullable();   // author at report time (for "Ban user")
            $table->string('reason', 32);
            $table->text('details')->nullable();
            $table->string('status', 16)->default('open');      // open / resolved / dismissed
            $table->string('action', 16)->nullable();           // hidden / deleted / banned / dismissed
            $table->unsignedBigInteger('handled_by')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->index(['type', 'content_id']);
            $table->index('status');
            $table->foreign('reporter_user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('content_user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('handled_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_reports');
    }
};
