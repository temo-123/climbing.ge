<?php

namespace Tests\Feature\Payments;

use App\Services\Payment\KeepzCrypto;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use phpseclib3\Crypt\RSA;

/**
 * A fake Keepz eCommerce server at the HTTP layer. It uses two real RSA key
 * pairs — "Keepz's" and "ours" — so every request is really encrypted by
 * KeepzGateway, decrypted here with Keepz's private key, and every answer is
 * encrypted with our public key and decrypted by the gateway. Nothing in the
 * gateway's crypto or transport is mocked.
 */
trait FakesKeepz
{
    /** @var array{keepz_private:string, keepz_public:string, our_private:string, our_public:string}|null */
    private static ?array $keepzKeys = null;

    /** integratorOrderId → status the fake server reports */
    protected array $keepzStatuses = [];

    /** Decrypted payloads Keepz received: [['method'=>, 'path'=>, 'identifier'=>, 'payload'=>[]], …] */
    protected array $keepzRequests = [];

    /** Next create-order call fails with this Keepz error (plain JSON) */
    protected ?array $keepzCreateError = null;

    protected static function keepzKeys(): array
    {
        if (!self::$keepzKeys) {
            $keepz = RSA::createKey(2048);
            $ours  = RSA::createKey(2048);
            self::$keepzKeys = [
                'keepz_private' => $keepz->toString('PKCS8'),
                'keepz_public'  => $keepz->getPublicKey()->toString('PKCS8'),
                'our_private'   => $ours->toString('PKCS8'),
                'our_public'    => $ours->getPublicKey()->toString('PKCS8'),
            ];
        }
        return self::$keepzKeys;
    }

    /** Configures Keepz for both channels and installs the fake server. */
    protected function fakeKeepz(array $gatewayConfig = ['services.payment.gateway' => 'keepz']): void
    {
        $k = self::keepzKeys();

        config($gatewayConfig + [
            'services.payment.shop_gateway'       => null,
            'services.payment.donation_gateway'   => null,
            'services.keepz.base_url'             => 'https://keepz.test/ecommerce-service',
            'services.keepz.integrator_id'        => '11111111-1111-4111-8111-111111111111',
            'services.keepz.public_key'           => $k['keepz_public'],
            'services.keepz.private_key'          => $k['our_private'],
            'services.keepz.send_urls'            => true,
            'services.keepz.commission_type'      => null,
            'services.keepz.direct_link_provider' => null,
            'services.keepz.rsa_mgf1_hash'        => 'sha256',
            'services.keepz.shop.receiver_id'     => '22222222-2222-4222-8222-222222222222',
            'services.keepz.shop.integrator_id'   => null,
            'services.keepz.shop.public_key'      => null,
            'services.keepz.shop.private_key'     => null,
            'services.keepz.donation.receiver_id' => '33333333-3333-4333-8333-333333333333',
            'services.keepz.donation.integrator_id' => null,
            'services.keepz.donation.public_key'  => null,
            'services.keepz.donation.private_key' => null,
        ]);

        Http::fake(function (HttpRequest $request) {
            if (!str_starts_with($request->url(), 'https://keepz.test/')) {
                return $this->otherHttp($request);
            }
            return $this->keepzRespond($request);
        });
    }

    /** Non-Keepz HTTP (e.g. TBC in switch tests). Override when needed. */
    protected function otherHttp(HttpRequest $request)
    {
        return Http::response(['unexpected' => $request->url()], 599);
    }

    private function keepzRespond(HttpRequest $request)
    {
        $k = self::keepzKeys();
        $path = parse_url($request->url(), PHP_URL_PATH);

        if ($request->method() === 'POST') {
            $envelope = $request->data();
        } else {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $envelope);
            if (($envelope['aes'] ?? null) !== 'true') {
                return Http::response(['message' => 'aes must be true', 'statusCode' => 6000, 'exceptionGroup' => 1], 400);
            }
        }

        // What the real Keepz does: open the request with ITS private key
        $payload = KeepzCrypto::decrypt($envelope, $k['keepz_private']);
        $this->keepzRequests[] = ['method' => $request->method(), 'path' => $path, 'identifier' => $envelope['identifier'] ?? null, 'payload' => $payload];

        $reply = function (array $data) use ($k) {
            return Http::response(KeepzCrypto::encrypt($data, $k['our_public']));
        };
        $notFound = Http::response(['message' => 'Integrator order not found', 'statusCode' => 6005, 'exceptionGroup' => 5], 404);

        if ($request->method() === 'POST' && str_ends_with($path, '/api/integrator/order')) {
            if ($this->keepzCreateError) {
                $err = $this->keepzCreateError;
                $this->keepzCreateError = null;
                return Http::response($err, 400);
            }
            $id = $payload['integratorOrderId'];
            $this->keepzStatuses[$id] = 'INITIAL';
            return $reply(['integratorOrderId' => $id, 'urlForQR' => 'https://checkout.keepz.test/' . $id]);
        }

        if ($request->method() === 'GET' && str_ends_with($path, '/api/integrator/order/status')) {
            $id = $payload['integratorOrderId'] ?? '';
            if (!isset($this->keepzStatuses[$id])) return $notFound;
            return $reply(['integratorOrderId' => $id, 'status' => $this->keepzStatuses[$id], 'transactionId' => 245119]);
        }

        if ($request->method() === 'DELETE' && str_ends_with($path, '/api/integrator/order/cancel')) {
            $id = $payload['integratorOrderId'] ?? '';
            if (!isset($this->keepzStatuses[$id])) return $notFound;
            $this->keepzStatuses[$id] = 'CANCELED';
            return $reply(['integratorOrderId' => $id, 'status' => 'CANCELED']);
        }

        return Http::response(['message' => 'Unknown endpoint', 'statusCode' => 6999, 'exceptionGroup' => 6], 404);
    }

    /** Keepz's plain-JSON callback body (developers.keepz.me → Callback). */
    protected function keepzCallbackBody(string $integratorOrderId, string $status, float $amount = 0): array
    {
        return [
            'amount'            => $amount,
            'receiverId'        => '22222222-2222-4222-8222-222222222222',
            'receiverType'      => 'BRANCH',
            'integratorId'      => '11111111-1111-4111-8111-111111111111',
            'integratorOrderId' => $integratorOrderId,
            'status'            => $status,
            'initialCurrency'   => 'GEL',
            'transactionId'     => 245119,
        ];
    }

    protected function keepzRequestsTo(string $pathEnd): array
    {
        return array_values(array_filter($this->keepzRequests, fn ($r) => str_ends_with($r['path'], $pathEnd)));
    }
}
