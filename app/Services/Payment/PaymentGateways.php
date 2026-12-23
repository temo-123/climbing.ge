<?php

namespace App\Services\Payment;

use Illuminate\Http\Request;

/**
 * Picks the payment gateway. TBC Pay is the only gateway (docs/TBC_PAYMENT_SETUP.md).
 *
 * Controllers still go through this class and the PaymentGateway interface, so a
 * second provider can be added later without touching them: add its name to ALL
 * and a branch to make(). Each order / donation / training payment stores the
 * gateway it was started with (`payment_gateway` / `provider`, NULL = tbc).
 */
class PaymentGateways
{
    public const TBC = 'tbc';

    public const ALL = [self::TBC];

    /** Gateway name for new payments on a channel. */
    public static function activeName(string $channel): string
    {
        return self::TBC;
    }

    /** Gateway for new payments on a channel (`shop` / `donation` / `training`). */
    public static function active(string $channel): PaymentGateway
    {
        return self::make(self::activeName($channel), $channel);
    }

    /** Gateway a stored payment was started with (NULL or unknown = tbc). */
    public static function forRecord(?string $storedName, string $channel): PaymentGateway
    {
        return self::make(self::TBC, $channel);
    }

    public static function make(string $name, string $channel): PaymentGateway
    {
        return new TbcGateway($channel);
    }

    /**
     * Language of the gateway's payment page (`KA` / `EN`) from the `lang` the
     * frontend sends (`ka` / `en`, the page's language); $default when missing.
     */
    public static function language(?string $lang, string $default = 'EN'): string
    {
        $lang = strtolower(trim((string) $lang));
        if ($lang === 'ka') return 'KA';
        if ($lang === 'en') return 'EN';
        return $default;
    }

    /** The gateway's pay id in a callback request, or null when it isn't one. */
    public static function payIdFromCallback(Request $request, string $channel): ?string
    {
        foreach (self::ALL as $name) {
            $payId = self::make($name, $channel)->payIdFromCallback($request);
            if ($payId) return $payId;
        }
        return null;
    }
}
