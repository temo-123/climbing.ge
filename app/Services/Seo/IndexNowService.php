<?php

namespace App\Services\Seo;

use App\Models\Blog\Post;
use App\Models\Films\Film;
use App\Models\Guide\Article;
use App\Models\Guide\Event;
use App\Models\Shop\Product;
use App\Models\Shop\Service;
use App\Models\Shop\Tour;
use App\Models\Summit\Summit;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * IndexNow (https://www.indexnow.org): tells Bing, Yandex, Seznam, Naver… right away that a URL
 * was added, changed or removed, instead of waiting for their next crawl. One POST per host to
 * api.indexnow.org is shared with every participating engine. Google does not take part — for
 * Google the sitemap's <lastmod> is the signal.
 *
 * The key is proven by https://<host>/<key>.txt (routes/web.php). `php artisan app:indexnow`
 * sends the pages changed in the last hour (scheduled hourly) or, with --all, every sitemap URL.
 * Docs: docs/FUNCTIONS_DOCS/global/indexnow.md
 */
class IndexNowService
{
    /** article category → its detail URL segment (same as SeoService::ARTICLE_PATHS) */
    private const ARTICLE_PATHS = [
        'outdoor' => 'outdoor', 'mount_route' => 'mountaineering', 'indoor' => 'indoor', 'ice' => 'ice',
        'other' => 'other', 'spot_projects' => 'spot_project', 'partners' => 'partner',
        'special' => 'special_article', 'news' => 'news', 'tech_tip' => 'tech_tip',
    ];

    public static function key(): ?string
    {
        $key = (string) config('services.indexnow.key');
        return preg_match('/^[A-Za-z0-9-]{8,128}$/', $key) ? $key : null;
    }

    /**
     * Submit absolute URLs, grouped per host (the protocol takes one host per request,
     * ≤ 10 000 URLs). Returns [host => HTTP status].
     */
    public static function submit(array $urls): array
    {
        $key = self::key();
        if (! $key) {
            return [];
        }
        $byHost = [];
        foreach (array_unique($urls) as $url) {
            $host = parse_url($url, PHP_URL_HOST);
            if ($host) {
                $byHost[$host][] = $url;
            }
        }

        $result = [];
        foreach ($byHost as $host => $list) {
            foreach (array_chunk($list, 10000) as $chunk) {
                try {
                    $res = Http::timeout(30)->acceptJson()->post(config('services.indexnow.endpoint'), [
                        'host'        => $host,
                        'key'         => $key,
                        'keyLocation' => 'https://' . $host . '/' . $key . '.txt',
                        'urlList'     => array_values($chunk),
                    ]);
                    $result[$host] = $res->status();
                    // 200 / 202 = accepted; 403 = key file not found; 422 = URLs not on this host; 429 = too many
                    if (! in_array($res->status(), [200, 202], true)) {
                        Log::warning('IndexNow ' . $host . ' answered ' . $res->status() . ': ' . mb_substr($res->body(), 0, 300));
                    }
                } catch (\Throwable $e) {
                    $result[$host] = 0;
                    Log::warning('IndexNow ' . $host . ' failed: ' . $e->getMessage());
                }
            }
        }
        return $result;
    }

    /**
     * en + ka URLs of every content record changed since $since — published ones (new or
     * edited) and unpublished / "public by URL only" ones (they now answer 404 / noindex, so
     * the engines should drop them).
     */
    public static function changedSince(\DateTimeInterface $since): array
    {
        $https = 'https://';
        $site = $https . config('app.site_url');
        $shop = $https . config('app.shop_url');
        $urls = [];
        $add  = function (string $base, string $segment, ?string $slug) use (&$urls) {
            if ($slug === null || $slug === '') return;
            $urls[] = $base . '/' . $segment . '/' . rawurlencode($slug);
            $urls[] = $base . '/ka/' . $segment . '/' . rawurlencode($slug);
        };

        Article::where('updated_at', '>=', $since)->get(['category', 'url_title'])
            ->each(fn ($a) => isset(self::ARTICLE_PATHS[$a->category]) && $add($site, self::ARTICLE_PATHS[$a->category], $a->url_title));
        Event::where('updated_at', '>=', $since)->pluck('url_title')->each(fn ($s) => $add($site, 'event', $s));
        Product::where('updated_at', '>=', $since)->pluck('url_title')->each(fn ($s) => $add($shop, 'product', $s));
        Service::where('updated_at', '>=', $since)->pluck('url_title')->each(fn ($s) => $add($shop, 'service', $s));
        Tour::where('updated_at', '>=', $since)->pluck('url_title')->each(fn ($s) => $add($shop, 'tour', $s));
        Post::where('updated_at', '>=', $since)->pluck('url_title')->each(fn ($s) => $add($https . config('app.blog_url'), 'post', $s));
        Summit::where('updated_at', '>=', $since)->pluck('url_title')->each(fn ($s) => $add($https . config('app.summit_url'), 'summit', $s));
        Film::where('updated_at', '>=', $since)->pluck('url_title')->each(fn ($s) => $add($https . config('app.films_url'), 'film', $s));

        return array_values(array_unique($urls));
    }

    /** Every <loc> of the generated sitemap files (for a first full submission). */
    public static function sitemapUrls(): array
    {
        $urls = [];
        foreach (['guide', 'shop', 'blog', 'summit', 'films'] as $name) {
            $file = public_path($name . '-sitemap.xml');
            if (is_file($file) && preg_match_all('#<loc>([^<]+)</loc>#', (string) file_get_contents($file), $m)) {
                array_push($urls, ...array_map(fn ($u) => html_entity_decode($u, ENT_QUOTES | ENT_XML1), $m[1]));
            }
        }
        return array_values(array_unique($urls));
    }
}
