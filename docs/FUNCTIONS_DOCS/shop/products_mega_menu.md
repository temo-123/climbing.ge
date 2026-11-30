# Shop header "Products" mega menu

The **Products** item in the shop header (`items/navbars/NavbarComponent.vue`) opens
`items/navbars/ProductsMegaMenuComponent.vue` — every category with all its
subcategories in one view. Replaced (Nov 2026) the small Bootstrap dropdown that only
listed English category names, without subcategories.

## Data

`GET /api/get_product/get_product_category/get_category_menu` (public,
`ProductCategoryController::get_category_menu`):

```json
{ "total": 33,
  "categories": [
    { "id": 1, "us_name": "…", "ka_name": "…", "count": 7, "image": "<option image file|null>",
      "subcategories": [ { "id": 5, "us_name": "…", "ka_name": "…", "count": 6 } ] } ] }
```

- Counts use the catalog's product set: `published = 1`, `withoutDonations()`, grouped by
  `subcategory_id` (a product with no subcategory is in no category — same as the catalog filter).
- `image` = main photo (cheapest option first, like `Product::photo_urls()`) of the category's
  newest product; served from `/public/images/product_option_img/`.
- Only names, counts and a file name — nothing user-related.

## Design

**Desktop (≥ 1200px)** — full-width panel fixed under the header (`.cg-nav` has
`backdrop-filter`, so it is the containing block), up to the full viewport height, scrolls
inside; a dimmed backdrop under it (wheel / touch scrolling on the backdrop is blocked).

- Left rail (sticky): quick links with icon, hint and count — All products (`total`), Sale
  and Outlet (only when non-empty; counts come from the navbar), Climbing wall calculator.
- Right: heading "Shop by category", a **find a category** field (shown with > 4
  categories; searches English and Georgian names, highlights the match; a category match
  keeps all its subcategories, otherwise only matching subcategories are shown) and ×.
- Category cards in CSS columns (masonry): cover photo, name, "N products", then every
  subcategory with its count and a "View all →" link.

**Phone / tablet** — inside the burger menu: quick links as a 2-column tile grid, the
search field, then categories as an accordion (chevron unfolds the subcategories; the
current category starts unfolded; all unfold while searching).

## Rules

- Empty categories and subcategories (count 0) are hidden, so every link opens a non-empty
  catalog. A lone subcategory named like its category isn't listed.
- Categories are sorted alphabetically in the current language; names are Georgian on `/ka`.
- Links: category → `catalog?category_id=`, subcategory → `catalog?subcategory_id=`.
  The current one is highlighted (a subcategory also marks its category).
- Closes on: link click (also when it's the current page), route change, Esc, click outside
  / on the backdrop, the toggle again. Esc in the search field clears it first.
- Skeleton cards while loading; `prefers-reduced-motion` turns off the animations.
- Texts: `shop.mega_menu.*` in `en.json` / `ka.json`.
