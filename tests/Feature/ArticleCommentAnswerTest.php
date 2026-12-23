<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Guide\Comment;
use App\Notifications\comments\CommentAnswerNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Guide comments: timestamps, input whitelist, replies + the reply mail.
 * docs/FUNCTIONS_DOCS/guide/article_comments.md
 */
class ArticleCommentAnswerTest extends TestCase
{
    use DatabaseTransactions;

    private const H = ['Accept' => 'application/json'];

    private int $article_id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        \Illuminate\Support\Facades\Cache::setDefaultDriver('array');
        // blank reCAPTCHA secret = "not configured" (ReCaptchaV3Service reads config, reset per test)
        config(['services.recaptcha_v3.secret_key' => '', 'services.recaptcha_v3.mobile_secret_key' => '']);

        $this->article_id = (int) DB::table('articles')->whereNotNull('us_article_id')->value('id');
        $this->assertNotEmpty($this->article_id, 'needs at least one article in the dev DB');
    }


    private function user(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Cmt', 'surname' => 'T' . Str::random(4), 'email' => 'cmt-' . Str::random(10) . '@example.test',
            'password' => bcrypt('secret'), 'email_verified_at' => now(), 'birthday' => '1990-01-01',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return User::find($id);
    }

    private function post_comment(User $user, string $text, array $answer = ['answer' => false, 'comment_id' => 0], array $extra = [])
    {
        Sanctum::actingAs($user);
        return $this->postJson('/api/set_guide_comment_by_gest/create_comment/' . $this->article_id, [
            'data' => array_merge(['name' => $user->name, 'surname' => $user->surname, 'email' => $user->email, 'text' => $text], $extra),
            'answer_array' => $answer,
        ], self::H);
    }

    public function test_comment_gets_created_at_and_ignores_protected_fields(): void
    {
        $user = $this->user();
        $this->post_comment($user, 'hello', extra: ['admin_hidden' => 1, 'deleted_reason' => 'x'])->assertOk();

        $comment = Comment::where('email', $user->email)->latest('id')->first();
        $this->assertNotNull($comment->created_at);
        $this->assertSame(0, (int) $comment->admin_hidden);
        $this->assertNull($comment->deleted_reason);
        $this->assertSame(1, (int) $comment->published);
    }

    public function test_reply_mails_the_parent_author(): void
    {
        Notification::fake();
        $author = $this->user();
        $replier = $this->user();

        $this->post_comment($author, 'parent')->assertOk();
        $parent = Comment::where('email', $author->email)->latest('id')->first();

        $this->post_comment($replier, 'the reply', ['answer' => true, 'comment_id' => $parent->id])->assertOk();
        $reply = Comment::where('email', $replier->email)->latest('id')->first();

        $this->assertDatabaseHas('article_comment_answers', ['comment_id' => $parent->id, 'answer_id' => $reply->id]);
        Notification::assertSentOnDemand(CommentAnswerNotification::class, function ($n, $channels, $notifiable) use ($author) {
            return ($notifiable->routes['mail'] ?? null) === $author->email && $n->answer_text === 'the reply';
        });
    }

    public function test_reply_to_a_reply_hangs_under_the_top_comment(): void
    {
        Notification::fake();
        $a = $this->user();
        $b = $this->user();
        $c = $this->user();

        $this->post_comment($a, 'top')->assertOk();
        $top = Comment::where('email', $a->email)->latest('id')->first();
        $this->post_comment($b, 'first reply', ['answer' => true, 'comment_id' => $top->id])->assertOk();
        $first = Comment::where('email', $b->email)->latest('id')->first();

        $this->post_comment($c, 'second reply', ['answer' => true, 'comment_id' => $first->id])->assertOk();
        $second = Comment::where('email', $c->email)->latest('id')->first();

        $this->assertDatabaseHas('article_comment_answers', ['comment_id' => $top->id, 'answer_id' => $second->id]);
        // the person actually answered (b) gets the mail
        Notification::assertSentOnDemand(CommentAnswerNotification::class, fn ($n, $ch, $to) => ($to->routes['mail'] ?? null) === $b->email);
    }

    public function test_guest_reply_to_a_reply_mails_the_answered_person_after_confirmation(): void
    {
        Notification::fake();
        $a = $this->user();
        $b = $this->user();
        $this->post_comment($a, 'top')->assertOk();
        $top = Comment::where('email', $a->email)->latest('id')->first();
        $this->post_comment($b, 'first reply', ['answer' => true, 'comment_id' => $top->id])->assertOk();
        $first = Comment::where('email', $b->email)->latest('id')->first();
        Notification::fake();   // forget b's mail to a

        // an unconfirmed guest answers b's reply: nothing is sent yet
        $guest_id = DB::table('article_comments')->insertGetId([
            'name' => 'Guest', 'surname' => 'G', 'email' => 'guest-' . Str::random(8) . '@example.test', 'text' => 'guest reply',
            'published' => 0, 'article_id' => $this->article_id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        \App\Services\ArticleCommentAnswerService::attach($guest_id, $top, $first);
        $this->assertDatabaseHas('article_comment_answers', ['comment_id' => $top->id, 'answer_id' => $guest_id, 'replied_to_id' => $first->id]);
        Notification::assertNothingSent();

        // the guest confirms → b (the person answered) gets the mail, not a
        DB::table('article_comments')->where('id', $guest_id)->update(['published' => 1]);
        \App\Services\ArticleCommentAnswerService::notify_published_answers([$guest_id]);
        Notification::assertSentOnDemand(CommentAnswerNotification::class, fn ($n, $ch, $to) => ($to->routes['mail'] ?? null) === $b->email);
        Notification::assertSentOnDemandTimes(CommentAnswerNotification::class, 1);
    }

    public function test_reply_mail_is_in_georgian_for_a_ka_author(): void
    {
        Notification::fake();
        $author = $this->user();
        $author->forceFill(['lang' => 'ka'])->save();
        $replier = $this->user();

        $this->post_comment($author, "line one\nline two")->assertOk();
        $parent = Comment::where('email', $author->email)->latest('id')->first();
        $this->post_comment($replier, 'the reply', ['answer' => true, 'comment_id' => $parent->id])->assertOk();

        $sent = null;
        Notification::assertSentOnDemand(CommentAnswerNotification::class, function ($n) use (&$sent) { $sent = $n; return true; });
        $this->assertSame('ka', $sent->locale);
        $this->assertStringContainsString('/ka/', $sent->url, 'opens the Georgian page');

        $mail = $sent->toMail(Notification::route('mail', $author->email));
        $this->assertSame('💬 შენს კომენტარს უპასუხეს', $mail->subject);
        $html = (string) $mail->render();
        $this->assertStringContainsString('პასუხის ნახვა', $html);
        $this->assertStringContainsString($replier->name, $html);
        $this->assertMatchesRegularExpression('~line one<br ?/?>~', $html, 'the quoted comment keeps its line breaks');

        // an English author → English mail and link
        $en = new CommentAnswerNotification(['us_article_title' => 'T', 'url_title' => 'x', 'category' => 'outdoor', 'url' => 'https://climbing.ge/outdoor/x', 'replier_name' => 'R', 'answer_text' => 'a']);
        $mail = $en->toMail(Notification::route('mail', 'x@example.test'));
        $this->assertSame('💬 Someone replied to your comment', $mail->subject);
        $this->assertStringContainsString('Read the reply', (string) $mail->render());
    }

    public function test_no_mail_when_replying_to_yourself(): void
    {
        Notification::fake();
        $author = $this->user();

        $this->post_comment($author, 'parent')->assertOk();
        $parent = Comment::where('email', $author->email)->latest('id')->first();
        $this->post_comment($author, 'me again', ['answer' => true, 'comment_id' => $parent->id])->assertOk();

        Notification::assertNothingSent();
    }

    public function test_missing_answer_array_and_unknown_parent(): void
    {
        $user = $this->user();
        Sanctum::actingAs($user);

        // mobile clients may omit answer_array
        $this->postJson('/api/set_guide_comment_by_gest/create_comment/' . $this->article_id, [
            'data' => ['name' => $user->name, 'surname' => $user->surname, 'email' => $user->email, 'text' => 'no answer_array'],
        ], self::H)->assertOk();

        $this->post_comment($user, 'orphan', ['answer' => true, 'comment_id' => 999999999])
            ->assertStatus(422)->assertJson(['code' => 'parent_missing']);
    }

    public function test_user_comment_list_has_article_and_reply_info(): void
    {
        $a = $this->user();
        $b = $this->user();
        $this->post_comment($a, 'top')->assertOk();
        $top = Comment::where('email', $a->email)->latest('id')->first();
        $this->post_comment($b, 'reply', ['answer' => true, 'comment_id' => $top->id])->assertOk();

        Sanctum::actingAs($b);
        $rows = $this->getJson('/api/get_article/get_guide_comment/get_user_comments', self::H)->assertOk()->json();

        $this->assertCount(1, $rows);
        $this->assertTrue($rows[0]['is_answer']);
        $this->assertSame($top->id, $rows[0]['reply_to']['id']);
        $this->assertNotEmpty($rows[0]['article_title']);
        $this->assertNotEmpty($rows[0]['created_date']);
    }

    public function test_author_can_delete_own_comment(): void
    {
        $user = $this->user();
        $this->post_comment($user, 'to delete')->assertOk();
        $comment = Comment::where('email', $user->email)->latest('id')->first();

        // article_comment_user FK used to be NO ACTION → 500 here
        Sanctum::actingAs($user);
        $this->deleteJson('/api/set_article/set_guide_comment/user_del_comment/' . $comment->id, [], self::H)->assertOk();

        $this->assertDatabaseMissing('article_comments', ['id' => $comment->id]);
        $this->assertDatabaseMissing('article_comment_user', ['comment_id' => $comment->id]);
    }
}
