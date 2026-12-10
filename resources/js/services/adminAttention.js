// "Needs attention" tiles (get_dashboard/get_admin_overview), shared by the
// dashboard cards (AdminAttentionComponent) and the left-menu badges
// (services/menuBadges.js), so both always show the same numbers.
//
// [block, key, icon, candidate routes (best first), urgent]
// The tile links to the first candidate this user may open (roles differ: an
// Order Manager has `order` but not `shop_task`, an Article Manager has
// `article` but not `guide_task`); without one it's just the number.
export function attention_defs(data) {
    const b = (data && data.blocks) || {};
    const drafts = { name: 'articlelist', params: { article_category: (b.guide_meta && b.guide_meta.draft_category) || 'outdoor' } };
    const guide = { name: 'guideDashboardPage' };
    const shop = { name: 'shopDashboardPage' };
    const orders = { name: 'allOrders' };
    return [
        ['moderation', 'content_reports', 'fa-flag-o', [{ name: 'contentReports' }], true],
        ['moderation', 'comment_complaints', 'fa-flag', [{ name: 'commentsAndReviewsList' }], true],
        ['moderation', 'user_complaints', 'fa-user-times', [{ name: 'usersList', query: { view: 'list' } }], true],
        ['shop', 'open_orders', 'fa-truck', [orders, shop], true],
        // pick list = All orders → Pick list section; stock alerts (docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md)
        ['shop', 'orders_to_pack', 'fa-archive', [{ name: 'allOrders', query: { section: 'pick' } }, shop], true],
        // stock alerts = Warehouses → Stock alerts section: the menu badge shows on "Warehouses"
        ['shop', 'low_stock', 'fa-battery-quarter', [{ name: 'warehousesList', query: { section: 'stock' } }, shop], true],
        ['guide', 'hazard_reports', 'fa-exclamation-triangle', [guide], true],
        ['moderation', 'new_comments', 'fa-comments-o', [{ name: 'commentsAndReviewsList' }], false],
        // route reviews = Comments & reviews → tab 3 (docs/FRONTEND/ADMIN_PAGES_AUDIT.md)
        ['moderation', 'new_reviews', 'fa-star-half-o', [{ name: 'commentsAndReviewsList', query: { tab: 3 } }], false],
        ['guide', 'draft_articles', 'fa-pencil-square-o', [guide, drafts], false],
        ['guide', 'condition_reports', 'fa-thermometer-half', [guide], false],
        ['guide', 'partner_posts', 'fa-handshake-o', [guide], false],
        ['shop', 'orders_week', 'fa-shopping-cart', [shop, orders], false],
        ['shop', 'revenue_week', 'fa-money', [shop, orders], false],
        ['shop', 'awaiting_confirmation', 'fa-envelope-o', [orders, shop], false],
        ['shop', 'back_in_stock_waiting', 'fa-bell-o', [{ name: 'warehousesList', query: { section: 'stock', filter: 'wanted' } }, shop, { name: 'productsList' }], false],
        ['tours', 'tour_new_confirmed', 'fa-calendar-check-o', [{ name: 'allToursReservations' }], true],
        // guests who need gear rented and nobody marked "Gear prepared" (docs/FUNCTIONS_DOCS/shop/tour_gear.md)
        ['tours', 'tour_gear_to_prepare', 'fa-shopping-bag', [{ name: 'allToursReservations' }], true],
        // guest requests from the reservation page (change dates / cancel / message), unanswered
        ['tours', 'tour_requests_open', 'fa-hand-paper-o', [{ name: 'tourTripTools', query: { tab: 'requests' } }], true],
        ['tours', 'tour_waiting', 'fa-hourglass-half', [{ name: 'allToursReservations' }], false],
        ['tours', 'tour_upcoming', 'fa-compass', [{ name: 'allToursReservations' }], false],
        ['tours', 'tour_new_week', 'fa-bolt', [{ name: 'allToursReservations' }], false],
        ['tours', 'tour_to_complete', 'fa-flag-checkered', [{ name: 'allToursReservations' }], true],
        ['tours', 'tour_fees_unpaid', 'fa-handshake-o', [{ name: 'allToursReservations' }], false],
        ['rentals', 'rental_overdue', 'fa-exclamation-circle', [{ name: 'gearRental' }], true],
        ['rentals', 'rental_due_today', 'fa-calendar-o', [{ name: 'gearRental' }], false],
        ['rentals', 'rental_unpaid', 'fa-credit-card', [{ name: 'gearRental' }], false],
        ['rentals', 'rental_out', 'fa-suitcase', [{ name: 'gearRental' }], false],
        ['rentals', 'rental_pieces_out', 'fa-cubes', [{ name: 'gearRental' }], false],
        ['rentals', 'rental_revenue_month', 'fa-money', [{ name: 'gearRental' }], false],
        ['rentals', 'rental_gear_attention', 'fa-stethoscope', [{ name: 'gearRental', query: { section: 'gear' } }], true],
        ['training', 'training_paid_week', 'fa-credit-card', [{ name: 'trainingPaymentsList' }], false],
        ['training', 'training_revenue_week', 'fa-money', [{ name: 'trainingPaymentsList' }], false],
        ['training', 'training_subscribers', 'fa-heartbeat', [{ name: 'trainingPaymentsList' }], false],
        ['training', 'training_ending_soon', 'fa-hourglass-end', [{ name: 'trainingPaymentsList' }], false],
        ['training', 'training_pending', 'fa-clock-o', [{ name: 'trainingPaymentsList' }], false],
        ['users', 'new_week', 'fa-user-plus', [{ name: 'usersList' }], false],
        ['users', 'active_week', 'fa-users', [{ name: 'usersList' }], false],
    ];
}
