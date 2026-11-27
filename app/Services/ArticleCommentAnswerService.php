<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

use App\Models\Guide\Comment;
use App\Models\Guide\Article_comment_answer;
use App\Models\Guide\Article_comment_user;
use App\Notifications\comments\CommentAnswerNotification;
use App\Services\Notifications\Resolvers\ArticleResolver;

/**
 * Replies under guide comments (docs/FUNCTIONS_DOCS/guide/article_comments.md).
 *
 * Structure: a reply is an `article_comments` row linked to its parent through
 * `article_comment_answers` (comment_id = parent, answer_id = reply). Threads are
 * one level deep — a reply to a reply is attached to the top-level comment.
 *
 * The parent's author gets the "someone replied" mail once the reply is public:
 * right away for signed-in / registered repliers, after the e-mail confirmation
 * for guests (an unconfirmed reply isn't visible, so the link would show nothing).
 */
class ArticleCommentAnswerService
{
    /** Top-level comment a new reply hangs under, or null when the target can't take one. */
    public static function resolve_parent($comment_id, $article_id): ?Comment
    {
        $target = Comment::find((int) $comment_id);
        if (!$target) return null;

        // replying to a reply → attach to that reply's top-level comment
        $top_id = Article_comment_answer::where('answer_id', $target->id)->value('comment_id');
        $parent = $top_id ? Comment::find($top_id) : $target;

        if (!$parent || (int) $parent->article_id !== (int) $article_id) return null;
        if ($parent->deleted_reason !== null || (int) $parent->published !== 1) return null;

        return $parent;
    }

    /** Links the reply to its parent and mails the parent's author when the reply is already public. */
    public static function attach($answer_id, Comment $parent, ?Comment $replied_to = null): void
    {
        Article_comment_answer::firstOrCreate([
            'answer_id' => (int) $answer_id,
            'comment_id' => $parent->id,
        ]);

        $answer = Comment::find($answer_id);
        if ($answer && (int) $answer->published === 1) {
            self::notify($answer, $replied_to ?: $parent);
        }
    }

    /** Guest replies: mail the parent's authors once the guest confirmed their e-mail. */
    public static function notify_published_answers(array $answer_ids): void
    {
        foreach ($answer_ids as $id) {
            $parent_id = Article_comment_answer::where('answer_id', $id)->value('comment_id');
            $answer = Comment::find($id);
            $parent = $parent_id ? Comment::find($parent_id) : null;
            if ($answer && $parent && (int) $answer->published === 1) {
                self::notify($answer, $parent);
            }
        }
    }

    /** "Someone replied to your comment" mail to whoever wrote $parent. Never throws. */
    public static function notify(Comment $answer, Comment $parent): void
    {
        try {
            $recipient = self::author_email($parent);
            if (!$recipient) return;

            // replying to yourself isn't news
            $answer_user_id = Article_comment_user::where('comment_id', $answer->id)->value('user_id');
            $parent_user_id = Article_comment_user::where('comment_id', $parent->id)->value('user_id');
            if ($answer_user_id && $parent_user_id && (int) $answer_user_id === (int) $parent_user_id) return;
            if (strcasecmp($recipient, (string) self::author_email($answer)) === 0) return;

            $article = $parent->article;
            if (!$article) return;

            $resolver = new ArticleResolver();
            $title = $resolver->title($article, 'us') ?: $resolver->title($article, 'ka');

            Notification::route('mail', $recipient)->notify(new CommentAnswerNotification([
                'us_article_title' => $title,
                'url' => $resolver->url($article),
                'url_title' => $article->url_title,
                'category' => $article->category,
                'replier_name' => trim(($answer->name ?? '') . ' ' . ($answer->surname ?? '')),
                'answer_text' => Str::limit(trim((string) $answer->text), 280),
                'comment_text' => Str::limit(trim((string) $parent->text), 140),
            ]));
        } catch (\Throwable $e) {
            // the reply itself is saved — a mail problem must not turn it into a 500
            Log::warning('Comment answer notification failed', ['answer_id' => $answer->id, 'error' => $e->getMessage()]);
        }
    }

    /** Registered author → their current account e-mail (the copy on the comment can be stale). */
    private static function author_email(Comment $comment): ?string
    {
        $user = $comment->user()->select(['users.id', 'users.email'])->first();
        $email = $user->email ?? $comment->email;

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }
}
