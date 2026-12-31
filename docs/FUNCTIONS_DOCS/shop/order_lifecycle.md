# Order lifecycle (after checkout)

`app/Services/OrderLifecycleService.php` owns every change to an order after it was placed: confirm, staff status, cancel, payment result, payment retry, expiry. Creating an order is [order_placement.md](order_placement.md).

## Design concept

- **One rule for stock and codes.** An order that is `cancelled` or `payment_failed` holds no stock and no one-time sale code. Bringing it back takes both again.
- **Lock, then look.** Each change locks the order row and checks its state again. The bank's callback, the buyer's page, staff and the hourly job can act at the same moment.
- **Money wins.** A payment that arrives late is never thrown away: the order becomes paid, and staff are told when something is missing.

## Transitions

| Event | Allowed when | Result |
|---|---|---|
| Buyer's e-mail link (`confirm`) | not confirmed, not closed | `treatment`, `confirm = 1`. A cancelled order answers `400 cancelled` |
| Staff status (`set_staff_status`) | known status (`OrderStatusService`) | New status. From "Preparation for shipment" on also `confirm = 1`, so the hourly job leaves it alone |
| Staff "Cancelled" (`cancel`) | not cancelled yet | Stock and one-time code go back. If it was paid online the answer has `refund_needed`: refund in the TBC panel |
| Staff reopen a closed order | stock and code still free | Taken again, else `422 out_of_stock` / `sale_code_used` |
| Unconfirmed cash order after `shop.order_unconfirmed_cancel_days` (`auto_cancel`) | still `pending` and unconfirmed | `cancelled`, `auto_cancelled_at` |
| Bank: failed / expired | `pending`, not confirmed | `payment_failed`, stock back |
| Bank: paid | not cancelled | `paid`, `confirm = 1`, seller mailed once. After a failure the stock is taken again; missing items are listed in the seller's mail |
| Bank: paid, but staff cancelled meanwhile | | Stays `cancelled`; the site address gets a "Refund needed" mail |
| Buyer pays again (`payment/shop/initiate`) | online order, unpaid, not cancelled | Open payment → the same payment page. Failed → stock taken again and a new payment |
| Unpaid online order after `shop.order_unpaid_online_expire_hours` (`SHOP_ORDER_UNPAID_ONLINE_EXPIRE_HOURS`, 2) | bank says it isn't paid | Payment cancelled at the bank, `payment_failed`, stock back. The buyer can still pay again |

Refunds made in the TBC panel only update `tbc_pay_status`; staff set the order status themselves.

The expiry clock starts again with each new payment, so a buyer who comes back late has the full time to pay. A one-time code is only given back while no other live order uses it. A used, expired or unknown code at checkout stops the order ([order_placement.md](order_placement.md)).

## Data

| Column | Meaning |
|---|---|
| `order_products.stock_warehouse_id` | where the line's stock is reserved now |
| `order_products.released_warehouse_id` | where it was given back to, so it can be taken again |
| `orders.sale_code_id` | the sale code that gave the discount (not set when the partner discount was bigger) |
| `orders.payment_url` | the open payment page |

## Screens

- **Admin → Orders → edit status:** "Cancelled" option with a hint and a confirmation; server errors are shown in the window.
- **Buyer:** "Try the payment again" (`items/orders/PayOrderButton.vue`) on the payment result pages and in the order window.

## Tests

`tests/Feature/Orders/OrderAfterPlacementTest.php`.
