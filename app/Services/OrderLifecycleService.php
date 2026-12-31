<?php

namespace App\Services;

use App\Models\Shop\Order;
use App\Models\Shop\Sale_code;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentGateways;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Everything that happens to an order AFTER OrderPlacementService created it:
 * confirm, staff status, cancel, payment result, payment retry, expiry.
 *
 * Every change locks the order row and looks at its state again, because the bank's
 * callback, the buyer's page, staff and the hourly job can all act at the same moment.
 * An order that is cancelled / payment_failed holds no stock and no one-time code;
 * bringing it back takes both again.
 *
 * Docs: docs/FUNCTIONS_DOCS/shop/order_lifecycle.md
 */
class OrderLifecycleService
{
    public const CANCELLED = 'cancelled';
    public const PAYMENT_FAILED = 'payment_failed';

    /** Notes for the seller's mail (AdminOrderDeclorationNotification). */
    public const NOTE_STOCK_SHORT = 'stock_short';
    public const NOTE_PAID_AFTER_CANCEL = 'paid_after_cancel';

    /** Runs $fn on the freshly locked row and copies the result back to $order. */
    private static function locked(Order $order, callable $fn)
    {
        $result = DB::transaction(function () use ($order, $fn) {
            $fresh = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            return $fn($fresh);
        }, 3);   // tried again on a deadlock
        $order->refresh();
        return $result;
    }

    public static function is_cancelled(Order $order): bool
    {
        return OrderStatusService::stage($order->status) === 'cancelled';
    }

    /** cancelled or payment failed: its stock and one-time code were given back */
    public static function is_closed(Order $order): bool
    {
        return in_array(OrderStatusService::stage($order->status), ['cancelled', 'failed'], true);
    }

    /** nobody worked on it yet */
    private static function is_waiting(Order $order): bool
    {
        return in_array(OrderStatusService::norm($order->status), ['', 'pending'], true);
    }

    private static function set_status(Order $order, string $status): void
    {
        $order->status = $status;
        $order->status_updating_data = now();
    }

    // ───────────── close / reopen ─────────────

    private static function give_back(Order $order): void
    {
        // the code first, then the stock: the same lock order as OrderPlacementService::place()
        if ($order->sale_code_id && !self::code_used_elsewhere($order)) {
            Sale_code::where('id', $order->sale_code_id)->where('one_time_code', 1)->update(['used_at' => null]);
        }
        OrderPlacementService::release_stock($order);
    }

    /** another live order has this one-time code (it was free while this one was closed) */
    private static function code_used_elsewhere(Order $order): bool
    {
        return Order::where('sale_code_id', $order->sale_code_id)->where('id', '!=', $order->id)
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', array_merge(OrderStatisticsService::CANCELLED_STATUSES, [self::PAYMENT_FAILED])))
            ->exists();
    }

    /**
     * Stock + one-time code of a closed order, taken again.
     * $force (money already received): takes what there is, returns the lines that are short.
     * @return string[]
     * @throws OrderPlacementException when something is gone and not $force
     */
    private static function take_again(Order $order, bool $force = false): array
    {
        if ($order->sale_code_id) {
            $code = Sale_code::whereKey($order->sale_code_id)->lockForUpdate()->first();
            if ($code && $code->one_time_code) {
                if ($code->used_at && !$force) {
                    throw new OrderPlacementException('The discount code of this order was used for another order.', 'sale_code_used');
                }
                $code->used_at = now();
                $code->save();
            }
        }
        return OrderPlacementService::retake_stock($order, $force);
    }

    /** Stock and code go back, status "cancelled". False when it already was cancelled. */
    public static function cancel(Order $order): bool
    {
        return self::locked($order, function (Order $o) {
            if (self::is_cancelled($o)) return false;
            self::give_back($o);
            self::set_status($o, self::CANCELLED);
            $o->save();
            return true;
        });
    }

    /** The hourly job: cancels only if the order is STILL unconfirmed and untouched. */
    public static function auto_cancel(Order $order): bool
    {
        return self::locked($order, function (Order $o) {
            if ((int) $o->confirm === 1 || !self::is_waiting($o)) return false;
            self::give_back($o);
            self::set_status($o, self::CANCELLED);
            $o->auto_cancelled_at = now();
            $o->save();
            return true;
        });
    }

    /**
     * The buyer's e-mail link (cash on delivery).
     * @throws OrderPlacementException already_confirmed | cancelled
     */
    public static function confirm(Order $order): void
    {
        self::locked($order, function (Order $o) {
            if ((int) $o->confirm === 1) throw new OrderPlacementException('Order already confirmed', 'already_confirmed');
            if (self::is_closed($o)) throw new OrderPlacementException('This order was cancelled. Please place a new order.', 'cancelled');
            $o->confirm = 1;
            self::set_status($o, 'treatment');
            $o->save();
        });
    }

    /**
     * Staff change the status. Working on an order means it is confirmed (staff called the
     * buyer), so the hourly job leaves it alone. Reopening a closed order takes its stock again.
     * @throws OrderPlacementException out_of_stock | sale_code_used | unknown_status
     */
    public static function set_staff_status(Order $order, string $status): void
    {
        $stage = OrderStatusService::stage($status);
        if ($stage === null || $stage === 'failed') {
            throw new OrderPlacementException('Unknown order status', 'unknown_status');
        }
        if ($stage === 'cancelled') {
            self::cancel($order);
            return;
        }
        self::locked($order, function (Order $o) use ($status) {
            if (self::is_closed($o)) self::take_again($o);
            if (OrderStatusService::stage_index($status) >= 1) $o->confirm = 1;
            self::set_status($o, $status);
            $o->save();
        });
    }

    // ───────────── online payment ─────────────

    /**
     * Store a fresh gateway status and move the order on. Called by the bank's callback,
     * the buyer's return page, a payment retry and the hourly job.
     * @return array{notify: bool, note: ?string, short: string[]} notify = mail the seller (once)
     */
    public static function apply_payment_status(Order $order, PaymentGateway $gateway, ?string $raw): array
    {
        $nothing = ['notify' => false, 'note' => null, 'short' => []];
        if ($raw === null) return $nothing;

        $result = self::locked($order, function (Order $o) use ($order, $gateway, $raw, $nothing) {
            // a retry started another payment meanwhile: this answer is about the old one
            if ($o->tbc_pay_id !== $order->tbc_pay_id || $raw === $o->tbc_pay_status) return $nothing;

            $o->tbc_pay_status = $raw;
            $state = $gateway->state($raw);
            $out = $nothing;

            if ($state === PaymentGateway::STATE_PAID) {
                if (self::is_cancelled($o)) {
                    // cancelled by staff while the buyer was paying: stays cancelled, needs a refund
                    $out = ['notify' => true, 'note' => self::NOTE_PAID_AFTER_CANCEL, 'short' => []];
                } else {
                    // failed / expired first, paid after all: the stock had been given back
                    $short = self::is_closed($o) ? self::take_again($o, true) : [];
                    $out = ['notify' => (int) $o->confirm !== 1 || $short, 'note' => $short ? self::NOTE_STOCK_SHORT : null, 'short' => $short];
                    if (self::is_waiting($o) || self::is_closed($o)) self::set_status($o, 'paid');
                    $o->confirm = 1;
                }
            } elseif (in_array($state, [PaymentGateway::STATE_FAILED, PaymentGateway::STATE_EXPIRED], true)
                && (int) $o->confirm !== 1 && self::is_waiting($o)) {
                self::give_back($o);
                self::set_status($o, self::PAYMENT_FAILED);
            }

            $o->save();
            return $out;
        });

        $result['notify'] = (bool) $result['notify'];
        if ($result['note']) Log::error('Order payment needs attention', ['order_id' => $order->id, 'note' => $result['note'], 'short' => $result['short']]);
        return $result;
    }

    /**
     * Before a new payment is started: a failed order takes its stock and code again.
     * @throws OrderPlacementException
     */
    public static function reopen_for_payment(Order $order): void
    {
        self::locked($order, function (Order $o) {
            self::assert_payable($o);
            if (!self::is_closed($o)) return;
            self::take_again($o);
            self::set_status($o, 'pending');
            $o->save();
        });
    }

    /** @throws OrderPlacementException not_online | cancelled | already_paid */
    public static function assert_payable(Order $order): void
    {
        if (OrderService::payment_method($order) !== 'online') {
            throw new OrderPlacementException('This order is not paid online.', 'not_online');
        }
        if (self::is_cancelled($order)) {
            throw new OrderPlacementException('This order was cancelled. Please place a new order.', 'cancelled');
        }
        if ((int) $order->confirm === 1) {
            throw new OrderPlacementException('This order is already paid.', 'already_paid');
        }
    }

    /** Online orders nobody paid within shop.order_unpaid_online_expire_hours. */
    public static function unpaid_online_query(int $hours)
    {
        $before = now()->subHours($hours);
        return Order::where(fn ($q) => $q->whereNull('confirm')->orWhere('confirm', 0))
            ->where(fn ($q) => $q->where('is_custom', 0)->orWhereNull('is_custom'))
            ->whereIn('payment', ['online payment', 'online_payment'])
            ->where(fn ($q) => $q->whereNull('status')->orWhereIn('status', ['', 'pending']))
            ->where('created_at', '<=', $before)
            // a retry restarts the clock
            ->where(fn ($q) => $q->whereNull('status_updating_data')->orWhere('status_updating_data', '<=', $before));
    }

    /**
     * Gives an unpaid online order's stock back. Asks the bank first: the buyer may have
     * paid without the callback reaching us.
     * @return array{expired: bool, payment: array}
     */
    public static function expire_unpaid(Order $order): array
    {
        $payment = ['notify' => false, 'note' => null, 'short' => []];
        $pay_id = $order->tbc_pay_id;
        if ($pay_id) {
            $gateway = PaymentGateways::forRecord($order->payment_gateway, 'shop');
            try {
                $payment = self::apply_payment_status($order, $gateway, $gateway->getStatus($order->tbc_pay_id));
                // still open at the bank → close it there, so it can't be paid later
                if (self::is_waiting($order) && (int) $order->confirm !== 1) $gateway->cancel($order->tbc_pay_id);
            } catch (\Throwable $e) {
                // bank unreachable: try again next hour, but don't hold the stock for days
                report($e);
                if ($order->created_at->gt(now()->subDay())) return ['expired' => false, 'payment' => $payment];
            }
        }

        $expired = self::locked($order, function (Order $o) use ($pay_id) {
            // the buyer started a new payment at this very moment → leave it
            if ((int) $o->confirm === 1 || !self::is_waiting($o) || $o->tbc_pay_id !== $pay_id) return false;
            self::give_back($o);
            self::set_status($o, self::PAYMENT_FAILED);
            $o->save();
            return true;
        });
        return ['expired' => $expired, 'payment' => $payment];
    }

    /** The seller's "new order" mail after a payment. */
    public static function notify_seller(Order $order, array $payment): void
    {
        if (empty($payment['notify']) || !$order->user) return;
        try {
            (new \App\Http\Controllers\Api\User\Admin\Shop\OrderController)
                ->send_order_mail_ot_admin($order->user, $order, $payment['note'] ?? null, $payment['short'] ?? []);
        } catch (\Throwable $e) {
            Log::error('Shop payment: seller notification failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }
}
