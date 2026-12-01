<?php

namespace App\Http\Controllers\Api\User\Admin\User;

use App\Http\Controllers\Controller;
use App\Services\Notifications\NotificationHealthService;
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Mail page → "Supervisor test" button.
 * Read-only report for the modal: supervisor + worker + queue, SMTP login, the scheduler
 * and every automatic notification service (dry counts). It sends NO email and writes nothing.
 * Docs: docs/FUNCTIONS_DOCS/user/mail_queue_test.md
 */
class MailQueueTestController extends Controller
{
    /** Pending job older than this (seconds) with nobody taking it = queue is stuck. */
    private const STUCK_AFTER = 120;

    public function run(Request $request)
    {
        if ($auth = PermissionService::authorize('mail', 'show')) return $auth;

        $checks = [];
        $processes = self::processes();
        $supervisor = self::supervisor_config();
        $queue = self::queue_state();
        $failed = self::failed_jobs();
        $mail = self::mail_config();
        $log = self::worker_log($supervisor['log_file'] ?? null);

        $workers = array_values(array_filter($processes, fn ($p) => $p['type'] === 'worker'));
        $daemon = array_values(array_filter($processes, fn ($p) => $p['type'] === 'supervisord'));

        // 1. supervisord itself
        $checks[] = $daemon
            ? self::check('supervisord', 'ok', 'Supervisor is running (pid ' . $daemon[0]['pid'] . ', up ' . $daemon[0]['uptime'] . ').')
            : self::check('supervisord', 'error', 'Supervisor is not running. Nothing restarts the worker if it stops.', 'sudo systemctl status supervisor  /  journalctl -u supervisor -n 20');

        // 2. the worker process
        if (!$workers) {
            $checks[] = self::check('worker', 'error', 'No queue:work process is running. Emails stay in the jobs table and are never sent.', 'sudo supervisorctl status  /  sudo supervisorctl restart laravel-worker:*');
        } else {
            $emails_worker = array_filter($workers, fn ($w) => in_array('emails', $w['queues'], true));
            $checks[] = $emails_worker
                ? self::check('worker', 'ok', count($workers) . ' worker(s) running, listening on: ' . implode(', ', array_unique(array_merge(...array_column($workers, 'queues')))) . '.')
                : self::check('worker', 'error', 'A worker is running, but none listens on the "emails" queue.', 'Add --queue=emails,default to the command in the supervisor config.');

            $wrong_conn = array_filter($workers, fn ($w) => $w['connection'] && $w['connection'] !== config('queue.default'));
            if ($wrong_conn) {
                $checks[] = self::check('worker_connection', 'warning', 'A worker uses the "' . reset($wrong_conn)['connection'] . '" connection, but the app queues on "' . config('queue.default') . '".');
            }
        }

        // 3. supervisor config file
        if (!$supervisor['readable']) {
            $checks[] = self::check('config', 'warning', 'Could not read the supervisor config (' . implode(', ', $supervisor['searched']) . ').');
        } elseif (!$supervisor['programs']) {
            $checks[] = self::check('config', 'error', 'The supervisor config has no active program that runs queue:work.', 'See docs/BACKEND/QUEUE_AND_SCHEDULER_UBUNTU.md');
        } else {
            foreach ($supervisor['programs'] as $p) {
                $problems = [];
                if ($p['log_file'] && !$p['log_dir_exists']) $problems[] = 'log folder ' . dirname($p['log_file']) . ' does not exist (supervisor will not start)';
                if (!$p['autostart']) $problems[] = 'autostart is off';
                if (!$p['autorestart']) $problems[] = 'autorestart is off';
                $checks[] = $problems
                    ? self::check('config', 'error', 'Program "' . $p['name'] . '": ' . implode('; ', $problems) . '.', $p['file'])
                    : self::check('config', 'ok', 'Program "' . $p['name'] . '" in ' . basename($p['file']) . ' looks right (autostart, autorestart, ' . $p['numprocs'] . ' process).');
            }
        }

        // 4. queue backlog
        if ($queue['driver'] === 'sync') {
            $checks[] = self::check('queue', 'warning', 'QUEUE_CONNECTION is "sync": mails are sent inside the web request, the worker is not used.');
        } elseif ($queue['driver'] !== 'database') {
            $checks[] = self::check('queue', 'warning', 'Queue driver is "' . $queue['driver'] . '"; this test only reads the database queue.');
        } elseif ($queue['oldest_waiting_sec'] !== null && $queue['oldest_waiting_sec'] > self::STUCK_AFTER) {
            $checks[] = self::check('queue', 'error', $queue['total'] . ' job(s) waiting, the oldest for ' . self::human($queue['oldest_waiting_sec']) . '. The worker is not taking them.');
        } else {
            $checks[] = self::check('queue', 'ok', $queue['total'] ? $queue['total'] . ' job(s) in the queue, none stuck.' : 'The queue is empty, nothing is stuck.');
        }

        // 5. failures
        if ($failed['last_24h'] > 0) {
            $checks[] = self::check('failed', 'warning', $failed['last_24h'] . ' job(s) failed in the last 24 hours (' . $failed['total'] . ' in total).', 'php artisan queue:retry all');
        } else {
            $checks[] = self::check('failed', 'ok', 'No failed jobs in the last 24 hours' . ($failed['total'] ? ' (' . $failed['total'] . ' older).' : '.'));
        }
        if ($log['fail_recent'] > 0) {
            $checks[] = self::check('worker_log', 'warning', $log['fail_recent'] . ' FAIL vs ' . $log['done_recent'] . ' DONE in the last ' . $log['lines_scanned'] . ' lines of the worker log. Retries may have sent them later.');
        }

        // 6. mail transport
        if (in_array($mail['transport'], ['log', 'array'], true)) {
            $checks[] = self::check('mail', 'error', 'MAIL_MAILER is "' . $mail['transport'] . '": mails are written to a log, not sent.');
        } elseif ($mail['host'] && str_contains($mail['host'], 'mailtrap')) {
            $checks[] = self::check('mail', 'warning', 'Mail goes to the Mailtrap sandbox (' . $mail['host'] . '). Real users get nothing; look in the Mailtrap inbox.');
        } else {
            $checks[] = self::check('mail', 'ok', 'Mail is sent by ' . $mail['transport'] . ($mail['host'] ? ' via ' . $mail['host'] . ':' . $mail['port'] : '') . '.');
        }

        // 7. SMTP login (no email sent)
        $smtp = NotificationHealthService::smtp_login();
        if ($smtp['status'] !== 'skipped') {
            $checks[] = self::check('smtp', $smtp['status'], $smtp['text'], $smtp['status'] === 'error' ? 'Check MAIL_HOST / MAIL_PORT / MAIL_USERNAME / MAIL_PASSWORD / MAIL_ENCRYPTION in .env' : null);
        }

        // 8. scheduler (cron → schedule:run)
        $scheduler = NotificationHealthService::scheduler();
        $checks[] = self::check('scheduler', $scheduler['status'], $scheduler['text'], $scheduler['hint']);
        if (!$scheduler['cron_running']) {
            $checks[] = self::check('cron', 'error', 'The cron daemon is not running.', 'sudo systemctl status cron');
        }

        // 9. automatic notification services (dry counts)
        $services = NotificationHealthService::services($scheduler['status'] !== 'error');
        foreach ($services['rows'] as $row) {
            if (in_array($row['status'], ['warning', 'error'], true)) {
                $checks[] = self::check('service_' . $row['key'], $row['status'], $row['name'] . ': ' . ($row['notes'][0] ?? 'needs attention'));
            }
        }

        // 10. every notification / mail class
        $worker_queues = array_values(array_unique(array_merge([], ...array_column($workers, 'queues'))));
        $classes = NotificationHealthService::mail_classes($worker_queues, $log['lines']);
        $bad = array_filter($classes, fn ($c) => $c['status'] === 'error');
        if ($bad) {
            $checks[] = self::check('classes', 'error', count($bad) . ' mail class(es) use a queue with no worker: ' . implode(', ', array_column($bad, 'class')) . '.');
        }
        unset($log['lines']);

        $levels = array_column($checks, 'status');
        $status = in_array('error', $levels, true) ? 'error' : (in_array('warning', $levels, true) ? 'warning' : 'ok');

        return response()->json([
            'status' => $status,
            'checked_at' => now()->toDateTimeString(),
            'checks' => $checks,
            'processes' => $processes,
            'supervisor' => $supervisor,
            'queue' => $queue,
            'failed' => $failed,
            'mail' => $mail,
            'log' => $log,
            'scheduler' => $scheduler,
            'services' => $services,
            'classes' => $classes,
            'smtp' => $smtp,
        ]);
    }

    // ---------------------------------------------------------------- helpers

    private static function check(string $key, string $status, string $text, ?string $hint = null): array
    {
        return ['key' => $key, 'status' => $status, 'text' => $text, 'hint' => $hint];
    }

    /** supervisord / queue:work / horizon processes, read from /proc (no shell needed). */
    private static function processes(): array
    {
        $result = [];
        $uptime = (float) explode(' ', (string) @file_get_contents('/proc/uptime'))[0];

        foreach (glob('/proc/[0-9]*/cmdline') ?: [] as $file) {
            $cmd = trim(str_replace("\0", ' ', (string) @file_get_contents($file)));
            if ($cmd === '' || preg_match('/\b(grep|bash|sh) /', $cmd)) continue;

            if (preg_match('/artisan (queue:work|horizon)\b/', $cmd, $m)) {
                $type = 'worker';
            } elseif (preg_match('#(^|/)supervisord\b#', $cmd)) {
                $type = 'supervisord';
            } else {
                continue;
            }

            $pid = (int) basename(dirname($file));
            $queues = [];
            $connection = null;
            if ($type === 'worker') {
                $queues = preg_match('/--queue[= ]([^\s]+)/', $cmd, $q) ? explode(',', $q[1]) : ['default'];
                if (preg_match('/queue:work\s+([a-z0-9_-]+)/i', $cmd, $c)) $connection = $c[1];
                if ($m[1] === 'horizon') $queues = ['(horizon)'];
            }

            $result[] = [
                'type' => $type,
                'pid' => $pid,
                'user' => self::proc_user($pid),
                'uptime' => self::proc_uptime($pid, $uptime),
                'queues' => $queues,
                'connection' => $connection,
                'command' => mb_strimwidth($cmd, 0, 220, '…'),
            ];
        }

        return $result;
    }

    private static function proc_user(int $pid): ?string
    {
        $status = (string) @file_get_contents("/proc/$pid/status");
        if (!preg_match('/^Uid:\s+(\d+)/m', $status, $m)) return null;
        if (function_exists('posix_getpwuid')) {
            $info = @posix_getpwuid((int) $m[1]);
            if ($info) return $info['name'];
        }
        return 'uid ' . $m[1];
    }

    private static function proc_uptime(int $pid, float $system_uptime): ?string
    {
        $stat = (string) @file_get_contents("/proc/$pid/stat");
        $pos = strrpos($stat, ')');
        if ($pos === false || !$system_uptime) return null;
        $fields = preg_split('/\s+/', trim(substr($stat, $pos + 1)));
        $start_ticks = (int) ($fields[19] ?? 0);   // field 22 of /proc/pid/stat
        return self::human((int) ($system_uptime - $start_ticks / 100));
    }

    /** Active (not commented) supervisor programs that run queue:work / horizon. */
    private static function supervisor_config(): array
    {
        $patterns = ['/etc/supervisor/conf.d/*.conf', '/etc/supervisord.d/*.ini', '/etc/supervisord.conf'];
        $files = [];
        foreach ($patterns as $p) $files = array_merge($files, glob($p) ?: []);

        $readable = false;
        $programs = [];
        foreach ($files as $file) {
            $text = @file_get_contents($file);
            if ($text === false) continue;
            $readable = true;

            $current = null;
            foreach (preg_split('/\R/', $text) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || $line[0] === ';') continue;
                if (preg_match('/^\[program:([^\]]+)\]$/', $line, $m)) {
                    if ($current) $programs[] = $current;
                    $current = ['name' => $m[1], 'file' => $file, 'settings' => []];
                    continue;
                }
                if ($line[0] === '[') {
                    if ($current) $programs[] = $current;
                    $current = null;
                    continue;
                }
                if ($current && str_contains($line, '=')) {
                    [$k, $v] = array_map('trim', explode('=', $line, 2));
                    $current['settings'][$k] = $v;
                }
            }
            if ($current) $programs[] = $current;
        }

        $programs = array_values(array_filter($programs, fn ($p) => preg_match('/artisan (queue:work|horizon)/', $p['settings']['command'] ?? '')));
        $programs = array_map(function ($p) {
            $s = $p['settings'];
            $log = $s['stdout_logfile'] ?? null;
            $bool = fn ($v, $default) => $v === null ? $default : in_array(strtolower($v), ['true', 'yes', '1', 'on'], true);
            return [
                'name' => $p['name'],
                'file' => $p['file'],
                'command' => $s['command'] ?? '',
                'user' => $s['user'] ?? null,
                'numprocs' => (int) ($s['numprocs'] ?? 1),
                'autostart' => $bool($s['autostart'] ?? null, true),
                'autorestart' => strtolower($s['autorestart'] ?? 'unexpected') !== 'false',
                'log_file' => $log,
                'log_dir_exists' => $log ? is_dir(dirname($log)) : null,
            ];
        }, $programs);

        return [
            'readable' => $readable,
            'searched' => $patterns,
            'programs' => $programs,
            'log_file' => $programs[0]['log_file'] ?? null,
        ];
    }

    private static function queue_state(): array
    {
        $driver = config('queue.connections.' . config('queue.default') . '.driver', config('queue.default'));
        $state = ['driver' => $driver, 'connection' => config('queue.default'), 'total' => 0, 'queues' => [], 'oldest_waiting_sec' => null];
        if ($driver !== 'database') return $state;

        $now = time();
        $rows = DB::table(config('queue.connections.database.table', 'jobs'))
            ->selectRaw('queue, COUNT(*) AS total, SUM(reserved_at IS NOT NULL) AS running, SUM(attempts > 0 AND reserved_at IS NULL) AS retrying, MIN(CASE WHEN reserved_at IS NULL AND available_at <= ? THEN available_at END) AS oldest_ready', [$now])
            ->groupBy('queue')
            ->get();

        foreach ($rows as $r) {
            $oldest = $r->oldest_ready ? $now - (int) $r->oldest_ready : null;
            $state['queues'][] = [
                'queue' => $r->queue,
                'total' => (int) $r->total,
                'running' => (int) $r->running,
                'retrying' => (int) $r->retrying,
                'oldest_waiting' => $oldest !== null ? self::human($oldest) : null,
            ];
            $state['total'] += (int) $r->total;
            if ($oldest !== null) $state['oldest_waiting_sec'] = max($state['oldest_waiting_sec'] ?? 0, $oldest);
        }

        return $state;
    }

    private static function failed_jobs(): array
    {
        $table = config('queue.failed.table', 'failed_jobs');
        $recent = DB::table($table)->orderByDesc('id')->limit(5)->get(['id', 'queue', 'payload', 'exception', 'failed_at']);

        return [
            'total' => DB::table($table)->count(),
            'last_24h' => DB::table($table)->where('failed_at', '>=', now()->subDay())->count(),
            'recent' => $recent->map(fn ($r) => [
                'id' => $r->id,
                'queue' => $r->queue,
                'job' => json_decode($r->payload, true)['displayName'] ?? '?',
                'error' => self::first_line($r->exception),
                'failed_at' => $r->failed_at,
            ])->all(),
        ];
    }

    /** Mail settings without credentials. */
    private static function mail_config(): array
    {
        $mailer = config('mail.default');
        $c = config("mail.mailers.$mailer", []);

        return [
            'mailer' => $mailer,
            'transport' => $c['transport'] ?? $mailer,
            'host' => $c['host'] ?? null,
            'port' => $c['port'] ?? null,
            'encryption' => $c['encryption'] ?? null,
            'from' => config('mail.from.address'),
        ];
    }

    private static function worker_log(?string $path): array
    {
        $path = $path ?: storage_path('logs/worker.log');
        $info = ['path' => $path, 'exists' => is_file($path), 'updated' => null, 'size_kb' => null, 'tail' => [], 'done_recent' => 0, 'fail_recent' => 0, 'lines_scanned' => 0, 'lines' => []];
        if (!$info['exists'] || !is_readable($path)) return $info;

        $size = filesize($path);
        $info['size_kb'] = round($size / 1024, 1);
        $info['updated'] = date('Y-m-d H:i:s', filemtime($path)) . ' (' . self::human(time() - filemtime($path)) . ' ago)';

        $fh = fopen($path, 'r');
        fseek($fh, max(0, $size - 262144));
        $chunk = stream_get_contents($fh);
        fclose($fh);

        $lines = array_values(array_filter(array_map('rtrim', preg_split('/\R/', $chunk)), 'strlen'));
        if ($size > 262144) array_shift($lines);   // first line is cut
        $scan = array_slice($lines, -200);

        $info['lines_scanned'] = count($scan);
        $info['done_recent'] = count(preg_grep('/\bDONE\s*$/', $scan));
        $info['fail_recent'] = count(preg_grep('/\bFAIL\s*$/', $scan));
        $info['lines'] = $lines;
        $info['tail'] = array_map(fn ($l) => preg_replace('/\s*\.{3,}\s*/', ' … ', trim($l)), array_slice($lines, -15));

        return $info;
    }

    private static function first_line(?string $text): string
    {
        return mb_strimwidth(trim(strtok((string) $text, "\n") ?: ''), 0, 300, '…');
    }

    private static function human(int $sec): string
    {
        if ($sec < 60) return $sec . 's';
        if ($sec < 3600) return floor($sec / 60) . 'm';
        if ($sec < 86400) return floor($sec / 3600) . 'h ' . floor(($sec % 3600) / 60) . 'm';
        return floor($sec / 86400) . 'd ' . floor(($sec % 86400) / 3600) . 'h';
    }
}
