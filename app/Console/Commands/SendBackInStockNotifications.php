<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Jobs\UserNotifications;
use App\Models\Shop\StockNotification;
use App\Services\ProductService;
use App\Services\MailProductService;

class SendBackInStockNotifications extends Command
{
    protected $signature = 'app:send-back-in-stock';

    protected $description = 'Email users whose "notify me when back in stock" product option has stock again';

    public function handle()
    {
        $sent = 0;

        StockNotification::whereNull('notified_at')
            ->with(['user:id,email', 'option.product', 'option.warehouse'])
            ->chunkById(200, function ($subscriptions) use (&$sent) {
                foreach ($subscriptions as $sub) {
                    $option = $sub->option;
                    $product = $option?->product;
                    if (!$option || !$product || !$sub->user || !$sub->user->email) continue;
                    if (!$product->published || ProductService::get_option_stock_quantity($option) <= 0) continue;

                    $loc = $sub->locale === 'ka' ? 'ka' : 'us';
                    // the product card: photo, name, the awaited variant, today's price (+ sale)
                    $card = MailProductService::product_card($product, $option, $loc, 'utm_source=climbing_email&utm_medium=email&utm_campaign=back_in_stock');
                    $url = $card['url'];
                    $subject = $sub->locale === 'ka' ? 'პროდუქტი ისევ მარაგშია' : 'Back in stock';
                    $text = $sub->locale === 'ka'
                        ? 'პროდუქტი, რომელსაც ელოდებოდით („' . $option->name . '“), ისევ მარაგშია.'
                        : 'The product option you were waiting for ("' . $option->name . '") is back in stock.';

                    UserNotifications::dispatch($url, $text, $subject, $sub->user->email, [
                        'heading' => $loc === 'ka' ? 'ისევ მარაგშია 🎉' : 'Back in stock 🎉',
                        'product' => $card,
                        'product_cta' => $loc === 'ka' ? 'ყიდვა' : 'Get it now',
                    ])->onQueue('emails');
                    $sub->notified_at = now();
                    $sub->save();
                    $sent++;
                }
            });

        $this->info("Back-in-stock emails queued: {$sent}");
        return Command::SUCCESS;
    }
}
