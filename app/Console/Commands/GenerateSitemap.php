<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\SitemapIndex;
use Spatie\Sitemap\Tags\Url;
use Carbon\Carbon;

use App\Models\Guide\Article;
use App\Models\Guide\Event;
use App\Models\Guide\Suport_local_bisnes;

use App\Models\Blog\Post;

use App\Models\Shop\Product;
use App\Models\Shop\Service;
use App\Models\Shop\Tour;

use App\Models\Summit\Summit;

use App\Models\Films\Film;

class GenerateSitemap extends Command
{
    protected $signature   = 'app:generate-sitemap';
    protected $description = 'Generate XML sitemaps for all subdomains';

    private string $ssh;
    private string $siteUrl;
    private string $shopUrl;
    private string $blogUrl;
    private string $summitUrl;
    private string $filmsUrl;

    /** newest <lastmod> per sitemap file, for the sitemap index */
    private array $latest = [];
    private string $current = '';

    public function handle(): void
    {
        $this->ssh       = config('app.app_ssh', 'https://');
        $this->siteUrl   = config('app.site_url', 'climbing.ge');
        $this->shopUrl   = config('app.shop_url', 'shop.climbing.ge');
        $this->blogUrl   = config('app.blog_url', 'blog.climbing.ge');
        $this->summitUrl = config('app.summit_url', 'summit.climbing.ge');
        $this->filmsUrl  = config('app.films_url', 'films.climbing.ge');

        $this->generateGuideSitemap();
        $this->generateShopSitemap();
        $this->generateBlogSitemap();
        $this->generateSummitSitemap();
        $this->generateFilmsSitemap();
        $this->generateSitemapIndex();

        $this->info('All sitemaps generated successfully.');
    }

    // ── Guide (climbing.ge) ───────────────────────────────────────────────

    private function generateGuideSitemap(): void
    {
        $sitemap = Sitemap::create();
        $base    = $this->ssh . $this->siteUrl;
        $this->current = 'guide-sitemap.xml';

        // Home page — en/ka cross-linked via hreflang so Google treats them
        // as translations of one page instead of two separate, competing
        // results for the same query.
        $this->addBilingualUrl($sitemap, $base . '/', $base . '/ka', fn (string $url) =>
            Url::create($url)->setPriority(1.0)->setChangeFrequency(Url::CHANGE_FREQUENCY_WEEKLY));

        // Section (list) pages — what Google shows as sitelinks under the home result
        $this->addSections($sitemap, $base, [
            'outdoor' => 0.9, 'mountaineering' => 0.9, 'indoor' => 0.9, 'ice' => 0.9, 'events' => 0.8,
            'other' => 0.6, 'spot_projects' => 0.6, 'partners' => 0.6, 'about_us' => 0.5,
        ]);

        $categoryMap = [
            'outdoor'        => 'outdoor',
            'indoor'         => 'indoor',
            'ice'            => 'ice',
            'mount_route'    => 'mountaineering',
            'other'          => 'other',
            'news'           => 'news',
            'special'        => 'special_article',
            'tech_tip'       => 'tech_tip',
            'spot_projects'  => 'spot_project',   // detail route is spot_project/:url_title (the list is /spot_projects)
            'partners'       => 'partner',
        ];

        foreach ($categoryMap as $category => $segment) {
            Article::where('category', $category)
                ->where('published', true)
                ->get(['url_title', 'updated_at', 'image'])
                ->each(function (Article $a) use ($sitemap, $base, $segment, $category) {
                    $this->addBilingualUrl(
                        $sitemap,
                        $base . '/' . $segment . '/' . $this->slug($a->url_title),
                        $base . '/ka/' . $segment . '/' . $this->slug($a->url_title),
                        fn (string $url) => Url::create($url)
                            ->setPriority($this->articlePriority($segment))
                            ->setChangeFrequency(Url::CHANGE_FREQUENCY_MONTHLY)
                            ->setLastModificationDate($a->updated_at ?? Carbon::now()),
                        $this->images($base, 'images/' . $category . '_img/', [$a->image])
                    );
                });
        }

        // Events
        Event::where('published', true)
            ->get(['url_title', 'updated_at', 'image'])
            ->each(function (Event $e) use ($sitemap, $base) {
                $this->addBilingualUrl(
                    $sitemap,
                    $base . '/event/' . $this->slug($e->url_title),
                    $base . '/ka/event/' . $this->slug($e->url_title),
                    fn (string $url) => Url::create($url)
                        ->setPriority(0.8)
                        ->setChangeFrequency(Url::CHANGE_FREQUENCY_WEEKLY)
                        ->setLastModificationDate($e->updated_at ?? Carbon::now()),
                    $this->images($base, 'images/event_img/', [$e->image])
                );
            });

        // Local businesses have no page of their own (they open in a modal on their articles);
        // /local_bisnes/<slug> 301s to that article (SeoService::localBisnesRedirect) — not listed.

        $sitemap->writeToFile(public_path('guide-sitemap.xml'));
    }

    // ── Shop (shop.climbing.ge) ───────────────────────────────────────────

    private function generateShopSitemap(): void
    {
        $sitemap = Sitemap::create();
        $base    = $this->ssh . $this->shopUrl;
        $this->current = 'shop-sitemap.xml';

        $this->addHome($sitemap, $base);
        $this->addSections($sitemap, $base, [
            'products' => 0.9, 'services' => 0.8, 'tours' => 0.8, 'climbing_wall_colculator' => 0.7,
            'sale_products' => 0.6, 'outlet_products' => 0.5, 'about_us' => 0.5,
        ]);

        Product::where('published', true)->get(['id', 'url_title', 'updated_at'])->each(function (Product $p) use ($sitemap, $base) {
            $this->addBilingualUrl(
                $sitemap,
                $base . '/product/' . $this->slug($p->url_title),
                $base . '/ka/product/' . $this->slug($p->url_title),
                fn (string $url) => Url::create($url)
                    ->setPriority(0.9)
                    ->setChangeFrequency(Url::CHANGE_FREQUENCY_MONTHLY)
                    ->setLastModificationDate($p->updated_at ?? Carbon::now()),
                $p->photo_urls(5)   // already absolute + encoded
            );
        });

        Service::where('published', true)->with('service_images')->get(['id', 'url_title', 'updated_at'])->each(function (Service $s) use ($sitemap, $base) {
            $this->addBilingualUrl(
                $sitemap,
                $base . '/service/' . $this->slug($s->url_title),
                $base . '/ka/service/' . $this->slug($s->url_title),
                fn (string $url) => Url::create($url)
                    ->setPriority(0.7)
                    ->setChangeFrequency(Url::CHANGE_FREQUENCY_MONTHLY)
                    ->setLastModificationDate($s->updated_at ?? Carbon::now()),
                $this->images($base, 'images/service_img/', $s->service_images->pluck('image')->take(5)->all())
            );
        });

        Tour::where('published', true)->with('tour_images')->get(['id', 'url_title', 'updated_at'])->each(function (Tour $t) use ($sitemap, $base) {
            $this->addBilingualUrl(
                $sitemap,
                $base . '/tour/' . $this->slug($t->url_title),
                $base . '/ka/tour/' . $this->slug($t->url_title),
                fn (string $url) => Url::create($url)
                    ->setPriority(0.8)
                    ->setChangeFrequency(Url::CHANGE_FREQUENCY_MONTHLY)
                    ->setLastModificationDate($t->updated_at ?? Carbon::now()),
                $this->images($base, 'images/tour_img/', $t->tour_images->pluck('image')->take(5)->all())
            );
        });

        $sitemap->writeToFile(public_path('shop-sitemap.xml'));
    }

    // ── Blog (blog.climbing.ge) ───────────────────────────────────────────

    private function generateBlogSitemap(): void
    {
        $sitemap = Sitemap::create();
        $base    = $this->ssh . $this->blogUrl;
        $this->current = 'blog-sitemap.xml';

        $this->addHome($sitemap, $base);

        // Posts in both languages, cross-linked with hreflang like every other service.
        // Guide "news" articles are NOT listed here: the blog also shows them at /news/<slug>,
        // but their canonical is climbing.ge/news/<slug> (SeoService::forBlog), which is in
        // the guide sitemap — a sitemap lists canonical URLs only.
        Post::where('published', true)->get(['url_title', 'updated_at', 'image'])->each(function (Post $p) use ($sitemap, $base) {
            $this->addBilingualUrl(
                $sitemap,
                $base . '/post/' . $this->slug($p->url_title),
                $base . '/ka/post/' . $this->slug($p->url_title),
                fn (string $url) => Url::create($url)
                    ->setPriority(0.7)
                    ->setChangeFrequency(Url::CHANGE_FREQUENCY_MONTHLY)
                    ->setLastModificationDate($p->updated_at ?? Carbon::now()),
                $this->images($base, 'images/blog_img/', [$p->image])
            );
        });

        $sitemap->writeToFile(public_path('blog-sitemap.xml'));
    }

    // ── Summit (summit.climbing.ge) ───────────────────────────────────────

    private function generateSummitSitemap(): void
    {
        $sitemap = Sitemap::create();
        $base    = $this->ssh . $this->summitUrl;
        $this->current = 'summit-sitemap.xml';

        $this->addHome($sitemap, $base);
        $this->addSections($sitemap, $base, ['summits/list' => 0.8, 'summits/map' => 0.6, 'about_us' => 0.4]);

        Summit::where('published', true)->get(['url_title', 'updated_at', 'image'])->each(function (Summit $s) use ($sitemap, $base) {
            $this->addBilingualUrl(
                $sitemap,
                $base . '/summit/' . $this->slug($s->url_title),
                $base . '/ka/summit/' . $this->slug($s->url_title),
                fn (string $url) => Url::create($url)
                    ->setPriority(0.9)
                    ->setChangeFrequency(Url::CHANGE_FREQUENCY_MONTHLY)
                    ->setLastModificationDate($s->updated_at ?? Carbon::now()),
                $this->images($base, 'images/summit_img/', [$s->image])
            );
        });

        $sitemap->writeToFile(public_path('summit-sitemap.xml'));
    }

    // ── Films (films.climbing.ge) ──────────────────────────────────────────

    private function generateFilmsSitemap(): void
    {
        $sitemap = Sitemap::create();
        $base    = $this->ssh . $this->filmsUrl;
        $this->current = 'films-sitemap.xml';

        $this->addHome($sitemap, $base);
        $this->addSections($sitemap, $base, ['about_us' => 0.4]);

        Film::where('published', true)->get(['url_title', 'updated_at', 'image'])->each(function (Film $f) use ($sitemap, $base) {
            $this->addBilingualUrl(
                $sitemap,
                $base . '/film/' . $this->slug($f->url_title),
                $base . '/ka/film/' . $this->slug($f->url_title),
                fn (string $url) => Url::create($url)
                    ->setPriority(0.7)
                    ->setChangeFrequency(Url::CHANGE_FREQUENCY_MONTHLY)
                    ->setLastModificationDate($f->updated_at ?? Carbon::now()),
                $this->images($base, 'images/film_img/', [$f->image])
            );
        });

        $sitemap->writeToFile(public_path('films-sitemap.xml'));
    }

    // ── Sitemap index (sitemap.xml) ───────────────────────────────────────

    private function generateSitemapIndex(): void
    {
        $base = $this->ssh . $this->siteUrl;

        // <lastmod> = the newest page in each file (not "now" on every run — Google only trusts
        // lastmod that changes when the content does)
        $index = SitemapIndex::create();
        foreach ([
            'guide-sitemap.xml'  => $base,
            'shop-sitemap.xml'   => $this->ssh . $this->shopUrl,
            'blog-sitemap.xml'   => $this->ssh . $this->blogUrl,
            'summit-sitemap.xml' => $this->ssh . $this->summitUrl,
            'films-sitemap.xml'  => $this->ssh . $this->filmsUrl,
        ] as $file => $host) {
            $tag = \Spatie\Sitemap\Tags\Sitemap::create($host . '/' . $file);
            if (isset($this->latest[$file])) {
                $tag->setLastModificationDate($this->latest[$file]);
            }
            $index->add($tag);
        }
        $index->writeToFile(public_path('sitemap.xml'));
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    /**
     * Adds the en and ka variants of one piece of content, cross-linked via
     * hreflang (`addAlternate`) so Google indexes them as translations of
     * the same page rather than two separate results competing against
     * each other for the same query — this was previously missing, which
     * is a likely contributor to weak organic search performance on a
     * bilingual site with this much duplicate-shaped content.
     *
     * @param  callable(string $url): Url  $make  Builds a fresh Url for the given absolute URL.
     */
    private function addBilingualUrl(Sitemap $sitemap, string $enUrl, string $kaUrl, callable $make, array $images = []): void
    {
        foreach ([$enUrl, $kaUrl] as $url) {
            $tag = $make($url)
                ->addAlternate($enUrl, 'en')
                ->addAlternate($kaUrl, 'ka')
                ->addAlternate($enUrl, 'x-default');
            // image sitemap entries: photos of crags, summits, products → Google Images
            foreach ($images as $image) {
                $tag->addImage($image);
            }
            if ($tag->lastModificationDate && (! isset($this->latest[$this->current]) || $tag->lastModificationDate->gt($this->latest[$this->current]))) {
                $this->latest[$this->current] = $tag->lastModificationDate;
            }
            $sitemap->add($tag);
        }
    }

    /** Absolute URLs of the files that exist in public/$dir (names may hold "{…}", spaces…). */
    private function images(string $base, string $dir, array $files): array
    {
        $out = [];
        foreach (array_filter($files) as $file) {
            if (is_file(public_path($dir . $file))) {
                $out[] = $base . '/' . $dir . rawurlencode($file);
            }
        }
        return $out;
    }

    /** A service's home page ("/" and "/ka"), highest priority. */
    private function addHome(Sitemap $sitemap, string $base): void
    {
        $this->addBilingualUrl($sitemap, $base . '/', $base . '/ka', fn (string $url) =>
            Url::create($url)->setPriority(1.0)->setChangeFrequency(Url::CHANGE_FREQUENCY_WEEKLY));
    }

    /** Section / list pages ("/outdoor", "/products"…): path => priority. */
    private function addSections(Sitemap $sitemap, string $base, array $sections): void
    {
        foreach ($sections as $path => $priority) {
            $this->addBilingualUrl($sitemap, $base . '/' . $path, $base . '/ka/' . $path, fn (string $url) =>
                Url::create($url)->setPriority($priority)->setChangeFrequency(Url::CHANGE_FREQUENCY_WEEKLY));
        }
    }

    /**
     * Slug as a URL path segment — the same encoding SeoService::canonicalUrl() uses, so a
     * sitemap entry equals the page's canonical ("Climbing_In_Sveri(Chiatura)" →
     * "Climbing_In_Sveri%28Chiatura%29", '&' / '"' / non-Latin letters percent-encoded).
     */
    private function slug(?string $urlTitle): string
    {
        return rawurlencode((string) $urlTitle);
    }

    private function articlePriority(string $segment): float
    {
        return match ($segment) {
            'outdoor', 'mountaineering', 'indoor', 'ice', 'special_article' => 1.0,
            'other', 'spot_projects'                                         => 0.9,
            'partner'                                                        => 0.7,
            default                                                          => 0.7,
        };
    }
}
