# Shop dashboard: order & revenue charts

User panel → Shop dashboard (`pages/dashboards/shop/ShopDashboardPageComponent.vue`) → `items/dashboards/OrderDiogramComponent.vue`. Data: `GET get_order/get_order_dashboard/{period}` (`order › show`) → `app/Services/OrderStatisticsService.php`.

## Design concept

The charts must agree with the order screens and never draw what didn't happen.
- **Zero-filled buckets:** a quiet day or month is a 0 column, not a gap the line jumps over.
- **Revenue** = the same order total the modals and invoice show (`OrderService`: products − discount + shipping), not raw line sums.
- **Only real orders count:** confirmed, not `payment_failed`, not cancelled. Orders waiting for e-mail confirmation or online payment, and failed / cancelled ones, are reported as separate counts under the tiles, not drawn.

## Periods & buckets

| Period | Bucket |
|---|---|
| `today` | hour |
| `7days`, `30days` (and legacy `1month`) | day |
| `3months`, `6months` | week (keys are Mondays) |
| `1year`, `2years`, `3years`, `all` | month (`all` starts at the first order) |

## Response

`{ period, granularity, from, to, currency, buckets: [{key, from, website, manual, orders, revenue, items}], summary: {orders, website, manual, revenue, items, avg_order, awaiting, failed, cancelled, previous: {from, orders, revenue} | null} }`. `previous` is the same-length window right before (null for `all`).

`get_order_statistics/{period}` and `get_order_finance_statistics/{period}` still return the old table shape (`[['Date','Orders'], [key, n], …]`), now built from the same service.

## UI

- Period buttons in one row, plus refresh.
- Stat tiles: Orders (website · manual, change vs previous period), Revenue (change), Average order, Items sold.
- A note on what's counted and what was left out.
- Two charts, never one dual-axis chart:
  - **Orders:** stacked columns, Website (blue) / Manual (orange), with a legend.
  - **Revenue:** single series, no legend.
- Colors are the validated categorical pair (light `#2a78d6`/`#eb6834`, dark `#3987e5`/`#d95926`).
- Hovering a period shows one tooltip with all its values (`focusTarget: 'category'`). X labels are thinned to about 8 and localized (`Intl.DateTimeFormat`, "Week of …").
- An empty-period state, and "Show as table" with exact values.
- The old `curveType: 'function'` smoothing was removed; it drew the line below 0.

## Admin home / dashboard shop tiles

`DashboardOverviewController::get_admin_overview` → `OrderStatisticsService::overview('7days')`:
- `orders_week` and `revenue_week`: same rules as the charts. `revenue_week` used to sum `orders.payment_amount`, which only online TBC payments fill, so every cash or manual order counted as 0.
- `awaiting_confirmation`: a new tile.
- `open_orders` (`open_orders_count()`): confirmed, not failed / cancelled, and not `Delivered` / `Order Complete`. It used to look only for `Treatment` / `Preparation for shipment` / `Ready to ship`, which missed `pending` and `treatment`.

The dashboard chart defaults to **7 days**; Today / 7 days / 30 days / 3 m / 6 m / 1 y / 2 y / All.

## All paid

Below the order charts, `items/dashboards/PaidOverviewComponent.vue` shows **everything the company is paid for**, with the same period (the chart's period buttons emit `period` and drive both). Data: `GET get_order/get_paid_dashboard/{period}` → `PaidRevenueService::build()` — same periods and buckets as the order charts.

| Source | Counted (paid) | Pending | Amount / date | Permission |
|---|---|---|---|---|
| Shop orders | confirmed, not failed / cancelled (the chart's rule — the numbers match) | waiting for confirmation / payment | order total, GEL · `created_at` | `order:show` |
| Tour bookings | confirmed by the guide (`verificate = 1`) | not confirmed yet | `price_total + gear_price_total` (tour price + gear rent) in the tour's currency (EUR default), commission beside it · `created_at` | `tour_reservation:show` |
| Donations | `status = paid` | `pending` / `processing` | `amount` · `created_at` | `donation:show` |
| Training subscriptions | `status = paid` with an amount (free trials, 0-amount grants and refunded / canceled rows are not money) | `pending` | `amount` · `paid_at` (else `created_at`) | `training_payment:show` |
| Gear rentals | `paid_at` set, not cancelled | active and not paid | `total` (deposit excluded) · `paid_at` | `gear_rental:show` |

- A viewer gets only the sources they may see (403 when none). A colour belongs to its source (fixed slot), so a hidden source never repaints the others.
- **Money is kept per currency, never added across currencies**: headline tiles "Total GEL", "Total EUR" + paid items; per source: paid count, money, % vs the previous same-length window (per currency), pending badge.
- The per-source table is always visible (exact values, colour key, the counting rule under each name); the stacked column chart shows paid items per source per bucket. Palette: validated categorical slots 1–5, light + dark.

## All data

The bottom card of the shop dashboard (`dashboards/shop/assets/ShopDataTabsComponent.vue`) has tabs; each appears only for staff with that area's `show` permission:

| Tab | Content | Data |
|---|---|---|
| **All data** (default) | one card per area with its current state, all time; counts that need action (waiting, overdue, ended not completed, unpaid, ending soon) are highlighted; "Table" opens the area's tab, "Open full page" its admin page (only when `can_open_route` allows) | `GET get_order/get_shop_overview` → `ShopOverviewService` |
| Orders | the existing recent-orders list (status edit, details, custom order) | `get_order/get_all_orders` |
| Tour reservations | id, tour, client, check-in, people, price, confirmed, completed, guide, date | `set_tour/get_reservation/get_all_reservations` |
| Gear rentals | id, renter, gear, from, due, status, total, paid, warehouse | `set_gear_rental/rentals?scope=all` |
| Workout subscriptions | id, user, program, period, amount, status, paid via, active now, until, date | `set_training_payment/get_all_payments` |

Tables load the first time their tab is opened, use the admin data table (search, sort, no bulk actions) and link to the full page.

`get_shop_overview` blocks (only areas the viewer may see, 403 when none):
- **orders** — all, open (confirmed, not done / failed / cancelled), awaiting confirmation or payment, delivered / completed, failed + cancelled, this month, revenue all time (GEL, same rule as the charts).
- **tours** — all, waiting for the guide, upcoming confirmed trips + people, completed, ended but not marked completed, guide fees not settled (per currency).
- **rentals** — out now + pieces, overdue, out and unpaid, returned, cancelled, all.
- **workouts** — active paying subscribers (distinct users), running trials, ending in 7 days, auto-renewing, unfinished payments, paid subscriptions + money per currency, workouts and plans free vs paid.

Tests: `tests/Feature/Orders/OrderStatisticsTest.php`, `tests/Feature/Orders/PaidDashboardTest.php`, All data overview + per-area permissions (each source's rule, currencies apart, previous window, buckets, per-source permissions).
