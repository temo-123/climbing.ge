<?php

namespace App\Console\Commands;

use App\Services\Payment\PaymentGateways;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Checks the TBC Pay setup against the real API — docs/TBC_PAYMENT_SETUP.md#step-7--apply-and-verify.
 *
 *   php artisan app:payment-check                    all three channels
 *   php artisan app:payment-check shop
 *   php artisan app:payment-check donation --create  also creates a 1 GEL test payment and prints its URL
 *
 * Without --create nothing is charged or stored: the status of a random,
 * non-existent payment is requested, which proves the credentials work
 * (TBC issues a token, then answers "not found" for the probe).
 */
class PaymentGatewayCheck extends Command
{
    protected $signature = 'app:payment-check
        {channel? : shop, donation or training (default: all three)}
        {--create : Create a real 1 GEL test payment and print its checkout URL}
        {--status= : Print the live status of this pay id}';

    protected $description = 'Check the TBC Pay configuration against the live API';

    public function handle(): int
    {
        $channels = $this->argument('channel') ? [$this->argument('channel')] : ['shop', 'donation', 'training'];
        $ok = true;

        foreach ($channels as $channel) {
            if (!in_array($channel, ['shop', 'donation', 'training'], true)) {
                $this->error("Unknown channel '{$channel}' (shop | donation | training)");
                return self::FAILURE;
            }
            $ok = $this->checkChannel($channel) && $ok;
            $this->newLine();
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function checkChannel(string $channel): bool
    {
        $gateway = PaymentGateways::active($channel);

        $this->info("── {$channel}: {$gateway->label()}");

        if (!$gateway->isConfigured()) {
            $this->error('  ✗ not configured — missing values:');
            foreach ($this->missing($channel) as $m) $this->line("    - {$m}");
            return false;
        }
        $this->line('  ✓ all settings present');

        if ($payId = $this->option('status')) {
            try {
                $raw = $gateway->getStatus($payId);
                $this->line("  status of {$payId}: {$raw} → " . $gateway->state($raw));
            } catch (\Throwable $e) {
                $this->error('  ✗ ' . $e->getMessage());
                return false;
            }
            return true;
        }

        // Connectivity / credentials check without creating anything
        try {
            $gateway->getStatus('probe-' . Str::random(12));
            $this->line('  ✓ API reachable');
        } catch (\Throwable $e) {
            // token OK + 404 for the fake pay id still throws — check the message
            $msg = $e->getMessage();
            if (str_contains($msg, 'failed to get order')) {
                $this->line('  ✓ API reachable, access token issued (unknown probe payment, as expected)');
            } else {
                $this->error('  ✗ ' . $msg);
                $this->line('    see storage/logs/laravel.log for the full response');
                return false;
            }
        }

        if ($this->option('create')) {
            try {
                $result = $gateway->createPayment([
                    'amount'       => 1,
                    'reference'    => 'test_' . Str::random(8),
                    'return_url'   => rtrim(config('app.app_ssh', 'http://') . config('app.site_url', 'climbing.ge'), '/'),
                    'callback_url' => url(['shop' => '/api/payment/shop/callback', 'donation' => '/api/set_donation/callback', 'training' => '/api/user_training/payments/callback'][$channel]),
                    'language'     => 'EN',
                    'description'  => 'Test payment',
                ]);
                $this->line('  ✓ test payment created (1 GEL, not linked to any order)');
                $this->line('    pay id:      ' . $result['pay_id']);
                $this->line('    checkout:    ' . $result['payment_url']);
                $this->line("    then run:    php artisan app:payment-check {$channel} --status={$result['pay_id']}");
            } catch (\Throwable $e) {
                $this->error('  ✗ could not create a payment: ' . $e->getMessage());
                return false;
            }
        }

        return true;
    }

    private function missing(string $channel): array
    {
        $C = strtoupper($channel);
        $m = [];
        if (!(config("services.tbc_pay.{$channel}.api_key") ?: config('services.tbc_pay.api_key'))) $m[] = 'TBC_PAY_API_KEY';
        if (!config("services.tbc_pay.{$channel}.client_id")) $m[] = "TBC_PAY_{$C}_CLIENT_ID";
        if (!config("services.tbc_pay.{$channel}.client_secret")) $m[] = "TBC_PAY_{$C}_CLIENT_SECRET";
        return $m;
    }
}
