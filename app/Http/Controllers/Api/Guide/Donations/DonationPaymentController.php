<?php

namespace App\Http\Controllers\Api\Guide\Donations;

use App\Http\Controllers\Controller;
use App\Models\Guide\Donation;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentGateways;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DonationPaymentController extends Controller
{
    private const CHANNEL = 'donation';

    // POST /api/set_donation/process
    public function processDonation(Request $request)
    {
        $gateway = PaymentGateways::active(self::CHANNEL);

        if (!$gateway->isConfigured()) {
            return response()->json(['message' => 'Online donations are currently unavailable.'], 503);
        }

        $request->validate(['amount' => 'required|numeric|min:1|max:100000', 'comment' => 'nullable|string|max:1000']);

        $authUser = auth('sanctum')->user();

        if ($authUser) {
            $name        = $authUser->name;
            $surname     = $authUser->surname;
            $email       = $authUser->email;
            $phoneNumber = $authUser->phone_number ?? null;
            $country     = $authUser->country ?? null;
            $age         = null;
            $userId      = $authUser->id;
        } else {
            $request->validate([
                'name'         => 'nullable|string|max:255',
                'surname'      => 'nullable|string|max:255',
                'country'      => 'nullable|string|max:255',
                'age'          => 'nullable|integer|min:1|max:150',
                'email'        => 'nullable|email|max:255',
                'phone_number' => 'nullable|string|max:20',
                'comment'      => 'nullable|string|max:1000',
            ]);
            $name        = $request->name;
            $surname     = $request->surname;
            $email       = $request->email;
            $phoneNumber = $request->phone_number;
            $country     = $request->country;
            $age         = $request->age;

            // a typed e-mail proves nothing: linked to an account only when that address
            // is verified (GuestDataLinkingService), never here
            $userId = null;
        }

        $donation = Donation::create([
            'name'         => $name,
            'surname'      => $surname,
            'country'      => $country,
            'age'          => $age,
            'email'        => $email,
            'phone_number' => $phoneNumber,
            'comment'      => $request->comment,
            'amount'       => $request->amount,
            'currency'     => 'GEL',
            'status'       => Donation::STATUS_PENDING,
            'user_id'      => $userId,
        ]);

        $checkoutUrl = $this->initiatePayment($gateway, $donation, PaymentGateways::language($request->input('lang'), app()->getLocale() === 'ka' ? 'KA' : 'EN'));

        if ($checkoutUrl) {
            return response()->json([
                'success'      => true,
                'message'      => 'Redirect to payment',
                'checkout_url' => $checkoutUrl,
                'donation_id'  => $donation->id,
                'donator'      => $this->donatorData($donation),
                'donation'     => $this->donationData($donation),
            ]);
        }

        // The gateway gave no checkout URL — no payment was started, so don't report success
        $donation->update(['status' => Donation::STATUS_FAILED]);

        return response()->json([
            'success'     => false,
            'message'     => 'Could not start the payment. Please try again later.',
            'donation_id' => $donation->id,
        ], 502);
    }

    private function initiatePayment(PaymentGateway $gateway, Donation $donation, string $language): ?string
    {
        $siteBase = rtrim(config('app.app_ssh', 'http://') . config('app.site_url', 'climbing.ge'), '/');

        try {
            $result = $gateway->createPayment([
                'amount'       => (float) $donation->amount,
                'reference'    => 'donation_' . $donation->id,
                // the return page polls the status and shows paid / failed / cancelled
                'return_url'   => $siteBase . '/donation-success?donation_id=' . $donation->id,
                'callback_url' => url('/api/set_donation/callback'),
                'description'  => 'Donation',
                'language'     => $language,   // KA / EN — the donor's page language
            ]);

            $donation->update([
                'payment_gateway' => $gateway->name(),
                'tbc_pay_id'      => $result['pay_id'],
                'tbc_pay_status'  => $result['status'],
            ]);
            return $result['payment_url'];
        } catch (\Exception $e) {
            Log::error('Donation payment error', ['gateway' => $gateway->name(), 'donation_id' => $donation->id, 'error' => $e->getMessage()]);
        }

        return null;
    }

    // POST /api/set_donation/callback  (no auth — called by the gateway's server)
    // The body only identifies the payment; the status is re-read from the gateway.
    public function callback(Request $request)
    {
        $payId             = PaymentGateways::payIdFromCallback($request, self::CHANNEL);
        $merchantPaymentId = $request->input('MerchantPaymentId') ?? $request->input('merchantPaymentId');

        $donation = null;

        if ($merchantPaymentId && str_starts_with((string) $merchantPaymentId, 'donation_')) {
            $donationId = (int) substr($merchantPaymentId, 9);
            $donation   = Donation::whereNotNull('tbc_pay_id')->find($donationId);
        }

        if (!$donation && $payId) {
            $donation = Donation::where('tbc_pay_id', $payId)->first();
        }

        if (!$donation || !$donation->tbc_pay_id) {
            Log::warning('Donation callback: donation not found', $request->except(['encryptedData', 'encryptedKeys']));
            return response()->json(['error' => 'Donation not found'], 404);
        }

        $gateway = PaymentGateways::forRecord($donation->payment_gateway, self::CHANNEL);

        try {
            $raw = $gateway->getStatus($donation->tbc_pay_id);
        } catch (\Exception $e) {
            Log::error('Donation callback: status check failed', ['gateway' => $gateway->name(), 'error' => $e->getMessage()]);
            return response()->json(['error' => 'Could not verify payment'], 500);
        }

        $this->applyStatus($donation, $gateway, $raw);

        return response()->json(['ok' => true]);
    }

    // GET /api/set_donation/status/{id}
    public function status(int $id)
    {
        $donation = Donation::find($id);

        if (!$donation) {
            return response()->json(['success' => false, 'message' => 'Donation not found'], 404);
        }

        if ($donation->tbc_pay_id && !$donation->isPaid() && !$donation->isFailed() && !$donation->isRefunded()) {
            $gateway = PaymentGateways::forRecord($donation->payment_gateway, self::CHANNEL);
            try {
                $this->applyStatus($donation, $gateway, $gateway->getStatus($donation->tbc_pay_id));
                $donation->refresh();
            } catch (\Exception $e) {
                Log::warning('Donation status check failed: ' . $e->getMessage());
            }
        }

        // public and looked up by a sequential id → only what the "thank you" page shows,
        // never the donor's name / e-mail / phone (they used to be returned here)
        return response()->json([
            'success'     => true,
            'donation_id' => $donation->id,
            'donation'    => array_merge($this->donationData($donation), ['is_paid' => $donation->isPaid()]),
        ]);
    }

    // Stores a fresh raw status. Paid changes only to refunded (money sent back in the TBC panel).
    private function applyStatus(Donation $donation, PaymentGateway $gateway, ?string $raw): void
    {
        if (!$raw || $raw === $donation->tbc_pay_status) return;

        $update = ['tbc_pay_status' => $raw];

        $state = $gateway->state($raw);
        if ($state === PaymentGateway::STATE_REFUNDED) {
            $update['status'] = Donation::STATUS_REFUNDED;
        } elseif (!$donation->isPaid() && !$donation->isRefunded()) {
            $update['status'] = match ($state) {
                PaymentGateway::STATE_PAID, PaymentGateway::STATE_PARTLY_REFUNDED => Donation::STATUS_PAID,
                PaymentGateway::STATE_EXPIRED => Donation::STATUS_EXPIRED,
                PaymentGateway::STATE_FAILED  => Donation::STATUS_DECLINED,
                default                       => $donation->status,
            };
        }

        $donation->update($update);
    }

    // GET /api/get_donation/tbc_info  (bank transfer details for Georgian users)
    public function get_tbc_info(Request $request)
    {
        $ip = (string) $request->ip();   // real visitor behind Cloudflare: TrustProxies

        if (!$this->isGeorgianIp($ip)) {
            return response()->json(['allowed' => false]);
        }

        return response()->json([
            'allowed'      => true,
            'iban'         => config('services.donation_bank.iban') ?? '',
            'account_name' => config('services.donation_bank.account_name') ?? '',
            'bank_code'    => config('services.donation_bank.bank_code') ?? 'TBCBGE22',
            'bank_name'    => config('services.donation_bank.bank_name') ?? 'TBC Bank',
        ]);
    }

    private function isGeorgianIp(string $ip): bool
    {
        if (in_array($ip, ['127.0.0.1', '::1']) || str_starts_with($ip, '192.168.') || str_starts_with($ip, '10.')) {
            return app()->environment('local', 'development');
        }

        if (!filter_var($ip, FILTER_VALIDATE_IP)) return false;
        $key = 'geo_country:' . $ip;
        if (Cache::has($key)) return Cache::get($key) === 'GE';

        try {
            $response = Http::timeout(3)->get("http://ip-api.com/json/{$ip}?fields=countryCode");
            if ($response->successful()) {
                Cache::put($key, (string) $response->json('countryCode'), now()->addDay());
                return $response->json('countryCode') === 'GE';
            }
        } catch (\Exception $e) {
            Log::warning('Geo IP check failed: ' . $e->getMessage());
        }

        return false;
    }

    private function donatorData(Donation $d): array
    {
        return [
            'name'         => $d->name,
            'surname'      => $d->surname,
            'country'      => $d->country,
            'age'          => $d->age,
            'email'        => $d->email,
            'phone_number' => $d->phone_number,
        ];
    }

    private function donationData(Donation $d): array
    {
        return [
            'amount'   => $d->amount,
            'currency' => $d->currency,
            'status'   => $d->status,
        ];
    }
}
