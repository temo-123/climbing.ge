<?php

namespace App\Http\Controllers\Api\Shop\Payment;

use App\Http\Controllers\Controller;
use App\Models\Shop\Order;
use App\Services\OrderLifecycleService;
use App\Services\OrderPlacementException;
use App\Services\OrderService;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentGateways;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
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

        // two clicks / two tabs must not start two payments
        try {
            return Cache::lock('order-payment-' . $order->id, 60)->block(10, fn () => $this->start_payment($request, $order, $gateway));
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            return response()->json(['error' => 'The payment is already being started. Please try again in a minute.'], 409);
        }
    }

    private function start_payment(Request $request, Order $order, PaymentGateway $gateway)
    {
        $order->refresh();
        try {
            OrderLifecycleService::assert_payable($order);

            // Coming back after a closed page or a declined card: ask the bank how the last try ended.
            if ($order->tbc_pay_id) {
                $old = PaymentGateways::forRecord($order->payment_gateway, self::CHANNEL);
                try {
                    $raw = $old->getStatus($order->tbc_pay_id);
                } catch (\Exception $e) {
                    return response()->json(['error' => 'Could not check the previous payment. Please try again later.'], 502);
                }
                OrderLifecycleService::notify_seller($order, OrderLifecycleService::apply_payment_status($order, $old, $raw));
                OrderLifecycleService::assert_payable($order);   // it was paid after all

                if ($old->state($raw) === PaymentGateway::STATE_PENDING) {
                    if ($order->payment_url) {
                        OrderLifecycleService::reopen_for_payment($order);   // stock is reserved while the buyer pays
                        return response()->json(['payment_url' => $order->payment_url, 'pay_id' => $order->tbc_pay_id, 'gateway' => $old->name()]);
                    }
                    // started before the link was stored: close it, never two open payments
                    try { $closed = $old->cancel($order->tbc_pay_id); } catch (\Exception $e) { $closed = false; }
                    if (!$closed) return response()->json(['error' => 'The previous payment is still open. Please try again in a few minutes.'], 409);
                }
            }

            OrderLifecycleService::reopen_for_payment($order);
        } catch (OrderPlacementException $e) {
            return response()->json(['error' => $e->getMessage(), 'code' => $e->reason], 400);
        }

        $order_id = $order->id;
        $amount   = OrderService::totals($order)['total'];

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
        $order->payment_url     = $result['payment_url'];
        $order->status_updating_data = now();   // the expiry clock starts with the payment (unpaid_online_query)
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

        // a callback about an earlier try of this order: the money needs a human
        if ($payId && $payId !== $order->tbc_pay_id) {
            Log::warning('Shop payment callback for an older payment of the order', ['order_id' => $order->id, 'pay_id' => $payId, 'current' => $order->tbc_pay_id]);
        }

        $gateway = PaymentGateways::forRecord($order->payment_gateway, self::CHANNEL);

        try {
            $raw = $gateway->getStatus($order->tbc_pay_id);
        } catch (\Exception $e) {
            Log::error('Shop payment callback: status check failed', ['gateway' => $gateway->name(), 'error' => $e->getMessage()]);
            return response()->json(['error' => 'Could not verify payment'], 500);
        }

        OrderLifecycleService::notify_seller($order, OrderLifecycleService::apply_payment_status($order, $gateway, $raw));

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
            OrderLifecycleService::notify_seller($order, OrderLifecycleService::apply_payment_status($order, $gateway, $raw));
        } catch (\Exception $e) {
            // Gateway unreachable — answer with what we already know
        }

        return response()->json([
            'tbc_pay_status' => $order->tbc_pay_status,
            'payment_state'  => $gateway->state($order->tbc_pay_status),
            'gateway'        => $gateway->name(),
            'status'         => $order->status,
            'total'          => OrderService::totals($order)['total'],
        ]);
    }
}
