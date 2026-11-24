<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * true = the account's password is the random one a Google / Facebook sign-up
 * gets and the user has never set their own. Then account/delete doesn't ask
 * for a password (there is none the user knows). Any later password change
 * resets it to false (User::booted()). Existing rows stay false — accounts
 * created before this column keep needing a password ("Forgot password" first).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('password_is_random')->default(false)->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('password_is_random');
        });
    }
};
