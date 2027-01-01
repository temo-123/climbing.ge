# Product Store — shop.climbing.ge

Online shop for climbing gear, apparel, guided tours, and services.

---

## Table of Contents

- [Overview](#overview)
- [Frontend Pages](#frontend-pages)
- [Backend API](#backend-api)
- [Database Structure](#database-structure)
- [Product Combinations](#product-combinations)
- [Payment](#payment)
- [Admin Panel](#admin-panel)
- [Barcode Scan System](#barcode-scan-system)
- [Known Issues](#known-issues)
- [Climbing Wall Calculator (3D)](WALL_CALCULATOR_3D.md)

---

## Overview

**Subdomain:** `shop.climbing.ge`  
**Root Component:** `resources/js/components/shop/MainWrapper.vue`  
**Router:** `resources/js/routes/ShopRoutes.js`

### Sections

| Section | Description |
|---|---|
| Products | Climbing gear, apparel, equipment |
| Tours | Guided multi-day climbing tours |
| Services | Additional services (guiding, equipment rental) |
| Cart & Checkout | Cart, delivery address, payment |
| Orders | Order history and status |

---

## Frontend Pages

### `MeinPage.vue` — Shop Homepage

Displays featured products, sale items, tours, and services.

**API calls:**
- `GET /api/get_product/get_products_for_index/{lang}` — featured products
- `GET /api/get_tour/get_tours_for_index/{lang}` — featured tours
- `GET /api/get_service/get_services_for_index/{lang}` — services

### `ProductPage.vue` — Product Detail

Full product page: images, description, options (size/color), price, add to cart, reviews.

**Delivery badge:** shows "Delivery: 2–4 business days" for normal products, or "Made to order: 5–9 business days" when a made-to-order product has no stock for the selected option. The day ranges come from the `delivery_*` [coefficients](COEFFICIENTS.md#shop-delivery-period-business-days), not from the translation text.

**API calls:**
- `GET /api/get_product/get_local_product_in_page/{lang}/{url_title}`
- `GET /api/get_product/get_product_options/{product_id}`
- `GET /api/get_product/get_product_feedback/get_product_feedbacks/{product_id}`

`is_loading` starts `true` and the `<metaData :title="product.locale_product.title" .../>` tag is gated behind `v-if="!is_loading"` — both are load-bearing, not stylistic. `get_product()` runs in `mounted()`, not `created()`, so without the loading flag starting `true`, the very first render happens before that fetch even starts, with `product.locale_product` still `{}`. Google Analytics recorded that as a literal `"undefined - shop.climbing.ge"` page title (163 users hit it across 2026). If you add a similar detail page elsewhere in the shop, follow `ServicePage.vue`/`TourPage.vue` instead — they already gate their whole template behind `is_loading`, not just the meta tag.

**Back in stock:** when the product or the selected variant is out of stock, `BackInStockButtonComponent.vue` offers "Notify me when it's back" (logged in). Subscriptions live in `stock_notifications` (one per user + option, `notified_at` set once emailed; migration `2026_10_24_110000_create_stock_notifications_table.php`). The hourly `app:send-back-in-stock` command (`SendBackInStockNotifications`) checks pending subscriptions with `ProductService::get_option_stock_quantity()` and queues a `UserNotifications` email on the `emails` queue in the subscriber's language. API (`auth:sanctum`): `GET stock_notification/get_my/{product_id}`, `POST stock_notification/subscribe/{option_id}`, `DELETE stock_notification/unsubscribe/{option_id}`.

**Sticky buy bar (phones):** once the buy box scrolls above the viewport (IntersectionObserver on `ref="buy_box"`), a bottom bar shows the title, price and "Add to cart" (or "Select variant" / "Notify me", which scroll back to the buy box).

**Product card & page (October 2026 redesign):**
- `items/cards/CatalogItemComponent.vue` (catalog, sale, outlet, search, shop home; root stays `.grid-tile` for the grid): 4:3 full-bleed photo carousel (`object-fit: cover`, plain `<img>`s in a sliding track — `shop-img`'s unsized wrapper broke the sizing): swipe left / right on touch (horizontal only, vertical moves still scroll the page; a swipe never opens the product — the click is cancelled in the capture phase before the router link sees it), prev / next arrows on hover, ← / → keys on the focused photo, dots to jump, badges (sale %, new, outlet), favourite heart, quick view (slides up on hover with the dots moving above it, round icon on touch screens); no hover lift (moving the card under the cursor made the controls jumpy), condition and "Made in Georgia" chips, "from N ₾" for price ranges with the old price struck through, number of variants and "N left" when total stock is 1–3. **Phones (< 768px, two cards per row):** square photo with only the −% badge and a smaller heart on it; the text labels (big sale, new, outlet, out of stock) become chips under the photo (`.cg-pc__tags`), no out-of-stock band or quick-view button over the photo (tapping opens the product), dots bottom-left on a light pill, smaller watermark, tighter title / price.
- Favourites: `services/shop/favoriteProducts.js` + `items/FavoriteProductButtonComponent.vue` — one shared set from `GET get_favorite_product_ids` (`CartController`, logged in), filled heart when saved, toast with Undo, login modal for guests. Used by the grid card, the list (horizontal) card, the "similar products" card and the product page (the old buttons always showed an empty heart and used `alert()`).
- Header **Products** menu: `items/navbars/ProductsMegaMenuComponent.vue`, a full-width mega menu with every category and subcategory (product counts, cover photos, category search; accordion on phones), from `GET get_product/get_product_category/get_category_menu`. See [FUNCTIONS_DOCS/shop/products_mega_menu.md](FUNCTIONS_DOCS/shop/products_mega_menu.md).
- Product filters (catalog, sale, outlet): `items/FiltrViewControlsComponent.vue` (filter button, active-filter tags, grid/list switch) opens `items/navbars/LeftMenuComponent.vue`, an off-canvas panel from the left, teleported to `<body>`, that locks page scroll and closes on Esc, the backdrop or ×. Filtering stays client-side, so the pages pass their full `products` list: every option shows how many products it would leave given the other choices (empty options are greyed out), and the button reads "Show N products". Sections: categories as radio rows, with the chosen category's subcategories as chips (all subcategories are loaded once and grouped client-side); brands as chips, with a search field when there are more than 8; sale type as three cards; price as a histogram over a two-handle slider plus ₾ inputs. The slider's top is the dearest product, and it uses a curved scale when that is over ₾2000, so cheap items aren't squashed into the first few pixels. `price_min`/`price_max` are only sent when moved off the ends (the old menu always sent `price_max: 1000`, hiding dearer products). Nothing applies until the button is pressed. Names are Georgian on `/ka`.
- Photos carry the shop watermark (`shop.climbing.ge`, CSS overlay — catalog card frame, product gallery / zoom panel / zoom lightbox, tour and service photos) and right-click / long-press offers **Download image** with the mark drawn in — see [FRONTEND.md](FRONTEND/FRONTEND.md#image-watermark).
- `ProductPage.vue`: above the title a **Home › Category › Subcategory** breadcrumb (`get_local_product_in_page` → `category: { category: {id, name}, subcategory: {id, name} }`, localized from `ProductService::get_locale_product_in_page_use_locale`); each link opens the catalog filtered with `?category_id=` / `?subcategory_id=`. Falls back to the generic `BreadcrumbComponent` when the product has no subcategory.
- `ProductPage.vue`: variants are chips (photo, name, price, "sold out" / "N left") instead of a `<select>` — sold-out ones stay selectable so "notify me" can be offered; "You save ₾ N" on discounted variants; a trust row (secure card payment, made in Georgia, rating → reviews); a sticky jump bar (Description · Details · Reviews · Similar) above the lower sections.

### `cartPageComponent.vue` — Shopping Cart

Cart management: update quantities, remove items, and — since the September 2026 checkout-integration pass — a full pre-checkout shipping/discount preview built from the user's **default address** (see [Shipping Regions](#shipping-regions--checkout-shipping-rules) below):

- Subtotal, partner-organization discount preview (`GET /api/partner_organization/my_status`), shipping cost, minimum-order-price warning, and free-shipping-remaining/-reached messaging.
- If the user has no saved address at all: an inline "add address" modal (posts to `add_user_adreses`) instead of sending them to a separate page.
- Per-item **stock-vs-cart-quantity mismatch** detection — if a cart item's saved quantity now exceeds live stock (e.g. someone else bought the remaining units after it was added), an inline "update to max" action appears.
- The checkout button is disabled while any out-of-stock item, quantity mismatch, sub-minimum-order subtotal, or missing address exists.

**API:** `GET/POST/PUT/DELETE /api/cart` (see also `/api/cart/update_quantity/:item_id`)

### `orderPaymentPageComponent.vue` + `orderDeclorationPageComponent.vue` — Checkout

Two-step checkout, both API-driven by the same cart endpoints as the cart page (there is no separate `CheckoutPage.vue`):

1. **`orderPaymentPageComponent.vue`** — address selection/entry (auto-selects the user's default address; "set as default" checkbox when adding a new one) and payment method, plus the same shipping/min-price/free-shipping/partner-discount preview and quantity-mismatch check as the cart page. "Next" is disabled while a mismatch or a sub-minimum subtotal exists. Sale code entry also lives here.
2. **`orderDeclorationPageComponent.vue`** — final order review: line items (each flagged if its quantity now exceeds live stock), shipping cost, and the discount that will actually be charged — computed client-side as `max(partner_discount_percent, sale_code_percent)`, mirroring `OrderController::create_order()`'s server-side `max()` (discounts don't stack). "Place order" is disabled under the same conditions as the cart page.

**Made to order** = `produced_by_order` **and `donation`** products (`ProductService::MADE_TO_ORDER_SALE_TYPES`): with no general-warehouse stock they're still orderable, take no stock and get the made-to-order delivery time. Donation products are kept out of every catalog / sale / similar list and shown only in their own slider on the shop home and guidebook home. Donation orders also ask for donation details after checkout — [FUNCTIONS_DOCS/shop/donation_products.md](FUNCTIONS_DOCS/shop/donation_products.md). **Ordering needs a complete profile** (name, surname, birthday, phone, country, city) — [FUNCTIONS_DOCS/user/profile_completion.md](FUNCTIONS_DOCS/user/profile_completion.md).

The estimated delivery period on the review step ("min-max" business days, longer if any item is made to order) comes from the `delivery_*` [coefficients](COEFFICIENTS.md#shop-delivery-period-business-days).

Shipping cost, the minimum-order-price gate, and the partner/sale-code discount are always **recomputed and enforced server-side** in `OrderController::create_order()` — every client-side figure above is a preview only.

### `SearchPage.vue` — Product Search

Full-text product search with price filter and category filter.

---

## Backend API

Full endpoint list in [BACKEND/API.md](BACKEND/API.md#shop--public).

### Key Public Endpoints

| Method | Path | Description |
|---|---|---|
| GET | `/api/get_product/get_local_products/{lang}` | All products |
| GET | `/api/get_product/get_local_product_in_page/{lang}/{url_title}` | Product detail |
| GET | `/api/get_product/get_product_options/{product_id}` | Options (size/color) |
| GET | `/api/get_product/get_product_price_interval` | Price range |
| GET | `/api/get_product/get_brand/get_all_brands` | Brands |
| GET | `/api/get_tour/get_tours/{lang}` | All tours |
| GET | `/api/get_tour/get_tour/{lang}/{url_title}` | Tour detail |
| GET | `/api/get_tour/get_tour_prices/{tour_id}` | Price calculator rules + schedule + gear list — see [tour price calculator](FUNCTIONS_DOCS/shop/tour_price_calculator.md), [tour gear](FUNCTIONS_DOCS/shop/tour_gear.md) |
| POST | `/api/set_user_reservation/create_reservation/{tour_id}` | Book tour |
| POST | `/api/set_user_reservation/reservation_status/{id}` · `verify_reservation/{id}` | Email confirmation page (body `{token}`) — see [tour reservation confirmation](FUNCTIONS_DOCS/shop/tour_reservation_verification.md) |
| GET/POST/PUT/DELETE | `/api/cart` | Cart CRUD |
| POST | `/api/cart/update_quantity/:item_id` | Update one cart item's quantity (400s with `{error, available}` if it exceeds live stock) |
| GET | `/api/get_sale_code/get_all_sale_code` | Sale codes (login + `sale_code › show`) |
| GET | `/api/get_sale_campaign/banners/{lang}` | Big-sale banners: running + starting within 7 days |
| GET | `/api/get_shiped_region/get_all_shiped_regions` | Shipping regions |
| GET | `/api/get_shiped_region/get_activ_region/:region_id` | One shipping region's `shiping_price`/`ship_min_price`/`free_shiping_price_after` |
| GET | `/api/partner_organization/my_status` | Current user's partner-org membership + discount percent, if any |

### Product lists: query budget

Every list endpoint (`get_local_products`, `get_products_for_index`, `get_local_saled_products`, …) goes through `ProductService::get_locale_product_use_locale()`. Since Dec 2026 it loads everything up front — options + warehouses + option images (`loadMissing`), all combinations (one `whereIn`), published reviews for the stars (one query, kept **off** the product model so reviewers' names / e-mails never reach the JSON) and the locale rows (`LocaleContentService::get_locale_content_use_locale()`, one `whereIn` for every content type). Result: **7 queries** per list instead of ~5 per product (≈320–490 with 63 products), same JSON. Don't add a per-product query inside that loop; eager-load it with the others. `get_current_products` (formerly the warehouse "add option" modal, now unused by the admin UI) reads titles directly (4 queries instead of ~490).

---

## Database Structure

### Product

Products have a global table and locale-specific data:

```
products (global)
├── id, url_title, subcategory_id, brand_id
├── us_product_id, ka_product_id → locale_products
├── product_options (size, color, barcode, stock via warehouse)
│   └── option_images
├── product_images (general gallery)
├── product_option_combinations (bundles)
├── product_feedbacks (reviews)
└── locale_products (title, description per lang)
```

![Product tables (colors)](DEMO_IMAGES/Shop/Product_colors_structure.svg)
![Product full structure](DEMO_IMAGES/Shop/Product_full_structure.svg)

**Google Merchant Center feed** — `app:generate-merchant-feed` (`app/Console/Commands/GenerateMerchantFeed.php`, scheduled daily + run at the end of `npm run build`, see `docs/CRON_SETUP.md`) writes `public/google-merchant-feed.xml` (gitignored, env-dependent — don't commit it) from every published product with a priced option, for free Google Shopping listings. It re-derives price/currency/availability the same way `SeoService::productMeta()` does for the product page's own `Offer` schema, but as a small, separate, duplicated block rather than a shared helper — same reasoning as everywhere else in this codebase that avoids cross-method schema helpers. Sets `identifier_exists: no` on every item (no manufacturer GTIN/MPN on file for this shop's small-batch/handmade goods) so Merchant Center doesn't silently disapprove entries for a missing required field instead.

### Orders

```
orders
├── id, user_id, adres_id (→ user_adreses)
├── status (pending → shipped → delivered)
├── payment, confirm, discount, shiping   # shiping = cost (website) or method (manual) — see FUNCTIONS_DOCS/shop/order_details_invoice.md
├── is_custom, delivery_price, payment_amount, warehouse_id
│   (created only by OrderPlacementService — FUNCTIONS_DOCS/shop/order_placement.md)
├── payment_gateway, tbc_pay_id, tbc_pay_status   # tbc + TBC's pay id / raw status — FUNCTIONS_DOCS/shop/online_payment.md
└── order_products (pivot)
    ├── product_id, product_option_id, quantity
    ├── item_price, total_price   # price snapshot at placement (sale price: option discount applied)
    ├── list_price, item_discount # regular price + option sale % at placement (NULL before 2026-11-09)
    ├── stock_warehouse_id        # where stock was taken (NULL = none), cleared on release
    ├── product_title, product_title_ka, option_name, currency, sale_type
    │                             # snapshot at placement — the line survives a deleted product / option
    │                             # (product_id / product_option_id → NULL). docs/BACKEND/DATA_DELETION.md
```

Order statuses: `pending` → `processing` → `shipped` → `delivered` / `cancelled`

Status change mail (`edit_order_status` → `OrderStatusNotification`) goes to the order's **buyer**: the ordering user for cart/online orders; for custom orders (`is_custom`, no `user_id`) the `custom_order_addresses` buyer email, falling back to `orders.email`. Nothing is sent if no buyer email exists. Saving the same status again sends nothing; skipped statuses are fine — the mail's progress bar shows every earlier step as done. See [order status mails](FUNCTIONS_DOCS/shop/order_status_mails.md).

The "new product" mail to subscribers waits until the product can be ordered (option with photo + price, stock or made-to-order): [new product mail](FUNCTIONS_DOCS/shop/new_product_mail.md).

![Order structure](DEMO_IMAGES/Shop/Order_structure.svg)
![Order full structure](DEMO_IMAGES/Shop/Order_full_structure.svg)

### Custom Orders

Manual orders created by staff (orders page, shop dashboard, Quick Sale) in the full-screen custom-order modal: product catalog with photos and barcode search, per-line custom price / %, order discount % ⇄ offer price, orders for an organization (name, ID code, partner organization). Buyer stored in `custom_order_addresses`. Full doc: [FUNCTIONS_DOCS/shop/custom_order_modal.md](FUNCTIONS_DOCS/shop/custom_order_modal.md).

### Shipping Regions — checkout shipping rules

```
shiped_regions
├── id, region
├── shiping_price            # flat shipping fee for this region
├── ship_min_price           # minimum order subtotal required to check out to this region (nullable)
└── free_shiping_price_after # subtotal at/above which shipping becomes free (nullable)
```

`Shiped_region` model, admin CRUD via `ShipedRegionController` (`/api/set_shiped_region/*`, permission subject `shipping_region`), public read via `/api/get_shiped_region/*`.

**Region rule, shared in `OrderService::region_shipping()`.** It's used by website checkout (`OrderController::resolve_shipping_cost()`, cart pages client-side) and by manual orders (`CustomOrderController::store()`, previewed live in `AddCustomOrderModal.vue`). It runs on a region and the products subtotal (before discount):

1. Subtotal below `ship_min_price` (if set) → **order is blocked**. `create_order()` returns a 400 before any stock reservation; `custom_order/store` returns a 422 before anything is written, and the modal disables the order with a "add X ₾ more, or choose self pickup" alert.
2. Otherwise, subtotal at/above `free_shiping_price_after` (if set) → shipping cost is `0`.
3. Otherwise → shipping cost is `shiping_price`.

Manual orders: the delivery-price field shows the automatic value. If the admin types a price, the form sends `delivery_price_manual: true` and that price is stored ("Use automatic" resets it). The minimum order still applies.

The client-submitted shipping figure sent with `POST /api/set_order/create_order` is never trusted for the charged amount — it's always recomputed from the order's own address/region and cart contents.

### Big sales

Date-ranged sale campaigns (`sale_campaigns` + `sale_campaign_groups`, `order_products.sale_campaign_id`). The customer gets `max(own option discount, running sale discount)`; every price flows through `ProductService::option_discount_percent()`. Full doc: [FUNCTIONS_DOCS/shop/sale_campaigns.md](FUNCTIONS_DOCS/shop/sale_campaigns.md).

### Sale Codes

```
sale_codes
├── code          # Discount code string
├── discount      # Percentage or fixed amount
└── one_time_code # Boolean — single use
```

### User Delivery Addresses

```
user_adreses
├── user_id, name (label, not a person's name)
├── region_id (→ shiped_regions), city, strit, number, floor, flat, entrance, zip_code
├── map          # optional Google Maps link/coordinates
└── is_default   # exactly one true per user; enforced by UserAdresesController
```

Full endpoint list and default-address behavior in [USER_PAGE.md](USER_PAGE.md#user-profile-addresses--favorites).

### Tours

```
tours (global)
├── id, url_title, min_price, category_id
├── tour_images
├── locale_tours (en, ka, ru — title, description, location, duration)
├── tour_prices (days, persons_min/max, price, per_person|per_group, transfer_price) — calculator rules
├── tour_seasons (from/to month+day, yearly) + tours.all_year / duration_* / start_weekdays / booking_lead_days — [schedule](FUNCTIONS_DOCS/shop/tour_schedule.md)
├── user_tours (guides, is_main = general guide) — [guides](FUNCTIONS_DOCS/shop/tour_guides.md)
├── tour_reservations (check_in, persons, days, tour_language, price_total/currency/details, guide_id = guide in charge, completed_at, commission_percent/amount/paid_at, contact, verificate / verified_at / verify_method, source / source_note / created_by / price_manual = [added by hand](FUNCTIONS_DOCS/shop/tour_manual_reservations.md) (phone / WhatsApp bookings; source NULL = website form), tour_title / tour_title_ka = snapshot — a deleted tour leaves its reservations with tour_id NULL, see [data deletion](BACKEND/DATA_DELETION.md))
│   └── tour_reservation_guide_changes (switch history)
│   └── tour_reservation_users (pivot → users)
└── user_tours (pivot → users, for booked tours)
```

![Tour structure](DEMO_IMAGES/Shop/Tour_structure.svg)

**Tour card** (`items/cards/TourCardComponent.vue`, tours list + "Other tours"): the photo sits in a fixed 4:3 frame (16:9 on phones) that it fills with `object-fit: cover`. The card's styles are `scoped`, so rules for the `<img>` inside `shop-img` need `:deep(img)` — before, `object-fit` never reached the image and tall / short photos left grey bands.

**Where tours are promoted** (only `published = 1` tours, all via `GET /api/get_tour/get_tours_for_index/{lang}`):
- Shop home (`MeinPage.vue`): the tours section sits right after products, before services, with a "See all tours" button to `/tours`. It hides when there are no tours.
- Guidebook (`climbing.ge`): `guide/items/shop_items_for_guide/ToursSliderComponent.vue` is a card slider of up to 9 tours. It's on the guidebook home, and with `:article="true"` ("Climb it with a local guide" wording) on mountaineering and outdoor / ice pages, placed directly under the comments (before Similar articles). On article pages the slider passes the article category as `?article_category=` and the API narrows the list by tour category (`TourController::ARTICLE_TOUR_CATEGORIES`: `outdoor` → Rock Climbing, `ice` (ice + mixed) → Ice Climbing, `mount_route` → Mountain Climbing); if that category has no published tours, all published tours are shown instead. The home page sends no category and gets all tours. Cards are plain `<a href>` links to the shop subdomain (locale-aware), not `window.open`, so crawlers follow them.
- SEO: `SeoService::tourMeta()` adds a schema.org `Offer` to the tour's `TouristTrip` JSON-LD. `min_price` is free text, so the Offer is emitted only when it holds both a number and a currency sign (`100$`, `200 ₾`). A bare `900` gets no Offer, so enter tour prices with a currency sign.

### Services

```
services (global)
├── id, url_title, published, us_service_id, ka_service_id
├── link_type, link_id, link_options   # "linked info" on the page — gear rental prices or the wall calculator
├── service_images
└── locale_services (1:many)
    └── locale, title, short_description, text
```

A service can show data from another system on its page (`link_type`): the **gear rental price list** of a rental warehouse, or the whole **climbing wall calculator** (same component as `/climbing_wall_colculator`) — see [FUNCTIONS_DOCS/shop/gear_rental.md](FUNCTIONS_DOCS/shop/gear_rental.md#shop-service-page).

![Services diagram](DEMO_IMAGES/Shop/Service_structure.svg)

### Warehouse & Stock

```
warehouses
└── warehouses_product_options (pivot)
    ├── warehouse_id
    ├── product_option_id
    └── quantity (stock count)
```

The `general = 1` warehouse is the canonical stock source used for product option and combination stock calculations.

Admin screens — the warehouse page (search, filters, sort, tiles, CSV, inline adding), the product's **Stock in warehouses** modal (set stock / add a delivery), starting stock on new options and *Add product → Options & stock*: [FUNCTIONS_DOCS/shop/warehouse_stock.md](FUNCTIONS_DOCS/shop/warehouse_stock.md).

![Warehouse structure](DEMO_IMAGES/Shop/Warehouse_barcode_structure.svg)

---

## Product Combinations

A **combination** is a bundle of two or more product options sold as a single purchasable variant with its own name, price, discount, and optional barcode. Combinations appear in the storefront variant selector alongside regular product options.

### Concept

A regular product has **options** (e.g. "Red M", "Blue L"). A combination bundles multiple options from any products into one variant:

```
Combination: "Rope + Harness Bundle"
  ├── links to: Product_option(id=5, product_id=10, name="60m Rope")   × 1
  └── links to: Product_option(id=8, product_id=14, name="Carabiner") × 10

Price:    ₾249   (overrides individual option prices)
Discount: 10%
Barcode:  GEO-BUNDLE-001
```

Each linked option has a **quantity per combination** (pivot `quantity`, default 1). Stock = how many whole combinations the scarcest option allows: `min(floor(stock ÷ quantity))` in the general warehouse. Selling N combinations takes `N × quantity` of each option from the warehouse (and a failed payment gives exactly that back). Details: `docs/FUNCTIONS_DOCS/shop/option_combinations.md`.

### Database Tables

```
product_option_combinations
├── id, product_id (FK products)
├── name, price, currency
├── discount (0–100), barcode (nullable)
└── created_at, updated_at

product_option_combination_items  (pivot)
├── combination_id → product_option_combinations
├── product_option_id → product_options
└── quantity (how many of this option one combination holds, default 1)

combinate_product_option_images
├── id, combination_id
├── image (filename in product_option_img/)
└── title (alt text)
```

### Stock Calculation

```php
// ProductService::get_combination_stock_quantity()
// stock = whole combinations the scarcest linked option allows in the general warehouse
foreach ($combo->options as $option) {
    $general = $option->warehouse->where('general', 1)->first();
    $qty = intdiv(max(0, $general ? (int)($general->pivot->quantity ?? 0) : 0), ProductOptionCombination::per_unit($option));
    if ($qty < $min) $min = $qty;
}
```

If a linked option has no general warehouse entry its stock is treated as 0, making the whole combination out of stock.

### API Endpoints

All under `/api/set_product_combination/`, require `auth:sanctum + banned`.

| Method | URI | Description | Permission |
|---|---|---|---|
| GET | `/get_combinations/{product_id}` | List combinations for a product | `product_option › show` |
| GET | `/get_editing_combination/{id}` | Get one combination for editing | `product_option › show` |
| GET | `/search_products?query=…` | Search products (for option selection) | `product_option › show` |
| GET | `/get_product_options/{product_id}` | Get linkable options | `product_option › show` |
| POST | `/add_combination` | Create combination | `product_option › add` |
| POST | `/edit_combination/{id}` | Update combination | `product_option › edit` |
| DELETE | `/del_combination/{id}` | Delete combination + images | `product_option › del` |
| DELETE | `/del_combination_image/{image_id}` | Delete one combination image | `product_option › edit` |

**Controller:** `App\Http\Controllers\Api\User\Admin\Shop\ProductCombinationController`

**`add_combination` / `edit_combination` request** (multipart/form-data):

```
product_id   int       (add only)
data         JSON string  { name, price, currency, discount, barcode, option_ids: [5, 8] }
images[]     file uploads (optional)
```

Images are stored in `public/images/product_option_img/`.

### ProductService Integration

`ProductService::get_combination_options($product_id)` returns entries shaped identically to regular option entries, appended to the options array when building the product detail page. The only addition is:

```php
'is_combination'          => true,
'combination_option_ids'  => [5, 8],
```

### Frontend Display

The `ProductPage.vue` variant selector receives combinations mixed into `product_options`. The `is_combination: true` flag signals the frontend to:
- Display the variant as a single selectable item (no sub-options).
- Show a bundle label or icon.
- Use combination images instead of individual option images.
- Add a `combination_id` cart item instead of a regular `product_option_id`.

### Permissions Required

| Subject | Action | Used For |
|---|---|---|
| `product_option` | `show` | List / view combinations |
| `product_option` | `add` | Create combination |
| `product_option` | `edit` | Edit combination or delete an image |
| `product_option` | `del` | Delete combination |

---

## Payment

**Gateway:** TBC Pay (the only one): shop orders, donations and training-app web checkout.

Payment flow:
1. Checkout → `POST /api/payment/shop/initiate/{order_id}`
2. Redirect to TBC's payment page
3. TBC POSTs the result to `/api/payment/shop/callback`; the return page `/payment/success` also re-checks the status
4. The order becomes `paid` and the seller is notified

Setup and `.env` (`TBC_PAY_*`): [TBC_PAYMENT_SETUP.md](TBC_PAYMENT_SETUP.md). How it behaves: [FUNCTIONS_DOCS/shop/online_payment.md](FUNCTIONS_DOCS/shop/online_payment.md).

---

## Admin Panel

Shop content managed at `user.climbing.ge` under the **Shop** section.

| Admin Section | Manages |
|---|---|
| **Products** | Full product CRUD + images + options |
| **Categories** | Product category tree |
| **Brands** | Brand list |
| **Orders** | View and update order status |
| **Custom Orders** | Manually created orders |
| **Tours** | Guided tour listings + images |
| **Tour Categories** | Tour taxonomy |
| **Reservations** | Tour booking management, in the Shop dashboard menu: a [dashboard](FUNCTIONS_DOCS/shop/tour_reservations_dashboard.md) (stats, calendar, month chart, top tours) above the table. Every reservation is confirmed from an emailed link; rows grey = cancelled / no-show / expired, red = not confirmed, blue = with another guide, yellow = confirmed, green = finished but fee unpaid, plain = finished ([details](FUNCTIONS_DOCS/shop/tour_reservation_verification.md)) |
| **Services** | Service listings |
| **Warehouses** | Stock/inventory tracking |
| **Gear rental** | Shop dashboard menu: rental warehouses (separate from the shop warehouses), gear with prices per rental period and stock, rentals with renter + ID card photo, return / overdue ([details](FUNCTIONS_DOCS/shop/gear_rental.md)) |
| **Sale Codes** | Discount code generation |
| **Big sales** | Products & categories → Big sales tab: date-ranged sale campaigns with discount groups, shop banner, "sale is coming" mail ([details](FUNCTIONS_DOCS/shop/sale_campaigns.md)) |
| **Shipping Regions** | Shipping zone prices |
| **Today** | Shop dashboard menu: orders to pack, rentals overdue / due / starting, trips today, low stock — per permission ([details](FUNCTIONS_DOCS/shop/today_page.md)) |
| **Pick list / Stock alerts** | Pick list (All orders page → "Pick list" tab, `?section=pick`; `/pick_list` redirects): open orders to pack with barcode check + Packed. Stock alerts (Warehouses page → "Stock alerts" tab, low-stock badge on the Warehouses menu entry): variants at / below their minimum stock and variants buyers wait for ([details](FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md)) |
| **Trip tools** | Tour guide menu: trip sheet, guest requests, guide days off, fee statement, tour reviews ([details](FUNCTIONS_DOCS/shop/tour_trip_tools.md)) |

Delivery periods (min/max business days) and the climbing wall calculator's prices are not in the Shop section. They're under **Site Options → Coefficients**, see [COEFFICIENTS.md](COEFFICIENTS.md).

All admin tables use the `tabsComponent` pattern. See [FRONTEND/USER_PANEL_TABLE.md](FRONTEND/USER_PANEL_TABLE.md).

---

## Barcode Scan System

Product options support a barcode field that enables physical scanner devices to be used in the warehouse and when creating custom orders.

### How It Works

Each product option can have a unique barcode (EAN, QR, or any string). Barcode scanners behave like keyboards — they type the code and press Enter — so all scan inputs work with any USB/Bluetooth scanner out of the box.

### Setting a Barcode on a Product Option

In the admin panel: **Shop → Products → (product) → Options → Add / Edit option**

A **Barcode** text field is shown below the Discount field. Type or scan the code directly into the field and save.

- The barcode is stored in `product_options.barcode` (nullable, unique).
- If left empty, the option simply has no barcode and cannot be targeted by the scan endpoints.

### Warehouse Scan

In the admin panel: **Shop → Warehouses → (warehouse)**

Click **"Scan Barcode"** to open the scan panel. It contains:
- A barcode input (auto-focused) — scan or type, then press Enter or click **Add**
- A quantity field (default 1)
- Inline success / error feedback

**Behaviour:**
- If the barcode matches a known product option → the option is added to the warehouse (or its quantity incremented) and the list refreshes automatically.
- If the barcode is unknown → an error message is shown inline. The input stays focused for the next scan.
- The manual **"Add Product Option"** dropdown is still available alongside the scanner.

**API endpoint:**
```
POST /api/set_warehouse/scan_barcode/{warehouse_id}
Body: { barcode: string, quantity?: number }
Returns: { success, product_option, message }
Errors: 404 if barcode not found, 422 if barcode missing
Permission: warehouse › edit
```

### Custom Order Scan

In the admin panel: **Shop → Custom Orders → Add Custom Order**

Click **"Scan Barcode"** (above the product list) to open the scan panel. Scanning a barcode immediately appends the product option to the order's product list with quantity 1 and the correct stock information pre-filled.

- The scanned item appears as a fully populated row (product, option, max quantity from warehouse stock).
- The row can be edited manually after scanning (change quantity, remove item).
- If the barcode is unknown → an error is shown inline and the input stays focused.
- Manual **"Add Product"** dropdowns remain available alongside the scanner.

**API endpoint:**
```
GET /api/set_product/set_product_option/find_by_barcode/{barcode}
Returns: { option, product, quantity (total warehouse stock), image }
Errors: 404 if barcode not found
Permission: product_option › show
```

### Database

```
product_options
└── barcode  (string, nullable, unique)  -- added by migration 2026_06_23_174849
```

---

## Known Issues

None open. (September 2026: `get_product_feedbacks` exposed reviewers' full user rows. It is fixed: `ProductFeedbackController` loads only `id, name, surname, image`.)

---

[Go back](../README.md)
