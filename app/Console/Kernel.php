<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // $schedule->command('inspire')->hourly();
        // $schedule->command('inspire')->hourly();

        $schedule->command('send_event_notificatione:users')->daily();
        $schedule->command('app:generate-sitemap')->daily();
        $schedule->command('app:generate-merchant-feed')->daily();
        // IndexNow (Bing, Yandex…): pages changed in the last hour; off without INDEXNOW_KEY (docs/FUNCTIONS_DOCS/global/indexnow.md)
        $schedule->command('app:indexnow --since=65')->hourlyAt(20)->withoutOverlapping();
        // Search Console URL Inspection: index status of sitemap URLs for the SEO dashboard (docs/FUNCTIONS_DOCS/user/seo_dashboard.md)
        $schedule->command('app:inspect-search-console')->dailyAt('06:00')->withoutOverlapping();
        $schedule->command('app:send-back-in-stock')->hourly();
        // "new product" mail once the product can be ordered (docs/FUNCTIONS_DOCS/shop/new_product_mail.md)
        $schedule->command('app:announce-new-products')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('app:announce-sale-campaigns')->hourly()->withoutOverlapping();   // big sales: "sale is coming" mail
        // gear rental: due-back / overdue mails, ID photo clean-up (docs/FUNCTIONS_DOCS/shop/gear_rental.md#scheduled-jobs)
        $schedule->command('app:gear-rental-tasks')->hourlyAt(5)->withoutOverlapping();
        // tours: confirm reminder / expiry / trip reminder / review request (docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md#scheduled-jobs)
        $schedule->command('app:tour-tasks')->hourlyAt(10)->withoutOverlapping();
        // shop: unconfirmed COD order reminder / auto-cancel, abandoned carts (docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md#scheduled-jobs)
        $schedule->command('app:shop-tasks')->hourlyAt(15)->withoutOverlapping();
        // ice areas: weather history + forecast (docs/FUNCTIONS_DOCS/guide/ice_weather.md)
        $schedule->command('app:ice-weather')->cron('25 */3 * * *')->withoutOverlapping();
        // seasonal content picks (docs/FUNCTIONS_DOCS/user/seasonal_campaigns.md) — late morning, when people read mail
        $schedule->command('app:send-seasonal-campaigns')->dailyAt('10:30')->withoutOverlapping();
        // admin SEO dashboard — Search Console data (skips itself when not configured)
        $schedule->command('app:sync-search-console')->dailyAt('05:30')->withoutOverlapping();
        // heartbeat: proves cron runs schedule:run — read by the Mail page "Supervisor test" (docs/FUNCTIONS_DOCS/user/mail_queue_test.md)
        $schedule->call(fn () => @touch(storage_path('framework/schedule-heartbeat')))->everyMinute()->name('scheduler-heartbeat');
        // ->daily();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
