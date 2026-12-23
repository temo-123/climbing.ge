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
        // who was actually answered is kept for a guest's reply, mailed only after confirmation
        Article_comment_answer::firstOrCreate([
            'answer_id' => (int) $answer_id,
            'comment_id' => $parent->id,
        ], [
            'replied_to_id' => ($replied_to && $replied_to->id !== $parent->id) ? $replied_to->id : null,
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
            $link = Article_comment_answer::where('answer_id', $id)->first(['comment_id', 'replied_to_id']);
            $answer = Comment::find($id);
            // the person actually answered (a reply to a reply), else the top-level comment's author
            $parent = $link ? (($link->replied_to_id ? Comment::find($link->replied_to_id) : null) ?: Comment::find($link->comment_id)) : null;
            if ($answer && $parent && (int) $answer->published === 1) {
                self::notify($answer, $parent);
            }
        }
    }

    /** "Someone replied to your comment" mail to whoever wrote $parent. Never throws. */
    public static function notify(Comment $answer, Comment $parent): void
    {
        try {
            $author = self::author($parent);
            $recipient = $author['email'];
            if (!$recipient) return;

            // replying to yourself isn't news
            $answer_user_id = Article_comment_user::where('comment_id', $answer->id)->value('user_id');
            $parent_user_id = Article_comment_user::where('comment_id', $parent->id)->value('user_id');
            if ($answer_user_id && $parent_user_id && (int) $answer_user_id === (int) $parent_user_id) return;
            if (strcasecmp($recipient, (string) self::author($answer)['email']) === 0) return;

            $article = $parent->article;
            if (!$article) return;

            // the mail's language: the author's account language (guests: English)
            $loc = $author['lang'] === 'ka' ? 'ka' : 'us';
            $resolver = new ArticleResolver();
            $title = $loc === 'ka'
                ? ($resolver->title($article, 'ka') ?: $resolver->title($article, 'us'))
                : ($resolver->title($article, 'us') ?: $resolver->title($article, 'ka'));
            $url = $resolver->url($article);
            if ($loc === 'ka') $url = preg_replace('~^(https?://[^/]+)~', '$1/ka', $url);   // Georgian page: /ka/<segment>/<url_title>

            Notification::route('mail', $recipient)->notify(new CommentAnswerNotification([
                'us_article_title' => $title,
                'locale' => $loc,
                'url' => $url,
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

    /**
     * Registered author → their current account e-mail (the copy on the comment can be stale)
     * and language; a guest → the comment's e-mail, no language.
     * @return array{email: ?string, lang: ?string}
     */
    private static function author(Comment $comment): array
    {
        $user = $comment->user()->select(['users.id', 'users.email', 'users.lang'])->first();
        $email = $user->email ?? $comment->email;

        return ['email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null, 'lang' => $user->lang ?? null];
    }
}
