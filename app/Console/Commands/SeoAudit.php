<?php

namespace App\Console\Commands;

use App\Services\Seo\IndexNowService;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;

/**
 * Search Console pre-flight: crawls the LIVE site the way Googlebot does and reports what
 * Search Console would flag — wrong status codes, redirects in the sitemap, http URLs,
 * canonical ≠ URL, noindex pages in the sitemap, broken hreflang pairs, duplicate titles,
 * plus the redirect / 404 / robots / llms.txt / IndexNow probes.
 * Run on the server after a deploy: php artisan app:seo-audit
 * Docs: docs/FUNCTIONS_DOCS/global/seo_crawler_html.md#seo-audit-command
 */
class SeoAudit extends Command
{
    protected $signature = 'app:seo-audit {--limit=0 : crawl at most N sitemap URLs (0 = all)} {--host= : only this host\'s sitemap URLs}';

    protected $description = 'Crawl the live site like Googlebot and list what Search Console would report';

    private const UA = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

    private array $problems = [];

    public function handle(): int
    {
        $scheme = config('app.force_https') ? 'https' : rtrim((string) config('app.app_ssh', 'https://'), ':/');
        $site   = $scheme . '://' . config('app.site_url');

        $this->section('Configuration');
        $this->check(config('app.force_https') || str_starts_with((string) config('app.app_ssh'), 'https'), 'URLs are generated as https (FORCE_HTTPS / APP_SSH)', 'config');
        $this->check((bool) IndexNowService::key(), 'IndexNow key set (INDEXNOW_KEY)', 'config', false);
        $this->check(\App\Services\Seo\SearchConsoleClient::configured(), 'Search Console API configured (SEO dashboard, Indexing tab)', 'config', false);

        $this->section('Redirects and status codes');
        if ($scheme === 'https') {
            $this->expect('http://' . config('app.site_url') . '/', 301, $site . '/');   // Cloudflare "Always use HTTPS"
        }
        $this->expect($scheme . '://www.' . config('app.site_url') . '/', 301, $site . '/');
        $this->expect($site . '/outdoor/', 301, $site . '/outdoor');
        $this->expect($site . '/en/outdoor', 301, $site . '/outdoor');
        $this->expect($site . '/ka/', 301, $site . '/ka');
        $this->expect($site . '/seo-audit-no-such-page-' . substr(md5((string) microtime()), 0, 6), 404);
        $this->expect($site . '/outdoor/seo-audit-no-such-crag', 404);
        foreach (['site_url', 'shop_url', 'blog_url', 'summit_url', 'films_url'] as $key) {
            $base = $scheme . '://' . config('app.' . $key);
            $this->expect($base . '/', 200);
            $this->expect($base . '/llms.txt', 200);
        }
        $this->expect($site . '/robots.txt', 200);
        if ($key = IndexNowService::key()) {
            $this->expect($site . '/' . $key . '.txt', 200);
        }

        $this->section('Sitemaps');
        $index = Http::withUserAgent(self::UA)->timeout(30)->get($site . '/sitemap.xml');
        $this->check($index->ok(), 'sitemap.xml answers 200', 'sitemap');
        preg_match_all('#<loc>([^<]+)</loc>#', (string) $index->body(), $m);
        $this->check($m[1] && ! array_filter($m[1], fn ($u) => ! str_starts_with($u, 'https://')) || $scheme !== 'https', 'sitemap index lists only https sitemaps', 'sitemap');

        $urls = IndexNowService::sitemapUrls();
        if ($host = $this->option('host')) {
            $urls = array_values(array_filter($urls, fn ($u) => parse_url($u, PHP_URL_HOST) === $host));
        }
        $http = array_filter($urls, fn ($u) => ! str_starts_with($u, 'https://'));
        $this->check(! $http || $scheme !== 'https', count($http) . ' sitemap URLs are not https (each one is a "Page with redirect")', 'sitemap');
        if ((int) $this->option('limit') > 0) {
            $urls = array_slice($urls, 0, (int) $this->option('limit'));
        }

        $this->section('Crawling ' . count($urls) . ' sitemap URLs');
        $pages = $this->crawl($urls);
        $this->analyse($pages);

        $this->section('Result');
        if (! $this->problems) {
            $this->info('No problems found.');
            return self::SUCCESS;
        }
        $byKind = [];
        foreach ($this->problems as [$kind, $msg]) {
            $byKind[$kind][] = $msg;
        }
        foreach ($byKind as $kind => $list) {
            $this->warn(strtoupper($kind) . ' — ' . count($list));
            foreach (array_slice($list, 0, 25) as $msg) {
                $this->line('  ' . $msg);
            }
            if (count($list) > 25) {
                $this->line('  … ' . (count($list) - 25) . ' more');
            }
        }
        return self::FAILURE;
    }

    /** @return array<string, array> url => parsed page */
    private function crawl(array $urls): array
    {
        $pages = [];
        $bar = $this->output->createProgressBar(count($urls));
        foreach (array_chunk($urls, 8) as $chunk) {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn ($u) => $pool->as($u)->withUserAgent(self::UA)->withoutRedirecting()->timeout(30)->get($u),
                $chunk
            ));
            foreach ($responses as $url => $res) {
                $pages[$url] = $res instanceof \Throwable
                    ? $this->parse(0, '', 'request failed: ' . mb_substr($res->getMessage(), 0, 120))
                    : $this->parse($res->status(), (string) $res->body(), $res->header('Location') ?: null);
                $bar->advance();
            }
        }
        $bar->finish();
        $this->newLine();
        return $pages;
    }

    private function parse(int $status, string $body, ?string $location): array
    {
        $get = fn (string $re) => preg_match($re, $body, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5) : null;
        preg_match_all('#<link rel="alternate" hreflang="([^"]+)" href="([^"]*)"#', $body, $hl, PREG_SET_ORDER);
        $ld = [];
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $body, $blocks);
        foreach ($blocks[1] as $b) {
            $ld[] = json_decode($b, true) !== null;
        }
        return [
            'status'    => $status,
            'location'  => $location,
            'canonical' => $get('#<link rel="canonical" href="([^"]*)"#'),
            'robots'    => (string) $get('#<meta name="robots" content="([^"]*)"#'),
            'title'     => (string) $get('#<title>([^<]*)</title>#'),
            'desc'      => (string) $get('#<meta name="description" content="([^"]*)"#'),
            'og_url'    => $get('#<meta property="og:url" content="([^"]*)"#'),
            'hreflang'  => collect($hl)->mapWithKeys(fn ($h) => [$h[1] => html_entity_decode($h[2])])->all(),
            'ld_ok'     => ! in_array(false, $ld, true),
        ];
    }

    private function analyse(array $pages): void
    {
        $titles = [];
        foreach ($pages as $url => $p) {
            if ($p['status'] !== 200) {
                $this->problem('status', "{$p['status']} {$url}" . ($p['location'] ? " → {$p['location']}" : ''));
                continue;
            }
            if ($p['canonical'] !== $url) $this->problem('canonical', "{$url} → canonical " . ($p['canonical'] ?? 'missing'));
            if (str_contains($p['robots'], 'noindex')) $this->problem('noindex in sitemap', $url);
            if ($p['og_url'] && $p['og_url'] !== $p['canonical']) $this->problem('og:url', "{$url} → og:url {$p['og_url']}");
            if (! $p['ld_ok']) $this->problem('structured data', "{$url}: JSON-LD does not parse");
            if (mb_strlen($p['desc']) < 50) $this->problem('short description', "{$url} (" . mb_strlen($p['desc']) . ' chars)');
            foreach ($p['hreflang'] as $lang => $target) {
                $t = $pages[$target] ?? null;
                if (! $t) {
                    if (! $this->option('limit') && ! $this->option('host')) $this->problem('hreflang', "{$url}: {$lang} → {$target} is not in the sitemap");
                } elseif ($t['status'] !== 200 || ! in_array($url, $t['hreflang'], true)) {
                    $this->problem('hreflang', "{$url}: {$lang} → {$target} doesn't link back / isn't 200");
                }
            }
            $titles[$p['title']][] = $url;
        }
        foreach ($titles as $title => $list) {
            if (count($list) > 1) $this->problem('duplicate title', '"' . $title . '": ' . implode(', ', array_slice($list, 0, 3)));
        }
    }

    private function expect(string $url, int $status, ?string $location = null): void
    {
        try {
            $res = Http::withUserAgent(self::UA)->withoutRedirecting()->timeout(30)->get($url);
            $ok  = $res->status() === $status && ($location === null || rtrim((string) $res->header('Location'), '/') === rtrim($location, '/'));
            $this->check($ok, "{$url} → {$status}" . ($location ? " {$location}" : '') . ($ok ? '' : ' (got ' . $res->status() . ' ' . $res->header('Location') . ')'), 'probe');
        } catch (\Throwable $e) {
            $this->check(false, "{$url} → {$status} (request failed: {$e->getMessage()})", 'probe');
        }
    }

    private function check(bool $ok, string $label, string $kind, bool $required = true): void
    {
        $this->line(($ok ? '<info>✓</info> ' : ($required ? '<error>✗</error> ' : '<comment>!</comment> ')) . $label);
        if (! $ok && $required) {
            $this->problem($kind, $label);
        }
    }

    private function problem(string $kind, string $msg): void
    {
        $this->problems[] = [$kind, $msg];
    }

    private function section(string $title): void
    {
        $this->newLine();
        $this->line('<options=bold>' . $title . '</>');
    }
}
