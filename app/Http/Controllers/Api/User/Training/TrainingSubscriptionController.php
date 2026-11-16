<?php

namespace App\Http\Controllers\Api\User\Training;

use App\Http\Controllers\Controller;
use App\Models\Training\TrainingCategoryGroup;
use App\Models\Training\UserTrainingPayment;
use App\Services\Training\GooglePlayBillingService;
use App\Services\Training\TrainingEntitlementService;
use App\Services\Training\TrainingPaymentException;
use App\Services\Training\TrainingPaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Training app: paid categories — entitlements, web checkout (TBC / Keepz), free
 * trial, Google Play verification. Docs: docs/FUNCTIONS_DOCS/training/paid_categories.md
 */
class TrainingSubscriptionController extends Controller
{
    // GET /api/user_training/entitlements
    public function entitlements(Request $request)
    {
        return response()->json(self::entitlementsPayload($request->user()));
    }

    /**
     * The contract's entitlements body — also the response of trial and Google Play verify,
     * so the app unlocks right away. accessibleCategoryGroups is after tier inclusion;
     * subscriptions = the user's payment rows of the last 12 months, newest first.
     */
    public static function entitlementsPayload($user): array
    {
        return [
            'accessibleCategoryGroups' => array_map(fn($e) => [
                'id' => $e['category_group_id'],
                'expiresAt' => $e['expires_at'],
            ], TrainingEntitlementService::entitlements($user)),
            'subscriptions' => UserTrainingPayment::where('user_id', $user->id)
                ->where('created_at', '>=', now()->subMonths(12))
                ->orderByDesc('created_at')->orderByDesc('id')->get()
                ->map(fn($p) => self::payment($p))->values()->all(),
            'usedTrialGroupIds' => TrainingEntitlementService::usedTrialGroupIds($user),
            'serverTime' => now()->utc()->toIso8601ZuluString(),
        ];
    }

    // POST /api/user_training/payments/checkout  {categoryGroupId, period, returnUrl?, lang?}
    public function checkout(Request $request)
    {
        $data = self::camel($request, ['categoryGroupId' => 'category_group_id', 'returnUrl' => 'return_url']);
        $v = validator($data, [
            'category_group_id' => 'required|integer',
            'period' => 'required|in:' . implode(',', TrainingCategoryGroup::PERIODS),
            'return_url' => 'nullable|string|max:500',
            'lang' => 'nullable|in:en,ka',
        ]);
        if ($v->fails()) return response()->json(['message' => 'The given data was invalid.', 'errors' => $v->errors()], 422);

        $group = TrainingEntitlementService::publishedGroup($data['category_group_id']);
        if (!$group) return response()->json(['message' => 'not_found', 'code' => 'not_found', 'error' => 'Category not found.'], 404);

        try {
            $r = TrainingPaymentService::checkout($request->user(), $group, $data['period'], $data['return_url'] ?? null, $data['lang'] ?? 'ka');
        } catch (TrainingPaymentException $e) {
            return $e->toResponse();
        }

        return response()->json([
            'paymentId' => $r['payment']->id,
            'checkoutUrl' => $r['payment_url'],
            'gateway' => $r['payment']->provider,
            'amount' => (float) $r['payment']->amount,
            'currency' => $r['payment']->currency,
        ], 201);
    }

    // GET /api/user_training/payments/{id}/status  — the app polls this after the browser returns
    public function status(Request $request, $id)
    {
        $p = UserTrainingPayment::where('user_id', $request->user()->id)->find((int) $id);
        if (!$p) return response()->json(['error' => 'Not found'], 404);

        $p = TrainingPaymentService::refresh($p);
        // payment + the entitlements body, so one poll is enough to unlock
        return response()->json(['payment' => self::payment($p)] + self::entitlementsPayload($request->user()));
    }

    // POST /api/user_training/payments/trial  {categoryGroupId?}
    public function trial(Request $request)
    {
        $data = self::camel($request, ['categoryGroupId' => 'category_group_id']);
        if (isset($data['category_group_id']) && !ctype_digit((string) $data['category_group_id'])) {
            return response()->json(['message' => 'The given data was invalid.', 'errors' => ['category_group_id' => ['Must be an id.']]], 422);
        }

        try {
            TrainingPaymentService::startTrial($request->user(), isset($data['category_group_id']) ? (int) $data['category_group_id'] : null);
        } catch (TrainingPaymentException $e) {
            return $e->toResponse();
        }

        return response()->json(self::entitlementsPayload($request->user()));
    }

    // POST /api/user_training/payments/google_play/verify  {categoryGroupId, period, productId, purchaseToken}
    // The group + period are taken from store_product_ids[productId], never from the request:
    // the app's categoryGroupId / period must match it (422 product_mismatch otherwise).
    public function google_play_verify(Request $request)
    {
        $data = self::camel($request, ['productId' => 'product_id', 'purchaseToken' => 'purchase_token', 'categoryGroupId' => 'category_group_id']);
        $v = validator($data, [
            'product_id' => 'required|string|max:255', 'purchase_token' => 'required|string|max:2000',
            'category_group_id' => 'nullable|integer', 'period' => 'nullable|in:' . implode(',', TrainingCategoryGroup::PERIODS),
        ]);
        if ($v->fails()) return response()->json(['message' => 'The given data was invalid.', 'errors' => $v->errors()], 422);

        try {
            TrainingPaymentService::verifyGooglePlay($request->user(), $data['product_id'], $data['purchase_token'],
                isset($data['category_group_id']) ? (int) $data['category_group_id'] : null, $data['period'] ?? null);
        } catch (TrainingPaymentException $e) {
            return $e->toResponse();
        }

        return response()->json(self::entitlementsPayload($request->user()));
    }

    /**
     * POST /api/user_training/payments/google_play/rtdn — Cloud Pub/Sub push of Google Play
     * Real-time Developer Notifications (renewal, cancel, hold, expiry, refund…).
     * 2xx = acknowledged; 5xx = Pub/Sub retries (Play API unreachable / not configured yet).
     */
    public function google_play_rtdn(Request $request)
    {
        if (!GooglePlayBillingService::authorizePush($request)) {
            return response()->json(['error' => 'unauthorized'], 401);
        }
        if (!GooglePlayBillingService::configured()) {
            return response()->json(['error' => 'not_configured'], 503);   // keep it in Pub/Sub until we can read it
        }

        $data = json_decode((string) base64_decode((string) $request->input('message.data', ''), true), true);
        if (!is_array($data)) {
            Log::warning('Google Play RTDN: undecodable message', ['messageId' => $request->input('message.messageId')]);
            return response()->json(['ok' => true, 'outcome' => 'invalid']);   // ack — a retry wouldn't fix it
        }

        try {
            $outcome = GooglePlayBillingService::handleNotification($data);
        } catch (TrainingPaymentException $e) {
            Log::error('Google Play RTDN failed', ['messageId' => $request->input('message.messageId'), 'error' => $e->getMessage()]);
            // only a Play API outage is worth a Pub/Sub retry; anything else would fail the same way again
            if ($e->errorCode === 'store_error') return response()->json(['error' => $e->errorCode], 503);
            return response()->json(['ok' => true, 'outcome' => $e->errorCode]);
        }

        Log::info('Google Play RTDN', ['messageId' => $request->input('message.messageId'), 'outcome' => $outcome]);
        return response()->json(['ok' => true, 'outcome' => $outcome]);
    }

    // POST /api/user_training/payments/callback  (public — TBC / Keepz server). Status is always re-read from the gateway.
    public function callback(Request $request)
    {
        $p = TrainingPaymentService::findForCallback($request);
        if (!$p) {
            Log::warning('Training payment callback: payment not found', $request->except(['encryptedData', 'encryptedKeys']));
            return response()->json(['error' => 'Payment not found'], 404);
        }
        TrainingPaymentService::refresh($p);
        return response()->json(['ok' => true]);
    }

    // GET /api/user_training/payments/return?payment_id=&token=  (public — the browser lands here after paying)
    public function return_page(Request $request)
    {
        $p = UserTrainingPayment::find((int) $request->query('payment_id'));
        $ok = $p && hash_equals((string) ($p->meta['return_token'] ?? ''), (string) $request->query('token'));
        if ($ok) $p = TrainingPaymentService::refresh($p);

        $status = $ok ? $p->status : 'unknown';
        $link = $ok ? ($p->meta['return_url'] ?? config('services.training_app.deep_link')) : config('services.training_app.deep_link');
        if ($link) {
            $link .= (str_contains($link, '?') ? '&' : '?') . http_build_query(['paymentId' => $ok ? $p->id : null, 'status' => $status]);
        }

        return response()->view('training.payment_return', ['status' => $status, 'link' => $link]);
    }

    private static function payment(UserTrainingPayment $p): array
    {
        return [
            'id' => $p->id,
            'categoryGroupId' => $p->category_group_id,
            'period' => $p->period,
            'status' => $p->status,
            'provider' => $p->provider,
            'amount' => (float) $p->amount,
            'currency' => $p->currency,
            'startsAt' => $p->starts_at?->utc()->toIso8601ZuluString(),
            'expiresAt' => $p->expires_at?->utc()->toIso8601ZuluString(),
            'autoRenew' => (bool) $p->auto_renew,
        ];
    }

    /** Request body with camelCase keys mapped to snake_case (both accepted). */
    private static function camel(Request $request, array $map): array
    {
        $data = $request->all();
        foreach ($map as $camel => $snake) {
            if (!array_key_exists($snake, $data) && array_key_exists($camel, $data)) $data[$snake] = $data[$camel];
        }
        return $data;
    }
}
