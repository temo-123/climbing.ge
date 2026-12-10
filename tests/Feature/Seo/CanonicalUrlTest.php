<?php

namespace Tests\Feature\Seo;

use App\Models\Guide\Article;
use App\Models\Shop\Product;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * One URL per page and real status codes (docs/FUNCTIONS_DOCS/global/seo_crawler_html.md):
 * 301 for duplicates (www, trailing slash, /en, case), 404 for unknown paths, https URLs
 * when FORCE_HTTPS is on.
 */
class CanonicalUrlTest extends TestCase
{
    use DatabaseTransactions;

    private function site(string $path = ''): string
    {
        return 'http://' . config('app.site_url') . $path;
    }

    public function test_duplicate_url_forms_redirect_once_to_the_clean_url(): void
    {
        $clean = $this->site('/outdoor');
        // (trailing "/" and "//" can't be sent from here: the test client trims them — curl-checked)
        foreach (['/en/outdoor', '/us/outdoor', '/ru/outdoor', '/en'] as $path) {
            if ($path === '/en') {
                $this->get($this->site($path))->assertStatus(301)->assertRedirect($this->site('/'));
                continue;
            }
            $this->get($this->site($path))->assertStatus(301)->assertRedirect($clean);
        }
        $this->get($this->site('/KA/outdoor'))->assertStatus(301)->assertRedirect($this->site('/ka/outdoor'));
        $this->get('http://www.' . config('app.site_url') . '/outdoor')->assertStatus(301)->assertRedirect($clean);
    }

    public function test_clean_urls_and_api_are_left_alone(): void
    {
        $this->get($this->site('/outdoor'))->assertOk();
        $this->get($this->site('/ka'))->assertOk();
        $this->get($this->site('/'))->assertOk();
        $this->get($this->site('/api/get_guide/nope/'))->assertStatus(404);   // API: not redirected
    }

    public function test_unknown_paths_answer_404_with_noindex(): void
    {
        $this->get($this->site('/no-such-page-xyz'))->assertStatus(404)->assertSee('noindex, follow', false);
        $this->get($this->site('/ka/outdoor/a/b'))->assertStatus(404);
        $this->get('http://' . config('app.shop_url') . '/no-such-page')->assertStatus(404);
        $this->get($this->site('/ka/404'))->assertStatus(404);   // the SPA catch-all's Georgian 404 page: no soft 404
    }

    public function test_search_and_utility_pages_are_noindex_but_legal_pages_are_indexable(): void
    {
        $this->get($this->site('/search_articles'))->assertOk()->assertSee('noindex, follow', false);
        $this->get($this->site('/climber/1'))->assertOk()->assertSee('noindex, follow', false);
        $this->get($this->site('/terms_of_use'))->assertOk()->assertSee('<title>Terms of Use | climbing.ge</title>', false);
    }

    public function test_slug_in_wrong_case_or_wrong_category_redirects_to_the_real_url(): void
    {
        $article = Article::where('category', 'outdoor')->where('published', 1)->get(['id', 'category', 'url_title'])
            ->first(fn ($a) => strtoupper($a->url_title) !== $a->url_title);
        if (! $article) {
            $this->markTestSkipped('no published outdoor article');
        }
        $real = $this->site('/outdoor/' . rawurlencode($article->url_title));
        $this->get($this->site('/outdoor/' . rawurlencode(strtoupper($article->url_title))))->assertStatus(301)->assertRedirect($real);
        $this->get($this->site('/indoor/' . rawurlencode($article->url_title)))->assertStatus(301)->assertRedirect($this->site('/outdoor/' . rawurlencode($article->url_title)));
    }

    public function test_force_https_makes_canonical_and_og_urls_https(): void
    {
        config(['app.force_https' => true]);
        $product = Product::where('published', 1)->first();
        if (! $product) {
            $this->markTestSkipped('no published product');
        }
        $res = $this->get('http://' . config('app.shop_url') . '/product/' . rawurlencode($product->url_title))->assertOk();
        $res->assertSee('<meta property="og:url" content="https://' . config('app.shop_url') . '/product/', false);
        $res->assertDontSee('content="http://' . config('app.shop_url') . '/product/', false);
    }

    public function test_llms_txt_is_generated_per_host(): void
    {
        $this->get($this->site('/llms.txt'))->assertOk()->assertSee('# Climbing.ge — Georgian Climbing Guidebook', false);
        $this->get('http://' . config('app.shop_url') . '/llms.txt')->assertOk()->assertSee('# Climbing.ge Shop', false);
        $this->get($this->site('/abcdefgh1234.txt'))->assertStatus(404);   // not the IndexNow key
    }

    public function test_internal_links_in_texts_point_straight_at_the_final_url(): void
    {
        config(['app.force_https' => true]);
        $this->assertSame('https://climbing.ge/ka/outdoor/x', \App\Services\Seo\SeoPageBody::internal('http://www.climbing.ge/ka/outdoor/x'));
        $this->assertSame('https://shop.climbing.ge/products?a=1', \App\Services\Seo\SeoPageBody::internal('http://shop.climbing.ge/products?a=1'));
        $this->assertSame('http://example.com/a', \App\Services\Seo\SeoPageBody::internal('http://example.com/a'));
        $this->assertSame('http://notclimbing.ge/a', \App\Services\Seo\SeoPageBody::internal('http://notclimbing.ge/a'));
    }

    public function test_georgian_page_with_an_english_title_gets_the_georgian_section_name(): void
    {
        $product = \App\Models\Shop\Product::where('published', 1)->with('ka_product')->get()
            ->first(fn ($p) => $p->ka_product && ! preg_match('/\p{Georgian}/u', (string) $p->ka_product->title));
        if (! $product) {
            $this->markTestSkipped('every product has a Georgian title');
        }
        $html = $this->get('http://' . config('app.shop_url') . '/ka/product/' . rawurlencode($product->url_title))->assertOk()->getContent();
        preg_match('#<title>([^<]*)</title>#', $html, $m);
        $this->assertMatchesRegularExpression('/\p{Georgian}/u', html_entity_decode($m[1]));
    }
}
