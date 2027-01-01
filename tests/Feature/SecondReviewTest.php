<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Comments can't be faked or un-hidden, public lists carry no drafts, codes or e-mails. */
class SecondReviewTest extends TestCase
{
    use DatabaseTransactions;

    private int $article;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        Cache::setDefaultDriver('array');
        config(['services.recaptcha_v3.secret_key' => null]);
        Notification::fake();
        $_SERVER['HTTP_HOST'] ??= 'climbing.test';
        $this->article = (int) DB::table('articles')->where('published', 1)->value('id');
    }

    private function user(array $permissions = []): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'Real', 'surname' => 'Owner', 'email' => 'rev-' . Str::random(10) . '@example.test', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'birthday' => '1990-01-01', 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissions as [$subject, $action]) {
            DB::table('user_permissions')->insert(['user_id' => $id, 'permission_id' => DB::table('permissions')->where(compact('subject', 'action'))->value('id')]);
        }
        return User::find($id);
    }

    private function as(?User $user): array
    {
        $this->app['auth']->forgetGuards();
        return $user ? ['Authorization' => 'Bearer ' . $user->createToken('t')->plainTextToken] : [];
    }

    private function write(string $url, string $email, ?User $as = null)
    {
        return $this->postJson($url, ['data' => ['name' => 'Some', 'surname' => 'Body', 'email' => $email, 'text' => 'review text'] + (str_contains($url, 'feedback') ? ['stars' => 5, 'have_product' => 0] : [])], $this->as($as));
    }

    public function test_a_guest_cannot_write_as_a_registered_user(): void
    {
        $owner = $this->user();
        $product = (int) DB::table('products')->where('published', 1)->value('id');
        foreach (['article_comments' => '/api/set_guide_comment_by_gest/create_comment/' . $this->article, 'product_feedbacks' => '/api/set_product_feedback_by_gest/create_feedback/' . $product] as $table => $url) {
            $this->write($url, strtoupper($owner->email))->assertStatus(422)->assertJsonPath('code', 'login_required')->assertJsonStructure(['errors' => ['data.email']]);
            $this->assertDatabaseMissing($table, ['email' => strtoupper($owner->email)]);

            $this->write($url, $owner->email, $owner)->assertOk();
            $this->assertDatabaseHas($table, ['email' => $owner->email, 'published' => 1]);

            $guest = 'guest-' . Str::random(8) . '@example.test';
            $this->write($url, $guest)->assertOk();
            $this->assertDatabaseHas($table, ['email' => $guest, 'published' => 0]);
        }
    }

    public function test_confirming_needs_the_signed_link_and_keeps_hidden_rows_hidden(): void
    {
        $guest = 'guest-' . Str::random(8) . '@example.test';
        $url = '/api/set_guide_comment_by_gest/create_comment/' . $this->article;
        $this->write($url, $guest)->assertOk();
        $this->write($url, $guest)->assertOk();
        $this->write($url, $guest)->assertOk();
        [$waiting, $hidden, $deleted] = DB::table('article_comments')->where('email', $guest)->orderBy('id')->pluck('id')->all();
        DB::table('article_comments')->where('id', $hidden)->update(['admin_hidden' => 1]);
        DB::table('article_comments')->where('id', $deleted)->update(['deleted_reason' => 'spam']);
        $feedback = DB::table('product_feedbacks')->insertGetId(['product_id' => DB::table('products')->value('id'), 'name' => 'G', 'surname' => 'G', 'email' => $guest, 'text' => 'x', 'stars' => 1, 'published' => 0, 'admin_hidden' => 1]);
        $published = fn () => DB::table('article_comments')->whereIn('id', [$waiting, $hidden, $deleted])->orderBy('id')->pluck('published')->map(fn ($p) => (int) $p)->all();

        // the unsigned route is gone
        $this->assertContains($this->postJson('/api/set_product_feedback_by_gest/confirm_email/' . $guest)->status(), [404, 405]);
        $this->postJson('/api/set_guide_comment/confirm_email/' . $guest, ['comment_id' => $waiting, 'token' => 'wrong'])->assertStatus(400);
        $this->assertSame([0, 0, 0], $published());

        $this->postJson('/api/set_guide_comment/confirm_email/' . $guest, ['comment_id' => $waiting, 'token' => hash_hmac('sha256', $guest . '|' . $waiting, config('app.key'))])->assertOk();
        $this->assertSame([1, 0, 0], $published());
        $this->assertSame(0, (int) DB::table('product_feedbacks')->where('id', $feedback)->value('published'));
    }

    public function test_public_product_reviews_have_no_email(): void
    {
        $product = (int) DB::table('products')->value('id');
        DB::table('product_feedbacks')->insert(['product_id' => $product, 'name' => 'Nino', 'surname' => 'G', 'email' => 'secret-rev@example.test', 'text' => 'great', 'stars' => 5, 'published' => 1]);
        $res = $this->getJson('/api/get_product/get_product_feedback/get_product_feedbacks/' . $product)->assertOk();
        $this->assertSame('Nino', $res->json('0.feedback.name'));
        $this->assertStringNotContainsString('secret-rev', $res->getContent());
        $this->assertArrayNotHasKey('email', $res->json('0.feedback'));
    }

    public function test_sale_codes_are_for_staff_only(): void
    {
        $url = '/api/get_sale_code/get_all_sale_code';
        $this->getJson($url)->assertStatus(401);
        $this->getJson($url, $this->as($this->user()))->assertStatus(403);
        $this->getJson($url, $this->as($this->user([['sale_code', 'show']])))->assertOk();
    }

    public function test_a_title_cannot_close_the_json_ld_block(): void
    {
        $tour = DB::table('tours')->where('published', 1)->first();
        DB::table('locale_tours')->where('id', $tour->us_tour_id)->update(['title' => 'Trip </script><b id=probe>']);
        $html = $this->get('http://' . config('app.shop_url') . '/tour/' . $tour->url_title)->assertOk()->getContent();

        $this->assertStringNotContainsString('<b id=probe>', $html);
        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $blocks);
        $this->assertGreaterThan(2, count($blocks[1]));
        foreach ($blocks[1] as $json) $this->assertNotNull(json_decode($json), 'valid JSON-LD');
        $this->assertStringContainsString('Trip </script><b id=probe>', implode(' ', array_map(fn ($j) => json_encode(json_decode($j), JSON_UNESCAPED_SLASHES), $blocks[1])));
    }

    public function test_drafts_are_listed_for_staff_only(): void
    {
        $visitor = $this->user();
        $article = DB::table('articles')->where('category', 'mount_route')->where('published', 1)->first();
        $mount = DB::table('article_mount')->where('article_id', $article->id)->value('mount_id');
        $outdoor = DB::table('articles')->join('article_region', 'article_region.article_id', '=', 'articles.id')->where('category', 'outdoor')->where('published', 1)->first(['articles.id', 'region_id']);
        $tour = DB::table('tours')->where('published', 1)->first();
        $ids = [
            'articles' => [$article->id, $outdoor->id], 'tours' => [$tour->id],
            'services' => [DB::table('services')->where('published', 1)->value('id')],
            'events' => [DB::table('events')->where('published', 1)->where('category', 'event')->value('id')],
            'mounts' => [DB::table('mounts')->value('id')],
            'suport_local_bisneses' => [DB::table('suport_local_bisneses')->where('published', 1)->value('id')],
            'sectors' => [DB::table('sectors')->where('published', 1)->value('id')],
        ];
        foreach ($ids as $table => $list) DB::table($table)->whereIn('id', $list)->update(['published' => 0]);

        $lists = [
            ['/api/get_article/get_category_articles/mount_route', $article->id, 'article'],
            ["/api/get_mount_route/get_filtred_mount_routes/us/$mount/0", $article->id, 'article'],
            ["/api/get_mount_route/get_filtred_mount_routes/us/$mount/all", $article->id, 'article'],
            ["/api/get_outdoor/get_filtred_outdoor_spots/us/{$outdoor->region_id}/0", $outdoor->id, 'article'],
            ['/api/get_tour/get_all_tours', $tour->id, 'tour'],
            ['/api/get_service/get_all_services', $ids['services'][0], 'services'],
            ['/api/get_event/get_all_events', $ids['events'][0], 'event'],
            ['/api/get_mount/get_all_mount', $ids['mounts'][0], 'mount_massive'],
            ['/api/get_bisnes/get_local_bisneses', $ids['suport_local_bisneses'][0], 'local_bisnes'],
            ['/api/get_sector/get_all_sectors', $ids['sectors'][0], 'sector'],
        ];
        $has = fn ($res, $id) => collect($res->assertOk()->json())->contains(fn ($r) => ($r['global_data']['id'] ?? $r['area']['global_data']['id'] ?? $r['id'] ?? null) === $id);
        foreach ($lists as [$url, $id, $subject]) {
            $this->assertFalse($has($this->getJson($url, $this->as(null)), $id), "guest: $url");
            $this->assertFalse($has($this->getJson($url, $this->as($visitor)), $id), "visitor: $url");
            $this->assertTrue($has($this->getJson($url, $this->as($this->user([[$subject, 'show']]))), $id), "staff: $url");
        }

        $page = '/api/get_tour/get_tour/us/' . $tour->url_title;
        $this->getJson($page, $this->as(null))->assertNotFound();
        $this->getJson($page, $this->as($this->user([['tour', 'show']])))->assertOk();
        DB::table('tours')->where('id', $tour->id)->update(['published' => 2]);   // public by URL
        $this->getJson($page, $this->as(null))->assertOk();
    }
}
