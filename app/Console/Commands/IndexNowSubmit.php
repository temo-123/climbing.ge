<?php

namespace App\Console\Commands;

use App\Services\Seo\IndexNowService;
use Illuminate\Console\Command;

class IndexNowSubmit extends Command
{
    protected $signature = 'app:indexnow {--since=65 : minutes back to look for changed pages} {--all : submit every sitemap URL instead} {--dry : list the URLs, send nothing}';

    protected $description = 'Tell Bing / Yandex / IndexNow engines about changed pages (docs/FUNCTIONS_DOCS/global/indexnow.md)';

    public function handle(): int
    {
        if (! IndexNowService::key() && ! $this->option('dry')) {
            $this->warn('IndexNow is off: set INDEXNOW_KEY (8–128 letters, digits, dashes) in .env');
            return self::SUCCESS;
        }

        $urls = $this->option('all')
            ? IndexNowService::sitemapUrls()
            : IndexNowService::changedSince(now()->subMinutes(max(1, (int) $this->option('since'))));

        if (! $urls) {
            $this->info('Nothing changed.');
            return self::SUCCESS;
        }
        if ($this->option('dry')) {
            $this->line(implode("\n", $urls));
            return self::SUCCESS;
        }

        foreach (IndexNowService::submit($urls) as $host => $status) {
            $this->line("{$host}: HTTP {$status}");
        }
        $this->info(count($urls) . ' URL(s) submitted.');
        return self::SUCCESS;
    }
}
