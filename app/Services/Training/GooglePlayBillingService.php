<?php

namespace App\Services\Training;

use App\Models\Training\TrainingCategoryGroup;
use App\Models\Training\UserTrainingPayment;
use App\Models\User;
use Carbon\Carbon;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Google Play Billing for paid training categories:
 *  - verify(): the app reports a purchase (POST payments/google_play/verify),
 *  - handleNotification(): Real-time Developer Notifications via Cloud Pub/Sub push
 *    (POST payments/google_play/rtdn) — renewals, cancellations, holds, expiries, refunds.
 *
 * Both only identify WHICH purchase changed; its state is always re-read from the Play
 * Developer API, so a forged request can't grant anything.
 *
 * Rows: one per paid Google order — provider_payment_id = order id (GPA.xxxx..0, ..1 on
 * renewal), purchase_token links the renewals of one subscription and maps a notification
 * (which carries no user) to the account that first verified the purchase.
 * Docs: docs/FUNCTIONS_DOCS/training/paid_categories.md#google-play
 */
class GooglePlayBillingService
{
    public const PROVIDER = 'google_play';
    private const API = 'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/';
    private const GOOGLE_CERTS = 'https://www.googleapis.com/oauth2/v3/certs';

    // subscriptionsv2 states whose latest order is a real, paid period
    private const PAID_STATES = [
        'SUBSCRIPTION_STATE_ACTIVE', 'SUBSCRIPTION_STATE_IN_GRACE_PERIOD', 'SUBSCRIPTION_STATE_CANCELED',
        'SUBSCRIPTION_STATE_ON_HOLD', 'SUBSCRIPTION_STATE_PAUSED', 'SUBSCRIPTION_STATE_EXPIRED',
    ];

    // ───────────── config / auth to Google ─────────────

    public static function configured(): bool
    {
        return (string) config('services.google_play.package_name') !== '' && self::serviceAccount() !== null;
    }

    private static function serviceAccount(): ?array
    {
        $v = trim((string) config('services.google_play.service_account'));
        if ($v === '') return null;
        if (!str_starts_with($v, '{')) {
            $path = str_starts_with($v, '/') ? $v : base_path($v);
            $v = is_readable($path) ? (string) file_get_contents($path) : '';
        }
        $json = json_decode($v, true);
        return is_array($json) && !empty($json['client_email']) && !empty($json['private_key']) ? $json : null;
    }

    /** OAuth access token for the service account (JWT bearer grant), cached 50 min. */
    private static function token(): string
    {
        return Cache::remember('google_play_access_token', 3000, function () {
            $sa = self::serviceAccount();
            $now = time();
            $uri = $sa['token_uri'] ?? 'https://oauth2.googleapis.com/token';
            $jwt = JWT::encode([
                'iss' => $sa['client_email'], 'scope' => 'https://www.googleapis.com/auth/androidpublisher',
                'aud' => $uri, 'iat' => $now, 'exp' => $now + 3600,
            ], $sa['private_key'], 'RS256');

            $res = Http::asForm()->timeout(10)->post($uri, ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt]);
            if (!$res->successful() || !$res->json('access_token')) {
                Log::error('Google Play token error', ['body' => substr($res->body(), 0, 500)]);
                throw new TrainingPaymentException('store_error', 'Could not reach Google Play.', 502);
            }
            return $res->json('access_token');
        });
    }

    private static function http()
    {
        return Http::withToken(self::token())->timeout(15)->acceptJson();
    }

    private static function base(): string
    {
        return self::API . rawurlencode((string) config('services.google_play.package_name')) . '/purchases';
    }

    /** @throws TrainingPaymentException invalid_purchase (unknown token) / store_error (retry later) */
    private static function get(string $url): array
    {
        $res = self::http()->get($url);
        if ($res->successful()) return (array) $res->json();

        Log::warning('Google Play API error', ['http' => $res->status(), 'body' => substr($res->body(), 0, 500)]);
        if (in_array($res->status(), [400, 404, 410], true)) {
            throw new TrainingPaymentException('invalid_purchase', 'The purchase could not be verified.', 422);
        }
        throw new TrainingPaymentException('store_error', 'Could not reach Google Play.', 502);
    }

    public static function fetchSubscription(string $purchaseToken): array
    {
        return self::get(self::base() . '/subscriptionsv2/tokens/' . rawurlencode($purchaseToken));
    }

    public static function fetchProduct(string $productId, string $purchaseToken): array
    {
        return self::get(self::base() . '/products/' . rawurlencode($productId) . '/tokens/' . rawurlencode($purchaseToken));
    }

    /** Unacknowledged purchases are refunded by Google after 3 days. */
    private static function acknowledge(string $kind, string $productId, string $purchaseToken, int $userId): void
    {
        $url = self::base() . '/' . $kind . '/' . rawurlencode($productId) . '/tokens/' . rawurlencode($purchaseToken) . ':acknowledge';
        $res = self::http()->post($url, ['developerPayload' => 'user:' . $userId]);
        if (!$res->successful()) Log::warning('Google Play acknowledge failed', ['kind' => $kind, 'body' => substr($res->body(), 0, 300)]);
    }

    // ───────────── mapping ─────────────

    /** store_product_ids lookup: productId → [group, period] (published groups only) */
    public static function groupForStoreProduct(string $productId): ?array
    {
        foreach (TrainingCategoryGroup::where('is_published', 1)->orderBy('id')->get() as $g) {
            foreach ((array) $g->store_product_ids as $period => $sku) {
                if ($sku === $productId && in_array($period, TrainingCategoryGroup::PERIODS, true)) return [$g, $period];
            }
        }
        return null;
    }

    /** Google Play rows of a purchase token (current layout, or the old token-as-id layout). */
    private static function rowsForToken(string $token)
    {
        return UserTrainingPayment::where('provider', self::PROVIDER)
            ->where(fn($q) => $q->where('purchase_token', $token)->orWhere('provider_payment_id', $token));
    }

    /** Account that owns a purchase (it verified it first), or null. */
    public static function ownerOf(?string $token): ?int
    {
        if (!$token) return null;
        $id = self::rowsForToken($token)->orderBy('id')->value('user_id');
        return $id ? (int) $id : null;
    }

    // ───────────── app → verify ─────────────

    /** @throws TrainingPaymentException */
    public static function verify(User $user, string $productId, string $token, ?int $claimedGroupId = null, ?string $claimedPeriod = null): UserTrainingPayment
    {
        if (!self::configured()) throw new TrainingPaymentException('not_configured', 'Store purchases are not available yet.', 501);

        $match = self::groupForStoreProduct($productId);
        if (!$match) throw new TrainingPaymentException('unknown_product', 'Unknown store product.', 422);
        [$group, $period] = $match;
        // what was bought always comes from our SKU map; a request naming another group / period is refused
        if (($claimedGroupId !== null && $claimedGroupId !== $group->id) || ($claimedPeriod !== null && $claimedPeriod !== $period)) {
            throw new TrainingPaymentException('product_mismatch', 'The store product does not match this category / period.', 422);
        }

        $owner = self::ownerOf($token);
        if ($owner && $owner !== $user->id) {
            throw new TrainingPaymentException('purchase_owned', 'This purchase belongs to another account.', 409);
        }

        if ($period === 'lifetime') {
            return self::syncProduct($user->id, $group, $productId, $token, self::fetchProduct($productId, $token));
        }

        $body = self::fetchSubscription($token);
        // a resubscribe / upgrade carries the previous token — it must belong to this user too
        $linkedOwner = self::ownerOf($body['linkedPurchaseToken'] ?? null);
        if ($linkedOwner && $linkedOwner !== $user->id) {
            throw new TrainingPaymentException('purchase_owned', 'This purchase belongs to another account.', 409);
        }
        return self::syncSubscription($user->id, $group, $period, $productId, $token, $body);
    }

    // ───────────── RTDN ─────────────

    /**
     * One decoded DeveloperNotification. Returns an outcome string (logged / echoed).
     * @throws TrainingPaymentException store_error → caller answers 5xx so Pub/Sub retries
     */
    public static function handleNotification(array $n): string
    {
        $pkg = (string) config('services.google_play.package_name');
        if (($n['packageName'] ?? null) !== $pkg) return 'ignored_package';
        if (isset($n['testNotification'])) return 'test';

        if (isset($n['subscriptionNotification'])) {
            $s = $n['subscriptionNotification'];
            $token = (string) ($s['purchaseToken'] ?? '');
            if ($token === '') return 'invalid';

            try {
                $body = self::fetchSubscription($token);
            } catch (TrainingPaymentException $e) {
                if ($e->errorCode === 'invalid_purchase') return 'unknown_token';
                throw $e;
            }

            $productId = self::lineItem($body, $s['subscriptionId'] ?? null)['productId'] ?? ($s['subscriptionId'] ?? '');
            $match = self::groupForStoreProduct((string) $productId);
            if (!$match) return 'unknown_product';

            $userId = self::ownerOf($token) ?? self::ownerOf($body['linkedPurchaseToken'] ?? null);
            // not verified by the app yet → nothing to attach it to; the app's verify call will record it
            if (!$userId) return 'unknown_purchase';

            self::syncSubscription($userId, $match[0], $match[1], (string) $productId, $token, $body);
            return 'subscription:' . (int) ($s['notificationType'] ?? 0);
        }

        if (isset($n['oneTimeProductNotification'])) {
            $o = $n['oneTimeProductNotification'];
            $token = (string) ($o['purchaseToken'] ?? '');
            $userId = self::ownerOf($token);
            $match = self::groupForStoreProduct((string) ($o['sku'] ?? ''));
            if (!$userId || !$match) return 'unknown_purchase';

            try {
                self::syncProduct($userId, $match[0], (string) $o['sku'], $token, self::fetchProduct((string) $o['sku'], $token));
            } catch (TrainingPaymentException $e) {
                if ($e->errorCode === 'invalid_purchase') return 'unknown_token';
                throw $e;
            }
            return 'one_time:' . (int) ($o['notificationType'] ?? 0);
        }

        if (isset($n['voidedPurchaseNotification'])) {
            $v = $n['voidedPurchaseNotification'];
            $q = !empty($v['orderId'])
                ? UserTrainingPayment::where('provider', self::PROVIDER)->where('provider_payment_id', $v['orderId'])
                : self::rowsForToken((string) ($v['purchaseToken'] ?? ''));
            $count = 0;
            foreach ($q->where('status', '!=', 'refunded')->get() as $row) {
                $row->update(['status' => 'refunded', 'canceled_at' => now(), 'auto_renew' => false,
                              'meta' => ($row->meta ?? []) + ['voided' => $v]]);
                $count++;
            }
            return $count ? 'voided' : 'unknown_purchase';
        }

        return 'ignored_type';
    }

    // ───────────── sync (shared by verify + RTDN) ─────────────

    private static function lineItem(array $body, ?string $productId): array
    {
        $items = $body['lineItems'] ?? [];
        foreach ($items as $li) if ($productId && ($li['productId'] ?? null) === $productId) return $li;
        return $items[0] ?? [];
    }

    /**
     * Brings the rows of one subscription purchase in line with Google:
     * - a new paid order (first purchase or renewal) → a NEW paid row starting where the
     *   previous period of this purchase ended;
     * - the current order's row follows Google's expiry (grace period, hold, expiry),
     *   auto-renew flag and cancellation;
     * - REVOKED → the current row is refunded;
     * - PENDING (payment not done yet) → nothing is granted.
     */
    public static function syncSubscription(int $userId, TrainingCategoryGroup $group, string $period, string $productId, string $token, array $body): UserTrainingPayment
    {
        return DB::transaction(function () use ($userId, $group, $period, $productId, $token, $body) {
            $state = (string) ($body['subscriptionState'] ?? '');
            $item = self::lineItem($body, $productId);
            $expiry = !empty($item['expiryTime']) ? self::appTime(Carbon::parse($item['expiryTime'])) : null;
            $autoRenew = (bool) ($item['autoRenewingPlan']['autoRenewEnabled'] ?? false);
            $orderId = (string) ($item['latestSuccessfulOrderId'] ?? $body['latestOrderId'] ?? $token);
            $meta = ['product_id' => $productId, 'state' => $state, 'store' => $body];

            // the current order's row — or an old token-keyed row, moved to the order-id layout
            $row = UserTrainingPayment::where('provider', self::PROVIDER)->where('provider_payment_id', $orderId)->lockForUpdate()->first();
            if (!$row) {
                $legacy = UserTrainingPayment::where('provider', self::PROVIDER)->where('provider_payment_id', $token)->whereNull('purchase_token')->lockForUpdate()->first();
                if ($legacy) {
                    $legacy->update(['provider_payment_id' => $orderId, 'purchase_token' => $token]);
                    $row = $legacy;
                }
            }
            // a purchase of a deleted account (row kept for accounting, user_id NULL) goes
            // to whoever presents its Google-verified token again — e.g. the same person
            // after signing up anew
            if ($row && $row->user_id === null) {
                $row->update(['user_id' => $userId]);
            }
            // order ids are unique per purchase; one stored for another account is never touched
            if ($row && $row->user_id !== $userId) {
                Log::warning('Google Play: order belongs to another user', ['order' => $orderId, 'owner' => $row->user_id, 'user' => $userId]);
                throw new TrainingPaymentException('purchase_owned', 'This purchase belongs to another account.', 409);
            }

            if ($state === 'SUBSCRIPTION_STATE_PENDING' || !in_array($state, array_merge(self::PAID_STATES, ['SUBSCRIPTION_STATE_REVOKED']), true) || !$expiry) {
                return $row ?? UserTrainingPayment::firstOrCreate(
                    ['provider' => self::PROVIDER, 'provider_payment_id' => $orderId],
                    ['user_id' => $userId, 'category_group_id' => $group->id, 'period' => $period, 'purchase_token' => $token,
                     'amount' => $group->price($period) ?? 0, 'currency' => $group->currency ?: 'GEL', 'status' => 'pending', 'meta' => $meta]
                );
            }

            if ($state === 'SUBSCRIPTION_STATE_REVOKED') {
                if ($row && $row->status !== 'refunded') {
                    $row->update(['status' => 'refunded', 'canceled_at' => now(), 'auto_renew' => false, 'meta' => $meta]);
                }
                return $row ?? self::rowsForToken($token)->orderByDesc('id')->firstOrFail();
            }

            $canceled = $state === 'SUBSCRIPTION_STATE_CANCELED' || !$autoRenew;

            if (!$row) {
                // new paid order: starts where this purchase's previous period ended
                $prevEnd = self::rowsForToken($token)->where('status', 'paid')->max('expires_at');
                $starts = $prevEnd && Carbon::parse($prevEnd)->lt($expiry) ? Carbon::parse($prevEnd)
                    : (!empty($body['startTime']) ? self::appTime(Carbon::parse($body['startTime'])) : now());
                $row = UserTrainingPayment::create([
                    'user_id' => $userId, 'category_group_id' => $group->id, 'period' => $period,
                    'amount' => $group->price($period) ?? 0, 'currency' => $group->currency ?: 'GEL',
                    'status' => 'paid', 'provider' => self::PROVIDER, 'provider_payment_id' => $orderId, 'purchase_token' => $token,
                    'auto_renew' => $autoRenew, 'starts_at' => $starts, 'expires_at' => $expiry, 'paid_at' => now(),
                    'canceled_at' => $canceled ? now() : null, 'meta' => $meta,
                ]);
            } elseif ($row->status !== 'refunded') {
                $row->update([
                    'status' => 'paid', 'purchase_token' => $token, 'expires_at' => $expiry, 'auto_renew' => $autoRenew,
                    'paid_at' => $row->paid_at ?? now(),
                    'canceled_at' => $canceled ? ($row->canceled_at ?? now()) : null,
                    'meta' => $meta,
                ]);
            }

            if (($body['acknowledgementState'] ?? '') === 'ACKNOWLEDGEMENT_STATE_PENDING') {
                self::acknowledge('subscriptions', $productId, $token, $userId);
            }
            return $row->fresh();
        });
    }

    /** One-time (lifetime) product: purchased → paid, cancelled → refunded, pending → nothing granted. */
    public static function syncProduct(int $userId, TrainingCategoryGroup $group, string $productId, string $token, array $body): UserTrainingPayment
    {
        $state = (int) ($body['purchaseState'] ?? 2);   // 0 purchased, 1 canceled, 2 pending
        $orderId = (string) ($body['orderId'] ?? $token);
        $row = UserTrainingPayment::where('provider', self::PROVIDER)
            ->where(fn($q) => $q->where('provider_payment_id', $orderId)->orWhere('provider_payment_id', $token))->first();
        $starts = !empty($body['purchaseTimeMillis']) ? self::appTime(Carbon::createFromTimestampMs((int) $body['purchaseTimeMillis'])) : now();

        $values = [
            'user_id' => $userId, 'category_group_id' => $group->id, 'period' => 'lifetime',
            'provider_payment_id' => $orderId, 'purchase_token' => $token,
            'amount' => $row?->amount ?? ($group->price('lifetime') ?? 0), 'currency' => $group->currency ?: 'GEL',
            'starts_at' => $starts, 'expires_at' => null, 'auto_renew' => false,
            'meta' => ['product_id' => $productId, 'store' => $body],
        ];
        if ($state === 0) {
            $values += ['status' => $row && $row->status === 'refunded' ? 'refunded' : 'paid', 'paid_at' => $row?->paid_at ?? now()];
        } elseif ($state === 1) {
            $values += ['status' => $row && $row->status === 'paid' ? 'refunded' : 'failed', 'canceled_at' => now()];
        } else {
            $values += ['status' => 'pending'];
        }

        $row = $row ? tap($row)->update($values) : UserTrainingPayment::create($values + ['provider' => self::PROVIDER]);

        if ($state === 0 && (int) ($body['acknowledgementState'] ?? 1) === 0) {
            self::acknowledge('products', $productId, $token, $userId);
        }
        return $row->fresh();
    }

    /** Store times arrive in UTC; DB datetimes are app-timezone strings (Eloquent doesn't convert). */
    private static function appTime(Carbon $t): Carbon
    {
        return $t->setTimezone(config('app.timezone'));
    }

    // ───────────── Pub/Sub push authentication ─────────────

    /**
     * Push requests must prove they come from our Pub/Sub subscription. Every configured
     * check has to pass and at least one must be configured:
     *  - GOOGLE_PLAY_RTDN_AUDIENCE: the subscription's OIDC token (Authorization: Bearer) —
     *    signed by Google, aud = this value, email = GOOGLE_PLAY_RTDN_SERVICE_ACCOUNT if set;
     *  - GOOGLE_PLAY_RTDN_TOKEN: ?token= in the push endpoint URL.
     */
    public static function authorizePush(Request $request): bool
    {
        $audience = (string) config('services.google_play.rtdn_audience');
        $secret = (string) config('services.google_play.rtdn_token');
        if ($audience === '' && $secret === '') {
            Log::warning('Google Play RTDN: no GOOGLE_PLAY_RTDN_AUDIENCE / GOOGLE_PLAY_RTDN_TOKEN configured — push refused');
            return false;
        }

        if ($secret !== '' && !hash_equals($secret, (string) $request->query('token'))) return false;

        if ($audience !== '') {
            $jwt = (string) $request->bearerToken();
            if ($jwt === '') return false;
            try {
                JWT::$leeway = 60;
                $claims = (array) JWT::decode($jwt, JWK::parseKeySet(self::googleCerts(), 'RS256'));
            } catch (\Throwable $e) {
                Log::warning('Google Play RTDN: bad push token', ['error' => $e->getMessage()]);
                return false;
            }
            if (!in_array($claims['iss'] ?? '', ['https://accounts.google.com', 'accounts.google.com'], true)) return false;
            if (($claims['aud'] ?? null) !== $audience) return false;
            $email = (string) config('services.google_play.rtdn_service_account');
            if ($email !== '' && (($claims['email'] ?? null) !== $email || empty($claims['email_verified']))) return false;
        }
        return true;
    }

    /** Google's OIDC signing keys (JWKS), cached 1 h. */
    private static function googleCerts(): array
    {
        return Cache::remember('google_oidc_certs', 3600, function () {
            $res = Http::timeout(10)->acceptJson()->get(self::GOOGLE_CERTS);
            if (!$res->successful() || empty($res->json('keys'))) throw new \RuntimeException('Could not load Google certs');
            return $res->json();
        });
    }
}
