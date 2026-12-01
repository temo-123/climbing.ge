# Mail queue / supervisor test (admin Mail page)

User panel → **Site options → Mail** (`/mail`, permission `mail` › `show`) → **Supervisor test** button (top right).
It opens `resources/js/components/user/items/modal/MailQueueTestModal.vue` (size `xl`) with one read-only report on everything that sends email.

**It sends no email and writes nothing to the database.** The notification-service numbers are dry runs.

Backend:
- `app/Http/Controllers/Api/User/Admin/User/MailQueueTestController.php`: supervisor, worker, config, queue, failed jobs, worker log
- `app/Services/Notifications/NotificationHealthService.php`: SMTP login, scheduler, notification services (dry counts), email classes

Route: `POST api/set_mail_queue_test/run` (`routes/api/admin/set_user_routes.php`, `throttle:6,1`).
Background on the worker: [../../QUEUE_WORKER.md](../../QUEUE_WORKER.md), on cron: [../../CRON_SETUP.md](../../CRON_SETUP.md).

## Design concept

- **One click, one answer.** A coloured verdict at the top: green = all works, amber = works with warnings, red = some emails are not sent.
- **Test without sending.** SMTP is checked by logging in (EHLO, STARTTLS, AUTH, QUIT) without the MAIL / DATA commands. The services use their own dry modes or a read-only copy of their query.
- **Say what to do.** Red / amber checks carry a hint (a command or file).
- **No shell, no secrets.** Processes come from `/proc`, the supervisor config is read as a file, and the mail settings are shown without username / password.

## Checks (top list)

| Check | Red | Amber |
|---|---|---|
| supervisord | no `supervisord` process | — |
| worker | no `artisan queue:work` / `horizon` process, or none listens on `emails` | worker uses another connection than `queue.default` |
| config | no active (uncommented) program runs `queue:work`; `stdout_logfile` folder missing (the old `/var/www/http/` typo that stopped supervisor); autostart / autorestart off | config file not readable |
| queue | a ready job waits > 120 s | driver is `sync` or not `database` |
| failed | — | failed jobs in the last 24 h (hint `php artisan queue:retry all`) |
| worker_log | — | FAIL lines in the last 200 lines of the worker log |
| mail | `MAIL_MAILER` is `log` / `array` | host is Mailtrap (sandbox, real users get nothing) |
| smtp | login to the SMTP server fails (wrong host / port / password / TLS) | — |
| scheduler | heartbeat older than 3 min, or no heartbeat and the daily sitemap older than 26 h | no heartbeat yet, but the sitemap is fresh |
| cron | cron daemon process not found | — |
| service_* | a notification service is red (see below) | a service is amber |
| classes | an email class uses a queue no worker listens on | — |

### Scheduler heartbeat

`app/Console/Kernel.php` has `$schedule->call(...)->everyMinute()->name('scheduler-heartbeat')`, which touches `storage/framework/schedule-heartbeat`. If cron runs `schedule:run`, the file is never more than a minute old. This is the only reliable proof that cron works, because Laravel keeps no record of scheduler runs.

## Automatic notification services

| Service | Runs | "Would send now" (dry) | Last sent / 7 days from |
|---|---|---|---|
| Event reminders (`send_event_notificatione:users`) | daily 00:00 | interested users with `interested_event` on, not muted, for events 30 / 14 / 7 / 1 days after the **next run**, minus those already in `content_notification_logs` (`UserAutoNotificatione::PERIODS` keys) | `event_reminder_*` log rows |
| Back in stock (`app:send-back-in-stock`) | hourly | `stock_notifications` not notified whose option is published and has stock (same rule as the command) | `stock_notifications.notified_at` |
| Sale announcements (`app:announce-sale-campaigns`) | hourly | `SaleCampaignService::due_announcements()` + `announce($c, dry: true)` | `sale_announce` log rows |
| Seasonal campaigns (`app:send-seasonal-campaigns`) | daily 10:30 | `SeasonalCampaignService::run($c, dry: true)` per enabled campaign (dry does not touch `last_run_at`) | `seasonal_{id}` log rows |
| New / updated content alerts | on publish / save | — | `new_content`, `content_updated` |
| Follow alerts | on action | — | `follow_activity`, `new_follower` |

Statuses:
- red: the command is not in the schedule, the scheduler is not running, the dry run crashed, or a content resolver class is missing
- grey "off": no seasonal campaign is enabled (an admin choice, so it doesn't change the verdict)

The section header shows how many users turned all notification emails off ([notification_mute.md](notification_mute.md)).

## Email classes

Every class in `app/Notifications/`, every queued Mailable in `app/Mail/`, and `App\Jobs\UserNotifications`:
- whether it's queued and on which queue (read from `viaQueues()` / `onQueue()` in the source; jobs show "set on dispatch")
- DONE / FAIL counts and last run from the last 256 KB of the worker log

A class that is not queued is amber (it's sent inside the web request). A queue with no worker is red.

## Rules

- Read-only: no mail, no queue job, no DB write. Dry runs use the services' own `dry` flags.
- `/proc`, `/etc/supervisor/conf.d/*.conf` and `storage/framework/schedule-heartbeat` must be readable by the PHP-FPM user. If `/proc` is mounted with `hidepid`, the worker is hidden and the test shows a false red.
- The SMTP login takes about 1–2 s, so the whole test takes about 2–3 s.
