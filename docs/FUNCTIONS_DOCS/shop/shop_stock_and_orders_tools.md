# Shop stock & order tools

Low-stock alerts, the pick list with barcode check, reminders and auto-cancel for unconfirmed cash-on-delivery orders, abandoned-cart reminders, size guides and "recently viewed".

Code:

- `app/Services/ShopStockService.php`
- `app/Services/ShopOrderToolsService.php`
- `app/Console/Commands/ShopTasks.php` (`app:shop-tasks`)
- `Api/User/Admin/Shop/ShopToolsController` (routes `shop_tools/*`)
- `app/Notifications/shop/*`

Migration: `2026_12_09_140000_shop_stock_cart_and_packing_tools.php`. The staff overview page is [today_page.md](today_page.md).

## Data

| Where | Column | Meaning |
|---|---|---|
| `product_options` | `min_quantity` | Low-stock alert at or below this stock. NULL = shop default `config('shop.low_stock_default')` (0 = no alert). |
| `product_categories` | `us_size_guide`, `ka_size_guide` | Size guide text for the category's products. |
| `orders` | `confirm_reminder_sent_at`, `auto_cancelled_at` | Unconfirmed-order mails / auto-cancel. |
| `orders` | `packed_at`, `packed_by` | Pick list "Packed" (`packed_by` is NULLed if that user is deleted). |
| `cart_reminders` | `user_id` (unique, CASCADE), `cart_changed_at`, `sent_at` | When the last cart reminder went out and for which cart state. |

## Low stock

An option counts when **all** of these hold:

- its product is published and not made-to-order (`is_manufacturing`);
- its **general-warehouse** stock ≤ its minimum;
- the minimum is greater than 0.

"Wanted" options have buyers waiting for a back-in-stock mail (`stock_notifications.notified_at` NULL), whatever their stock.

- **Stock alerts** = a section of the **Warehouses** page: `/warehouses?section=stock` (`product › show`; menu Shop → Warehouses → tab "Stock alerts"). Code `user/pages/warehouses/stock/StockAlertsComponent.vue` inside `WarehousesListComponent.vue`. The old `/stock_alerts` URL redirects there (`?filter=` kept). The Warehouses route and menu entry open with `warehouse › show` **or** `product › show`; each tab only shows with its own permission. Filters (`?filter=low|wanted`): All / Low stock / Buyers waiting. Rows show the product + variant, barcode, stock, minimum, waiting buyers, a suggested quantity to order and a link to the product's stock page.
  - Out of stock rows are red, low ones yellow.
  - The minimum is edited inline (`product_option › edit`, `POST shop_tools/set_min/{option_id}`, empty = shop default).
  - Suggested quantity = `2 × minimum − stock + waiting` for low rows, `waiting` otherwise.
- **Badges:** the tab carries the low-stock count (`low_count` in `GET shop_tools/stock_alerts`). The left menu shows the same number as an orange (urgent) badge on **Warehouses**, because the `low_stock` tile links to `warehousesList?section=stock` (`services/adminAttention.js` → `services/menuBadges.js`). Saving a minimum refreshes the list and the menu badges.
- **Overview tile** `low_stock` (urgent, `product › show`) opens Warehouses → Stock alerts. The `back_in_stock_waiting` tile opens the same tab on Buyers waiting.
- Combinations have no minimum of their own: their stock is their scarcest component's, so the component options carry the alert.

## Pick list

A section of **All orders** (`/order/all_orders?section=pick`, `order › show`; tabs Orders | Pick list, component `orders/PickListComponent.vue`). The old `/pick_list` URL redirects there, and there is no separate menu entry. The tab badge shows the orders still to pack (the overview number until the list loads). It lists the confirmed, open orders that aren't packed yet, oldest first. Open = not delivered / completed / failed / cancelled / sent (`ShopOrderToolsService::SENT_STATUSES`).

- **All items to take:** every variant summed over those orders, with barcode, stock in the general warehouse and number of orders. Red = less stock than needed.
- **Per order:** buyer, phone, time, delivery / pickup (+ city or pickup point), and the lines with barcode and quantity (stock read from the order's warehouse).
  - **Scan** a barcode (scanner or typing + Enter) to tick one piece. A code that isn't in the order, or one scan too many, shows a red message (and vibrates on phones).
  - Clicking a counter fills or clears the line.
  - The order card turns green when everything is ticked.
- **Packed** (`order › edit`, `POST shop_tools/set_packed/{id}`) takes the order off the list. If not every line is ticked, it asks first. Only confirmed orders can be packed. "Show packed" brings packed ones back, with **Not packed** to undo.
- **Print** prints the list without the scan controls.
- "Open order" opens that order's details modal right on the page (links from elsewhere use `/order/all_orders?order=ID`).
- **Overview tile** `orders_to_pack` (urgent): on All orders it switches to the Pick list tab; elsewhere (Today page, shop dashboard) it links to `?section=pick`. No separate menu badge: these orders are already in the `open_orders` badge on All orders.

Packing doesn't change the order's status (still set in the status modal). It only drives the pick list and the counts.

## Unconfirmed orders

Website cash-on-delivery orders wait for the buyer's e-mail confirmation (`confirm = 0`). Manual and online orders are confirmed differently and are not touched. `app:shop-tasks`:

1. **Auto-cancel** after `shop.order_unconfirmed_cancel_days` (5):
   - the stock comes back (`OrderPlacementService::release_stock`, each line once);
   - `status = cancelled`, `auto_cancelled_at` is set;
   - the buyer gets `OrderAutoCancelledNotification` ("Order #N was cancelled", the order lines, Back to the shop) in their language.
   - Orders older than the limit + 2 days are cancelled **silently**, so the first run on old data doesn't mail anyone.
2. **Reminder** after `shop.order_confirm_reminder_hours` (24): the normal confirm mail (`OrderConfirm`) once more, once (`confirm_reminder_sent_at`).

## Abandoned cart

`app:shop-tasks` sends `CartReminderNotification` once per cart state. All of these must hold:

- the user's newest cart change is between `shop.abandoned_cart_hours` (24) and 14 days old;
- it is newer than the last reminder (`cart_reminders.cart_changed_at`);
- the e-mail is verified;
- the user hasn't muted all notifications (`NotificationPreferenceService`);
- at least one cart item is still buyable (published, in stock or made to order).

The mail is in the user's language and shows up to 6 product cards (`MailProductService::product_card`, UTM `cart_reminder`), a button to the cart (user panel `/cart`) and an unsubscribe link. Changing the cart and leaving it again allows one more reminder.

## Scheduled jobs

`app:shop-tasks` runs hourly at :15 (`withoutOverlapping`): auto-cancel → unpaid online orders expire → order reminders → cart reminders. Only orders still `pending` are cancelled, never one staff already work on ([order_lifecycle.md](order_lifecycle.md)). A failed mail is reported. Its mark is only set after a successful send, so it is retried next hour.

## Size guides

Category edit / add (Products & categories): **Size guide (EN / KA)**. Plain text, one row per line, cells split by `|`, first line = header. Lines without `|` show as a note under the table. No HTML is rendered.

The product page payload has `size_guide`: the product's category guide, page language first, NULL without one (`ProductService::size_guide`). It shows a **Size guide** link next to "Select variant", which opens a table dialog (`items/SizeGuideComponent.vue`).

## Recently viewed

The product page remembers its id in `localStorage` (`cg_recently_viewed`, newest first, max 12, `services/shop/recentlyViewed.js`). Below "similar products", **Recently viewed** shows up to 8 others, still published, in viewing order (`GET get_product/get_products_by_ids`), with **Clear**. It is per browser, with no server data.

## Tests

`tests/Feature/Orders/ShopToolsTest.php`:

- minimum / default / wanted, set_min, permissions;
- pick list content + packed;
- order reminder → auto-cancel + stock back + mails;
- cart reminder once per change + muted skipped;
- size guide in the product payload;
- Today permissions.
