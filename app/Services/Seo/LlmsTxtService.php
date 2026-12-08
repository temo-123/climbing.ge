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
use Illuminate\Support\Facades\Cache;

/**
 * /llms.txt for each public subdomain (https://llmstxt.org): a Markdown map of the site for AI
 * assistants and AI search (ChatGPT, Claude, Perplexity…), which mostly don't run the Vue app.
 * Built from the same published records as the sitemap, with the real URL patterns, so it can't
 * drift like the old hand-written public/llms.txt did (it listed /spot_projects/{slug} and
 * /local_bisnes/{slug}, neither of which is a page). Cached for an hour per host.
 * Docs: docs/FUNCTIONS_DOCS/global/seo_crawler_html.md#llmstxt
 */
class LlmsTxtService
{
    private const LIMIT = 300;

    /** article category → [detail path, heading] */
    private const ARTICLES = [
        'outdoor'       => ['outdoor', 'Rock climbing areas (crags)'],
        'mount_route'   => ['mountaineering', 'Mountaineering routes'],
        'indoor'        => ['indoor', 'Climbing gyms'],
        'ice'           => ['ice', 'Ice climbing and dry tooling'],
        'other'         => ['other', 'Other outdoor activities'],
        'spot_projects' => ['spot_project', 'Spot projects'],
        'tech_tip'      => ['tech_tip', 'Technical tips'],
        'special'       => ['special_article', 'Special articles'],
        'news'          => ['news', 'News'],
    ];

    public function forHost(string $host): ?string
    {
        $service = $this->service($host);
        if ($service === null) {
            return null;
        }
        return Cache::remember('llms_txt:' . md5($host), 3600, fn () => $this->build($service, $host));
    }

    private function service(string $host): ?string
    {
        return match ($host) {
            config('app.site_url')   => 'site',
            config('app.shop_url')   => 'shop',
            config('app.blog_url')   => 'blog',
            config('app.summit_url') => 'summit',
            config('app.films_url')  => 'films',
            default                  => null,
        };
    }

    private function build(string $service, string $host): string
    {
        $base = config('app.app_ssh', 'https://') . $host;
        $tpl  = json_decode((string) @file_get_contents(resource_path('lang/seo/en.json')), true) ?: [];
        $def  = $tpl['defaults'][$service] ?? [];

        $names = ['site' => 'Climbing.ge — Georgian Climbing Guidebook', 'shop' => 'Climbing.ge Shop', 'blog' => 'Climbing.ge Blog', 'summit' => 'Climbing.ge Summits', 'films' => 'Climbing.ge Films'];

        $out   = [];
        $out[] = '# ' . $names[$service];
        $out[] = '';
        $out[] = '> ' . $this->clean($def['description'] ?? 'Rock climbing, mountaineering and outdoor activities in Georgia (the country).');
        $out[] = '';
        $out[] = 'Climbing.ge is the bilingual (English / Georgian) climbing platform for Georgia (the country, in the Caucasus): '
            . 'a guidebook of crags, climbing gyms, ice climbing and mountaineering routes, a gear shop with guided tours, a blog, a summit log and a films portal.';
        $out[] = 'Every page has a Georgian version at the same path with a `/ka` prefix (e.g. `' . $base . '/ka`). Pages are server-rendered with their text and links, so they can be read without JavaScript.';
        $out[] = '';

        foreach ($this->sections($service, $base, $tpl) as $heading => $links) {
            if (! $links) {
                continue;
            }
            $out[] = '## ' . $heading;
            $out[] = '';
            foreach ($links as [$title, $url, $desc]) {
                $out[] = '- [' . $this->clean($title) . '](' . $url . ')' . ($desc !== '' ? ': ' . $desc : '');
            }
            $out[] = '';
        }

        $out[] = '## Other Climbing.ge sites';
        $out[] = '';
        foreach (['site' => 'Guidebook: crags, routes, gyms, ice, mountaineering, events', 'shop' => 'Shop: climbing gear, guided tours, services', 'blog' => 'Blog: stories and articles', 'summit' => 'Summits of Georgia: peaks, coordinates, ascent log', 'films' => 'Climbing and mountaineering films'] as $key => $label) {
            if ($key !== $service) {
                $h = config('app.' . ($key === 'site' ? 'site_url' : $key . '_url'));
                $out[] = '- [' . $label . '](' . config('app.app_ssh', 'https://') . $h . '/llms.txt)';
            }
        }
        $out[] = '';
        $out[] = '## Optional';
        $out[] = '';
        $out[] = '- [Sitemap](' . $base . '/' . ['site' => 'guide', 'shop' => 'shop', 'blog' => 'blog', 'summit' => 'summit', 'films' => 'films'][$service] . '-sitemap.xml): every public page in both languages';
        $out[] = '- [Contact and about](' . $base . '/about_us)';
        $out[] = '';

        return implode("\n", $out);
    }

    /** heading => [[title, url, short description]…] */
    private function sections(string $service, string $base, array $tpl): array
    {
        switch ($service) {
            case 'site':
                $lists = [];
                foreach (['outdoor', 'mountaineering', 'indoor', 'ice', 'events', 'other', 'spot_projects', 'partners'] as $path) {
                    $lists[] = [$tpl['list_sections'][$path]['title'] ?? ucwords(str_replace('_', ' ', $path)), $base . '/' . $path, ''];
                }
                $sections = ['Main sections' => $lists];
                foreach (self::ARTICLES as $category => [$path, $heading]) {
                    $sections[$heading] = $this->records(
                        Article::where('category', $category)->where('published', 1)->with('global_article_us')->latest('updated_at'),
                        $base . '/' . $path,
                        fn ($a) => [$a->global_article_us?->title, $a->global_article_us?->short_description]
                    );
                }
                $sections['Events'] = $this->records(
                    Event::where('published', 1)->with('us_event')->latest('updated_at'),
                    $base . '/event',
                    fn ($e) => [$e->us_event?->title, $e->us_event?->short_description]
                );
                return $sections;

            case 'shop':
                $named = [];
                foreach (['products' => 'Products', 'tours' => 'Guided tours', 'services' => 'Services', 'climbing_wall_colculator' => 'Climbing wall price calculator', 'sale_products' => 'Products on sale'] as $path => $label) {
                    $named[] = [$label, $base . '/' . $path, ''];
                }
                return [
                    'Main sections' => $named,
                    'Guided tours' => $this->records(Tour::where('published', 1)->with('us_tour'), $base . '/tour',
                        fn ($t) => [$t->us_tour?->title, $t->us_tour?->short_description]),
                    'Services' => $this->records(Service::where('published', 1)->with('us_service'), $base . '/service',
                        fn ($s) => [$s->us_service?->title, $s->us_service?->short_description]),
                    'Products' => $this->records(Product::where('published', 1)->with('us_product')->latest('updated_at'), $base . '/product',
                        fn ($p) => [$p->us_product?->title, $p->us_product?->short_description]),
                ];

            case 'blog':
                return [
                    'Posts' => $this->records(Post::where('published', 1)->with('us_post')->latest('updated_at'), $base . '/post',
                        fn ($p) => [$p->us_post?->title, $p->us_post?->short_description]),
                ];

            case 'summit':
                return [
                    'Main sections' => [['Summits list', $base . '/summits/list', ''], ['Summits map', $base . '/summits/map', '']],
                    'Summits' => $this->records(Summit::where('published', 1)->orderBy('title'), $base . '/summit',
                        fn ($m) => [$m->title . ($m->height ? ' (' . $m->height . ' m)' : ''), $m->description]),
                ];

            case 'films':
                return [
                    'Films' => $this->records(Film::where('published', 1)->with('us_film')->latest('updated_at'), $base . '/film',
                        fn ($f) => [$f->us_film?->name, $f->us_film?->short_description]),
                ];
        }
        return [];
    }

    private function records($query, string $prefix, \Closure $fields): array
    {
        return $query->limit(self::LIMIT)->get()->map(function ($r) use ($prefix, $fields) {
            [$title, $desc] = $fields($r);
            return [$title ?: $r->url_title, $prefix . '/' . rawurlencode((string) $r->url_title), $this->summary((string) $desc)];
        })->filter(fn ($l) => $l[0] !== '' && $l[0] !== null)->values()->all();
    }

    /** One line, ≤ 160 chars; '' for "." / "-" placeholders. */
    private function summary(string $html): string
    {
        $text = $this->clean($html);
        if (preg_match_all('/\p{L}{2,}/u', $text) < 3) {
            return '';
        }
        if (mb_strlen($text) > 160) {
            $cut  = mb_substr($text, 0, 159);
            $text = (preg_replace('/\s+\S*$/u', '', $cut) ?: $cut) . '…';
        }
        return $text;
    }

    private function clean(string $html): string
    {
        $text = preg_replace('#<(br|/?p|/?div|/?li|/?h[1-6])\b[^>]*>#i', ' ', $html);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[\s\x{00A0}]+/u', ' ', $text);
        return trim(str_replace(['[', ']'], ['(', ')'], (string) $text));
    }
}
