// Human labels for the order codes OrderService sends (order_type,
// shipping_method, payment_method). Shared by the admin orders table, the
// shop dashboard list, the customer purchases table and the order modals.
// `t` is the component's this.$t.

export function money(v, currency = '₾') {
    const n = Number(v)
    if (!Number.isFinite(n)) return '—'
    return n.toFixed(2) + ' ' + currency
}

export function order_type_label(t, type) {
    return type === 'manual' ? t('user.order_view.type_manual') : t('user.order_view.type_website')
}

export function shipping_method_label(t, method) {
    return method === 'self_delivery' ? t('user.order_view.method_self_delivery') : t('user.order_view.method_delivery')
}

// "Delivery · 10.00 ₾" / "Delivery · Free" / "Self pickup"
export function shipping_cell(t, method, cost) {
    if (method === 'self_delivery') return shipping_method_label(t, method)
    const price = Number(cost) > 0 ? money(cost) : t('user.order_view.free')
    return shipping_method_label(t, method) + ' · ' + price
}

export function payment_method_label(t, method) {
    const map = {
        cash_on_delivery: 'user.order_view.pay_cash_on_delivery',
        money_transfer: 'user.order_view.pay_money_transfer',
        online: 'user.order_view.pay_online',
    }
    return map[method] ? t(map[method]) : (method || '—')
}

// Adds *_label columns to a list row from get_all_orders / get_user_purchules,
// so data tables can show them as plain text cells.
export function with_order_labels(t, row) {
    return {
        ...row,
        order_type_label: order_type_label(t, row.order_type),
        payment_label: payment_method_label(t, row.payment_method),
        shipping_label: shipping_cell(t, row.shipping_method, row.shipping_cost),
        total_label: money(row.order_total),
    }
}

// ── order status (same rules as App\Services\OrderStatusService) ──
// orders.status is free text from several flows; each one folds into one of
// four buyer milestones, so a skipped status still shows the earlier steps done.
const STATUS_STAGE = {
    'pending': 'received', 'paid': 'received', 'treatment': 'received', 'processing': 'received',
    'preparation for shipment': 'preparing', 'ready to ship': 'preparing',
    'order has been sent': 'on_the_way', 'transferred to the delivery service': 'on_the_way', 'sent': 'on_the_way', 'shipped': 'on_the_way',
    'delivered': 'delivered', 'order complete': 'delivered', 'completed': 'delivered',
    'cancelled': 'cancelled', 'canceled': 'cancelled', 'payment_failed': 'failed',
}
const STATUS_LABEL = {
    'pending': 'pending', 'paid': 'paid', 'treatment': 'treatment', 'processing': 'treatment',
    'preparation for shipment': 'preparing', 'ready to ship': 'ready',
    'order has been sent': 'shipped', 'sent': 'shipped', 'shipped': 'shipped',
    'transferred to the delivery service': 'courier',
    'delivered': 'delivered', 'order complete': 'complete', 'completed': 'complete',
    'cancelled': 'cancelled', 'canceled': 'cancelled', 'payment_failed': 'payment_failed',
}
export const ORDER_STAGES = ['received', 'preparing', 'on_the_way', 'delivered']

const norm_status = status => String(status || '').trim().toLowerCase()

// 'received' | 'preparing' | 'on_the_way' | 'delivered' | 'cancelled' | 'failed' | null
export function order_stage(status, pickup = false) {
    const s = norm_status(status)
    if (pickup && s === 'ready to ship') return 'on_the_way'
    return STATUS_STAGE[s] || null
}

export function order_status_label(t, status) {
    const key = STATUS_LABEL[norm_status(status)]
    return key ? t('user.orders.status.' + key) : (status || '—')
}

// [{ key, label, state: 'done' | 'current' | 'todo' }] — empty for cancelled / failed
export function order_stage_steps(t, status, pickup = false) {
    const at = ORDER_STAGES.indexOf(order_stage(status, pickup))
    if (at < 0) return []
    const label = {
        received: t('user.orders.stage.received'),
        preparing: t('user.orders.stage.preparing'),
        on_the_way: pickup ? t('user.orders.stage.ready_pickup') : t('user.orders.stage.on_the_way'),
        delivered: pickup ? t('user.orders.stage.picked_up') : t('user.orders.stage.delivered'),
    }
    return ORDER_STAGES.map((key, i) => ({
        key,
        label: label[key],
        state: i < at || (i === at && i === ORDER_STAGES.length - 1) ? 'done' : (i === at ? 'current' : 'todo'),
    }))
}
