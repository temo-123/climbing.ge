<?php

namespace App\Console\Commands;

use App\Services\Seo\SearchConsoleClient;
use App\Services\Seo\SearchConsoleInspector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class InspectSearchConsole extends Command
{
    protected $signature = 'app:inspect-search-console
        {--limit= : URLs to inspect this run (default services.search_console.inspect_per_day)}
        {--url= : inspect just this URL}
        {--submit-sitemaps : (re)submit sitemap.xml to every property — needs a Full / Owner user}';

    protected $description = 'Google index status of every sitemap URL (URL Inspection API) for the SEO dashboard';

    public function handle(): int
    {
        if (! SearchConsoleClient::configured()) {
            $this->warn('Search Console is not configured — see docs/FUNCTIONS_DOCS/user/seo_dashboard.md');
            return self::SUCCESS;
        }
        $inspector = app(SearchConsoleInspector::class);

        try {
            if ($this->option('submit-sitemaps')) {
                $client = app(SearchConsoleClient::class);
                $index = config('app.app_ssh', 'https://') . config('app.site_url') . '/sitemap.xml';
                foreach ((array) config('services.search_console.properties', []) as $property) {
                    $client->submitSitemap($property, $index);
                    $this->info("Submitted {$index} to {$property}");
                }
                $inspector->refreshSitemaps();
                return self::SUCCESS;
            }
            if ($url = $this->option('url')) {
                $ok = $inspector->inspectOne($url);
                $this->line($ok ? 'Inspected.' : 'Failed — see the dashboard row for the error.');
                return $ok ? self::SUCCESS : self::FAILURE;
            }
            $status = $inspector->run($this->option('limit') !== null ? (int) $this->option('limit') : null);
            $this->info("Inspected {$status['inspected']} URL(s), {$status['failed']} failed, of {$status['sitemap_urls']} in the sitemaps.");
            return self::SUCCESS;
        } catch (\Throwable $e) {
            Cache::forever(SearchConsoleInspector::STATUS_KEY, ['ok' => false, 'at' => now()->toIso8601String(), 'error' => $e->getMessage()]);
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }
}
