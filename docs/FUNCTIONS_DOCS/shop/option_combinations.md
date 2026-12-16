# Option combinations (sold as variants)

Admin: product → options page → **Combinations**. A combination belongs to one product (`product_option_combinations.product_id`) and is made of product options — of that product **or of other products** (bundle / set): `product_option_combination_items`. It has its own name, price, discount, barcode and images (`combinate_product_option_images`).

**Quantity per component** (`product_option_combination_items.quantity`, default 1, since Dec 16 2026): how many of that option one combination holds — e.g. option A ×2 + option B ×10. In the admin modal each selected option tag has a ×N input; the save payload sends `items: [{id, quantity}]` (plain `option_ids` from older clients = 1 each). The admin table shows `name ×N` for N > 1, and order mails list parts as `name ×N`. Model helper: `ProductOptionCombination::per_unit($option)` (pivot quantity, at least 1).

**Short component:** if an option has fewer in stock than one combination needs (×10, 9 in stock), the combination counts 0 sets and is **out of stock** everywhere: product page ("sold out"), cart, quote and checkout (`out_of_stock`). The only exception is a made-to-order product, as with any other stock. In the admin, the option list shows each option's general-warehouse stock, and a selected option tag turns red with "Out of stock" while its stock is below its ×N (it updates as you type). Combination table badges are red too (`selected_options[].stock`, `is_short` from `get_combinations` / `get_editing_combination`).

## In the shop

- **Listing:** a product is listed when it has options **or** combinations (`ProductService::get_locale_product_use_locale`). Before Nov 24 2026 a product made only of combinations was left out of every list, and its page crashed (`min()` of no prices).
- **Prices:** min / max / sale price over options and combinations together. The sale list (`get_local_saled_products`) also finds discounted combinations.
- **Variant id:** a combination appears among the product's options with id **`c<id>`** (`ProductService::COMBINATION_PREFIX`, `combination_key()`, `parse_variant_id()`), so it never collides with a `product_options` id. The product page, cart and checkout treat it like any option. Back-in-stock alerts are hidden for combinations (they exist per option only).
- **Stock:** whole combinations the scarcest component allows in the general warehouse: `min(floor(component stock ÷ component quantity))` (`get_combination_stock_quantity`, `..._for_warehouse`). A ×2 + B ×10 with stock A 7, B 35 → 3. Out of stock unless the product is made to order (`is_combination_out_of_stock`).

## Warehouse page

`/user/warehouse/<id>` (`warehouseOptionsComponent.vue`) shows option stock also as combinations:
- **Under each option's quantity:** one line per combination the option is in: `= 1 × Bundle (10 per set)`, i.e. `floor(quantity ÷ per set)`. It is red at 0 sets and follows the quantity input as you type.
- **"Combinations" table** (below the options): every combination with at least one part in this warehouse. Each part shows `in stock / per set = sets`, red when it can't fill one set. **Sets available** = the smallest of these, or "Out of stock".
- Data: `GET /api/get_warehouse/get_warehouse_combinations/{id}` (`WarehouseController::get_warehouse_combinations`, permission `warehouse.show`) → `combinations: [{id, name, product_name, sets, parts: [{option_id, option_name, product_name, per_set, stock, sets}]}]`. Stock is this warehouse's, so a part not stored here counts 0.

## Cart and orders

| Where | What |
|---|---|
| `carts` | `option_id` OR `combination_id` (cascade on combination delete). `PUT /api/cart/c<id>` with `modification_id: "c<id>"`; `GET /api/cart` returns the row with `option.id = "c<id>"`, its price and stock. |
| checkout payload | cart lines as they are (`option.id = "c<id>"`); `normalise_items()` turns them into `combination_id` lines |
| quote | combination line: own price + discount, stock = scarcest component, `option_id: "c<id>"`, `is_combination` |
| `place()` | price from the combination; stock: **each component's quantity × ordered units** from the order's warehouse (A ×2 + B ×10, 3 ordered → 6 A + 30 B) (made-to-order product + component without stock → produced on demand, nothing taken); all or nothing (transaction) |
| `order_products` | `product_option_id = null`, `combination_id`, `combination_options` = what was taken: `[{id, qty}]` (qty per combination). Lines from before Dec 16 2026 hold bare ids (= 1 each) |
| `release_stock()` | gives back exactly `combination_options` — `line quantity × qty` per component — even if the combination was edited or deleted since; reads both formats |
| order views / invoice | `OrderService::line_items` → `option_name` = combination name, `is_combination` |

Errors: unknown / empty combination → `option_not_found`; combination of another product → `option_product_mismatch`; a component short → `out_of_stock`.

Not included: the Google merchant feed, sitemap and manual (admin / sale point) orders still work with single options only.

Tests: `tests/Feature/Orders/OptionCombinationTest.php`.
