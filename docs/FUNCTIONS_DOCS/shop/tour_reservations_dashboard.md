# Tour reservations dashboard

The admin page `/all_tours_reservations_list` is the tour reservations dashboard. Stat cards, a calendar of reserved trips, a month chart and top tours sit **above** the existing reservations table. The table, its tabs, the row colours, the calendar modal and the details modal are unchanged.

In the menu it lives in the **Shop dashboard** group, under "Shop dashboard" (it used to be in the Shop group), with the `tour_reservation.show` permission. The shop dashboard page (`/shop_dashboard_page`) and the user panel home show a **Tour reservations** card in "Needs attention" (`AdminAttentionComponent`, block `tours`, `tour_reservation.show`). It has seven tiles: confirmed in 7 days (urgent), **gear to prepare for guests (urgent, [tour_gear.md](tour_gear.md#gear-to-prepare-alert))**, waiting for email confirmation, upcoming confirmed trips, new in 7 days, ended but not marked completed (urgent) and guide fees to settle. All of them link here. See [USER_PAGE.md](../../USER_PAGE.md).

**Code:**
- `user/pages/tour/list/for_admin/ReservationsDashboardComponent.vue` (dashboard)
- `AllToursReservationsPage.vue` (page)
- `TourReservationService::dashboard_stats()`
- `GET set_tour/get_reservation/get_reservation_stats` (`tour_reservation.show`)
- **Guide version:** `<reservationsDashboard mine>` on the Guide page (which now also holds the former "My tours reservations" list as tab 2) → `GET set_tour/get_reservation/get_guide_reservation_stats` (`tour_guide.show`) = `dashboard_stats($guide_id)`, only reservations where the guide is in charge; the "per guide" panel is hidden. See [tour_guides.md](tour_guides.md#guide-role--guide-page).

## Stat cards

On this page a **Tour reservations at a glance** card (`AdminAttentionComponent`, `['tours']`) sits on top: confirmed in 7 days (urgent), waiting, upcoming, new in 7 days, trips ended but not marked completed (urgent), guide fees to settle. It refreshes with the table. Because it repeats Upcoming, Waiting, Unpaid fees and New 7 days, the dashboard here gets the `glance` prop and keeps only **Confirmed** and **Revenue** below. The guide's own page (`mine`) still shows all six cards.

**Revenue card and bookings without a price:** Revenue sums confirmed, not cancelled reservations: price + gear rent (`TourReservationService::amount()`). "Upcoming" covers trips that haven't ended; "this year" covers trips starting this year. A confirmed reservation with **no price** can't be summed. That happens when the tour has no price rule for that duration or group size, so the booking is "on request" (`price_total` NULL). It used to be left out silently. Now `dashboard_stats()['unpriced']` counts these bookings (`upcoming`, `this_year`, `ids`), and the card shows "⚠ N confirmed without a price — not counted". Clicking it opens the first one, where **Edit details → Agreed price** sets the price ([tour_manual_reservations.md](tour_manual_reservations.md)). Adding the missing durations to the tour's Prices tab prevents it for new bookings.

| Card | Number |
|---|---|
| Upcoming trips | reservations whose trip ends today or later (check-in + days − 1), plus "N persons" |
| Waiting for confirmation | email not confirmed yet (`verificate` 0 / NULL) |
| Confirmed | confirmed, plus "X% of all reservations" |
| Expected (confirmed) | sum of `price_total + gear_price_total` (tour price + gear rent, `TourReservationService::amount()`) of confirmed upcoming trips, plus "this year: …" (by check-in year). One line per currency (EUR today) |
| Fees unpaid | unpaid climbing.ge fees (sum), number of reservations, and trips that ended but aren't marked completed — [tour_guides.md](tour_guides.md#fee--completion) |
| New in 7 days | created in the last 7 days, plus the total count |

Reservations without a check-in date (the oldest rows) only count in the totals, not in upcoming / past / months / calendar.

The calendar is the shared [booking calendar](../../FRONTEND/FRONTEND.md#booking-calendar) (`view` mode with `day_list`): clicking a day lists that day's trips under the grid (guest, tour, persons, day N of M, guide, status), and each one opens the details modal. A guide select (All guides / one guide) filters the calendar; it only shows when there are 2+ guides, so the Guide page has none. Calendar rows carry `tour` (the reservation's `tour_title`) for the list. The reservations **calendar modal** (Add button of the table) uses it too, in `day` mode, with its All / Confirmed / Waiting / Old filters. Trips now show on every day they last, not only on the check-in day, and the picked day lists the reservations on a trip that day.

## Calendar

- A month view, Monday first, with ‹ › and **Today**.
- Each reservation is drawn on every day of its trip:
  - the first day (and each Monday) shows "Name · persons"
  - the following days continue the bar
  - green = confirmed, yellow = waiting
  - at most 3 per day, then "+N"
  - hovering shows name, tour, persons, "day n of total" and status
- **Clicking a trip opens the reservation details modal** (the same one as the table's eye button).
- The calendar data covers trips ending 3 months back up to everything ahead.
- On phones the bars become thin coloured lines.

## Side panels

- **Reservations per month:** a Google ColumnChart, stacked confirmed (green) + waiting (yellow), by check-in month, from 6 months back to 6 months ahead.
- **By guide (open trips):** trips, confirmed and persons per guide in charge ("Nobody in charge" in orange). See [tour_guides.md](tour_guides.md).
- **Top tours:** the 5 tours with the most reservations, with a bar, the count and how many are confirmed.

Calendar tooltips also show 🧭 the guide in charge, and the table has a "Guide in charge" column.

Verifying or deleting in the details modal reloads both the table and the dashboard (`refresh_all`).

## i18n

`admin.tour_dashboard.*`: en + ka.
