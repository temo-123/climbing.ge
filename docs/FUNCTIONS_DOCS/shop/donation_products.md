# Donation products

Products with `sale_type = donation` (admin product form → sale type "Donation").

## Where they're listed — only their own block

Donation products are **never** in the shop's product lists: `Product::scopeWithoutDonations()` is applied to `get_products_for_index` (shop home grid), `get_local_products` (catalog + every category / subcategory / brand filter), `get_local_saled_products` (Sale page + navbar sale link) and `get_similar_product`. They're shown only through `GET get_product/get_donation_products/{lang}` in `ProductsSliderComponent` (`guide/items/shop_items_for_guide/`), which is on the guidebook home **and** the shop home (`shop/pages/MeinPage.vue`, between the products grid and the tours). Shop search (`POST shop/search`) still finds them by name. On the shop, the slider's cards (`go_to_service`) navigate inside the shop SPA (locale kept) instead of opening a new tab.

## Stock and delivery — like "produced by order"

`ProductService::MADE_TO_ORDER_SALE_TYPES = ['produced_by_order', 'donation']` (`is_made_to_order()`; frontend `services/shop/saleTypes.js`). When the general warehouse has **none** of the option, the product is still orderable: no stock cap in the cart, nothing taken from stock at checkout (the team makes it after the order), the made-to-order delivery time (`delivery_produced_by_order_*` coefficients), the "made to order" badge on the product page and checkout. When the warehouse **has** stock it's sold from stock with the normal delivery time — same as produced_by_order. Also in `NEVER_OUT_OF_STOCK_SALE_TYPES`.

## Look — one style everywhere

Shared in `resources/sass/components/_donation.scss`: tokens `--cg-donate` (hold yellow `#ffc233`, the bolter's drill and harness), `--cg-donate-dark` (text / icons, 4.6:1 on the soft band), `--cg-donate-soft`, `--cg-donate-line`; classes `.cg-donate-badge` (yellow pill: bolt sign + "Donation"), `.cg-donate-panel` (soft band with a yellow left edge), `.cg-donate-ink`. The **bolt sign** is `<cg-bolt-icon>` (`global_components/icons/BoltHangerIcon.vue`, registered in `boot/core.js`): a hanger plate with the bolt head and the carabiner hole, line icon in `currentColor`, 1em.

| Where | What |
|---|---|
| Cart (`cartPageComponent`) | donation rows: soft band + yellow left edge, yellow ring on the photo, badge + "helps bolt new routes" line |
| Checkout review (`orderDeclorationPage`) | same band + badge; the quote line has `is_donation` |
| Shop product page (`ProductPage`) | badge above the title; under the price a panel with the animated bolter (`<cg-scene name="bolter">`, `public/images/scenes/bolter.svg`: drill buzz, rock dust, leaning on the rope; still with reduced motion) + what the money does |
| Guidebook home + shop home, donation slider (`ProductsSliderComponent` → `shop_items_for_guide/cards/CatalogItemComponent`) | yellow top edge and frame, soft info area, bolt badge instead of the green one, "every purchase helps bolt new routes", **Support** button; never shown "out of stock"; the section's ⚠ bar icon is the bolt sign |

## Donation details after checkout

`DonationInfoCard.vue` (`user/items/modal/orders/assets/`) on the order-placed page (cash), the payment-success page (online) and the buyer's order details. If the order has a donation product and no details yet, the form opens once by itself (per order, per browser session); it can be skipped and filled / edited later from My purchases. All fields optional:

| Field | |
|---|---|
| `is_anonymous` | don't name the donor publicly (clears `display_name`) |
| `display_name` | ≤ 100 — name for the supporters list / thank-you posts |
| `dedication` | ≤ 255 — "in memory of …", "for the … crag" |
| `message` | ≤ 1000 — note to the team |
| `wants_receipt` | donation receipt by e-mail (sent by the team; no automatic mail yet) |

Table `order_donation_infos` (one row per order, `order_id` unique, cascade on order delete), model `App\Models\Shop\OrderDonationInfo`, `Order::donation_info()`.

API (`auth:sanctum` + `banned`, `routes/api/admin/set_shop_routes.php`, `OrderDonationController`):
- `GET get_order/my_donation_info/{order_id}` → `{ has_donation, info }` — own order only (else 404)
- `POST set_order/donation_info/{order_id}` → `{ success, info }` — own order; `422 { code: "no_donation" }` when the order has no donation product
- `GET get_order/get_donation_infos` — `order.show`: every order with donation products (with or without details)

## Admin

- **Orders → Donations** tab: order, buyer, donation products × qty, donation total, details filled, name / anonymous, dedication, message, receipt, status, date, eye → order details.
- **Order details modal:** "Donation details" table when the order has donation products (`get_order_detals` → `has_donation`, `donation_info`; the buyer's own detail view gets them too).

Tests: `tests/Feature/DonationProductOrderTest.php`.
