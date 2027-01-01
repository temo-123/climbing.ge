<?php

namespace App\Services\Payment;

use Illuminate\Http\Request;

/**
 * One online-payment provider (today only TBC Pay) for one channel
 * (shop / donation / training). Controllers only talk to this interface — see
 * PaymentGateways for which implementation is picked.
 */
interface PaymentGateway
{
    // Normalised payment states every gateway's raw status maps to
    public const STATE_PENDING  = 'pending';
    public const STATE_PAID     = 'paid';
    public const STATE_FAILED   = 'failed';
    public const STATE_EXPIRED  = 'expired';
    public const STATE_REFUNDED = 'refunded';              // all of the money went back
    public const STATE_PARTLY_REFUNDED = 'partly_refunded';   // still counts as paid

    /** `tbc` — stored on the order / donation row (`payment_gateway`). */
    public function name(): string;

    /** Shown to buyers next to "Pay online" (e.g. "TBC"). */
    public function label(): string;

    /** All credentials for this channel are present. */
    public function isConfigured(): bool;

    /**
     * Start a payment.
     *
     * @param array{amount: float, reference: string, return_url: string, callback_url: string,
     *              language?: string, description?: string} $params
     *        `reference` is our own id (order id / "donation_<id>").
     * @return array{pay_id: string, payment_url: string, status: string}
     * @throws \RuntimeException when the gateway rejects the request
     */
    public function createPayment(array $params): array;

    /**
     * Current raw status of a payment, straight from the gateway.
     *
     * @throws \RuntimeException
     */
    public function getStatus(string $payId): ?string;

    /** Raw gateway status → one of the STATE_* constants. */
    public function state(?string $rawStatus): string;

    /** Cancel an unfinished payment. */
    public function cancel(string $payId): bool;

    /**
     * The gateway's payment id in a server-to-server callback, or null when the
     * request isn't this gateway's callback. Never trusted on its own — the
     * controller always re-checks the status with getStatus().
     */
    public function payIdFromCallback(Request $request): ?string;
}
