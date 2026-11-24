// Products made after the order when the warehouse has none — same list as
// ProductService::MADE_TO_ORDER_SALE_TYPES: made-to-order delivery time, no stock cap.
// Donation products work like produced_by_order (Nov 2026).
export const MADE_TO_ORDER_SALE_TYPES = ['produced_by_order', 'donation']

export function is_made_to_order(sale_type) {
    return MADE_TO_ORDER_SALE_TYPES.includes(sale_type)
}
