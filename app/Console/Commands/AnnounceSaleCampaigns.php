<?php

namespace App\Console\Commands;

use App\Services\SaleCampaignService;
use Illuminate\Console\Command;

/**
 * Hourly: mails "a big sale is coming" for published sales with notify_subscribers on
 * that start within 7 days and were not announced yet (once per sale and person).
 * Docs: docs/FUNCTIONS_DOCS/shop/sale_campaigns.md
 */
class AnnounceSaleCampaigns extends Command
{
    protected $signature = 'app:announce-sale-campaigns {--dry : only count}';
    protected $description = 'Mail subscribers about shop big sales starting within a week';

    public function handle(): int
    {
        foreach (SaleCampaignService::due_announcements() as $c) {
            $n = SaleCampaignService::announce($c, (bool) $this->option('dry'));
            $this->info("Sale #{$c->id} {$c->us_title}: " . ($this->option('dry') ? 'would mail ' : 'queued ') . $n);
        }
        return self::SUCCESS;
    }
}
