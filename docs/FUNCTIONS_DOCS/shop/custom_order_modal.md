# Custom-order modal (staff order creation)

`resources/js/components/user/items/modal/orders/AddCustomOrderModal.vue` + `assets/OrderProductPicker.vue`. Opened from the Orders page, the shop dashboard's recent orders and **Quick Sale**. Saves through `POST custom_order/store` → `OrderPlacementService::place_manual()` ([order_placement.md](order_placement.md)). Permission: `order › add` or `warehouse › sell_own`.

## Layout

Full screen (`StackModal size="fullscreen"`). On ≥ 992 px two panes that scroll on their own; below that they stack.

| Left: catalog | Right: the order |
|---|---|
| Search, category chips, "in stock only", product cards → option tiles | Products in the order, Buyer (person / organization), Delivery & payment, Price |

Footer: problems counter, item count, grand total (struck pre-discount total when discounted), invoice language + **Export invoice**, **Create order** (also `Ctrl/⌘ + Enter`), Cancel. After saving: order number, charged total, linked accounts, **Create another order**.

## Picking products

- `GET custom_order/get_products`: every published product with **all** its options, stock = the seller's warehouse (0 when not stocked there). A sale-point seller (`warehouse › sell_own` without `order › add`) only gets products their warehouse carries; donation products only when stocked. Per product: `title`, `ka_title`, `image` (first option photo), `category {id, us_name, ka_name}`, `sale_type`. Per option: `price` (sale price, what is charged), `list_price`, `discount`, `quantity` (stock in that warehouse), `barcode`, `image`. Reloaded every time the modal opens (fresh stock). One query set; no per-product queries.
- Search matches product titles (EN + KA), category, option names and barcodes; every word must match. The search box is focused on open, so a barcode scanner types straight into it: **Enter** with an exact barcode adds that option; with one match it opens / adds it; an unknown code with no matches asks `find_by_barcode` (options not in the list).
- Product card: photo, title, price range, stock total, option count, "×N" already in the order, the best sale %. A one-option product is added on click; otherwise its option tiles open (photo, name, sale + struck regular price, stock, barcode, "×N" in order). Clicking a tile adds 1; clicking again adds another. `Esc` goes back / clears the search.

## Out-of-stock options

Out-of-stock options can be picked like any other (red "Out of stock" label). The modal always sends `allow_out_of_stock: true`; `place()` then takes stock line by line as usual, and a line without enough stock (or with no stock row in that warehouse) is **sold without reserving anything** (`order_products.stock_warehouse_id` NULL, so `release_stock()` gives nothing back). Lines that have stock still take it; a combination is taken whole or not at all. Qty is never capped. A line over stock is highlighted with "Only N in stock — sold without reserving stock", the cart header counts them, and after saving the response's `without_stock` list is shown. The older `create_production_task` (skip stock for the whole order) still works for API callers.
- Adding an option already in the order adds 1 to that line (the line flashes).

## Order lines

Each line: photo, product, the option as a button (opens a strip of the product's options with photos, price and stock to switch), stock, qty stepper (capped by stock across all lines of that option), **unit price**, **% off the regular price**, line total.

- **Add another option** (copy icon): inserts a copy of the product right below with the option strip open — the quick way to add several sizes / colours. Picking an option that's already in the order merges the two lines.
- **Unit price ⇄ %**: typing a price shows the % off the regular (list) price; typing a % sets the price. A price different from the normal sale price is a *custom price* (highlighted, "Reset" goes back). Sent as `order_product_list.*.unit_price`; the same option can't be on two lines at different prices (`duplicate_line_price`).
- Server (`OrderPlacementService::apply_staff_price`, manual orders only — website checkout ignores `unit_price`): `item_price` = the custom price, `item_discount` = % off `list_price` (so the order / invoice still show "was X, −Y%"), `sale_campaign_id` = null. A price equal to the sale price changes nothing.

## Order discount and offer price

In the Price card, two linked fields:

| Typed | Sent | Server |
|---|---|---|
| nothing | — | partner discount (picked partner organization, else buyer's contact / linked account) |
| **Discount %** (or −5 … −25 % chips) | `discount_percent` | that % replaces the partner one (0–100, `invalid_discount`) |
| **Offer price** (products total after discount) / **Round down** | `offer_total` | `% = (subtotal − offer) / subtotal × 100`, kept with 6 decimals so the products total is exactly the offer; refused above the subtotal (`invalid_offer`) |

Typing a % shows the resulting offer price and vice versa. In offer mode the offer stays fixed and the % is recalculated when lines change. Delivery is added on top of either. `orders.discount` (string) keeps the precise %; `OrderService::totals()` returns `discount_percent` rounded to 2 decimals for display. The preview invoice (`custom_order/export_invoice_pdf`) applies the same line prices, discount / offer and delivery (region rule or typed price).

## Order for an organization (company)

Buyer card toggle **Person / Organization**. For any company (an LLC etc.) — not only partner organizations. Organization mode asks for the company's details: **name** (required), **identification code**, **legal address**, **bank account (IBAN)**, and optionally a **partner organization** link (`GET custom_order/get_organizations` → id, name, discount; its discount then applies unless a staff discount / offer is set; with a partner picked, an empty name takes the partner's). Name / surname / e-mail / phone become the **contact person**.

**Returning companies:** typing in the name or ID code searches earlier orders (`GET custom_order/search_organizations?q=`, ≥ 2 chars, newest order per ID code / name, 8 max) and lists them as "Ordered before"; picking one fills the company fields and the contact person where still empty.

Sent as `is_organization`, `organization_name`, `organization_code`, `organization_address`, `organization_bank_account`, `partner_organization_id` (all ignored when `is_organization` is off). Stored on `custom_order_addresses` (same column names; `partner_organization_id` FK `nullOnDelete`, so the company's own data stays). Shown in the order's delivery card (`OrderDeliveryCard.vue`, `OrderService::delivery()['organization' …]`) and on both invoices ("Billed to": company, ID code, legal address, bank account, contact person).

## Tests

`tests/Feature/Orders/ManualOrderTest.php` — staff pricing, offer price, out-of-stock lines, out-of-stock options in the catalog, organization orders + company search, preview invoice.
