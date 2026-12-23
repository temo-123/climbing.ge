<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A reply to a reply hangs under the top-level comment (comment_id), but the reply mail
 * goes to the person actually answered. A guest's reply is mailed only after the guest
 * confirms their e-mail — keep who was answered until then (NULL = the top-level comment).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('article_comment_answers', 'replied_to_id')) return;
        Schema::table('article_comment_answers', function (Blueprint $table) {
            $table->foreignId('replied_to_id')->nullable()->after('answer_id')
                ->constrained('article_comments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('article_comment_answers', 'replied_to_id')) return;
        Schema::table('article_comment_answers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('replied_to_id');
        });
    }
};
