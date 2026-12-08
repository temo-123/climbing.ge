# Data deletion: what goes with what

Deleting one row must remove **exactly** the rows that cannot exist without it, and
nothing else. Company records are never deleted by deleting something else. Image
files of everything removed are deleted too, otherwise `public/images/` keeps growing.

Introduced December 2026 (`database/migrations/2026_12_02_150000_fix_delete_rules_and_keep_company_records.php`,
`app/Services/DeletionService.php`, tests `tests/Feature/DataDeletionTest.php`).

## The three rules

| Rule | When | DB delete rule | Examples |
|---|---|---|---|
| **Goes with the parent** | the child has no meaning alone | `CASCADE` | options of a product; sectors of a crag → routes → reviews/ascents; comments of an article; subcategories of a product category; pivot rows |
| **Stays, link cleared** | the child only *points at* the parent (a category, brand, author) | `SET NULL` | products of a brand / subcategory; tech tips of a tech-tip category; tours of a tour category; blog posts of a deleted user |
| **Company record — never deleted by something else** | money, orders, bookings | `SET NULL` + snapshot, or `RESTRICT` | order lines of a product / option; reservations of a tour; orders, donations, training payments of a deleted user; addresses used by orders |

A company record is only deleted by deleting **that record** on purpose (e.g. an admin
deletes a reservation or a donation).

## Per entity

### Shop

| Delete | Removed with it | Kept |
|---|---|---|
| Product | options (+ option images, stock rows, cart rows, combination items), gallery images (`product_img/`), combination images, feedbacks, favorites, `user_products` links, training links | **order lines** — `product_id` / `product_option_id` → NULL, the line keeps `product_title`, `product_title_ka`, `option_name`, `currency`, `sale_type`, prices |
| Option | its images, stock rows, cart rows, stock notifications, combination items | the product, the other options, **order lines** (as above) |
| Combination | its images, its items, cart rows | order lines (`combination_id` → NULL, already before) |
| Brand | its en/ka text rows | products (`brand_id` → NULL) |
| Subcategory | — | products (`subcategory_id` → NULL, shown in "all", can be filed again) |
| Category | its subcategories | products (their `subcategory_id` → NULL) |
| Warehouse | empty stock rows, seller links | orders (`warehouse_id` → NULL). **Refused (422) while it still holds stock** |
| Tour | images, prices, seasons, guide links, gear links (`tour_gear_relations`) | the shared gear items (`tour_gears`); **reservations** — `tour_id` → NULL, they keep `tour_title` / `tour_title_ka`; lists and modals show "(tour deleted)" |
| Tour category | — | tours (`category_id` → NULL) |
| Tour gear item | its links to every tour (`tour_gear_relations`, CASCADE) | reservations: `gear_rent` is a JSON snapshot of the names, nothing points at the item ([tour_gear.md](../FUNCTIONS_DOCS/shop/tour_gear.md)) |
| Sale campaign | its groups | order lines (`sale_campaign_id` → NULL) |
| Shipping region | — | **refused (422) while an order's address (`user_adreses` on an order, `custom_order_addresses` on a custom order) uses it** — edit it instead. Addresses on no order keep a dead `region_id`; checkout then blocks with `address_region_missing` instead of shipping for free |
| Service | gallery images, its en/ka rows (`locale_services`, deleted in code — the key points from the service to them) | — |
| Rental warehouse | stock rows | rentals (`rental_warehouse_id` → NULL); a service showing its prices falls back to the general warehouse (`services.link_id` → NULL). Refused while gear is out on an active rental |

`OrderService::line_snapshot()` fills the snapshot when an order is placed
(`OrderPlacementService`); the migration back-filled every existing line.
`OrderService::line_items()` falls back to it and marks such lines `product_deleted: true`
— before, a line whose product was gone vanished from the order and from its total.
Donation orders are found by the product's sale type **or** the line's `sale_type`
snapshot (`OrderDonationController::donation_lines()`).

### Guide

| Delete | Removed with it | Kept |
|---|---|---|
| Article (crag, mountain route, ice …) | en/ka rows, cover image, gallery, spot-rock images, **sectors** (see below), live cameras + photos, mountain-route description images, comments, other URLs, general-info links, condition reports, favorites, region / mount links | partner posts, map features, summits (their link to the article → NULL) |
| Sector | topo images (file + drawings), overview images **no other sector uses** (file + drawings), routes, MTPs, their reviews, ascents (+ photos) | overview images shared with another sector |
| Route / MTP | reviews, ascents (+ photos), drawings, pitches | summit ascents (`route_id` → NULL) |
| Mount massive | en/ka rows, article links | articles |
| Region | article links | articles |
| Tech-tip category | — | tech tips (`tech_tip_category_id` → NULL) |
| Live camera | photos (files) | — |
| Local business | images, its en/ka rows (`locale_bisneses`, deleted in code), article links | — |

### Summit / training

| Delete | Removed with it | Kept |
|---|---|---|
| Summit | cover image, ascents (+ photos), tracks, route links | — |
| Training | steps, translations, product links, paid category links, cover / step image files (a URL a copied workout still uses is kept) | refused while used in a plan |
| Training category group | — | refused while trainings / plans are linked to it (`training_category_group_training` / `_training_plan`, `RESTRICT`) or payments use it |
| Training plan | its paid category links (`CASCADE`) | — |

### Users

Self-deletion (`POST account/delete`) and admin deletion (`set_user/del_user`,
`set_user/bulk_delete`) both go through `AccountDeletionService::delete()`. Admins keep
the user's content anonymized (`KEEPABLE`); the user chooses.

- **Kept, link removed:** orders (`user_id` → NULL, `orders_user` link removed), order
  addresses (`user_adreses.user_id` → NULL), donations, **training payments**
  (`user_training_payments.user_id` → NULL; a Google Play purchase is re-attached to
  whoever presents its verified token again), blog posts, rentals, sale campaigns.
- **Removed:** tokens, roles, permissions, notifications, cart, favorites, follows,
  blocks, social accounts, training history, tasks they gave / got, the profile photo
  file (own uploads only — Google/Facebook URLs are skipped) and, unless kept, their
  comments, reviews, feedbacks, ascents (+ photo files).
- An address used by an order can't be deleted (`RESTRICT`); "delete" on it in the
  user's address list only takes it off the list.

## Image files

`ImageControllService::delete_file($dir, $name)` removes `$dir/$name`, `$dir/<stem>.webp`
and the legacy `$dir/origin_img/$name`; it ignores empty names and external URLs and
reduces the name to its basename. Inside a DB transaction the files go **after commit**
(`DB::afterCommit`), so a delete that fails keeps its images. `image_delete()` uses it.

A database cascade never touches files, so before deleting a parent call the matching
`DeletionService` method (`delete_sectors`, `article_children`, `product_files`,
`summit_files`, `delete_live_cameras`, `route_ascent_files`, `mtp_ascent_files`,
`training_files`, `user_ascent_files`).

**en/ka rows:** the parent points at its `locale_*` rows (`us_*_id` / `ka_*_id`), so the
database can't cascade them; every delete removes them in code (`LocaleContentControllService::del_content`
or the controller). Rows left by deletes before December 2026 can be listed and removed with:

```sql
-- check first: SELECT COUNT(*) FROM locale_articles l WHERE NOT EXISTS (...same condition...)
DELETE l FROM locale_articles l WHERE NOT EXISTS (SELECT 1 FROM articles p WHERE p.us_article_id = l.id OR p.ka_article_id = l.id);
DELETE l FROM locale_products l WHERE NOT EXISTS (SELECT 1 FROM products p WHERE p.us_product_id = l.id OR p.ka_product_id = l.id);
DELETE l FROM locale_events   l WHERE NOT EXISTS (SELECT 1 FROM events p WHERE p.us_event_id = l.id OR p.ka_event_id = l.id);
DELETE l FROM locale_mounts   l WHERE NOT EXISTS (SELECT 1 FROM mounts p WHERE p.us_mount_id = l.id OR p.ka_mount_id = l.id);
DELETE l FROM locale_tours    l WHERE NOT EXISTS (SELECT 1 FROM tours p WHERE p.us_tour_id = l.id OR p.ka_tour_id = l.id);
DELETE l FROM locale_services l WHERE NOT EXISTS (SELECT 1 FROM services p WHERE p.us_service_id = l.id OR p.ka_service_id = l.id);
DELETE l FROM locale_bisneses l WHERE NOT EXISTS (SELECT 1 FROM suport_local_bisneses p WHERE p.us_bisnes_id = l.id OR p.ka_bisnes_id = l.id);
```

**Leftover files from before:** `php artisan storage:orphan-images` lists uploaded
images no row uses (folders with a known owner table only — site artwork and
`editor_img/` are never checked). `-v` lists the files, `--move` moves them to
`storage/app/orphan_images/<time>/` instead of deleting; check them, then delete that
folder. The canvas demo images (`storage/app/public/images/canvas_*.png`, see
[CANVAS.md](CANVAS.md)) are not database-linked and are not touched.

## Writing a new delete

1. Decide per child table: goes with it, stays with NULL, or company record.
2. Put that rule on the foreign key (new schema migration, same safe pattern as the
   one above: find the key by column, never delete rows, NULL orphans only on nullable
   columns, idempotent).
3. Delete the child **files** first (`DeletionService`), then the row, in a transaction.
4. Add a test to `DataDeletionTest`.

To see the current rules:

```sql
SELECT k.TABLE_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, r.DELETE_RULE
FROM information_schema.KEY_COLUMN_USAGE k
JOIN information_schema.REFERENTIAL_CONSTRAINTS r
  ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
WHERE k.TABLE_SCHEMA = DATABASE() ORDER BY k.REFERENCED_TABLE_NAME, k.TABLE_NAME;
```
