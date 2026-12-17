# "New product" mail

Subscribers with **New shop product** (`add_new_product`) and people who favourited the product get one mail with the product card (photo, price, link). It goes out only when the product can really be bought.

## Why

The mail used to leave the moment the product was saved as published (`LocaleContentControllService` → `NotificationDispatchService::notifyNewContent`). At that point a product has no options: the mail had no photo and no price, and the product page had nothing to order (no stock in the warehouse yet).

## Flow

1. Product saved as published (new, draft → published, or bulk publish) → `notifyNewContent(Product::class, id)` no longer mails; it calls `ProductAnnounceService::defer()`, which sets `products.new_mail_pending_at`.
2. `app:announce-new-products` (scheduler, every 5 minutes, `withoutOverlapping`) checks pending products. A product is announced when **all** hold:
   - published (`published = 1`),
   - has a title,
   - has an option with price > 0,
   - has an option photo (`option_images`),
   - has an option that can be ordered: stock in the **general** warehouse, or a sale type that never runs out (`produced_by_order`, `donation`, `custom_production`) — same rule as the product page (`ProductService::is_option_out_of_stock`),
   - nothing changed in the product / its options / photos for `QUIET_MINUTES` (10), so the mail shows the finished product, not the first option.
3. It sets `new_mail_sent_at` first (claim — two runs never mail twice), then `notifyNewContent(..., productReady: true)` sends as before (`sendOnce`, per-user dedupe, muted users skipped). If sending throws, the claim is undone and the next run retries.

So the mail goes out ~10–15 minutes after the last option / photo change once stock is in.

## Rules

- **Once.** After `new_mail_sent_at`, unpublish → publish again sends nothing.
- **Old products** (both columns NULL) are never picked up by the job — adding stock to an old product mails nobody.
- **"Notify as new"** on the edit form of a live product (`notify_mode = new`, force): sent at once if the product is ready, otherwise it waits like a new product.
- "Notify as update" (`notify_mode = update`) is unchanged — it is an explicit admin action.

## Admin

The product's **Options** page shows the state (`get_product_options_for_editing` → `new_product_mail`, `ProductAnnounceService::state()`):
- yellow: "The new product email is waiting. Still missing: an option photo, stock in the general warehouse" (`missing`: `published | title | option | price | photo | stock`);
- blue: ready, goes out within ~15 minutes;
- green: sent (date).

## Data

`products.new_mail_pending_at`, `products.new_mail_sent_at` — migration `2026_12_17_120000_add_new_mail_columns_to_products.php`.

Code: `App\Services\ProductAnnounceService`, `App\Console\Commands\AnnounceNewProducts`, `NotificationDispatchService::notifyNewContent()` (Product gate), `ProductController::bulk_publish`.

Tests: `tests/Feature/Orders/NewProductMailTest.php`.
