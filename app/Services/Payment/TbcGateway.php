<?php

namespace App\Services\Payment;

use App\Services\TbcPaymentService;
use Illuminate\Http\Request;

/** TBC Pay (tpay) behind the PaymentGateway interface — see docs/TBC_PAYMENT_SETUP.md. */
class TbcGateway implements PaymentGateway
{
    private TbcPaymentService $tbc;

    public function __construct(string $channel = 'shop')
    {
        $this->tbc = new TbcPaymentService($channel);
    }

    public function name(): string
    {
        return PaymentGateways::TBC;
    }

    public function label(): string
    {
        return 'TBC';
    }

    public function isConfigured(): bool
    {
        return $this->tbc->isConfigured();
    }

    public function createPayment(array $params): array
    {
        $body = [
            'amount'            => ['currency' => 'GEL', 'total' => round((float) $params['amount'], 2)],
            // TBC has no cancel URL — the return page polls the status and shows failed/cancelled
            'returnurl'         => $params['return_url'],
            'callbackUrl'       => $params['callback_url'],
            'merchantPaymentId' => (string) $params['reference'],
            'language'          => strtoupper($params['language'] ?? 'KA') === 'EN' ? 'EN' : 'KA',
        ];
        // TBC: max 30 characters, shown on its checkout page
        if (!empty($params['description'])) $body['description'] = mb_substr(trim((string) $params['description']), 0, 30);

        $result = $this->tbc->createOrder($body);

        $url = TbcPaymentService::extractPaymentUrl($result);
        if (!$url || empty($result['payId'])) {
            throw new \RuntimeException('TBC Pay: no payment URL in response');
        }

        return [
            'pay_id'      => (string) $result['payId'],
            'payment_url' => $url,
            'status'      => $result['status'] ?? 'CREATED',
        ];
    }

    public function getStatus(string $payId): ?string
    {
        return $this->tbc->getOrder($payId)['status'] ?? null;
    }

    public function state(?string $rawStatus): string
    {
        if (TbcPaymentService::isSucceeded($rawStatus)) return self::STATE_PAID;
        if (TbcPaymentService::isExpired($rawStatus))   return self::STATE_EXPIRED;
        if (TbcPaymentService::isFailed($rawStatus))    return self::STATE_FAILED;
        return match (strtoupper((string) $rawStatus)) {
            'RETURNED', 'REFUNDED' => self::STATE_REFUNDED,
            'PARTIALRETURNED'      => self::STATE_PARTLY_REFUNDED,
            default                => self::STATE_PENDING,
        };
    }

    public function cancel(string $payId): bool
    {
        return $this->tbc->cancelOrder($payId);
    }

    // TBC posts {"PaymentId": "..."} (older docs: payId)
    public function payIdFromCallback(Request $request): ?string
    {
        $id = $request->input('PaymentId') ?? $request->input('payId');
        return is_scalar($id) && $id !== '' ? (string) $id : null;
    }
}
