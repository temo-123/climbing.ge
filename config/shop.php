<?php

/*
 * Shop / tours / gear rental timings and limits. Read with config('shop.…'),
 * never env() outside config files (a cached config makes env() return null).
 */
return [
    // ── gear rental (docs/FUNCTIONS_DOCS/shop/gear_rental.md) ──
    'rental_late_grace_minutes' => (int) env('SHOP_RENTAL_LATE_GRACE_MINUTES', 60),    // late fee starts after this
    'rental_id_card_keep_days'  => (int) env('SHOP_RENTAL_ID_CARD_KEEP_DAYS', 30),     // ID photo deleted N days after the rental is closed
    'rental_overdue_mail_after_hours' => (int) env('SHOP_RENTAL_OVERDUE_MAIL_HOURS', 2),
    'rental_retire_warn_days'   => 60,   // "retire soon" warning before the end of the gear's lifespan

    // ── tours (docs/FUNCTIONS_DOCS/shop/tour_*.md) ──
    'tour_reminder_days_before'       => (int) env('SHOP_TOUR_REMINDER_DAYS', 2),      // "your trip is soon" mail
    'tour_review_days_after'          => (int) env('SHOP_TOUR_REVIEW_DAYS', 1),        // review request after the trip's last day
    'tour_confirm_reminder_hours'     => (int) env('SHOP_TOUR_CONFIRM_REMINDER_HOURS', 24), // unconfirmed reservation → one reminder
    'tour_unconfirmed_expire_days'    => (int) env('SHOP_TOUR_UNCONFIRMED_EXPIRE_DAYS', 5),  // still unconfirmed → cancelled (expired)

    // ── shop orders / products ──
    'order_confirm_reminder_hours'    => (int) env('SHOP_ORDER_CONFIRM_REMINDER_HOURS', 24),
    'order_unconfirmed_cancel_days'   => (int) env('SHOP_ORDER_UNCONFIRMED_CANCEL_DAYS', 5),
    'order_unpaid_online_expire_hours' => (int) env('SHOP_ORDER_UNPAID_ONLINE_EXPIRE_HOURS', 2),   // unpaid online order → stock back
    'abandoned_cart_hours'            => (int) env('SHOP_ABANDONED_CART_HOURS', 24),   // cart untouched this long → one reminder
    'low_stock_default'               => (int) env('SHOP_LOW_STOCK_DEFAULT', 0),       // used when an option has no own minimum (0 = off)
];
