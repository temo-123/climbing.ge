# Tour season & duration schedule

When a tour can be booked and for how long. For example, ice climbing only runs 1 Dec – 15 Mar. The reservation calendar lets visitors pick only start days that work, and the server checks the trip again when it's saved.

**Code:**
- `app/Services/TourScheduleService.php`: rules, check, save.
- `app/Models/Shop/Tour_season.php`.
- `resources/js/services/shop/tourSchedule.js`: the same rules in JS.
- Calendar: `shop/items/reservation_forms/TourDatePickerComponent.vue`.
- Admin: `user/pages/tour/forms/TourScheduleEditorComponent.vue` (Edit tour → **Season & duration** tab).

## Data

`tours`:

| Column | Meaning |
|---|---|
| `all_year` | 1 = any time of the year (default), 0 = only inside `tour_seasons` |
| `duration_mode` | NULL = durations from the price list (or 1–7 days without prices), `fixed` = `duration_days`, `range` = `duration_min` … `duration_max` |
| `duration_days` | JSON list for `fixed`, e.g. `[1,2,3,5]` |
| `duration_min` / `duration_max` | for `range` |
| `start_weekdays` | JSON list of allowed start weekdays, 0 = Sunday … 6 = Saturday; NULL = any day |
| `booking_lead_days` | book at least N days ahead (0 = same day is fine) |
| `max_persons` | largest group the tour takes; NULL = no limit (the form's general maximum, 100). Migration `2026_11_10_220000_add_max_persons_to_tours.php` |
| `daily_capacity`, `meeting_point(_ka)`, `meeting_time`, `meeting_map_url` | persons per day over all groups (calendar "places left", full days off) and the meeting point — same tab, see [tour_trip_tools.md](tour_trip_tools.md) |

None of these are in `Tour::$fillable`, for the same reason as `price_currency`: the tour form saves its whole loaded row. `TourScheduleService::save` sets them.

`tour_seasons` holds yearly periods `from_month/from_day → to_month/to_day` that repeat every year. When `from` is after `to`, the period crosses the new year (1 Dec → 15 Mar). Up to 12 periods per tour, and 29 Feb is allowed.

Migration `2026_11_10_190000_add_tour_schedule_and_seasons.php`.

## Rules (`check_trip` = `start_problem` in JS)

A start day is allowed when:
1. it is not before today + `booking_lead_days`,
2. its weekday is in `start_weekdays` (when set),
3. **every** day of the trip (start … start + days − 1) is inside a season (when not all year).

The duration must also be one of `durations()`, and the group must not be bigger than `max_persons`, which gives the error "This tour takes at most N persons." on `form_data.persons`. If a tour is set to "periods" but has none, nothing is blocked.

Server errors come back as 422 with `errors['form_data.check_in' | 'form_data.days']` and show under the field in the form:
- "This duration is not available for this tour."
- "This tour must be booked at least N day(s) ahead."
- "The tour does not start on this day of the week."
- "The tour does not run on this date (out of season)."
- "The trip would end out of season…"

## Shop: calendar in the reservation form

It replaces the browser's `datetime-local` field, which can't block arbitrary dates. **Date only, no time:** `v-model` = `YYYY-MM-DD`. Older reservations may still have `…THH:mm`; the modal and the confirmation page show a time only when there is one, and parse date-only values as local dates (not UTC midnight).

- **Header:** "Season: 1 Dec – 15 Mar · starts on Saturday · book 3 day(s) ahead", or "Runs all year".
- **Months:** two on desktop and one on phones, Monday first, with ‹ › to move (from this month up to 2 years ahead). It opens on the first month that has a free day, so a winter tour viewed in summer opens in December.
- **Day states:**
  - free days are tinted
  - unavailable days are grey (crossed out when out of season)
  - today has a ring
  - the chosen start is solid, and the rest of the trip is highlighted up to the end day
- **Clicking a grey day** shows why: past, lead time, weekday, out of season, or "would end out of season".
- **Foot:** "Sat, 12 Dec 2026 → Mon, 14 Dec 2026", or the reason when a grey day was clicked.
- **Duration change:** if a new duration (or schedule) makes the chosen day impossible, the date is cleared with a note.
- **Duration chips** come from the schedule's `durations`.
- **Persons stepper:** stops at `max_persons` (the + button is disabled) with the hint "Max N persons for this tour". A typed bigger number shows the error, and a group above a newly loaded limit is brought down to it. The "See all prices" table only lists group sizes up to the limit.

Data: the `schedule` key of `GET get_tour/get_tour_prices/{tour_id}` → `{all_year, seasons, durations, start_weekdays, lead_days, max_persons}`.

## Shop: tour page and tour cards (Nov 27 2026)

The schedule used to reach only the booking calendar. The tour page and the tour cards still showed the free-text `locale_tours.duration` ("4 days", often empty or out of date), and the season wasn't shown anywhere. So a winter-only tour with 1–3 day options looked like an all-year tour with no duration.

- Every public tour payload has `schedule` = `TourScheduleService::summary()` → `{all_year, seasons, durations, durations_set}`: `get_tour/get_tour/{lang}/{url_title}`, `get_tours`, `get_all_tours`, `get_tours_for_index`, `get_similar_tours`. Lists call `TourScheduleService::summaries($tours)` once (two queries for the whole list); don't call `summary()` inside a loop.
- `durations_set` is true when the durations come from the Season & duration tab (`fixed` / `range`) or the price list. When it's false (the 1–7 default), the page and cards fall back to the free-text duration.
- JS: `schedule_summary()` + `durations_label()` in `services/shop/tourSchedule.js` ("1–3 days", "2, 3, 5 days", "1 Dec – 15 Mar").
- **Tour page:** "Duration - 1–3 days" and "Season - 1 Jan – 15 Mar", or "Runs all year".
- **Cards** (shop `items/cards/TourCardComponent.vue`, guidebook `shop_items_for_guide/cards/TourCardComponent.vue`): a clock chip with the duration and a calendar chip with the season (only when it isn't all year).
- **Shop card layout:** the old hover-only black overlay is gone (touch screens never saw the details, and the title link was an `<a>` nested in another). The whole card is now one router link: 16:9 photo with a "From N" price badge (`shop.tour.from`) bottom-left and the duration chip bottom-right, then an always-visible body with the title (2 lines max), location + season, the short description (3 lines max) and a "Read More" button. Same look as the guidebook card.
- The reservation form is keyed by tour id. Opening a similar tour from a tour page reuses the page, and the form used to keep the previous tour's season, durations and prices.

Test: `TourReservationFlowTest::test_tour_page_and_lists_carry_the_season_and_duration_schedule`.

## Admin: Season & duration tab

Edit tour → **Season & duration** (5th tab). It has its own **Save season & duration** button.

**Saving from the main Save (Nov 27 2026):** the **Prices** and **Season & duration** tabs used to be saved only with their own buttons. They were also mounted with `v-if`, so switching tabs threw away unsaved edits, and the main **Save** quietly ignored both. Now:
- Both tabs stay mounted (`v-show`), so edits survive switching tabs.
- Each editor tracks `dirty` (compared with what was last loaded or saved) and has `submit()`, which returns a promise. Its own button still works.
- The main **Save** first checks the price rows. If a changed row is broken, it opens the Prices tab and stops before anything is saved. Otherwise it saves the tour, then the prices (if changed), then the season & duration (if changed), and only then goes back to the list. If the schedule didn't change but the prices did, it reloads `price_durations` so the "price on request" hints stay correct.
- If a tab fails to save, that tab opens with the error and the page stays open. The tour text is already saved by then.
- A tab whose data failed to load is never saved, so an empty form can't wipe the stored prices or schedule.
- The edit request now goes to `edit_tour/{id}` (it used to send `undefined`, which only worked because the server reads the IDs from `data`). `TourController::edit_tour` now returns its own validation response instead of crashing on an undefined `$article_editing`.

- **Season:**
  - an **All year / Only in periods** switch
  - period rows: from day + month → to day + month, with an "over new year" tag and delete
  - Add period
  - a **12-month bar** showing which months the tour runs in
- **Duration options:** three cards: **From the price list** (shows which durations have prices), **Fixed options** (1–21 day chips), or **Any length in a range** (from–to). If an offered duration has no price row, a note says it will show "price on request".
- **Group size & start days:** Mon–Sun toggles (at least one), **Max group size** (empty = no limit, max 100), and "Book at least N day(s) ahead".

The duration cards are buttons, not radio + label, because the edit page's `.tabs` CSS restyles every radio label.

Endpoints: `GET set_tour/get_tour_schedule/{tour_id}` (`tour.show`, includes `price_durations`), `POST set_tour/save_tour_schedule/{tour_id}` (`tour.edit`).

## i18n

`shop.tour.schedule.*` (calendar, reasons `why_*`), `admin.tour_schedule.*` (tab): en + ka.
