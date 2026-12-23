<?php

namespace App\Http\Controllers\Api\Shop\Payment;

use App\Http\Controllers\Controller;
use App\Models\Shop\Order;
use App\Models\Shop\Order_products;
use App\Models\Shop\Product_option;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentGateways;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Online payment of shop orders through TBC Pay (PaymentGateways). tbc_pay_id /
 * tbc_pay_status hold the gateway's payment id / raw status.
 */
class OrderPaymentController extends Controller
{
    private const CHANNEL = 'shop';

    // POST /api/payment/shop/initiate/{order_id}  {lang?: ka|en — language of TBC's payment page}
    public function initiate(Request $request, int $order_id)
    {
        $gateway = PaymentGateways::active(self::CHANNEL);

        if (!$gateway->isConfigured()) {
            return response()->json(['error' => 'Online payment is currently unavailable.'], 503);
        }

        $user = Auth::user();
        if (!$user) return response()->json(['error' => 'Unauthenticated'], 401);

        $order = Order::where('id', $order_id)->where('user_id', $user->id)->first();
        if (!$order) return response()->json(['error' => 'Order not found'], 404);

        if ($order->tbc_pay_id) {
            return response()->json(['error' => 'Payment already initiated for this order'], 400);
        }

        $amount = $this->calculateOrderTotal($order);

        $userBase = rtrim(config('app.app_ssh', 'http://') . config('app.user_page_url', 'user.climbing.ge'), '/');

        try {
            $result = $gateway->createPayment([
                'amount'       => $amount,
                'reference'    => (string) $order_id,
                'return_url'   => $userBase . '/payment/success?order_id=' . $order_id,
                'callback_url' => url('/api/payment/shop/callback'),
                'language'     => PaymentGateways::language($request->input('lang'), 'KA'),
            ]);
        } catch (\RuntimeException $e) {
            Log::error('Shop payment initiate failed', ['gateway' => $gateway->name(), 'order_id' => $order_id, 'error' => $e->getMessage()]);
            return response()->json(['error' => 'Could not start the payment. Please try again later.'], 502);
        }

        $order->payment_gateway = $gateway->name();
        $order->tbc_pay_id      = $result['pay_id'];
        $order->tbc_pay_status  = $result['status'];
        $order->payment_amount  = $amount;
        $order->save();

        return response()->json([
            'payment_url' => $result['payment_url'],
            'pay_id'      => $result['pay_id'],
            'gateway'     => $gateway->name(),
        ]);
    }

    // POST /api/payment/shop/callback  (no auth — called by the gateway's server)
    // The body only tells us WHICH payment changed; the status is always
    // re-read from the gateway, so a forged callback can't mark anything paid.
    public function callback(Request $request)
    {
        $payId             = PaymentGateways::payIdFromCallback($request, self::CHANNEL);
        $merchantPaymentId = $request->input('MerchantPaymentId') ?? $request->input('merchantPaymentId');

        $order = null;
        if ($merchantPaymentId && ctype_digit((string) $merchantPaymentId)) {
            $order = Order::whereNotNull('tbc_pay_id')->find((int) $merchantPaymentId);
        }
        if (!$order && $payId) {
            $order = Order::where('tbc_pay_id', $payId)->first();
        }

        if (!$order || !$order->tbc_pay_id) {
            Log::warning('Shop payment callback: order not found', $request->except(['encryptedData', 'encryptedKeys']));
            return response()->json(['error' => 'Order not found'], 404);
        }

        $gateway = PaymentGateways::forRecord($order->payment_gateway, self::CHANNEL);

        try {
            $raw = $gateway->getStatus($order->tbc_pay_id);
        } catch (\Exception $e) {
            Log::error('Shop payment callback: status check failed', ['gateway' => $gateway->name(), 'error' => $e->getMessage()]);
            return response()->json(['error' => 'Could not verify payment'], 500);
        }

        $this->applyStatus($order, $gateway, $raw, 'callback');

        return response()->json(['ok' => true]);
    }

    // GET /api/payment/shop/status/{order_id}  (auth:sanctum)
    public function status(int $order_id)
    {
        $user = Auth::user();
        if (!$user) return response()->json(['error' => 'Unauthenticated'], 401);

        $order = Order::where('id', $order_id)->where('user_id', $user->id)->first();
        if (!$order) return response()->json(['error' => 'Order not found'], 404);

        if (!$order->tbc_pay_id) {
            return response()->json(['tbc_pay_status' => null, 'payment_state' => null, 'status' => $order->status]);
        }

        $gateway = PaymentGateways::forRecord($order->payment_gateway, self::CHANNEL);

        try {
            $raw = $gateway->getStatus($order->tbc_pay_id) ?? $order->tbc_pay_status;
            $this->applyStatus($order, $gateway, $raw, 'status');
        } catch (\Exception $e) {
            // Gateway unreachable — answer with what we already know
        }

        return response()->json([
            'tbc_pay_status' => $order->tbc_pay_status,
            'payment_state'  => $gateway->state($order->tbc_pay_status),
            'gateway'        => $gateway->name(),
            'status'         => $order->status,
            'total'          => $this->calculateOrderTotal($order),
        ]);
    }

    /**
     * Stores a fresh raw status and moves the order on: paid → confirmed (+ the
     * seller is notified the first time), failed / expired → stock given back
     * once. Shared by callback() and status(), which can both see a result first.
     */
    private function applyStatus(Order $order, PaymentGateway $gateway, ?string $raw, string $source): void
    {
        if ($raw === null || $raw === $order->tbc_pay_status) return;

        $order->tbc_pay_status = $raw;
        $was_confirmed = $order->confirm == 1;
        $state = $gateway->state($raw);

        if ($state === PaymentGateway::STATE_PAID) {
            $order->status               = 'paid';
            $order->confirm              = 1;
            $order->status_updating_data = now();
        } elseif (in_array($state, [PaymentGateway::STATE_FAILED, PaymentGateway::STATE_EXPIRED], true)
            && $order->status !== 'payment_failed' && $order->status !== 'paid') {
            $order->status               = 'payment_failed';
            $order->status_updating_data = now();
            $this->restockOrder($order);
        }

        $order->save();

        // A successful online payment IS the buyer's confirmation — no
        // separate "confirm by email" step is required for this payment
        // type, so notify the seller/site the first time this order becomes
        // confirmed rather than waiting on an email click that will never come.
        if (!$was_confirmed && $order->confirm == 1) {
            try {
                (new \App\Http\Controllers\Api\User\Admin\Shop\OrderController)->send_order_mail_ot_admin($order->user, $order);
            } catch (\Exception $e) {
                Log::error("Shop payment {$source}: seller notification failed", ['error' => $e->getMessage()]);
            }
        }
    }

    private function calculateOrderTotal(Order $order): float
    {
        $items = Order_products::where('order_id', $order->id)->get();
        $total = $items->sum(function ($item) {
            // Use the price snapshotted at order creation — never the option's
            // current price, which may have changed since checkout.
            if ($item->total_price !== null) {
                return floatval($item->total_price);
            }
            $option = Product_option::find($item->product_option_id);
            return $option ? \App\Services\ProductService::option_sale_price($option) * $item->quantity : 0;
        });

        if ($order->shiping) {
            $total += floatval($order->shiping);
        }

        if ($order->discount) {
            $total = $total * (1 - floatval($order->discount) / 100);
        }

        return round($total, 2);
    }

    // Gives back exactly the stock order placement took for this order
    // (OrderPlacementService::release_stock) — nothing for made-to-order lines
    // that never reserved any, and never twice (callback + status poll).
    private function restockOrder(Order $order): void
    {
        \App\Services\OrderPlacementService::release_stock($order);
    }
}
