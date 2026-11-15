<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payment\PaymentGateways;

class PaymentStatusController extends Controller
{
    // GET /api/payment/status — public, tells the frontend whether the online
    // payment gateway picked for each channel (PAYMENT_GATEWAY → TBC / Keepz)
    // is actually configured, so it can hide the donation form / online
    // checkout option instead of offering a payment path that will fail.
    // donation_enabled is true when either card payment or bank transfer
    // (DONATION_TBC_IBAN) is available; the modal uses the two split flags
    // to decide which tabs to show. *_gateway / *_gateway_label name the
    // active gateway (checkout shows the label next to "Pay online").
    public function status()
    {
        $donation = PaymentGateways::active('donation');
        $shop     = PaymentGateways::active('shop');

        $donationCard = $donation->isConfigured();
        $donationBank = (config('services.donation_bank.iban') ?? '') !== '';

        return response()->json([
            'donation_enabled'        => $donationCard || $donationBank,
            'donation_card_enabled'   => $donationCard,
            'donation_bank_enabled'   => $donationBank,
            'donation_gateway'        => $donation->name(),
            'donation_gateway_label'  => $donation->label(),
            'shop_enabled'            => $shop->isConfigured(),
            'shop_gateway'            => $shop->name(),
            'shop_gateway_label'      => $shop->label(),
        ]);
    }
}
