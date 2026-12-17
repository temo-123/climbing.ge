<?php

namespace App\Services;

use App\Models\Shop\Order;

/**
 * What an order status means to the buyer: the status mail
 * (OrderStatusNotification), the buyer's order modal tracker and the
 * "should this change mail anybody" check in OrderController::edit_order_status.
 *
 * `orders.status` is free text written by several flows (checkout 'pending',
 * e-mail confirm 'treatment', online payment 'paid' / 'payment_failed',
 * auto-cancel 'cancelled', the admin modal's 'Preparation for shipment' …
 * 'Order Complete', old rows 'shipped' / 'delivered'). Every one of them is
 * folded into four buyer milestones, so an admin may skip any status and the
 * mail still shows every earlier step as done.
 *
 * Docs: docs/FUNCTIONS_DOCS/shop/order_status_mails.md
 */
class OrderStatusService
{
    /** the admin modal's statuses, in order (editOrderStatusModal.vue) */
    public const FLOW = [
        'Treatment',
        'Preparation for shipment',
        'Ready to ship',
        'Order has been sent',
        'Transferred to the delivery service',
        'Delivered',
        'Order Complete',
    ];

    /** buyer milestones, in order */
    public const STAGES = ['received', 'preparing', 'on_the_way', 'delivered'];

    private const STAGE_OF = [
        'pending'                             => 'received',
        'paid'                                => 'received',
        'treatment'                           => 'received',
        'processing'                          => 'received',
        'preparation for shipment'            => 'preparing',
        'ready to ship'                       => 'preparing',
        'order has been sent'                 => 'on_the_way',
        'transferred to the delivery service' => 'on_the_way',
        'sent'                                => 'on_the_way',
        'shipped'                             => 'on_the_way',
        'delivered'                           => 'delivered',
        'order complete'                      => 'delivered',
        'completed'                           => 'delivered',
        'cancelled'                           => 'cancelled',
        'canceled'                            => 'cancelled',
        'payment_failed'                      => 'failed',
    ];

    public static function norm(?string $status): string
    {
        return mb_strtolower(trim((string) $status));
    }

    /** "Delivered" and " delivered " are the same status: re-saving it mails nobody */
    public static function same(?string $a, ?string $b): bool
    {
        return self::norm($a) === self::norm($b);
    }

    /**
     * 'received' | 'preparing' | 'on_the_way' | 'delivered' | 'cancelled' | 'failed' | null (unknown text).
     * A pickup order is ready to collect at "Ready to ship" — the on_the_way milestone.
     */
    public static function stage(?string $status, bool $pickup = false): ?string
    {
        $s = self::norm($status);
        if ($pickup && $s === 'ready to ship') return 'on_the_way';
        return self::STAGE_OF[$s] ?? null;
    }

    /** 0…3 on the buyer tracker, -1 when the status isn't on it (cancelled, failed, unknown) */
    public static function stage_index(?string $status, bool $pickup = false): int
    {
        $i = array_search(self::stage($status, $pickup), self::STAGES, true);
        return $i === false ? -1 : $i;
    }

    public static function is_pickup(?Order $order): bool
    {
        return $order ? OrderService::shipping_method($order) === 'self_delivery' : false;
    }

    /**
     * The status mail's progress bar: every milestone up to the current one is done,
     * whichever statuses the admin skipped on the way. null for statuses that aren't
     * a step forward (cancelled / failed / unknown text) — the mail then shows none.
     * @return array<int, array{label: string, state: string}>|null
     */
    public static function tracker(?string $status, string $loc = 'us', bool $pickup = false): ?array
    {
        $at = self::stage_index($status, $pickup);
        if ($at < 0) return null;

        $labels = self::stage_labels($loc, $pickup);
        $out = [];
        foreach (self::STAGES as $i => $key) {
            $out[] = [
                'label' => $labels[$key],
                'state' => $i < $at ? 'done' : ($i === $at ? 'current' : 'todo'),
            ];
        }
        // the last milestone reached is done, not "in progress"
        if ($at === count(self::STAGES) - 1) $out[$at]['state'] = 'done';
        return $out;
    }

    public static function stage_labels(string $loc = 'us', bool $pickup = false): array
    {
        $ka = $loc === 'ka';
        return [
            'received'   => $ka ? 'მიღებულია' : 'Received',
            'preparing'  => $ka ? 'მზადდება' : 'Preparing',
            'on_the_way' => $pickup ? ($ka ? 'გასატანად მზადაა' : 'Ready for pickup') : ($ka ? 'გზაშია' : 'On the way'),
            'delivered'  => $pickup ? ($ka ? 'გატანილია' : 'Picked up') : ($ka ? 'მიწოდებულია' : 'Delivered'),
        ];
    }

    /** Buyer-facing name of a status, in the mail's language. Unknown text is shown as written. */
    public static function label(?string $status, string $loc = 'us'): string
    {
        $labels = [
            'pending'                             => ['Received', 'მიღებულია'],
            'paid'                                => ['Paid', 'გადახდილია'],
            'treatment'                           => ['Processing', 'მუშავდება'],
            'processing'                          => ['Processing', 'მუშავდება'],
            'preparation for shipment'            => ['Preparing for shipment', 'გაგზავნისთვის მზადდება'],
            'ready to ship'                       => ['Ready to ship', 'მზადაა გასაგზავნად'],
            'order has been sent'                 => ['Sent', 'გაიგზავნა'],
            'sent'                                => ['Sent', 'გაიგზავნა'],
            'shipped'                             => ['Sent', 'გაიგზავნა'],
            'transferred to the delivery service' => ['With the courier', 'გადაეცა კურიერს'],
            'delivered'                           => ['Delivered', 'მიწოდებულია'],
            'order complete'                      => ['Complete', 'დასრულებულია'],
            'completed'                           => ['Complete', 'დასრულებულია'],
            'cancelled'                           => ['Cancelled', 'გაუქმებულია'],
            'canceled'                            => ['Cancelled', 'გაუქმებულია'],
            'payment_failed'                      => ['Payment failed', 'გადახდა ვერ შესრულდა'],
        ];
        $row = $labels[self::norm($status)] ?? null;
        if (!$row) return ucfirst(str_replace('_', ' ', trim((string) $status)));
        return $loc === 'ka' ? $row[1] : $row[0];
    }

    /** One friendly sentence: what the new status means for the buyer. */
    public static function message(?string $status, string $loc = 'us', bool $pickup = false): ?string
    {
        $ka = $loc === 'ka';
        $s = self::norm($status);

        if ($pickup && $s === 'ready to ship') {
            return $ka ? 'შეკვეთა მზადაა — შეგიძლია გამოიარო და გაიტანო.' : 'Your order is ready — you can come and pick it up.';
        }
        if ($pickup && in_array($s, ['delivered', 'order complete', 'completed'], true)) {
            return $ka ? 'შეკვეთა გატანილია. კარგ ცოცვას გისურვებ!' : 'Your order has been picked up. Enjoy your gear!';
        }

        $map = [
            'pending'                             => ['We got your order and will start on it soon.', 'შეკვეთა მივიღეთ და მალე დავიწყებთ მომზადებას.'],
            'paid'                                => ['Your payment went through — we are on it.', 'გადახდა წარმატებით შესრულდა — უკვე ვამზადებთ.'],
            'treatment'                           => ['We are checking your order and getting it ready.', 'შეკვეთას ვამოწმებთ და ვამზადებთ.'],
            'processing'                          => ['We are checking your order and getting it ready.', 'შეკვეთას ვამოწმებთ და ვამზადებთ.'],
            'preparation for shipment'            => ['We are packing your gear.', 'შენს აღჭურვილობას ვფუთავთ.'],
            'ready to ship'                       => ['Your order is packed and will leave us very soon.', 'შეკვეთა შეფუთულია და მალე გამოგზავნება.'],
            'order has been sent'                 => ['Your order is on its way to you.', 'შეკვეთა გზაშია.'],
            'sent'                                => ['Your order is on its way to you.', 'შეკვეთა გზაშია.'],
            'shipped'                             => ['Your order is on its way to you.', 'შეკვეთა გზაშია.'],
            'transferred to the delivery service' => ['The courier has your order — it will be with you soon.', 'შეკვეთა კურიერთანაა — მალე მიიღებ.'],
            'delivered'                           => ['Your order has been delivered. Enjoy your gear!', 'შეკვეთა მიწოდებულია. კარგ ცოცვას გისურვებ!'],
            'cancelled'                           => ['Your order has been cancelled. If this is unexpected, just reply to this email.', 'შეკვეთა გაუქმდა. თუ ეს მოულოდნელია, უბრალოდ უპასუხე ამ წერილს.'],
            'canceled'                            => ['Your order has been cancelled. If this is unexpected, just reply to this email.', 'შეკვეთა გაუქმდა. თუ ეს მოულოდნელია, უბრალოდ უპასუხე ამ წერილს.'],
            'payment_failed'                      => ['The payment did not go through, so the order was not placed.', 'გადახდა ვერ შესრულდა, ამიტომ შეკვეთა არ გაფორმდა.'],
        ];
        $row = $map[$s] ?? null;
        return $row ? ($ka ? $row[1] : $row[0]) : null;
    }
}
