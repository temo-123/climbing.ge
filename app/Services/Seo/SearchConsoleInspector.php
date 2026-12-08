<?php

namespace App\Services\Seo;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Index status of every sitemap URL, from Search Console's URL Inspection API — the "is this
 * page in Google, and if not, why?" list of the SEO dashboard's Indexing tab.
 *
 * Each run inspects up to services.search_console.inspect_per_day URLs: never-inspected first,
 * then the oldest results (Google allows 2000 a day per property), so the whole sitemap is
 * refreshed every few days. Rows for URLs that left the sitemap are dropped.
 * Docs: docs/FUNCTIONS_DOCS/user/seo_dashboard.md#indexing
 */
class SearchConsoleInspector
{
    public const STATUS_KEY   = 'search_console:last_inspection';
    public const SITEMAPS_KEY = 'search_console:sitemaps';

    public function __construct(private SearchConsoleClient $client)
    {
    }

    public function run(?int $limit = null): array
    {
        $limit = $limit ?? (int) config('services.search_console.inspect_per_day', 400);
        $urls  = IndexNowService::sitemapUrls();
        $hashes = array_map('sha1', $urls);

        // URLs no longer in the sitemap (unpublished, renamed) — their old result means nothing
        if ($hashes) {
            DB::table('search_console_inspections')->whereNotIn('url_hash', $hashes)->delete();
        }

        $done = DB::table('search_console_inspections')->pluck('inspected_at', 'url_hash')->all();
        usort($urls, fn ($a, $b) => strcmp((string) ($done[sha1($a)] ?? ''), (string) ($done[sha1($b)] ?? '')));

        $stats = ['inspected' => 0, 'failed' => 0];
        foreach (array_slice($urls, 0, max(0, $limit)) as $url) {
            $this->inspectOne($url) ? $stats['inspected']++ : $stats['failed']++;
            usleep(150000);   // stay well under 600 a minute
        }

        $this->refreshSitemaps();

        $status = ['ok' => true, 'at' => now()->toIso8601String(), 'sitemap_urls' => count($urls)] + $stats;
        Cache::forever(self::STATUS_KEY, $status);
        return $status;
    }

    /** Inspect one URL now and store the result; false when the API refused it. */
    public function inspectOne(string $url): bool
    {
        $property = $this->propertyFor($url);
        $row = ['url' => $url, 'host' => (string) parse_url($url, PHP_URL_HOST), 'inspected_at' => now(), 'updated_at' => now()];
        $ok = true;
        try {
            if (! $property) {
                throw new \RuntimeException('No Search Console property covers this host');
            }
            $r = $this->client->inspect($property, $url);
            $row += [
                'verdict'          => $r['verdict'] ?? null,
                'coverage_state'   => isset($r['coverageState']) ? mb_substr($r['coverageState'], 0, 191) : null,
                'indexing_state'   => $r['indexingState'] ?? null,
                'page_fetch_state' => $r['pageFetchState'] ?? null,
                'robots_txt_state' => $r['robotsTxtState'] ?? null,
                'google_canonical' => $r['googleCanonical'] ?? null,
                'user_canonical'   => $r['userCanonical'] ?? null,
                'last_crawl_time'  => isset($r['lastCrawlTime']) ? \Illuminate\Support\Carbon::parse($r['lastCrawlTime'])->setTimezone(config('app.timezone')) : null,
                'error'            => null,
            ];
        } catch (\Throwable $e) {
            $ok = false;
            $row['error'] = mb_substr($e->getMessage(), 0, 500);
        }

        $hash = sha1($url);
        $exists = DB::table('search_console_inspections')->where('url_hash', $hash)->exists();
        $exists
            ? DB::table('search_console_inspections')->where('url_hash', $hash)->update($row)
            : DB::table('search_console_inspections')->insert($row + ['url_hash' => $hash, 'created_at' => now()]);
        return $ok;
    }

    /** Sitemaps as Google sees them (errors, warnings, submitted vs indexed), for the dashboard. */
    public function refreshSitemaps(): void
    {
        $all = [];
        foreach ((array) config('services.search_console.properties', []) as $property) {
            try {
                foreach ($this->client->sitemaps($property) as $s) {
                    $all[] = [
                        'path'            => $s['path'] ?? '',
                        'last_downloaded' => $s['lastDownloaded'] ?? null,
                        'last_submitted'  => $s['lastSubmitted'] ?? null,
                        'pending'         => (bool) ($s['isPending'] ?? false),
                        'errors'          => (int) ($s['errors'] ?? 0),
                        'warnings'        => (int) ($s['warnings'] ?? 0),
                        'submitted'       => (int) collect($s['contents'] ?? [])->sum('submitted'),
                    ];
                }
            } catch (\Throwable $e) {
                $all[] = ['path' => $property, 'error' => $e->getMessage()];
            }
        }
        Cache::forever(self::SITEMAPS_KEY, ['at' => now()->toIso8601String(), 'list' => $all]);
    }

    /** sc-domain:climbing.ge covers every subdomain; a URL-prefix property must prefix the URL. */
    private function propertyFor(string $url): ?string
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        foreach ((array) config('services.search_console.properties', []) as $p) {
            if (str_starts_with($p, 'sc-domain:')) {
                $domain = substr($p, 10);
                if ($host === $domain || str_ends_with($host, '.' . $domain)) return $p;
            } elseif (str_starts_with($url, $p)) {
                return $p;
            }
        }
        return null;
    }

    /** Dashboard data: totals per coverage state + every URL that isn't simply indexed. */
    public static function report(?string $host = null): array
    {
        $q = DB::table('search_console_inspections')->when($host, fn ($q) => $q->where('host', $host));
        $rows = $q->orderByRaw("verdict = 'PASS'")->orderBy('coverage_state')->orderBy('url')->get();

        $norm = fn ($u) => rtrim((string) $u, '/');
        $summary = [];
        $problems = [];
        foreach ($rows as $r) {
            $state = $r->error ? 'Inspection failed' : ($r->coverage_state ?: 'Unknown');
            $summary[$state] = ($summary[$state] ?? 0) + 1;
            $canonicalMismatch = $r->google_canonical && $r->user_canonical && $norm($r->google_canonical) !== $norm($r->user_canonical);
            if ($r->verdict !== 'PASS' || $canonicalMismatch || $r->error) {
                $problems[] = [
                    'url'               => $r->url,
                    'url_hash'          => $r->url_hash,
                    'host'              => $r->host,
                    'verdict'           => $r->verdict,
                    'coverage_state'    => $r->coverage_state,
                    'page_fetch_state'  => $r->page_fetch_state,
                    'robots_txt_state'  => $r->robots_txt_state,
                    'indexing_state'    => $r->indexing_state,
                    'google_canonical'  => $r->google_canonical,
                    'user_canonical'    => $r->user_canonical,
                    'canonical_mismatch'=> $canonicalMismatch,
                    'last_crawl_time'   => $r->last_crawl_time,
                    'inspected_at'      => $r->inspected_at,
                    'error'             => $r->error,
                ];
            }
        }
        arsort($summary);

        return [
            'total'        => count($rows),
            'indexed'      => $rows->where('verdict', 'PASS')->count(),
            'sitemap_urls' => count(IndexNowService::sitemapUrls()),
            'summary'      => $summary,
            'problems'     => $problems,
            'hosts'        => DB::table('search_console_inspections')->distinct()->orderBy('host')->pluck('host'),
            'sitemaps'     => Cache::get(self::SITEMAPS_KEY),
            'last_run'     => Cache::get(self::STATUS_KEY),
            'properties'   => array_values((array) config('services.search_console.properties', [])),
        ];
    }
}
