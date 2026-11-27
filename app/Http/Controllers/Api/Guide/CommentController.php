<?php

namespace App\Http\Controllers\Api\Guide;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use auth;
use Notification;

use App\Models\User;
use App\Models\Guide\Comment;
use App\Models\Guide\Article;
use App\Models\Guide\Article_comment_answer;
use App\Models\Guide\Locale_article;
use App\Models\Guide\Article_comment_user;
use App\Models\Guide\Article_comment_complaint;

use App\Services\CommentService;
use App\Services\ArticleCommentAnswerService;
use App\Services\PermissionService;
use App\Services\UserBlockService;

use App\Notifications\comments\CommentAnswerNotification;

class CommentController extends Controller
{
    public function get_all_comments()
    {
        if ($auth = PermissionService::authorize('comment', 'show')) return $auth;

        return self::list_rows(Comment::latest('id')->get());
    }

    public function get_user_comments()
    {
        $user = auth('sanctum')->user();
        if (!$user) return [];

        return self::list_rows($user->article_comments()->latest('article_comments.id')->get());
    }

    /**
     * Rows for the dashboard comment tables (admin "all" + "my comments").
     * Keeps the old keys (comment / global_article / locale_article) for the
     * mobile app and adds what the tables were missing: article title, date,
     * reply relation, author — docs/FUNCTIONS_DOCS/guide/article_comments.md.
     */
    public static function list_rows($comments): array
    {
        $ids = $comments->pluck('id')->all();
        if (!$ids) return [];

        $articles = Article::with(['global_article_us:id,title', 'global_article_ka:id,title'])
            ->whereIn('id', $comments->pluck('article_id')->unique()->all())
            ->get()->keyBy('id');

        // reply → parent and parent → reply count
        $parent_of = Article_comment_answer::whereIn('answer_id', $ids)->pluck('comment_id', 'answer_id');
        $answers_count = Article_comment_answer::whereIn('comment_id', $ids)
            ->selectRaw('comment_id, COUNT(*) n')->groupBy('comment_id')->pluck('n', 'comment_id');
        $parents = Comment::whereIn('id', $parent_of->values()->unique()->all())->get(['id', 'name', 'surname', 'text'])->keyBy('id');

        $authors = \Illuminate\Support\Facades\DB::table('article_comment_user as cu')
            ->join('users as u', 'u.id', '=', 'cu.user_id')
            ->whereIn('cu.comment_id', $ids)
            ->get(['cu.comment_id', 'u.id', 'u.name', 'u.surname', 'u.image'])
            ->keyBy('comment_id');

        $rows = [];
        foreach ($comments as $comment) {
            $article = $articles[$comment->article_id] ?? null;
            $parent = isset($parent_of[$comment->id]) ? ($parents[$parent_of[$comment->id]] ?? null) : null;
            $author = $authors[$comment->id] ?? null;

            $comment->unsetRelation('pivot');
            $comment->makeHidden(['pivot']);

            $rows[] = [
                'id' => $comment->id,
                'comment' => $comment,
                // the article may be gone (deleted spot) — that used to be a 500 for the whole list
                'locale_article' => $article?->global_article_us,
                'global_article' => $article?->withoutRelations(),
                'article_title' => $article ? ($article->global_article_us->title ?? $article->global_article_ka->title ?? $article->url_title) : null,
                'created_date' => optional($comment->created_at ?? $comment->updated_at)->format('Y-m-d H:i'),
                'is_answer' => (bool) $parent,
                'reply_to' => $parent ? [
                    'id' => $parent->id,
                    'name' => trim($parent->name . ' ' . $parent->surname),
                    'text' => \Illuminate\Support\Str::limit((string) $parent->text, 120),
                ] : null,
                'answers_count' => (int) ($answers_count[$comment->id] ?? 0),
                'author' => $author ? ['id' => $author->id, 'name' => $author->name, 'surname' => $author->surname, 'image' => $author->image] : null,
                'is_guest' => !$author,
                'status' => $comment->admin_hidden ? 'admin_hidden'
                    : ($comment->deleted_reason !== null ? 'removed'
                    : ((int) $comment->published === 1 ? 'published' : ($author ? 'hidden' : 'unconfirmed'))),
            ];
        }

        return $rows;
    }

    public static function get_article_comments(Request $request)
    {
        // guest commenters' e-mail stays on the server (App Store review: it was in this public payload)
        $comments = Comment::where("article_id", '=', $request->article_id)->where("deleted_reason", '=', null)->where("published", '=', 1)->latest('id')->get()->makeHidden(['email']);

        // answers are comments too: they're shown under their parent, not on their own
        $answer_ids = [];
        foreach ($comments as $comment) {
            foreach ($comment->answers as $ans) {
                $answer_ids[$ans->id] = true;
            }
        }

        // a token holder doesn't see the climbers they blocked (docs/FUNCTIONS_DOCS/user/user_blocks.md)
        $blocked = UserBlockService::blocked_ids();
        $user_cols = ['users.id', 'users.name', 'users.surname', 'users.image'];

        $comment_array = [];

        foreach ($comments as $comment) {
            if (isset($answer_ids[$comment->id])) continue;

            $comment_user = $comment->user()->select($user_cols)->first();
            if ($comment_user && in_array((int) $comment_user->id, $blocked, true)) continue;

            $answers_array = [];
            foreach ($comment->answers as $ans) {
                $ans_user = $ans->user()->select($user_cols)->first();
                if ($ans_user && in_array((int) $ans_user->id, $blocked, true)) continue;

                $ans->makeHidden(['email', 'pivot']);
                array_push($answers_array, [
                    'answer' => $ans,
                    'user' => $ans_user,
                ]);
            }

            $comment->unsetRelation('answers');

            array_push($comment_array, [
                'comment' => $comment,
                'user' => $comment_user,
                'answers' => $answers_array
            ]);
        }

        return $comment_array;
    }
    

    public function create_comment(Request $request)
    {
        // mobile / older clients may leave answer_array out — that used to be a 500 after the insert
        $is_answer = (bool) data_get($request->answer_array, 'answer');
        $parent = null;
        $replied_to = null;

        if ($is_answer) {
            $target_id = (int) data_get($request->answer_array, 'comment_id');
            $parent = ArticleCommentAnswerService::resolve_parent($target_id, $request->article_id);
            if (!$parent) {
                return response()->json(['message' => 'This comment can no longer be answered', 'code' => 'parent_missing'], 422);
            }
            $replied_to = $target_id !== $parent->id ? Comment::find($target_id) : null;

            // a climber the parent comment's author blocked can't answer it
            if ($viewer = UserBlockService::viewer()) {
                $author_ids = Article_comment_user::whereIn('comment_id', array_filter([$parent->id, $replied_to?->id]))->pluck('user_id');
                foreach ($author_ids as $author_id) {
                    if (UserBlockService::has_blocked($author_id, $viewer->id)) {
                        return response()->json(['message' => "You can't reply to this comment", 'code' => 'blocked'], 403);
                    }
                }
            }
        }

        $return = CommentService::create_comment($request, Comment::class, Article_comment_user::class, 'article', 'comment');

        if ($return instanceof \Illuminate\Http\JsonResponse) {
            return $return;
        }
        // banned / too many violations / validation: a plain message, nothing was saved
        if (!is_array($return)) {
            return $return;
        }

        if ($is_answer) {
            // links the reply and mails the parent's author (now, or after a guest confirms their e-mail)
            ArticleCommentAnswerService::attach($return['new_comment_id'], $parent, $replied_to);
        }

        return $return['message'];
    }

    public function get_actyve_comment($comment_id)
    {
        return Comment::where('id',strip_tags($comment_id))->first();
    }

    public function add_comment_complaint(Request $request)
    {
        return CommentService::add_complaint($request, Article_comment_complaint::class, 'article', 'comment');
    }


    public function confirm_email(Request $request)
    {
        $email = $request->route('email') ?? $request->email;
        $commentId = $request->comment_id;
        $token = $request->token;

        $expectedToken = hash_hmac('sha256', $email . '|' . $commentId, config('app.key'));
        if (!hash_equals($expectedToken, (string)($token ?? ''))) {
            return response()->json(['message' => 'Invalid verification link'], 400);
        }

        return CommentService::confirm_email($email);
    }
}