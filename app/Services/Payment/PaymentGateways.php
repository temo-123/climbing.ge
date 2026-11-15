<?php

namespace App\Services\Payment;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Picks the payment gateway.
 *
 * - New payments: PAYMENT_GATEWAY_{SHOP|DONATION} ?: PAYMENT_GATEWAY (`tbc` default).
 * - Existing payments: the gateway stored on the row (`payment_gateway`, NULL =
 *   tbc for rows from before the switch), so flipping the setting never strands
 *   a payment that was started on the other gateway.
 */
class PaymentGateways
{
    public const TBC   = 'tbc';
    public const KEEPZ = 'keepz';

    public const ALL = [self::TBC, self::KEEPZ];

    /** Gateway name configured for new payments on a channel. */
    public static function activeName(string $channel): string
    {
        $name = strtolower(trim((string) (
            config("services.payment.{$channel}_gateway") ?: config('services.payment.gateway', self::TBC)
        )));

        if (!in_array($name, self::ALL, true)) {
            Log::warning("Payment: unknown gateway '{$name}' for {$channel}, falling back to tbc");
            return self::TBC;
        }

        return $name;
    }

    /** Gateway for new payments on a channel (`shop` / `donation`). */
    public static function active(string $channel): PaymentGateway
    {
        return self::make(self::activeName($channel), $channel);
    }

    /** Gateway a stored payment was started with (NULL = tbc, the only gateway before). */
    public static function forRecord(?string $storedName, string $channel): PaymentGateway
    {
        $name = $storedName && in_array($storedName, self::ALL, true) ? $storedName : self::TBC;
        return self::make($name, $channel);
    }

    public static function make(string $name, string $channel): PaymentGateway
    {
        return match ($name) {
            self::KEEPZ => new KeepzGateway($channel),
            default     => new TbcGateway($channel),
        };
    }

    /** First gateway that recognises this callback request → its pay id. */
    public static function payIdFromCallback(Request $request, string $channel): ?string
    {
        foreach (self::ALL as $name) {
            $payId = self::make($name, $channel)->payIdFromCallback($request);
            if ($payId) return $payId;
        }
        return null;
    }
}
