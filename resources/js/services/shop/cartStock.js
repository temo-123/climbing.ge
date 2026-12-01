// Message for PUT /cart's "Not enough stock" answer:
// { available: total stock, in_cart: already in your cart, can_add: how many more fit }
// (older API answers only had `available`).
export function stock_message(t, d) {
    const available = Number(d.available) || 0
    const in_cart = Number(d.in_cart) || 0
    const can_add = d.can_add !== undefined ? Number(d.can_add) : available
    if (available <= 0) return t('shop.cart_stock.sold_out')
    if (in_cart > 0 && can_add <= 0) return t('shop.cart_stock.all_in_cart', { n: in_cart })
    if (in_cart > 0) return t('shop.cart_stock.only_more', { in_cart, n: can_add })
    return t('shop.cart_stock.only_left', { n: can_add })
}
