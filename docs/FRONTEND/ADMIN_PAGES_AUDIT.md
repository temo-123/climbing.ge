# User panel / admin pages audit (2026-12-08)

An audit of every route in `resources/js/routes/UserRoutes.js` and every left-menu entry in `resources/js/mixins/navbar_pages_mixin.js`, looking for pages that do almost the same job. Pages that were near copies are merged into one page with tabs or sections. The old URLs keep working through redirects.

## Merged pages

| Merged page | Replaces | Tabs / sections | Route permission |
|---|---|---|---|
| **Warehouses** `/warehouses` (`warehouses/WarehousesListComponent.vue`) | Stock alerts `/stock_alerts` | Warehouses / Stock alerts (`?section=stock`, low-stock badge on the tab and on the menu entry) | `warehouse › show` or `product › show` |
| **All orders** `/order/all_orders` (`orders/allOrderPageComponent.vue` + `orders/PickListComponent.vue`) | Pick list `/pick_list` (2026-12-10) | Orders (orders / shipping regions / donations tables) · Pick list (`?section=pick`, tab badge = orders to pack; the overview tile switches to it) | `order › show` |
| **Ascents** (admin) `/route_ascents` (`routes_and_sectors/AscentsAdminPage.vue`) | Route ascents, Multi-pitch ascents `/mtp_ascents` | 1 sport routes (`route › show`) · 2 multi-pitch (`mtp › show`) | `route › show` or `mtp › show` |
| **My ascents** `/my_route_ascents` (`myAscents/MyAscentsPage.vue`) | My route ascents, My multi-pitch ascents `/my_mtp_ascents`, My (summit) ascents `/my_ascents` | 1 routes (+ grade stats) · 2 multi-pitch · 3 summits (GPS track / Strava) | logged in |
| **Comments & reviews** (admin) `/comments_and_reviews` | All route reviews `/all_routes_reviews` | 1 guidebook comments · 2 product feedback · 3 route reviews · 4 multi-pitch reviews | `comment › show` |
| **My comments & reviews** `/my_comments_and_reviews` | My route reviews `/my_routes_review` | 1 comments · 2 product reviews · 3 route reviews · 4 multi-pitch reviews | logged in |
| **Task panel** `/tasks/:section` (`dashboards/TaskPanelPage.vue`) | Shop task panel `/shop_task_panel`, Guide task panel `/guide_task_panel` | `shop` (production / delivery / all, `shop_task › show`) · `guide` (`guide_task › show`) | `shop_task › show` or `guide_task › show` |
| **My tasks** `/my_tasks/:section` (`dashboards/MyTasksPage.vue` + `assets/MyTaskListComponent.vue`) | My shop tasks `/shop_worker_tasks_page`, My guide tasks `/team_member_tasks_page` (two copies of the same page, only `global_category` differed) | `shop` (`shop_task › show`) · `guide` (`team › show`) | `shop_task › show` or `team › show` |
| **Guide page** `/guide_page` | My tours reservations `/user_tours_reservations_list` (same dashboard + same table), orphan My tours `/user_tours_list` | reservations: 1 recent (60 days back … ahead) · 2 full history | `tour_guide › show` |

The left menu shows each merged page once (the Task panel and My tasks appear in both the Shop and Guide dashboard groups, each opening its own section). Merged menu labels: **My ascents**, **Ascents (routes & multi-pitch)**.

## Dead and duplicate routes fixed

| Route | Problem | Now |
|---|---|---|
| `/order/user_orders` | second route to the same component as `/purchases` | redirects to `/purchases` |
| `/stor_slides_list` | `gallery/StoreSlidesPage` doesn't exist (failed to load); the store slider is a tab of Head slider images | redirects to `/head_sliders_images` |
| `/site_info/site_data_edit`, `/site_global_ka_edit`, `/site_global_ru_edit`, `/site_global_us_edit` | component files don't exist | redirect to `/site_info/site_global_data_edit` |
| `/ice_route/add`, `/ice_route/edit/:id`, `/ice_sector/add`, `/ice_sector/edit/:id` | component files don't exist (ice is managed as Ice & mix articles) | redirect to `/article/ice` |
| `/product_brands` | component file doesn't exist (brands are a tab of Products & categories) | redirects to `/products_and_categories` |
| `/favorite_films` | working page with no menu entry | added to the Favorites group |
| `/user_tours_list` | no route permission, linked from nowhere | redirects to the Guide page |

## How the merges work

- **Opening a tab from a link:** old URLs redirect with `?tab=N` (or `?section=` / `/:section`). `TabsComponent` remembers the open tab per route name in localStorage (`tab_num_<route name>`). `services/tabFromQuery.js` → `preselect_tab($route)` writes that key in the page's `created()`, so the right tab opens. `TabsComponent` / `TabBodyComponent` are unchanged.
- **Each tab only with its permission:** a merged page's route accepts any of the old pages' permissions. The page only loads and shows the tables the user may see (`$can`), so a user who had one of the old pages sees the same data as before.
- **Tab order:** tables live in fixed slots (`tables: { … }` → computed `data_for_tab`), so they don't swap places when the requests finish in a different order.
- **Bulk delete** acts on the open tab (`$refs.tabsComponent.tab_num`), as the existing "my" pages already did.
- **Links updated, not just redirected:** menu, dashboard tiles (`services/adminAttention.js`: low stock → Warehouses, new reviews → Comments & reviews tab 3), server alert summaries (`AdminAlertsService`: route / multi-pitch reviews → `commentsAndReviewsList`), the Today page, My overview tiles, the guide mails (`TourReservationService::guide_url()` → `/guide_page?tab=2`), Strava's callback (`/my_route_ascents?tab=3&strava=…`) and the order confirmation page (`userPurchases`).

No migrations: no schema or permission changes. The merged routes reuse the existing permissions.

## Looked at, kept separate

| Pages | Why they stay apart |
|---|---|
| Content reports vs Comments & reviews | Content reports is a queue for any reported content (articles, photos, users…) with open / handled states, not a list of comments. |
| Today vs Shop dashboard vs Guide dashboard | Today is the daily to-do across shop, rentals and tours. The dashboards are per-team overviews (stats, data tabs, community moderation). They link to each other. |
| Favorite products / articles / events / films | Different content types with their own layouts (product cards, article map, event list, film cards). One Favorites page with tabs is possible later, but it is a redesign, not a merge. |
| Trainings / plans / price categories / payments | Four different entities with their own add / edit forms. |
| Mail vs Seasonal campaigns | Inbox vs scheduled campaign mailings; different data and permissions (`mail`, `seasonal_campaign`). |
| All tours reservations vs Guide page | Admin view of every reservation (switch guide, fees, declarations) vs the guide's own reservations, read-only. Both use the same dashboard component and details modal. |

## Checks

- Every `load('…')` in `UserRoutes.js` points to an existing file. Re-run after route changes:
  `grep -o "load('[^']*')" resources/js/routes/UserRoutes.js | sed "s/load('//; s/')//" | while read p; do [ -f "resources/js/components/user/pages/$p.vue" ] || echo "MISSING: $p"; done`
- New translation keys (en + ka): `user.nav.my_ascents`, `user.nav.guide_ascents`, `user.nav.favorites_favorite_films`, `admin.guide_page.all_reservations`, `admin.warehouses.section_*`, `user.meta.titles.{taskPanel, myTasks, myRouteAscents, routeAscents}`.
