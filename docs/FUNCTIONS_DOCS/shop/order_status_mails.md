# Order status mails

When an admin changes an order's status (Admin → Orders → edit status, `OrderController::edit_order_status`), the buyer gets a mail about it. Any status can be picked, in any order: skipping steps is normal ("Treatment" → "Delivered").

## Rules

| Change | Mail |
|---|---|
| Same status saved again (case / spaces ignored) | **none** (it used to send the same mail again) |
| Any other status | `OrderStatusNotification` — subject "Your order #N: {status} 📦" |
| → `Order Complete` | `OrderCompletedNotification` only (thanks + review link), **once** per order (`review_requested_at`) — see [order_review.md](order_review.md) |
| Empty or unknown status | 422, nothing saved |
| `cancelled` | `OrderStatusNotification`; stock goes back ([order_lifecycle.md](order_lifecycle.md)) |

Who receives it: the ordering user (website orders) or the `custom_order_addresses` e-mail, falling back to `orders.email` (manual orders). No e-mail → nothing is sent. The response says `mailed: true|false`; the admin modal says in advance what will happen ("Same status — no email is sent" / "The buyer gets an email…" / the review mail).

## Four milestones

`orders.status` is free text from several flows. `App\Services\OrderStatusService` folds every value into four buyer milestones:

| Milestone | Statuses |
|---|---|
| Received | `pending`, `paid`, `treatment` / `Treatment`, `processing` |
| Preparing | `Preparation for shipment`, `Ready to ship` |
| On the way (pickup: *Ready for pickup*) | `Order has been sent`, `Transferred to the delivery service`, `sent`, `shipped` — pickup orders: also `Ready to ship` |
| Delivered (pickup: *Picked up*) | `Delivered`, `Order Complete`, `completed` |
| — (no tracker) | `cancelled`, `payment_failed`, unknown text |

The status mail draws these as a progress bar (`emails/order/partials/status_tracker.blade.php`): every milestone before the current one is ✓, so a skipped status still reads right. Under it: the status name and one friendly sentence of what it means (`OrderStatusService::label()` / `message()`, English + Georgian, buyer's language), then the order lines.

The buyer's order modal in the user panel (`CustomerOrderDetailsModal.vue`) uses the same mapping (`services/shop/orderLabels.js`: `order_stage()`, `order_stage_steps()`, `order_status_label()`). Before, it only knew the literal keys `pending / treatment / shipped / delivered`, so real statuses like "Ready to ship" showed no progress.

## Tests

`tests/Feature/Orders/OrderLifecycleTest.php`: same status twice → one mail; pending → Delivered → one mail with 4 ✓; Order Complete mail once even after going back and forth; the milestone mapping.
