# Big sales (shop sale campaigns)

A big sale gives a % off to a chosen part of the shop for a date range: the whole shop, some categories, subcategories, brands, chosen products or chosen options. The shop shows a banner with a countdown, the cards and product page name the sale, and checkout charges the sale price. Subscribers get a "sale is coming" e-mail a week before the start.

Admin page: **user.climbing.ge/products_and_categories → Big sales** tab (permission `sale_campaign`: show / add / edit / del, granted to `admin` by `2026_12_01_120100_sync_sale_campaign_permissions_with_admin_role.php`).

## Design concept

- **One sale, several groups.** A sale ("Winter sale", 1 Dec → 15 Jan) holds discount groups: "everything −10%", "Ropes −20%", "this rope 0%". You don't need one sale per discount.
- **Nested like sets.** When a product is in several groups of the same sale, the **most specific** group wins: chosen options → chosen products → subcategory → category → brand → all products. Same level → the bigger %. A **0% group excludes** items ("everything −15% except outlet brand X").
- **Never stacks, never raises a price.** The customer gets `max(own discount, sale discount)`. An option with its own −30% keeps −30% during a −20% sale; an option with −5% shows −20%. Two sales running at once → the biggest % wins. Partner / sale-code discounts still apply on top of the sale subtotal, same as with own discounts.
- **Starts and ends by itself.** Nothing is copied into `product_options.discount`. The price is computed on every request from the running sales, so ending a sale (date, unpublish, delete) restores prices at once.
- **Donation products are never on sale.**

## Data

`sale_campaigns` (model `App\Models\Shop\SaleCampaign`):

| Field | Meaning |
|---|---|
| `us_title`, `ka_title` | sale name (banner, badges, mail). Empty KA → EN |
| `us_description`, `ka_description` | banner / mail text |
| `color` | banner colour `#rrggbb`, null = shop accent |
| `start_at`, `end_at` | app timezone (Asia/Tbilisi). The admin form sends ISO UTC; the controller converts |
| `published` | drafts never price anything |
| `show_banner` | banner in the shop |
| `notify_subscribers` | send the "sale is coming" mail |
| `announced_at`, `announced_count` | set when the mail went out |
| `user_id` | creator |

`sale_campaign_groups` (`SaleCampaignGroup`): `discount` 0–100, `target_type` (`all` / `category` / `subcategory` / `brand` / `products` / `options`), `target_ids` JSON (for `options`: option ids as strings and `"c<id>"` for [option combinations](option_combinations.md)), `name` (optional label), `sort`.

`order_products.sale_campaign_id` (null on delete): the sale that priced the line. The line also keeps `item_price`, `list_price`, `item_discount` as before, so a placed order never changes.

## Pricing — where it plugs in

`App\Services\SaleCampaignService` resolves the discount; `ProductService::option_discount_percent()` asks it, so every flow that already used that helper follows automatically: shop listing, product page, quick view, cart (`CartController`), checkout preview (`OrderPlacementService::quote_website`), website orders (`place_website`), manual orders and invoices (`CustomOrderController`), SEO `Offer` price and the Merchant feed (`option_sale_price()`).

- `campaign_for($product_id, $option_id, $combination_id)` → `['percent', 'campaign_id', 'group_id']` or null.
- Running sales + a product → category / subcategory / brand map are cached for the request (60 s in long-running workers). Call `SaleCampaignService::flush()` after changing a sale in the same process (the admin controller does).
- **Shop responses** (`get_locale_product_use_locale`, `get_locale_product_in_page_use_locale`, combinations): `apply_to_variants()` writes the effective % into the option's `discount` in the JSON, so every existing frontend formula (`price − price × discount / 100`) shows the sale price. The real value stays in `own_discount`, and `sale_campaign` = `{ id, title, color, end_at }` (or null). Product rows also get `sale_campaign` (the sale behind the biggest discount + `percent`). **Never save a model after `apply_to_variant()`.**
- Checkout / cart lines get `sale_campaign` too, shown as a "⚡ Sale name" chip (`.cg-sale-chip`, `resources/sass/components/_sale_campaign.scss`).

## Shop

- **Banner** `resources/js/components/shop/items/SaleBannerComponent.vue` (`GET /api/get_sale_campaign/banners/{lang}`: published, `show_banner`, running or starting within 7 days, max 3). Running: "Sale on now", up to N%, countdown to the end, "Shop the sale" → `/sale_products?campaign=<id>`. Coming: "Coming 12 December", countdown to the start, not a link. Placed on the shop home (under the slider), the catalog (compact) and the sale page. Look: sale-colour gradient, mountain ridge, white price-tag badge, "live" dot, glass countdown tiles, and the hand-drawn **`sale` sketch** from `$cg-sketches` (price tag with % on a carabiner, shopping bag, sparkles — `.cg-sb__sketch`, global in `_sale_campaign.scss`) swaying behind the countdown. The sale page head uses the same sketch (`cg-art-sale`).
- **Sale page** `/sale_products` lists own-discount products **and** everything a running sale covers. `?campaign=<id>` shows only that sale's products, with its banner and an "All sale products ×" chip. The param is kept by `updateUrl()`.
- **Cards** (`CatalogItemComponent`): "−20%" badge as before plus a "⚡ Winter sale" badge in the sale colour.
- **Product page**: a "⚡ Winter sale · until 15 January" pill under the price, linking to the sale. `?option=<id>` preselects a variant (used by the quick view).
- **Quick view** (`global_components/modals/ProductQuickViewModal.vue`): photo + thumbnails, category, brand, rating, price (sale price / old price / you save), sale pill with time left, variant chips (price, sold out, "N left"; picking one switches price and photos), facts (made in Georgia, condition, delivery days, secure payment, low stock), short description, "Open product" / "Open this option". `get_quick_product` now also returns `brand`, `category`, `reviews`.
  - **Add to cart** (cart sale types only: `online_order`, `donation`, `outlet`, `produced_by_order`; `custom_production` keeps the request form on the product page). Same API as the product page: `PUT /api/cart/{option id | c<id>}` with `{ modification_id, quantity }`, then `cart-updated` on the bus (+ GA `add_to_cart`). Quantity stepper capped by stock; made to order with no stock → up to 99. The button reads "Choose an option first" / "sold out" / "Add to cart · total ₾". After adding: "Added to your cart (N)" with **Go to cart** (user page `/cart`) and **Continue shopping**. Not enough stock → `PUT /api/cart` answers `400 { code: 'not_enough_stock', available (total stock), in_cart, can_add }`; the quick view and product page cap the quantity at `can_add` and say e.g. "You have 2 in your cart already — only 0 more can be added" (`services/shop/cartStock.js`, keys `shop.cart_stock.*`). The request is `_silent`, so no generic "Error 400" toast. **Guest:** the quick view closes, the login modal opens, and after login the item is added and confirmed with a toast (no modal on top of a modal).

## Admin

Tab 5 on Products & categories (`productsAndCatgoriesListComponent.vue` → `get_sale_campaigns_data()`): status (🟢 running / 🕒 scheduled / ⚪ ended / 📝 draft), dates, "up to N%", groups, banner, mail (planned / ✉️ sent count), orders / items / revenue from `order_products.sale_campaign_id` (cancelled / failed orders not counted), power button (publish on/off), edit, delete. Bulk delete works on this tab.

Editor `resources/js/components/user/items/modal/sale_campaign/SaleCampaignFormModal.vue` (5 steps):

1. **Name and banner**: EN / KA title + text, colour swatches / picker, live banner preview.
2. **Dates**: start / end (`datetime-local`), length shortcuts (3 / 7 / 14 / 30 days), duration shown.
3. **What is on sale**: group cards — % with shortcuts (10 / 15 / 20 / 30 / 50 / Exclude = 0), optional name, target buttons (All products · Categories · Subcategories · Brands · Chosen products · Chosen options) and a picker (`SaleGroupTargetPicker.vue`): chips with product counts for categories / subcategories / brands; a searchable product list with a category filter for products; the same list with expandable variants (tri-state product checkbox) for options.
4. **Preview** (`POST set_sale_campaign/preview`, debounced): products / options on sale, options keeping a bigger own discount, excluded; expandable table with price → sale price per option. It previews this sale only.
5. **Publish and tell people**: published, show banner, e-mail subscribers (hint says when it will go out and to about how many people), "Send a test e-mail to me", "Send the e-mail now" (counts first, then asks).

### API (`routes/api/admin/set_shop_routes.php`, prefix `set_product/set_sale_campaign`, `auth:sanctum`)

| Method | Path | Permission |
|---|---|---|
| GET | `list` | show |
| GET | `get/{id}` | show |
| GET | `picker_data` | show — categories, subcategories, brands, products with options + combinations (donations left out), audience size |
| POST | `preview` | show — `{ groups }` → `{ rows, summary }` |
| POST | `store` / `update/{id}` | add / edit — validates dates, at least one group > 0%, non-empty targets |
| POST | `toggle/{id}` | edit |
| DELETE | `delete/{id}`, POST `bulk_delete` | del |
| POST | `send_test/{id}` | edit, `throttle:10,1` |
| POST | `announce/{id}` (`dry=1` = count) | edit, `throttle:10,1` |

Moving the start date of a sale that was announced but hasn't started yet clears `announced_at` (and its log rows), so it is announced again for the new date.

## "Sale is coming" e-mail

- `app:announce-sale-campaigns` (**hourly**, `withoutOverlapping`): published sales with `notify_subscribers`, not announced, start in the future and **within 7 days** (`ANNOUNCE_DAYS_BEFORE`). So a sale saved 3 weeks ahead is mailed 7 days before; one saved 3 days ahead is mailed within the hour. `--dry` counts.
- Audience (`audience_query()`): confirmed e-mail, not banned, not under 13, `shop_sales` alert not off (**on when missing**, also for users without a preferences row), `all_off` not on.
- One mail per person per sale: `content_notification_logs` row (`notifiable_type = SaleCampaign`, `notification_key = sale_announce`, unique key). Shows in Notification analytics as "Big Sale Coming".
- Mail `App\Mail\SaleCampaignMessage` → `resources/views/emails/shop/sale_campaign_announce.blade.php` (`climbing` theme): title, "up to N% off", dates, text, favourites tip, "See the sale" button (`/sale_products?campaign=<id>` + UTM `sale_<id>`), manage-alerts + unsubscribe-all links and `List-Unsubscribe` headers. Language from `users.lang`.
- **"What will be on sale" grid** (`SaleCampaignService::mail_products($c, $loc, 6)`, rendered by the shared `emails/shop/partials/product_grid` — [mail_design.md › Product cards](../global/mail_design.md#product-cards)): up to 6 products, 3 per row — photo (first option photo, absolute shop URL), name (KA / EN) linking to the product page (+ UTM), a red "−N%" pill, the sale price in bold and the old price struck through. Then "and N more products on sale →" to the sale page. Products: published (`published = 1`), getting > 0% from **this** sale — the same resolver as the admin preview, so it works a week before the start. Per product the cheapest variant on sale; an own bigger discount stays (never stacks). With a photo first, then the biggest %. Built once per language per announcement, not per person.
- Before 2026-12-08 the button linked to `/sale?campaign=…`, a route the shop doesn't have, and the panel printed "**When:**" with raw asterisks (markdown inside an HTML block). Both fixed.
- Users switch it off under Options → Notifications → **Shop sales** (`shop_sales`). `update_user_notification_data` keeps the saved value when an older client doesn't send the key.

## Rules / gotchas

- A sale running in the dev DB would change every price the order tests expect, so `OrderTestCase::setUp()` unpublishes all sales inside the test transaction (rolled back — your real sales stay as they are).
- The Merchant feed is generated daily, so on the first / last day of a sale its price can lag the site for up to a day.
- Admin product tables and the option edit modal show the **own** discount (they read the DB, not the shop responses).

## Code

- `app/Services/SaleCampaignService.php`, `app/Models/Shop/SaleCampaign.php`, `SaleCampaignGroup.php`
- `app/Http/Controllers/Api/User/Admin/Shop/SaleCampaignController.php` (admin), `app/Http/Controllers/Api/Shop/SaleCampaignController.php` (banners)
- `app/Console/Commands/AnnounceSaleCampaigns.php`, `app/Mail/SaleCampaignMessage.php`
- Migrations `2026_12_01_120000_create_sale_campaigns_tables.php`, `2026_12_01_120100_sync_sale_campaign_permissions_with_admin_role.php`
- Tests: `tests/Feature/Orders/SaleCampaignTest.php` (incl. the mail's product grid)
