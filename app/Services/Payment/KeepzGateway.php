<?php

namespace App\Services\Payment;

use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Keepz eCommerce API — see docs/KEEPZ_PAYMENT_SETUP.md.
 *
 * Every request is an envelope {identifier, encryptedData, encryptedKeys, aes}
 * (body for POST, query string for GET / DELETE). Successful responses are an
 * encrypted envelope too; errors come back as plain JSON
 * {message, statusCode, exceptionGroup}.
 *
 * Our pay id is the `integratorOrderId` — a UUID we generate per payment.
 */
class KeepzGateway implements PaymentGateway
{
    private string $channel;

    public function __construct(string $channel = 'shop')
    {
        $this->channel = $channel;
    }

    public function name(): string
    {
        return PaymentGateways::KEEPZ;
    }

    public function label(): string
    {
        return 'Keepz';
    }

    // ───────────── config ─────────────

    private function baseUrl(): string
    {
        return rtrim((string) config('services.keepz.base_url', 'https://gateway.dev.keepz.me/ecommerce-service'), '/');
    }

    public function integratorId(): string
    {
        return (string) (config("services.keepz.{$this->channel}.integrator_id") ?: config('services.keepz.integrator_id') ?? '');
    }

    private function receiverId(): string
    {
        return (string) (config("services.keepz.{$this->channel}.receiver_id") ?? '');
    }

    public function publicKey(): string
    {
        return self::loadKey(config("services.keepz.{$this->channel}.public_key") ?: config('services.keepz.public_key'));
    }

    public function privateKey(): string
    {
        return self::loadKey(config("services.keepz.{$this->channel}.private_key") ?: config('services.keepz.private_key'));
    }

    /**
     * A key setting is either the PEM itself (literal "\n" allowed, for .env)
     * or a path — absolute or relative to the project root. '' if unreadable.
     */
    public static function loadKey($value): string
    {
        $value = trim((string) $value);
        if ($value === '') return '';

        if (str_contains($value, '-----BEGIN')) {
            return str_replace('\n', "\n", $value);
        }

        $path = str_starts_with($value, '/') ? $value : base_path($value);
        return is_readable($path) ? trim((string) file_get_contents($path)) : '';
    }

    public function isConfigured(): bool
    {
        return $this->integratorId() !== '' && $this->receiverId() !== ''
            && $this->publicKey() !== '' && $this->privateKey() !== '';
    }

    // ───────────── API ─────────────

    public function createPayment(array $params): array
    {
        $payId = (string) Str::uuid();

        $payload = [
            'amount'            => round((float) $params['amount'], 2),
            'currency'          => 'GEL',
            'receiverId'        => $this->receiverId(),
            'receiverType'      => 'BRANCH',
            'integratorId'      => $this->integratorId(),
            'integratorOrderId' => $payId,
            'language'          => strtoupper($params['language'] ?? 'KA') === 'EN' ? 'EN' : 'KA',
        ];

        if (filter_var(config('services.keepz.send_urls', true), FILTER_VALIDATE_BOOLEAN)) {
            // Both redirects go to the same page — it polls the status and shows paid / failed
            $payload['successRedirectUri'] = $params['return_url'];
            $payload['failRedirectUri']    = $params['return_url'];
            $payload['callbackUri']        = $params['callback_url'];
        }
        if ($type = config('services.keepz.commission_type')) {
            $payload['commissionType'] = strtoupper($type);
        }
        if ($provider = config('services.keepz.direct_link_provider')) {
            $payload['directLinkProvider'] = strtoupper($provider);
        }

        $result = $this->send('POST', '/api/integrator/order', $payload, 'create order', ['reference' => $params['reference'] ?? null]);

        if (empty($result['urlForQR'])) {
            throw new \RuntimeException("Keepz [{$this->channel}]: no urlForQR in response");
        }

        return [
            'pay_id'      => $payId,
            'payment_url' => (string) $result['urlForQR'],
            'status'      => 'INITIAL',
        ];
    }

    public function getStatus(string $payId): ?string
    {
        $result = $this->send('GET', '/api/integrator/order/status', [
            'integratorId'      => $this->integratorId(),
            'integratorOrderId' => $payId,
        ], 'get status', ['payId' => $payId]);

        return $result['status'] ?? null;
    }

    public function state(?string $rawStatus): string
    {
        $s = strtoupper((string) $rawStatus);
        return match (true) {
            $s === 'SUCCESS'                          => self::STATE_PAID,
            $s === 'EXPIRED'                          => self::STATE_EXPIRED,
            in_array($s, ['FAILED', 'CANCELED', 'CANCELLED'], true) => self::STATE_FAILED,
            str_starts_with($s, 'REFUND') || $s === 'PARTIALLY_REFUNDED' => self::STATE_REFUNDED,
            default                                   => self::STATE_PENDING,   // INITIAL, PROCESSING
        };
    }

    public function cancel(string $payId): bool
    {
        try {
            $this->send('DELETE', '/api/integrator/order/cancel', [
                'integratorId'      => $this->integratorId(),
                'integratorOrderId' => $payId,
            ], 'cancel', ['payId' => $payId]);
            return true;
        } catch (\RuntimeException $e) {
            return false;
        }
    }

    /**
     * Keepz posts {integratorOrderId, status, amount, …} as plain JSON; an
     * encrypted envelope is accepted too in case the account is set up that way.
     */
    public function payIdFromCallback(Request $request): ?string
    {
        $data = $request->all();

        if (!isset($data['integratorOrderId']) && isset($data['encryptedData'], $data['encryptedKeys'])) {
            try {
                $data = KeepzCrypto::decrypt($data, $this->privateKey());
            } catch (\Throwable $e) {
                Log::warning("Keepz [{$this->channel}] callback: could not decrypt", ['error' => $e->getMessage()]);
                return null;
            }
        }

        $id = $data['integratorOrderId'] ?? null;
        return is_string($id) && Str::isUuid($id) ? $id : null;
    }

    /** Both keys load as RSA keys (setup check — no network). */
    public function selfTest(): void
    {
        KeepzCrypto::assertKey($this->publicKey());
        KeepzCrypto::assertKey($this->privateKey());
    }

    // ───────────── transport ─────────────

    /**
     * Sends an encrypted request and returns the decrypted response.
     *
     * @throws KeepzApiException on a Keepz error response, \RuntimeException otherwise
     */
    private function send(string $method, string $path, array $payload, string $what, array $context = []): array
    {
        $envelope = ['identifier' => $this->integratorId()] + KeepzCrypto::encrypt($payload, $this->publicKey());
        $url = $this->baseUrl() . $path;

        try {
            $http = Http::timeout($method === 'POST' ? 15 : 10)->acceptJson();
            /** @var Response $response */
            $response = match ($method) {
                'POST'   => $http->asJson()->post($url, $envelope),
                'DELETE' => $http->delete($url . '?' . http_build_query(self::queryEnvelope($envelope))),
                default  => $http->get($url, self::queryEnvelope($envelope)),
            };
        } catch (\Throwable $e) {
            Log::error("Keepz [{$this->channel}] {$what}: request failed", $context + ['error' => $e->getMessage()]);
            throw new \RuntimeException("Keepz [{$this->channel}]: {$what} request failed", 0, $e);
        }

        $body = $response->json();

        if (!$response->successful() || !is_array($body) || empty($body['aes'])) {
            Log::error("Keepz [{$this->channel}] {$what} error", $context + [
                'http'    => $response->status(),
                'code'    => is_array($body) ? ($body['statusCode'] ?? null) : null,
                'message' => is_array($body) ? ($body['message'] ?? null) : substr((string) $response->body(), 0, 500),
            ]);
            throw new KeepzApiException(
                "Keepz [{$this->channel}] {$what}: " . (is_array($body) ? ($body['message'] ?? 'error') : 'invalid response'),
                is_array($body) ? (int) ($body['statusCode'] ?? 0) : 0,
                $response->status()
            );
        }

        try {
            return KeepzCrypto::decrypt($body, $this->privateKey());
        } catch (\RuntimeException $e) {
            Log::error("Keepz [{$this->channel}] {$what}: response decryption failed", $context + ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    // `aes` must be the literal "true" in a query string, not "1"
    private static function queryEnvelope(array $envelope): array
    {
        $envelope['aes'] = 'true';
        return $envelope;
    }
}
