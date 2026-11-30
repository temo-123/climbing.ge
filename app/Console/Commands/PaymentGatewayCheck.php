<?php

namespace App\Console\Commands;

use App\Services\Payment\KeepzApiException;
use App\Services\Payment\KeepzGateway;
use App\Services\Payment\PaymentGateways;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Checks a payment gateway setup against the real API — docs/KEEPZ_PAYMENT_SETUP.md#step-6.
 *
 *   php artisan app:payment-check                    active gateway, both channels
 *   php artisan app:payment-check shop --gateway=keepz
 *   php artisan app:payment-check donation --create  also creates a 1 GEL test payment and prints its URL
 *
 * Without --create nothing is charged or stored: the status of a random,
 * non-existent payment is requested, which proves credentials + encryption work
 * (Keepz answers "order not found", TBC issues a token).
 */
class PaymentGatewayCheck extends Command
{
    protected $signature = 'app:payment-check
        {channel? : shop, donation or training (default: all three)}
        {--gateway= : tbc or keepz (default: the configured one)}
        {--create : Create a real 1 GEL test payment and print its checkout URL}
        {--status= : Print the live status of this pay id}';

    protected $description = 'Check the TBC / Keepz payment gateway configuration against the live API';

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
        $name = $this->option('gateway') ?: PaymentGateways::activeName($channel);
        if (!in_array($name, PaymentGateways::ALL, true)) {
            $this->error("Unknown gateway '{$name}' (tbc | keepz)");
            return false;
        }
        $gateway = PaymentGateways::make($name, $channel);

        $this->info("── {$channel}: {$gateway->label()}" . ($name === PaymentGateways::activeName($channel) ? ' (active)' : ' (not active)'));

        if ($name === PaymentGateways::KEEPZ) {
            $base = config('services.keepz.base_url');
            $this->line('  base URL: ' . $base . (str_contains((string) $base, '.dev.') ? '   ← TEST environment' : '   ← LIVE environment'));
        }

        if (!$gateway->isConfigured()) {
            $this->error('  ✗ not configured — missing values:');
            foreach ($this->missing($name, $channel) as $m) $this->line("    - {$m}");
            return false;
        }
        $this->line('  ✓ all settings present');

        if ($gateway instanceof KeepzGateway) {
            try {
                $gateway->selfTest();
                $this->line('  ✓ RSA keys load');
            } catch (\Throwable $e) {
                $this->error('  ✗ key problem: ' . $e->getMessage());
                return false;
            }
        }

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

        // Connectivity / credentials / encryption check without creating anything
        $probe = $name === PaymentGateways::KEEPZ ? (string) Str::uuid() : 'probe-' . Str::random(12);
        try {
            $gateway->getStatus($probe);
            $this->line('  ✓ API reachable');
        } catch (KeepzApiException $e) {
            // 6005 "Integrator order not found" = request decrypted and understood → setup works
            if (in_array($e->keepzCode, [6002, 6005], true) || $e->httpStatus === 404) {
                $this->line('  ✓ API reachable, request decrypted by Keepz ("order not found" for the probe, as expected)');
            } else {
                $this->error('  ✗ Keepz rejected the request: ' . $e->getMessage() . " (code {$e->keepzCode}, HTTP {$e->httpStatus})");
                return false;
            }
        } catch (\Throwable $e) {
            // TBC: token OK + 404 for the fake pay id still throws — check the message
            $msg = $e->getMessage();
            if ($name === PaymentGateways::TBC && str_contains($msg, 'failed to get order')) {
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
                $this->line("    then run:    php artisan app:payment-check {$channel} --gateway={$name} --status={$result['pay_id']}");
            } catch (\Throwable $e) {
                $this->error('  ✗ could not create a payment: ' . $e->getMessage());
                return false;
            }
        }

        return true;
    }

    private function missing(string $name, string $channel): array
    {
        $C = strtoupper($channel);
        if ($name === PaymentGateways::TBC) {
            $m = [];
            if (!(config("services.tbc_pay.{$channel}.api_key") ?: config('services.tbc_pay.api_key'))) $m[] = 'TBC_PAY_API_KEY';
            if (!config("services.tbc_pay.{$channel}.client_id")) $m[] = "TBC_PAY_{$C}_CLIENT_ID";
            if (!config("services.tbc_pay.{$channel}.client_secret")) $m[] = "TBC_PAY_{$C}_CLIENT_SECRET";
            return $m;
        }

        $g = new KeepzGateway($channel);
        $m = [];
        if ($g->integratorId() === '') $m[] = 'KEEPZ_INTEGRATOR_ID';
        if (!config("services.keepz.{$channel}.receiver_id")) $m[] = "KEEPZ_{$C}_RECEIVER_ID";
        if ($g->publicKey() === '') $m[] = 'Keepz public key — KEEPZ_PUBLIC_KEY / ' . (config('services.keepz.public_key') ?: 'storage/keepz/keepz_public.pem') . ' not readable';
        if ($g->privateKey() === '') $m[] = 'our private key — KEEPZ_PRIVATE_KEY / ' . (config('services.keepz.private_key') ?: 'storage/keepz/private.pem') . ' not readable';
        return $m;
    }
}
