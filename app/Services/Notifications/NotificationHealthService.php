<?php

namespace App\Services\Notifications;

use App\Console\Commands\UserAutoNotificatione;
use App\Models\Guide\Event;
use App\Models\Shop\StockNotification;
use App\Models\User\SeasonalCampaign;
use App\Services\NotificationDispatchService;
use App\Services\ProductService;
use App\Services\SaleCampaignService;
use App\Services\SeasonalCampaignService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;

/**
 * Read-only health checks for every automatic mail: scheduler, scheduled notification
 * commands (dry counts), content / follow alerts, notification classes, SMTP login.
 * NOTHING here sends a mail or writes to the database.
 * Used by MailQueueTestController — docs/FUNCTIONS_DOCS/user/mail_queue_test.md
 */
class NotificationHealthService
{
    /** heartbeat file touched every minute by the scheduler (app/Console/Kernel.php) */
    public const HEARTBEAT = 'framework/schedule-heartbeat';

    /** scheduled commands that send mail */
    private const SCHEDULED = [
        'event_reminders' => ['command' => 'send_event_notificatione:users', 'name' => 'Event reminders',          'what' => 'users who marked an event "interested": 30 / 14 / 7 / 1 days before'],
        'back_in_stock'   => ['command' => 'app:send-back-in-stock',         'name' => 'Back in stock',            'what' => '"notify me when back in stock" product options that have stock again'],
        'sale_announce'   => ['command' => 'app:announce-sale-campaigns',    'name' => 'Sale announcements',       'what' => '"a big sale is coming" to subscribers, within 7 days of the start'],
        'seasonal'        => ['command' => 'app:send-seasonal-campaigns',    'name' => 'Seasonal campaigns',       'what' => 'content picked for the season to due users'],
    ];

    // ---------------------------------------------------------------- SMTP

    /**
     * Connects to the SMTP server and logs in (EHLO + STARTTLS + AUTH), then quits.
     * No MAIL FROM / DATA command is sent, so no email is created.
     */
    public static function smtp_login(): array
    {
        $mailer = config('mail.default');
        try {
            $transport = Mail::mailer($mailer)->getSymfonyTransport();
        } catch (\Throwable $e) {
            return ['status' => 'error', 'text' => 'Could not build the mail transport: ' . self::short($e->getMessage())];
        }

        if (!$transport instanceof EsmtpTransport) {
            return ['status' => 'skipped', 'text' => 'Mailer "' . $mailer . '" is not SMTP; login check skipped.'];
        }

        $stream = $transport->getStream();
        if ($stream instanceof SocketStream) $stream->setTimeout(8);

        $t0 = microtime(true);
        try {
            $transport->start();
            $ms = (int) round((microtime(true) - $t0) * 1000);
            $transport->stop();
            return ['status' => 'ok', 'ms' => $ms, 'text' => 'Connected and logged in to ' . config("mail.mailers.$mailer.host") . ':' . config("mail.mailers.$mailer.port") . ' in ' . $ms . ' ms. No email was sent.'];
        } catch (\Throwable $e) {
            try { $transport->stop(); } catch (\Throwable $ignored) {}
            return ['status' => 'error', 'text' => 'SMTP login failed: ' . self::short($e->getMessage())];
        }
    }

    // ---------------------------------------------------------------- scheduler

    public static function scheduler(): array
    {
        $events = self::schedule_events();

        $heartbeat = storage_path(self::HEARTBEAT);
        $beat_age = is_file($heartbeat) ? time() - filemtime($heartbeat) : null;

        // older evidence: the daily sitemap (note: `npm run build` also writes it)
        $sitemap = public_path('sitemap.xml');
        $sitemap_age = is_file($sitemap) ? time() - filemtime($sitemap) : null;

        $cron_running = false;
        foreach (glob('/proc/[0-9]*/comm') ?: [] as $f) {
            if (in_array(trim((string) @file_get_contents($f)), ['cron', 'crond'], true)) { $cron_running = true; break; }
        }

        if ($beat_age !== null && $beat_age <= 180) {
            $status = 'ok';
            $text = 'The scheduler ran ' . self::human($beat_age) . ' ago (heartbeat).';
        } elseif ($beat_age !== null) {
            $status = 'error';
            $text = 'The scheduler last ran ' . self::human($beat_age) . ' ago. Cron is not calling schedule:run, so scheduled mails do not go out.';
        } elseif ($sitemap_age !== null && $sitemap_age <= 26 * 3600) {
            $status = 'warning';
            $text = 'No heartbeat yet (it appears within a minute after cron runs the new schedule). The daily sitemap is ' . self::human($sitemap_age) . ' old, so cron probably works.';
        } else {
            $status = 'error';
            $text = 'No sign that the scheduler runs: no heartbeat' . ($sitemap_age !== null ? ', and the daily sitemap is ' . self::human($sitemap_age) . ' old' : '') . '.';
        }

        return [
            'status' => $status,
            'text' => $text,
            'hint' => $status === 'ok' ? null : '* * * * * cd ' . base_path() . ' && php artisan schedule:run >> /dev/null 2>&1   (crontab -e)',
            'cron_running' => $cron_running,
            'heartbeat_age' => $beat_age !== null ? self::human($beat_age) : null,
            'sitemap_age' => $sitemap_age !== null ? self::human($sitemap_age) : null,
            'events' => array_values(array_map(fn ($e) => [
                'command' => $e['command'],
                'cron' => $e['cron'],
                'next' => $e['next'],
            ], $events)),
        ];
    }

    /** schedule events keyed by artisan command name */
    private static function schedule_events(): array
    {
        try {
            app(ConsoleKernel::class);   // defines the schedule (Kernel::schedule) on first resolve
            $list = app(Schedule::class)->events();
        } catch (\Throwable $e) {
            return [];
        }

        $out = [];
        foreach ($list as $event) {
            $name = $event->command && preg_match("/artisan'?\s+'?([\w:-]+)/", $event->command, $m)
                ? $m[1]
                : ($event->description ?: 'closure');
            try {
                $next = $event->nextRunDate()->setTimezone(config('app.timezone'));
            } catch (\Throwable $e) {
                $next = null;
            }
            $out[$name] = [
                'command' => $name,
                'cron' => $event->expression,
                'next' => $next ? $next->toDateTimeString() . ' (in ' . self::human(max(0, $next->getTimestamp() - time())) . ')' : null,
                'next_at' => $next,
            ];
        }
        return $out;
    }

    // ---------------------------------------------------------------- services

    /** Every automatic notification service, with a dry count of what it would send now. */
    public static function services(bool $scheduler_ok = true): array
    {
        $events = self::schedule_events();
        $muted = NotificationDispatchService::mutedUserIds();
        $logs = self::log_stats();
        $rows = [];

        foreach (self::SCHEDULED as $key => $def) {
            $scheduled = $events[$def['command']] ?? null;
            $row = [
                'key' => $key,
                'name' => $def['name'],
                'what' => $def['what'],
                'trigger' => $scheduled ? 'schedule ' . $scheduled['cron'] : 'schedule',
                'next' => $scheduled['next'] ?? null,
                'status' => 'ok',
                'notes' => [],
                'would_send' => null,
                'last_sent' => null,
                'sent_7d' => null,
            ];

            try {
                $row = array_merge($row, match ($key) {
                    'event_reminders' => self::dry_event_reminders($scheduled['next_at'] ?? now(), $muted, $logs),
                    'back_in_stock'   => self::dry_back_in_stock(),
                    'sale_announce'   => self::dry_sale_announce($logs),
                    'seasonal'        => self::dry_seasonal($logs),
                });
            } catch (\Throwable $e) {
                $row['status'] = 'error';
                $row['notes'][] = 'Dry run crashed: ' . self::short($e->getMessage());
            }

            if (!$scheduled) {
                $row['status'] = 'error';
                array_unshift($row['notes'], 'Not in the app/Console/Kernel.php schedule, so it never runs.');
            } elseif (!$scheduler_ok) {
                $row['status'] = 'error';
                array_unshift($row['notes'], 'The scheduler is not running, so this does not run either.');
            }
            $rows[] = $row;
        }

        // action-triggered (no schedule): publish / update / follow
        $resolvers_ok = true;
        $ref = new \ReflectionClassConstant(NotificationDispatchService::class, 'RESOLVERS');
        foreach ($ref->getValue() as $model => $resolver) {
            if (!class_exists($model) || !class_exists($resolver)) { $resolvers_ok = false; break; }
        }

        $content = self::merge_logs($logs, ['new_content', 'content_updated']);
        $rows[] = [
            'key' => 'content_alerts',
            'name' => 'New / updated content alerts',
            'what' => 'subscribers and favoriters when content is published or updated (' . count($ref->getValue()) . ' content types)',
            'trigger' => 'on publish / save',
            'next' => null,
            'status' => $resolvers_ok ? 'ok' : 'error',
            'notes' => $resolvers_ok ? [] : ['A content resolver class is missing (NotificationDispatchService::RESOLVERS).'],
            'would_send' => null,
            'last_sent' => $content['last'],
            'sent_7d' => $content['7d'],
            'subscribers' => self::subscriber_count(),
        ];

        $follow = self::merge_logs($logs, ['follow_activity', 'new_follower']);
        $rows[] = [
            'key' => 'follow',
            'name' => 'Follow alerts',
            'what' => 'new follower, and followed climbers\' comments / ascents / reviews',
            'trigger' => 'on action',
            'next' => null,
            'status' => 'ok',
            'notes' => [],
            'would_send' => null,
            'last_sent' => $follow['last'],
            'sent_7d' => $follow['7d'],
        ];

        return [
            'rows' => $rows,
            'muted_users' => count($muted),
        ];
    }

    private static function dry_event_reminders($next_run, array $muted, array $logs): array
    {
        $subscribed = NotificationDispatchService::usersWithPreference('interested_event')->pluck('id')->diff($muted)->values()->all();
        $would = 0;
        $events_found = 0;

        foreach (UserAutoNotificatione::PERIODS as $key => $period) {
            $target = $next_run->copy()->addDays($period['days'])->toDateString();
            $event_ids = Event::where('published', 1)->whereDate('start_data', $target)->pluck('id');
            $events_found += $event_ids->count();
            if ($event_ids->isEmpty() || !$subscribed) continue;

            $would += DB::table('interested_events as i')
                ->whereIn('i.event_id', $event_ids)
                ->whereIn('i.user_id', $subscribed)
                ->whereNotExists(fn ($q) => $q->from('content_notification_logs as l')
                    ->whereColumn('l.user_id', 'i.user_id')
                    ->whereColumn('l.notifiable_id', 'i.event_id')
                    ->where('l.notifiable_type', Event::class)
                    ->where('l.notification_key', $key))
                ->count();
        }

        $stats = self::merge_logs($logs, array_keys(UserAutoNotificatione::PERIODS));
        return [
            'would_send' => $would,
            'notes' => [count($subscribed) . ' user(s) have event reminders on; ' . $events_found . ' event(s) hit a reminder day at the next run.'],
            'last_sent' => $stats['last'],
            'sent_7d' => $stats['7d'],
        ];
    }

    private static function dry_back_in_stock(): array
    {
        $waiting = 0;
        $ready = 0;
        StockNotification::whereNull('notified_at')
            ->with(['user:id,email', 'option.product', 'option.warehouse'])
            ->chunkById(200, function ($subs) use (&$waiting, &$ready) {
                foreach ($subs as $sub) {
                    $waiting++;
                    $option = $sub->option;
                    $product = $option?->product;
                    if (!$option || !$product || !$sub->user || !$sub->user->email) continue;
                    if (!$product->published || ProductService::get_option_stock_quantity($option) <= 0) continue;
                    $ready++;
                }
            });

        return [
            'would_send' => $ready,
            'notes' => [$waiting . ' subscription(s) waiting for stock.'],
            'last_sent' => StockNotification::max('notified_at'),
            'sent_7d' => StockNotification::where('notified_at', '>=', now()->subDays(7))->count(),
        ];
    }

    private static function dry_sale_announce(array $logs): array
    {
        $would = 0;
        $notes = [];
        foreach (SaleCampaignService::due_announcements() as $c) {
            $n = SaleCampaignService::announce($c, true);   // dry: counts only
            $would += $n;
            $notes[] = 'Sale #' . $c->id . ' "' . $c->us_title . '" (starts ' . $c->start_at . '): ' . $n . ' recipient(s).';
        }
        if (!$notes) $notes[] = 'No sale is due for an announcement.';

        $stats = self::merge_logs($logs, ['sale_announce']);
        return ['would_send' => $would, 'notes' => $notes, 'last_sent' => $stats['last'], 'sent_7d' => $stats['7d']];
    }

    private static function dry_seasonal(array $logs): array
    {
        $would = 0;
        $notes = [];
        $enabled = SeasonalCampaign::where('enabled', true)->orderBy('id')->get();
        foreach ($enabled as $c) {
            $r = SeasonalCampaignService::run($c, true);   // dry: counts only, no last_run_at
            $would += $r['sent'];
            $notes[] = '#' . $c->id . ' ' . $c->name . ': ' . ($r['skipped'] ? str_replace('_', ' ', $r['skipped']) : $r['sent'] . ' recipient(s)')
                . ($c->last_run_at ? ', last run ' . $c->last_run_at : ', never ran');
        }
        $total = SeasonalCampaign::count();
        array_unshift($notes, $enabled->count() . ' of ' . $total . ' campaign(s) enabled.');

        $keys = SeasonalCampaign::pluck('id')->map(fn ($id) => 'seasonal_' . $id)->all();
        $stats = self::merge_logs($logs, $keys);
        return [
            'would_send' => $would,
            'notes' => $notes,
            'last_sent' => $stats['last'],
            'sent_7d' => $stats['7d'],
            'status' => $enabled->isEmpty() ? 'off' : 'ok',   // turned off by an admin: shown grey, not a problem
        ];
    }

    private static function subscriber_count(): int
    {
        // anyone with at least one alert switched on
        return (int) DB::table('user_notifications')
            ->whereNotNull('notification_type')
            ->where('notification_type', 'like', '%true%')
            ->count();
    }

    /** content_notification_logs per key: last sent + last 7 days */
    private static function log_stats(): array
    {
        $since = now()->subDays(7);
        return DB::table('content_notification_logs')
            ->selectRaw('notification_key, MAX(sent_at) AS last, SUM(sent_at >= ?) AS d7', [$since])
            ->groupBy('notification_key')
            ->get()
            ->keyBy('notification_key')
            ->map(fn ($r) => ['last' => $r->last, '7d' => (int) $r->d7])
            ->all();
    }

    private static function merge_logs(array $logs, array $keys): array
    {
        $last = null;
        $d7 = 0;
        foreach ($keys as $k) {
            if (!isset($logs[$k])) continue;
            $d7 += $logs[$k]['7d'];
            if ($logs[$k]['last'] && (!$last || $logs[$k]['last'] > $last)) $last = $logs[$k]['last'];
        }
        return ['last' => $last, '7d' => $d7];
    }

    // ---------------------------------------------------------------- mail classes

    /**
     * Every Notification / queued Mailable / mail Job class: is it queued, on which queue,
     * does a worker listen there, and how it did in the worker log.
     */
    public static function mail_classes(array $worker_queues, array $log_lines): array
    {
        $files = array_merge(
            self::php_files(app_path('Notifications')),
            self::php_files(app_path('Mail')),
            [app_path('Jobs/UserNotifications.php')]
        );

        $stats = [];
        foreach ($log_lines as $line) {
            if (preg_match('/^\s*\S+ \S+ (App\\\\\S+)\s.*\b(DONE|FAIL)\s*$/', $line, $m)) {
                $stats[$m[1]][$m[2]] = ($stats[$m[1]][$m[2]] ?? 0) + 1;
                $stats[$m[1]]['last'] = substr(trim($line), 0, 19);
            }
        }

        $rows = [];
        foreach ($files as $file) {
            $class = 'App\\' . str_replace(['/', '.php'], ['\\', ''], substr($file, strlen(app_path()) + 1));
            if (!class_exists($class)) continue;
            $ref = new \ReflectionClass($class);
            if ($ref->isAbstract()) continue;

            $queued = $ref->implementsInterface(ShouldQueue::class);
            $is_mailable = $ref->isSubclassOf(\Illuminate\Mail\Mailable::class);
            if ($is_mailable && !$queued) continue;   // sent from inside a queued job / notification

            $src = (string) @file_get_contents($file);
            $is_job = str_starts_with($class, 'App\\Jobs\\');
            $queue = preg_match("/'mail'\s*=>\s*'([\w-]+)'/", $src, $m) || preg_match("/onQueue\(\s*'([\w-]+)'/", $src, $m)
                ? $m[1]
                : ($is_job ? null : ($queued ? 'default' : null));   // jobs get ->onQueue() where they are dispatched

            if (!$queued) {
                $status = 'warning';
                $note = 'Not queued: sent inside the web request (slow, lost on SMTP errors).';
            } elseif ($queue && $worker_queues && !in_array($queue, $worker_queues, true)) {
                $status = 'error';
                $note = 'Queue "' . $queue . '" has no worker.';
            } elseif (($stats[$class]['FAIL'] ?? 0) > 0) {
                $status = 'warning';
                $note = 'Failures in the worker log.';
            } else {
                $status = 'ok';
                $note = null;
            }

            $rows[] = [
                'class' => str_replace('App\\', '', $class),
                'queued' => $queued,
                'queue' => $queue ?? 'set on dispatch',
                'done' => $stats[$class]['DONE'] ?? 0,
                'fail' => $stats[$class]['FAIL'] ?? 0,
                'last' => $stats[$class]['last'] ?? null,
                'status' => $status,
                'note' => $note,
            ];
        }

        usort($rows, fn ($a, $b) => [$b['status'] !== 'ok', $a['class']] <=> [$a['status'] !== 'ok', $b['class']]);
        return $rows;
    }

    private static function php_files(string $dir): array
    {
        if (!is_dir($dir)) return [];
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->getExtension() === 'php') $out[] = $f->getPathname();
        }
        sort($out);
        return $out;
    }

    // ---------------------------------------------------------------- helpers

    private static function short(string $text): string
    {
        return mb_strimwidth(trim(strtok($text, "\n") ?: ''), 0, 300, '…');
    }

    public static function human(int $sec): string
    {
        if ($sec < 60) return $sec . 's';
        if ($sec < 3600) return floor($sec / 60) . 'm';
        if ($sec < 86400) return floor($sec / 3600) . 'h ' . floor(($sec % 3600) / 60) . 'm';
        return floor($sec / 86400) . 'd ' . floor(($sec % 86400) / 3600) . 'h';
    }
}
