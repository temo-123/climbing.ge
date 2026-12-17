<?php

namespace App\Console\Commands;

use App\Services\ProductAnnounceService;
use Illuminate\Console\Command;

/**
 * Sends the "new product" mail for published products that became buyable
 * (option with photo + price, stock or made-to-order). Every 5 minutes.
 * Docs: docs/FUNCTIONS_DOCS/shop/new_product_mail.md
 */
class AnnounceNewProducts extends Command
{
    protected $signature = 'app:announce-new-products';
    protected $description = 'Mail subscribers about new products once they can be ordered';

    public function handle(): int
    {
        $this->info('announced: ' . ProductAnnounceService::run());
        return self::SUCCESS;
    }
}
