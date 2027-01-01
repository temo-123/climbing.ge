# Function docs

One page per function: flows, design concept, states and rules. Update a function's page whenever its behaviour or design changes, and add a page + a row here for new functions. Technical references per subdomain stay in `docs/*.md`.

> **Rebuilt October 2026.** This folder used to be git-ignored, and its files were lost locally after the `front` → `master` merge. Only the pages below could be restored. Rewrite the others (design language, site search, toasts & undo, image watermark, performance, motion & scenes, image viewer, local businesses, similar articles, preferences & welcome, climber profile, GPS tracks, shop catalog / product card / product page…) as you next touch each function, and add their rows here.

| Function | Page |
|---|---|
| Login & sign-up modal, login-gated actions | [global/login_and_signup.md](global/login_and_signup.md) |
| Language on links: Georgian pages keep `/ka` on every router-link, `push`, relative path, cross-subdomain link and `window.open`; guard redirects and the 404 keep it too | [global/locale_links.md](global/locale_links.md) |
| E-mail verification: unverified accounts — every function closed (API closed by default, user panel → "verify your e-mail" page), reminder bar + resend modal, admin verify & resend | [global/email_verification.md](global/email_verification.md) |
| Age restriction: under-13 accounts — registered, but every function closed (API closed by default, no permissions, user panel → age page without menus), age alert modal + bar on public sites | [global/age_restriction.md](global/age_restriction.md) |
| Welcome email: one mail when the address is confirmed (e-mail verify link, or a new Google / Facebook account), three first steps, queued | [global/welcome_email.md](global/welcome_email.md) |
| Mail design: site-like theme (full-width header, mountain footer), embedded images, no mail to banned users, friendly tone, every mail and subject | [global/mail_design.md](global/mail_design.md) |
| Rich-text sanitizer: editor HTML and embeds cleaned on save (scripts, unknown iframes) | [global/rich_text_sanitizer.md](global/rich_text_sanitizer.md) |
| SEO: crawler HTML, breadcrumbs, search box, page locale | [global/seo_crawler_html.md](global/seo_crawler_html.md) |
| Holiday animations: New Year / Halloween / Orthodox Easter switched on by date: a lasting New Year garland (all season) + one-off scenes (once per session, thin out slowly, follow the animation switch), testing mode `?cg_season=` | [global/seasonal_animations.md](global/seasonal_animations.md) |
| Indoor gym opening hours (every day / per weekday / status) | [guide/indoor_gym_hours.md](guide/indoor_gym_hours.md) |
| Crag for today: 5-day rock-condition forecast per outdoor area (rain, drying, seepage, snow), best day, hourly strip, ranking | [guide/crag_forecast.md](guide/crag_forecast.md) |
| Ice weather on ice pages: saved daily weather history, statistics, 7-day forecast, ice trend, notes | [guide/ice_weather.md](guide/ice_weather.md) |
| Live camera on article pages: images of the last 7 days, banner for days without images | [guide/live_camera.md](guide/live_camera.md) |
| Climber points & active-climbers list | [guide/climber_points.md](guide/climber_points.md) |
| Tech tip categories: add/edit/delete + sort order, admin Categories tab and filter, category chips and card badge on the tips block | [guide/tech_tip_categories.md](guide/tech_tip_categories.md) |
| Mountaineering route page: mountain massif card | [guide/mount_massif_card.md](guide/mount_massif_card.md) |
| Map info for the mobile app: `map_info` (place / My Maps / text, roadmap vs satellite, coordinates) parsed from the `map` embed on articles, mounts, events | [guide/map_info.md](guide/map_info.md) |
| Map geometry: own `latitude`/`longitude` + `map_features` (points / lines / areas) on articles, events, mounts, regions; Google import (`maps:import-google`), admin map editor, map API, Google / OpenStreetMap tabs | [guide/map_geometry.md](guide/map_geometry.md) |
| Guidebook home "Climbing map of Georgia" + region "Show map": OpenStreetMap + Google tab of the same map, article / summit cards in the pin popups | [guide/climbing_map.md](guide/climbing_map.md) |
| Article right menu: sections built from the page's subtitles, current-section highlight | [guide/article_right_menu.md](guide/article_right_menu.md) |
| Article pages: Text / Cards view switch | [guide/article_view_switch.md](guide/article_view_switch.md) |
| Outdoor / ice sectors: Full / Tiles / Table / Tabs views, whole-row route click | [guide/sector_views.md](guide/sector_views.md) |
| Article comments: form (signed-in / guest), replies, report, thread | [guide/article_comments.md](guide/article_comments.md) |
| Guidebook dashboard (guidebook data only): needs attention, numbers, routes by type, translations, data health, donations, community | [guide/guide_dashboard.md](guide/guide_dashboard.md) |
| Admin users list & Manage-user modal | [user/admin_user_manage.md](user/admin_user_manage.md) |
| Admin user-info modal (read-only, all related data) | [user/admin_user_info.md](user/admin_user_info.md) |
| Users dashboard (Users list → Dashboard tab): sign-ups, activity, profiles, roles, ages, sign-in, newest | [user/users_dashboard.md](user/users_dashboard.md) |
| Option combinations sold as variants: listed even without own options, "c<id>" in cart / checkout, own price, stock = scarcest component, order lines + stock release | [shop/option_combinations.md](shop/option_combinations.md) |
| Big sales: date-ranged sale campaigns with discount groups (all / category / subcategory / brand / products / options), shop banner + countdown, sale page filter, checkout pricing, "sale is coming" mail, admin tab + editor with price preview; richer product quick view | [shop/sale_campaigns.md](shop/sale_campaigns.md) |
| Donation products: made-to-order stock & delivery, donation details form after checkout, admin Donations tab + order details table | [shop/donation_products.md](shop/donation_products.md) |
| Product reviews: rating summary, star breakdown, write-review modal | [shop/product_reviews.md](shop/product_reviews.md) |
| Shop header Products mega menu: full-width panel with every category + subcategory, counts, cover photos, category search; accordion on phones | [shop/products_mega_menu.md](shop/products_mega_menu.md) |
| Order complete mail + order review page (delivery review for admins, product reviews) | [shop/order_review.md](shop/order_review.md) |
| Order status mails: no mail for the same status, skipped statuses shown as done (4-milestone progress bar in the mail + buyer order modal) | [shop/order_status_mails.md](shop/order_status_mails.md) |
| "New product" mail waits until the product can be ordered (option + photo + price + stock); admin state on the Options page | [shop/new_product_mail.md](shop/new_product_mail.md) |
| Warehouse page (search, filters, sort, tiles, CSV, add missing options inline), product "Stock in warehouses" modal (set / add a delivery), starting stock on new options, add product → options & stock | [shop/warehouse_stock.md](shop/warehouse_stock.md) |
| Admin orders: buyer info in list & details modal | [shop/admin_order_buyer_info.md](shop/admin_order_buyer_info.md) |
| Order details: price breakdown, delivery card, invoice PDF | [shop/order_details_invoice.md](shop/order_details_invoice.md) |
| Custom-order modal: full-screen catalog with photos / search / barcode, add another option, out-of-stock options (sold without reserving stock), line price ⇄ %, order discount % ⇄ offer price, order for a company (details, returning-company search) | [shop/custom_order_modal.md](shop/custom_order_modal.md) |
| Training app: post-session feedback → deterministic adaptive next session (readiness, progression, pain safety, plan days), admin Planner & Feedback tabs | [training/adaptive_planner.md](training/adaptive_planner.md) |
| Training app: paid categories (Pro / Elite) — locked trainings, entitlements & tiers, free trial, web checkout (TBC), Google Play verify + RTDN webhook (renewals), admin price categories & payments | [training/paid_categories.md](training/paid_categories.md) |
| Training warm-up & cool-down: trainings marked warm-up / cool-down / both for chosen categories (fingerboard, yoga, …), optional warm-up + cool-down blocks per plan day (any workout allowed), app API `warmups` / `cooldowns`, planner never picks them as a session | [training/warmup_cooldown.md](training/warmup_cooldown.md) |
| Admin training forms: plan form as numbered steps (basics → week → warm-up & cool-down → Georgian → review with checks), leave confirmation, error display, steps editor (collapse, reorder, bulk / per-phase image upload), generate-steps rules, step validation | [training/admin_training_forms.md](training/admin_training_forms.md) |
| Shop online payment: TBC Pay gateway, checkout payment step, callback & status, stock on failure | [shop/online_payment.md](shop/online_payment.md) |
| Shop order after checkout: confirm, cancel, payment retry, late payment, expiry | [shop/order_lifecycle.md](shop/order_lifecycle.md) |
| Donations: online payment (TBC), bank-transfer tab, guest donations, admin list | [global/donations.md](global/donations.md) |
| Deleting things: what goes with what (cascade / keep / company records), order & reservation snapshots, image-file cleanup, `storage:orphan-images` | [../BACKEND/DATA_DELETION.md](../BACKEND/DATA_DELETION.md) |
| Service maps: one map embed per service (guide / shop / blog / summit / films) in site global data, shown on each About us page; admin-only save | [global/service_maps.md](global/service_maps.md) |
| Order placement: one service for checkout / manual / legacy orders, stock, buyer linking, test suite | [shop/order_placement.md](shop/order_placement.md) |
| Shop dashboard: order & revenue charts, All paid, All data tabs (orders, tour reservations, gear rentals, workout subscriptions) | [shop/order_statistics.md](shop/order_statistics.md) |
| Gear rental (admin): rental warehouses, gear with prices per period and stock, rentals with renter + ID card photo (upload / camera, private), user link, return / overdue, price list on linked shop services | [shop/gear_rental.md](shop/gear_rental.md) |
| Tour reservation: email confirmation, admin notice, verified column & row colors | [shop/tour_reservation_verification.md](shop/tour_reservation_verification.md) |
| Manual tour reservations: add phone / WhatsApp / walk-in bookings by hand (staff or the guide), source + who added it, agreed price, capacity override, guest mail optional, edit details | [shop/tour_manual_reservations.md](shop/tour_manual_reservations.md) |
| Tour guides: general guide, guide in charge per reservation, switch / hand over, 15 % fee & completion, tour language, mails, "Manage tour & guides" modal | [shop/tour_guides.md](shop/tour_guides.md) |
| Tour reservations dashboard: stat cards, calendar of reserved trips, month chart, top tours above the table; shop dashboard card | [shop/tour_reservations_dashboard.md](shop/tour_reservations_dashboard.md) |
| Tour season & duration schedule: yearly periods, duration options, start weekdays, lead time, reservation calendar | [shop/tour_schedule.md](shop/tour_schedule.md) |
| Tour price calculator: price rules per duration × group size, live calculator in the form, price saved with the reservation | [shop/tour_price_calculator.md](shop/tour_price_calculator.md) |
| Tour gear & trip details: shared gear catalogue per tour (Gear tab) with rent prices, gear rent calculated in the reservation, reservation form experience / gear / transfer questions, shown in mails and both details modals | [shop/tour_gear.md](shop/tour_gear.md) |
| Shop stock & order tools: low-stock minimum per option + Stock alerts tab on the Warehouses page (buyers waiting, menu badge), pick list with barcode check + Packed, unconfirmed COD order reminder / auto-cancel, abandoned-cart reminder, category size guides, recently viewed | [shop/shop_stock_and_orders_tools.md](shop/shop_stock_and_orders_tools.md) |
| Staff "Today" page: orders to pack, rentals overdue / due / starting, trips today and next 3 days, low stock — per permission | [shop/today_page.md](shop/today_page.md) |
| Tour trip tools: daily capacity / places left, emergency + health fields, cancelled / no-show / expired states, guest reservation page + requests, trip reminder (.ics) / review / confirm reminder / expiry mails, tour reviews + aggregateRating, trip sheet, transfer seats, guide days off + guide pick, fee statement | [shop/tour_trip_tools.md](shop/tour_trip_tools.md) |
| **PLANNED (not built):** tour gear ↔ gear rental link — design analysis: linking, period availability, "make rental from reservation", holds, rent price in the form | [shop/PLANNED_tour_rental_link.md](shop/PLANNED_tour_rental_link.md) |
| SEO dashboard: Search Console data, Indexing (URL Inspection), content quality list | [user/seo_dashboard.md](user/seo_dashboard.md) |
| Complete your profile: social sign-up photo stored as a file, required-data form (non-closable for social sign-ups), no shop order with an incomplete profile | [user/profile_completion.md](user/profile_completion.md) |
| Profile photo upload: 1:1 crop, square ≤ 1080 webp (resize mode 3), EXIF orientation, no upscaling, `app:fix-profile-images` for old 1920×1080 avatars | [user/profile_photo.md](user/profile_photo.md) |
| Blocking users (App Store 1.2): block / unblock / list, blocked climbers' content left out of every public list for the blocker, no follow / reply | [user/user_blocks.md](user/user_blocks.md) |
| Content reports (App Store 1.2): public report endpoint (guests too), moderator mail, admin page Content reports — hide / delete, ban, dismiss | [user/content_reports.md](user/content_reports.md) |
| Turn off all notification emails: one switch + one-click unsubscribe link in every notification mail, enforced at send time | [user/notification_mute.md](user/notification_mute.md) |
| Send mail notification (admin, Users → Notifications tab): category → item → new/update → recipient preview → send; separate "important announcement" mode to all users | [user/send_mail_notification.md](user/send_mail_notification.md) |
| Mail queue / supervisor test (Mail page button, read-only, sends nothing): supervisor, worker, queue, SMTP login, scheduler heartbeat, every automatic notification service with a dry "would send now" count, every email class | [user/mail_queue_test.md](user/mail_queue_test.md) |
| Seasonal campaigns: content picked for the time of year (ice in winter, shady sectors in summer, win-back), daily job, admin dashboard with year timeline | [user/seasonal_campaigns.md](user/seasonal_campaigns.md) |
| SEO: URLs, 404s, canonicals, renamed slugs (301) | [global/seo_crawler_html.md](global/seo_crawler_html.md) |
| SEO: https / www / trailing-slash / locale 301s, unknown paths 404, llms.txt | [global/seo_crawler_html.md](global/seo_crawler_html.md#canonical-requests-december-2026) |
| IndexNow: instant change pings to Bing, Yandex… | [global/indexnow.md](global/indexnow.md) |
| SEO audit command: crawl the live site like Googlebot (`app:seo-audit`) | [global/seo_crawler_html.md](global/seo_crawler_html.md#seo-audit-command) |
