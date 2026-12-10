# Staff "Today" page

`/today` in the user panel (menu Shop Dashboard → Today). One screen of what needs doing today in the shop, at the rental desk and on tours. Open to anyone with `order`, `gear_rental`, `tour_reservation`, `tour_guide` or `product` › show. Each block only appears with its own permission.

Data: `GET shop_tools/today` → `TodayService::build()` (403 without any of those permissions). Page: `user/pages/today/TodayPage.vue`. It reloads every 5 minutes while the tab is visible, and has a refresh button.

| Block | Permission | Shows | Links |
|---|---|---|---|
| Orders | `order › show` | to pack (count + oldest 30: buyer, pieces, delivery / pickup, city, "N days waiting" from 2 days), packed today, awaiting e-mail confirmation | Pick list; each order → orders page with its details open |
| Gear rental | `gear_rental › show` | overdue (up to 30, with due date), due back today, starting later today, gear needing attention; renter phone | Gear rental; each rental → its details open (`/gear_rental?rental=ID`) |
| Tours | `tour_reservation › show` = all; `tour_guide › show` = only the guide's own | people on trips today, trips per tour today (groups, how many start today, meeting time, unconfirmed), confirmed trips in the next 3 days, unconfirmed starting in 3 days, gear to prepare in 3 days, open guest requests | Trip tools → Trip sheet |
| Stock | `product › show` | low-stock variants (count + top 8 with stock / minimum / waiting), variants buyers wait for | Warehouses → Stock alerts |

Sources: `ShopOrderToolsService` (to pack, unconfirmed COD), `rentals` / `GearRentalService::gear_attention_count`, `TourTripService::trip_sheet` + `TourGearService::to_prepare_query`, `ShopStockService`. Related: [shop_stock_and_orders_tools.md](shop_stock_and_orders_tools.md), [gear_rental.md](gear_rental.md), [tour_trip_tools.md](tour_trip_tools.md).

Test: `ShopToolsTest::test_today_page_blocks_follow_permissions`.

## Calendar ("What's on")

Under the blocks, full width, is the shared [booking calendar](../../FRONTEND/FRONTEND.md#booking-calendar) (`view` mode). `TodayService::build()` adds `calendar`, covering last month to 3 months ahead, each part only with its permission:

- `tours`: open reservations (`TourTripService::open_query()`) as `{ id, name, tour, start, days, persons, confirmed }`. Staff (`tour_reservation › show`) get all of them; a guide gets only the trips in their charge.
- `rentals` (`gear_rental › show`): not cancelled, as `{ id, renter, status, start_at, due_at, returned_at, has_started, pieces }`, with pieces summed in one query.

On the page, tours are green (confirmed) or yellow (waiting). Rentals are blue with 🎒, red when overdue (the bar runs until today) and grey when returned. The day count is guests on trips; rental pieces are in the tooltip. With both kinds, the All / Tours / Rentals chips filter the calendar. Clicking a tour opens the reservation details (read-only for guides); clicking a rental goes to Gear rental `?rental=ID`.

