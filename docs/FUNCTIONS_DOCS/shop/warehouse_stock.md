# Warehouse stock screens

Stock lives in `warehouses_product_options` (option × warehouse → quantity; no row = 0, saving 0 removes the row). The **general** warehouse is the online shop's stock (what the product page and checkout count). Code: `App\Services\WarehouseStockService`, `WarehouseController` (stock section).

## Warehouse page (Admin → Warehouses → a warehouse, `warehouseOptionsComponent.vue`)

One request: `GET get_warehouse/stock_overview/{id}` (`warehouse › show`) → flat rows with the real product title (EN, KA fallback), option, barcode, price / sale price, photo, quantity, minimum + `is_low` (`product_options.min_quantity`, else `shop.low_stock_default`), value, last stock change, stock in the other warehouses, brand / category / subcategory, draft flag. `?missing=1` adds every option **not** in this warehouse (`in_warehouse: false`).

- **Tiles:** options shown, units, stock value (under the current filters); **Low stock** and **Zero stock** tiles are filter buttons.
- **Filters:** search (product EN/KA title, option, barcode, `#id`, brand, category — every word must match), stock (all / in stock / low / zero / *not in this warehouse yet*), category, brand (with counts), sort (product A–Z, least / most stock, highest value, recently changed). Kept in the URL (`?q=&stock=&cat=&brand=&sort=`), so a filtered view can be bookmarked.
- **Views:** list, or grouped by product (product header: brand · category, units, value, link to the product's options page). Choice remembered (`localStorage.wh_view`). 50 products / 200 rows at a time, *Show N more*.
- **Quantity:** − / + / typing; saved ~0.7 s after the last click (`set_warehouse/edit_product_option_quantity`), spinner → ✓. Going to 0 asks first ("removes it from this warehouse"); cancelling reloads the real stock.
- **Add to this warehouse:** *Add product option* switches to the *Not in this warehouse yet* filter: search, type a quantity, **Add** / Enter (`add_product_option_to_warehouse`). This replaced the old product → option select modal.
- Move to another warehouse (existing migrate modal), remove, barcode scanner (each scan adds the quantity), **Export CSV** of the shown rows (Excel-friendly: BOM, `;`).
- Row marks: amber edge = low, red edge = 0. Combinations table below, following the quantities on the page.
- Edit controls need `warehouse › edit`; without it the page is read-only. The old "Make task" button (an alert "coming soon") was removed.

## Product options page → "Stock in warehouses"

`ProductStockModalComponent.vue` on the product options page (and the product edit form's *Options & stock* tab):

- Options (photo, name, barcode) × every warehouse (general first, marked *Online shop*), row and column totals. Opened from the **Stock in warehouses** button, or from an option's **Stock** cell (that row highlighted + focused).
- **Set stock**: type the current counts; changed cells turn green with "was N".
- **Add a delivery**: type what arrived (minus to take away); each cell shows "N → result". Server adds to the live value, so two people receiving at once don't overwrite each other.
- *Save N changes* → `POST set_warehouse/product_stock/{product_id}` `{mode: set|add, changes: [{option_id, warehouse_id, quantity, was}]}` (`warehouse › edit`): only this product's options and existing warehouses, whole numbers, 0…1 000 000 for *set*; one transaction; returns the fresh matrix. Closing with unsaved changes asks first.
- Made-to-order / donation / custom-production products show a note: they can be ordered without stock.
- `GET get_warehouse/product_stock/{product_id}` (`warehouse › show`) reads the matrix.
- The options table has a **Stock** column (total, per warehouse below; red when 0) — `get_product_options_for_editing` now loads `warehouse:id,name,general` with the pivot quantity.
- **Add option** modal: optional **starting stock** (quantity + warehouse, general preselected), saved right after the option (`add_option` now returns `{id}`). Shown only with `warehouse › edit`.

## Stock changed meanwhile

Every stock change locks the row (`WarehouseStockService::set_quantity`, `add_quantity`, `move`, `save_product_stock`). "Set" screens also send `was`, the number the user saw. If an order changed it meanwhile the answer is `409`, nothing is saved, and the page loads the new numbers. Adding, scanning and moving take whole numbers from 1 (else `422`).

## Add product → options & stock

The add form has the *Options & stock* tab too. Options need a saved product, so the tab explains that and offers **Save and add options** (same as the top button). `add_product` now returns `{id}`; the form replaces itself with `productEdit/{id}?tab=4`: the edit page opens on *Options & stock* with "Product saved. Now add its options…". *Back* from there returns to the list. Validation errors jump back to tab 1.

The "new product" mail still waits until an option with photo + price and stock exist ([new_product_mail.md](new_product_mail.md)); the options tab shows what is missing.

## Tests

`tests/Feature/Orders/WarehouseStockTest.php`: overview + missing rows, set / add / 0 removes, refused input and plain users, `add_option` and `add_product` return ids.
