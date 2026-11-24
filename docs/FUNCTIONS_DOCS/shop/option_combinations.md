# Option combinations (sold as variants)

Admin: product → options page → **Combinations**. A combination belongs to one product (`product_option_combinations.product_id`) and is made of product options — of that product **or of other products** (bundle / set): `product_option_combination_items`. It has its own name, price, discount, barcode and images (`combinate_product_option_images`).

## In the shop

- **Listing:** a product is listed when it has options **or** combinations (`ProductService::get_locale_product_use_locale`). Before Nov 24 2026 a product made only of combinations was left out of every list, and its page crashed (`min()` of no prices).
- **Prices:** min / max / sale price over options and combinations together. The sale list (`get_local_saled_products`) also finds discounted combinations.
- **Variant id:** a combination appears among the product's options with id **`c<id>`** (`ProductService::COMBINATION_PREFIX`, `combination_key()`, `parse_variant_id()`), so it never collides with a `product_options` id. The product page, cart and checkout treat it like any option. Back-in-stock alerts are hidden for combinations (they exist per option only).
- **Stock:** the scarcest component in the general warehouse (`get_combination_stock_quantity`). Out of stock unless the product is made to order (`is_combination_out_of_stock`).

## Cart and orders

| Where | What |
|---|---|
| `carts` | `option_id` OR `combination_id` (cascade on combination delete). `PUT /api/cart/c<id>` with `modification_id: "c<id>"`; `GET /api/cart` returns the row with `option.id = "c<id>"`, its price and stock. |
| checkout payload | cart lines as they are (`option.id = "c<id>"`); `normalise_items()` turns them into `combination_id` lines |
| quote | combination line: own price + discount, stock = scarcest component, `option_id: "c<id>"`, `is_combination` |
| `place()` | price from the combination; stock: **one of each component per unit** from the order's warehouse (made-to-order product + component without stock → produced on demand, nothing taken); all or nothing (transaction) |
| `order_products` | `product_option_id = null`, `combination_id`, `combination_options` = component ids whose stock was taken |
| `release_stock()` | gives back exactly `combination_options` (even if the combination was edited or deleted since) |
| order views / invoice | `OrderService::line_items` → `option_name` = combination name, `is_combination` |

Errors: unknown / empty combination → `option_not_found`; combination of another product → `option_product_mismatch`; a component short → `out_of_stock`.

Not included: the Google merchant feed, sitemap and manual (admin / sale point) orders still work with single options only.

Tests: `tests/Feature/Orders/OptionCombinationTest.php`.
