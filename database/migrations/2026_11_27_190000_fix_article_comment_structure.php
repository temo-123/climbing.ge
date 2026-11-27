<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Guide comment structure — docs/FUNCTIONS_DOCS/guide/article_comments.md
 *
 * 1. article_comment_user.comment_id was NO ACTION: deleting a registered
 *    author's comment ("My comments" → delete, bulk delete) failed with an FK
 *    violation (500). Now CASCADE, like article_comment_answers already is.
 * 2. A reply has exactly one parent: unique(answer_id) on article_comment_answers.
 * 3. created_at index — dashboard "new comments (7 days)" tile + daily chart.
 */
return new class extends Migration
{
    private function fk_rule(string $table, string $name): ?string
    {
        return DB::table('information_schema.REFERENTIAL_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $table)
            ->where('CONSTRAINT_NAME', $name)
            ->value('DELETE_RULE');
    }

    private function has_index(string $table, string $name): bool
    {
        return collect(DB::select("SHOW INDEX FROM `$table`"))->contains('Key_name', $name);
    }

    public function up(): void
    {
        // 1. link rows of comments that no longer exist would block the new FK
        DB::table('article_comment_user')->whereNotIn('comment_id', DB::table('article_comments')->select('id'))->delete();

        $fk = 'article_comment_user_comment_id_foreign';
        if ($this->fk_rule('article_comment_user', $fk) !== 'CASCADE') {
            Schema::table('article_comment_user', function (Blueprint $table) use ($fk) {
                if ($this->fk_rule('article_comment_user', $fk) !== null) {
                    $table->dropForeign($fk);
                }
                $table->foreign('comment_id', $fk)->references('id')->on('article_comments')->onDelete('cascade');
            });
        }

        // 2. keep the oldest link if a reply was ever linked twice
        DB::statement('DELETE a FROM article_comment_answers a
            JOIN article_comment_answers b ON a.answer_id = b.answer_id AND a.id > b.id');

        if (!$this->has_index('article_comment_answers', 'article_comment_answers_answer_id_unique')) {
            Schema::table('article_comment_answers', function (Blueprint $table) {
                $table->unique('answer_id', 'article_comment_answers_answer_id_unique');
            });
        }

        // 3.
        if (!$this->has_index('article_comments', 'article_comments_created_at_index')) {
            Schema::table('article_comments', function (Blueprint $table) {
                $table->index('created_at', 'article_comments_created_at_index');
            });
        }
    }

    public function down(): void
    {
        if ($this->has_index('article_comments', 'article_comments_created_at_index')) {
            Schema::table('article_comments', fn (Blueprint $table) => $table->dropIndex('article_comments_created_at_index'));
        }

        if ($this->has_index('article_comment_answers', 'article_comment_answers_answer_id_unique')) {
            Schema::table('article_comment_answers', function (Blueprint $table) {
                // the FK on answer_id needs an index — keep a plain one
                if (!$this->has_index('article_comment_answers', 'article_comment_answers_answer_id_foreign')) {
                    $table->index('answer_id', 'article_comment_answers_answer_id_foreign');
                }
                $table->dropUnique('article_comment_answers_answer_id_unique');
            });
        }

        $fk = 'article_comment_user_comment_id_foreign';
        if ($this->fk_rule('article_comment_user', $fk) === 'CASCADE') {
            Schema::table('article_comment_user', function (Blueprint $table) use ($fk) {
                $table->dropForeign($fk);
                $table->foreign('comment_id', $fk)->references('id')->on('article_comments');
            });
        }
    }
};
