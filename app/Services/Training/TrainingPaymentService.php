<?php

namespace App\Services\Training;

use App\Models\Training\TrainingCategoryGroup;
use App\Models\Training\UserTrainingPayment;
use App\Models\User;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentGateways;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Buying access to paid training category groups:
 *  - web checkout through the TBC Pay (channel `training`),
 *  - free trials (once per user per group),
 *  - Google Play in-app purchases (GooglePlayBillingService: verify + RTDN webhook).
 * Access itself is computed by TrainingEntitlementService from the `paid` rows.
 * Docs: docs/FUNCTIONS_DOCS/training/paid_categories.md
 */
class TrainingPaymentService
{
    public const CHANNEL = 'training';

    public const PERIOD_MONTHS = ['month' => 1, 'quarter' => 3, 'year' => 12];

    // ───────────── web checkout (TBC Pay) ─────────────

    /**
     * @return array{payment: UserTrainingPayment, payment_url: string}
     * @throws TrainingPaymentException
     */
    public static function checkout(User $user, TrainingCategoryGroup $group, string $period, ?string $returnUrl, string $lang): array
    {
        $price = $group->price($period);
        if ($price === null) throw new TrainingPaymentException('period_not_offered', 'This period is not offered for this category.', 422);

        $gateway = PaymentGateways::active(self::CHANNEL);
        if (!$gateway->isConfigured()) throw new TrainingPaymentException('payments_unavailable', 'Online payment is currently unavailable.', 503);

        $token = Str::random(32);
        $payment = UserTrainingPayment::create([
            'user_id' => $user->id, 'category_group_id' => $group->id, 'period' => $period,
            'amount' => $price, 'currency' => $group->currency ?: 'GEL', 'status' => 'pending',
            'provider' => $gateway->name(),
            'meta' => ['return_token' => $token, 'return_url' => self::safeReturnUrl($returnUrl)],
        ]);

        try {
            $result = $gateway->createPayment([
                'amount'       => $price,
                'reference'    => 'training_' . $payment->id,
                'return_url'   => url('/api/user_training/payments/return') . '?payment_id=' . $payment->id . '&token=' . $token,
                'callback_url' => url('/api/user_training/payments/callback'),
                'language'     => $lang === 'en' ? 'EN' : 'KA',
                'description'  => $group->us_name . ' (' . $period . ')',
            ]);
        } catch (\RuntimeException $e) {
            Log::error('Training checkout failed', ['gateway' => $gateway->name(), 'payment_id' => $payment->id, 'error' => $e->getMessage()]);
            $payment->update(['status' => 'failed']);
            throw new TrainingPaymentException('gateway_error', 'Could not start the payment. Please try again later.', 502);
        }

        $payment->update(['provider_payment_id' => $result['pay_id'], 'meta' => $payment->meta + ['gateway_status' => $result['status']]]);

        return ['payment' => $payment, 'payment_url' => $result['payment_url']];
    }

    /** Only deep links with an allowed scheme (TRAINING_APP_RETURN_SCHEMES) — never arbitrary web URLs. */
    public static function safeReturnUrl(?string $url): ?string
    {
        if (!$url) return null;
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return $scheme && in_array($scheme, array_map('strtolower', config('services.training_app.return_schemes', [])), true) ? $url : null;
    }

    /**
     * Re-reads a web payment from its gateway: activates / fails a pending one. $check_refund (the
     * gateway's callback) also looks at a paid one: all money returned → `refunded`, access ends.
     */
    public static function refresh(UserTrainingPayment $payment, bool $check_refund = false): UserTrainingPayment
    {
        $open = $payment->status === 'pending' || ($check_refund && $payment->status === 'paid');
        if (!$open || !$payment->provider_payment_id || !in_array($payment->provider, PaymentGateways::ALL, true)) {
            return $payment;
        }

        $gateway = PaymentGateways::forRecord($payment->provider, self::CHANNEL);
        try {
            $raw = $gateway->getStatus($payment->provider_payment_id);
        } catch (\Exception $e) {
            Log::warning('Training payment status check failed', ['payment_id' => $payment->id, 'error' => $e->getMessage()]);
            return $payment;
        }

        $state = $gateway->state($raw);
        $meta = ($payment->meta ?? []) + [];
        $meta['gateway_status'] = $raw;

        if ($state === PaymentGateway::STATE_REFUNDED) {
            $payment->update(['status' => 'refunded', 'canceled_at' => now(), 'auto_renew' => false, 'meta' => $meta]);
        } elseif ($payment->status === 'paid') {
            $payment->update(['meta' => $meta]);   // a paid row is never failed by a later status
        } elseif (in_array($state, [PaymentGateway::STATE_PAID, PaymentGateway::STATE_PARTLY_REFUNDED], true)) {
            $payment->meta = $meta;
            self::activate($payment);
        } elseif (in_array($state, [PaymentGateway::STATE_FAILED, PaymentGateway::STATE_EXPIRED], true)) {
            $payment->update(['status' => 'failed', 'meta' => $meta]);
        } else {
            $payment->update(['meta' => $meta]);
        }
        return $payment->fresh();
    }

    /** Payment row for a gateway callback (TBC MerchantPaymentId "training_<id>" or the gateway pay id). */
    public static function findForCallback(\Illuminate\Http\Request $request): ?UserTrainingPayment
    {
        $ref = (string) ($request->input('MerchantPaymentId') ?? $request->input('merchantPaymentId') ?? '');
        if (str_starts_with($ref, 'training_') && ctype_digit(substr($ref, 9))) {
            $p = UserTrainingPayment::whereNotNull('provider_payment_id')->find((int) substr($ref, 9));
            if ($p) return $p;
        }
        $payId = PaymentGateways::payIdFromCallback($request, self::CHANNEL);
        return $payId ? UserTrainingPayment::whereIn('provider', PaymentGateways::ALL)->where('provider_payment_id', $payId)->first() : null;
    }

    /**
     * Marks a payment paid. Renewals stack: a new period starts when the user's
     * current access to the same group ends, not today.
     */
    public static function activate(UserTrainingPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $payment = UserTrainingPayment::lockForUpdate()->find($payment->id) ?? $payment;
            if ($payment->status === 'paid') return;

            $start = now();
            if ($payment->period !== 'lifetime') {
                $current = UserTrainingPayment::where('user_id', $payment->user_id)->where('category_group_id', $payment->category_group_id)
                    ->where('status', 'paid')->where('id', '!=', $payment->id)
                    ->whereNotNull('expires_at')->where('expires_at', '>', now())->max('expires_at');
                if ($current) $start = Carbon::parse($current);
            }

            $payment->fill([
                'status' => 'paid',
                'paid_at' => now(),
                'starts_at' => $start,
                'expires_at' => self::expiry($payment->period, $start),
            ])->save();
        });
    }

    public static function expiry(string $period, Carbon $start): ?Carbon
    {
        if ($period === 'lifetime') return null;
        return isset(self::PERIOD_MONTHS[$period]) ? $start->copy()->addMonthsNoOverflow(self::PERIOD_MONTHS[$period]) : $start->copy()->addMonth();
    }

    // ───────────── free trial ─────────────

    /**
     * Starts the free trial of a group (or the highest-tier published group with a trial).
     * @throws TrainingPaymentException
     */
    public static function startTrial(User $user, ?int $groupId): UserTrainingPayment
    {
        $group = $groupId
            ? TrainingEntitlementService::publishedGroup($groupId)
            : TrainingCategoryGroup::where('is_published', 1)->where('trial_days', '>', 0)->orderByDesc('tier')->orderBy('sort_order')->first();

        if (!$group) throw new TrainingPaymentException('not_found', 'Category not found.', 404);
        if ($group->trial_days <= 0) throw new TrainingPaymentException('no_trial', 'This category has no free trial.', 422);

        return DB::transaction(function () use ($user, $group) {
            $used = UserTrainingPayment::where('user_id', $user->id)->where('category_group_id', $group->id)
                ->where('period', 'trial')->lockForUpdate()->exists();
            if ($used) throw new TrainingPaymentException('trial_already_used', 'The free trial of this category was already used.', 409);

            return UserTrainingPayment::create([
                'user_id' => $user->id, 'category_group_id' => $group->id, 'period' => 'trial',
                'amount' => 0, 'currency' => $group->currency ?: 'GEL', 'status' => 'paid',
                'provider' => 'trial', 'provider_payment_id' => 'trial-' . $user->id . '-' . $group->id,
                'starts_at' => now(), 'paid_at' => now(), 'expires_at' => now()->addDays($group->trial_days),
            ]);
        });
    }

    // ───────────── Google Play (GooglePlayBillingService) ─────────────

    public static function googlePlayConfigured(): bool
    {
        return GooglePlayBillingService::configured();
    }

    /** @throws TrainingPaymentException */
    public static function verifyGooglePlay(User $user, string $productId, string $purchaseToken, ?int $claimedGroupId = null, ?string $claimedPeriod = null): UserTrainingPayment
    {
        return GooglePlayBillingService::verify($user, $productId, $purchaseToken, $claimedGroupId, $claimedPeriod);
    }
}
