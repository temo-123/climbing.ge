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
use App\Services\PermissionService;
use App\Services\UserBlockService;

use App\Notifications\comments\CommentAnswerNotification;

class CommentController extends Controller
{
    public function get_all_comments()
    {
        if ($auth = PermissionService::authorize('comment', 'show')) return $auth;

        if(Comment::count() > 0){
            $all_comments = Comment::latest()->get();

            $comments = [];
            foreach ($all_comments as $comment) {
                
                array_push($comments, [
                    'comment' => $comment, 
                    'global_article' => $comment->article,
                ]);
            }
            
            return $comments;
        }
    }

    public function get_user_comments()
    {
        $user = auth('sanctum')->user();

        $comments = [];
        foreach ($user->article_comments as $comment) {
            $comments[] = [
                'id' => $comment->id,
                'comment' => $comment,
                // the article may be gone (deleted spot) — that used to be a 500 for the whole list
                'locale_article' => $comment->article?->us_article,
                'global_article' => $comment->article,
            ];
        }

        return $comments;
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
        // a climber the parent comment's author blocked can't answer it
        if (!empty($request->answer_array['answer']) && ($viewer = UserBlockService::viewer())) {
            $parent_author_id = Article_comment_user::where('comment_id', $request->answer_array['comment_id'] ?? 0)->value('user_id');
            if ($parent_author_id && UserBlockService::has_blocked($parent_author_id, $viewer->id)) {
                return response()->json(['message' => "You can't reply to this comment", 'code' => 'blocked'], 403);
            }
        }

        $return = CommentService::create_comment($request, Comment::class, Article_comment_user::class, 'article', 'comment');

        if ($return instanceof \Illuminate\Http\JsonResponse) {
            return $return;
        }

        if($request->answer_array['answer']){
            $new_answer = new Article_comment_answer;
            $new_answer['answer_id'] = $return['new_comment_id'];
            $new_answer['comment_id'] = $request->answer_array['comment_id'];
            $new_answer->save();

            $comment = Comment::where("id", '=', $new_answer['comment_id'])->first();
            $article = Article::where("id", '=', $comment['article_id'])->first();
            $us_article = $article->global_article_us;
            
            $info = [
                'us_article_title' => $us_article['title'],
                'url_title' => $article->url_title,
                'category' => $article->category
            ];
            Notification::route('mail', $comment->email)->notify(new CommentAnswerNotification($info));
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