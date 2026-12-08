# Cron Setup (Scheduled Notification Commands)

> **Setting up a server?** Follow the step-by-step guide: [BACKEND/QUEUE_AND_SCHEDULER_UBUNTU.md](BACKEND/QUEUE_AND_SCHEDULER_UBUNTU.md). This page keeps the background and history.

Three of the commands behind `docs/NOTIFICATIONS.md` only ever run on a schedule — they are never triggered by a user action, an API call, or a queue job. All three are registered in `app/Console/Kernel.php`:

```php
protected function schedule(Schedule $schedule)
{
    $schedule->command('send_event_notificatione:users')->daily();  // event reminder emails
    $schedule->command('app:generate-sitemap')->daily();
    $schedule->command('app:generate-merchant-feed')->daily();
    $schedule->command('app:send-back-in-stock')->hourly();      // shop back-in-stock emails
    $schedule->command('app:announce-sale-campaigns')->hourly(); // big sales: "sale is coming" mail
    $schedule->command('app:gear-rental-tasks')->hourlyAt(5);  // rental reminders / overdue / ID photo clean-up
    $schedule->command('app:tour-tasks')->hourlyAt(10);        // tour confirm reminder / expiry / trip reminder / review request
    $schedule->command('app:shop-tasks')->hourlyAt(15);        // unconfirmed COD orders, abandoned carts
}
```

- **`send_event_notificatione:users`** (`App\Console\Commands\UserAutoNotificatione`) — finds events approaching in the next 1 month / 2 weeks / 1 week / 1 day and emails users who favorited them (see [Event Reminder Cron](NOTIFICATIONS.md#event-reminder-cron)). If this never runs, event reminder emails never go out — not a mail or queue problem, the notification is simply never dispatched in the first place.
- **`app:generate-sitemap`** (`app/Console/Commands/GenerateSitemap.php`) — regenerates `guide-/shop-/blog-/summit-sitemap.xml` + the `sitemap.xml` index, all gitignored. Unrelated to notifications, but scheduled the same way, so it's covered by the same setup below.
- **`app:generate-merchant-feed`** (`app/Console/Commands/GenerateMerchantFeed.php`) — regenerates `public/google-merchant-feed.xml` (also gitignored), the Google Merchant Center product feed. Same reasoning as the sitemap: content changes daily (new products, price/stock changes), and the feed needs to track that without a human remembering to re-run anything.

- **`app:send-seasonal-campaigns`** (`app/Console/Commands/SendSeasonalCampaigns.php`, **daily at 10:30**) — [seasonal campaigns](FUNCTIONS_DOCS/user/seasonal_campaigns.md): mails due users content picked for the season. Queues `SeasonalCampaignMessage`, so it needs the queue worker.

- **`app:announce-sale-campaigns`** (`app/Console/Commands/AnnounceSaleCampaigns.php`, **hourly**) — [big sales](FUNCTIONS_DOCS/shop/sale_campaigns.md#sale-is-coming-e-mail): mails subscribers once about a published sale that starts within 7 days. Queues `SaleCampaignMessage`, so it needs the queue worker. `--dry` counts only.
- **`app:gear-rental-tasks`** (`app/Console/Commands/GearRentalTasks.php`, **hourly at :05**) — [gear rental](FUNCTIONS_DOCS/shop/gear_rental.md#scheduled-jobs): due-tomorrow reminder, overdue mail, ID photo deletion. Queued mails.
- **`app:tour-tasks`** (`app/Console/Commands/TourTasks.php`, **hourly at :10**) — [tour trip tools](FUNCTIONS_DOCS/shop/tour_trip_tools.md#scheduled-jobs): unconfirmed reservation reminder + expiry, trip reminder with `.ics`, review request. Queued mails.
- **`app:shop-tasks`** (`app/Console/Commands/ShopTasks.php`, **hourly at :15**) — [shop tools](FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md#scheduled-jobs): unconfirmed cash-on-delivery order reminder + auto-cancel (stock back), abandoned-cart reminder. Queued mails.
- **`app:send-back-in-stock`** (`app/Console/Commands/SendBackInStockNotifications.php`, **hourly**) — emails users whose "notify me when back in stock" product option has stock again (see [SHOP.md](SHOP.md#productpagevue--product-detail)). Queues `UserNotifications` jobs, so it also needs the queue worker. Not part of `npm run build`.

All three are also chained onto the end of `npm run build` (see `package.json`'s `build` script) — the schedule keeps them fresh day-to-day between deploys, the build step means a deploy doesn't have to wait for the next midnight run to reflect what just shipped.

---

## The one thing that has to exist: a crontab entry

Laravel's scheduler (`artisan schedule:run`) is what actually decides "is anything due right now" — but nothing calls it on its own. The **entire** server-side requirement is one crontab line, running every minute, as whichever user owns the deployment (not necessarily root):

```
* * * * * cd /var/www/html && php artisan schedule:run >> /dev/null 2>&1
```

That's it — no supervisor program, no separate service, unlike the queue worker (`docs/QUEUE_WORKER.md`). `schedule:run` itself is cheap: on a minute where nothing is due, it does nothing and exits immediately. On this server it's installed under the deploying user's own crontab (`crontab -e`, not `/etc/cron.d/`), using the absolute `php` path:

```
* * * * * cd /var/www/html && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

## Verifying it's actually working

**Easiest:** the **Supervisor test** button on the admin Mail page ([FUNCTIONS_DOCS/user/mail_queue_test.md](FUNCTIONS_DOCS/user/mail_queue_test.md)). The schedule has a `scheduler-heartbeat` entry that touches `storage/framework/schedule-heartbeat` every minute, so the page can tell exactly when cron last ran `schedule:run`.

```bash
crontab -l                                  # confirm the line is present
php artisan schedule:list                   # shows all three commands + when each is next due
php artisan schedule:run -v                 # run the scheduler once by hand — safe, only fires commands that are actually due
grep CRON /var/log/syslog | tail -5         # proof cron itself has been invoking schedule:run every minute
```

`schedule:list` output looks like:
```
0 0 * * *  php artisan send_event_notificatione:users  Next Due: X hours from now
0 0 * * *  php artisan app:generate-sitemap ..... Next Due: X hours from now
0 0 * * *  php artisan app:generate-merchant-feed  Next Due: X hours from now
```

All three are `daily()`, which fires at **midnight in the app's configured timezone** (`config('app.timezone')`, currently `env('TIMEZONE', 'Asia/Tbilisi')`) — **not** necessarily the server's OS timezone or UTC. If the server clock/timezone and `TIMEZONE` in `.env` disagree, "daily" still fires correctly (Laravel computes due-time in the app timezone regardless of server TZ), but manually reasoning about "why hasn't it run yet" needs to account for which timezone you're checking against.

## Troubleshooting

- **Nothing in `schedule:list`** — the command classes aren't registered/autoloaded; check `app/Console/Kernel.php` and that `app/Console/Commands/` files exist.
- **`schedule:list` looks right but nothing happens at midnight** — the crontab line itself is missing or using the wrong PHP binary/working directory. Confirm with `crontab -l` and `grep CRON /var/log/syslog`; if syslog shows no entries at all, cron isn't invoking anything for this user (check `crontab -l` was saved for the correct user, and that the user's cron access isn't restricted via `/etc/cron.allow`/`/etc/cron.deny`).
- **Commands run but the email itself never arrives** — this is no longer a cron problem; the command dispatched a job correctly, so switch to `docs/QUEUE_WORKER.md` (is a worker actually running?) and the mail-transport checks in `docs/NOTIFICATIONS.md#server-requirements`.
- **Silent errors inside the command** — by default `schedule:run` output goes to `/dev/null` per the crontab line above, so a command that throws will still show up in `storage/logs/laravel.log`, just not in any cron-specific log. To capture scheduler output separately instead of relying on the Laravel log, chain `->appendOutputTo(storage_path('logs/schedule.log'))` on any of the three commands in `Kernel.php`.
