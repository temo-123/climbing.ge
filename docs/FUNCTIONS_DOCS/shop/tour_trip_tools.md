# Tour trip tools: guests, guides, staff

What a reservation needs after the booking form, from the guest's confirmation to the review. Code: `app/Services/TourTripService.php` (capacity, states, guest links, requests, reviews, trip sheet, days off, guide pick, fee statement), `app/Services/TourGuestMailService.php` (guest mail data, ka/us texts, `.ics`), `app/Console/Commands/TourTasks.php` (scheduled mails), `Api/Shop/TourGuestController` (public guest pages), `Api/User/Admin/Shop/TourTripController` (staff + guides). Migrations `2026_12_09_130000_tour_guest_and_guide_tools.php` and `2026_12_09_130100_add_lang_to_tour_reservations.php`.

Capacity is checked in the form request and again while saving, with the tour row locked (`save_within_capacity`), so two guests can't both take the last places. Reopening a cancelled reservation also needs free places.

Related: [tour_reservation_verification.md](tour_reservation_verification.md) (confirm link), [tour_guides.md](tour_guides.md) (guide in charge, 15 % fee), [tour_schedule.md](tour_schedule.md) (season, lead time, max group), [tour_gear.md](tour_gear.md) (trip details). The gear-rental link is **not** built: [PLANNED_tour_rental_link.md](PLANNED_tour_rental_link.md).

## Data

| Where | Columns | Meaning |
|---|---|---|
| `tours` | `meeting_point`, `meeting_point_ka`, `meeting_time`, `meeting_map_url` | Where and when to meet. Shown in the trip reminder, on the guest page and on the trip sheet. Edited in the **Season & duration** tab. The map link must be `http(s)`. |
| `tours` | `daily_capacity` | Persons per day over **all** groups together. NULL = no limit. `max_persons` stays the limit for one group. |
| `tour_reservations` | `emergency_name`, `emergency_phone`, `health_notes` | Optional fields in the booking form ("Emergency contact & health"). |
| `tour_reservations` | `lang` | The guest's site language (`us` / `ka`) when booking. All guest trip mails use it. Older rows are NULL and get English. |
| `tour_reservations` | `status`, `status_at`, `status_reason`, `status_by` | NULL = open. Otherwise `cancelled` / `no_show` / `expired`, with an optional reason and who set it (`guest` / `staff` / `system`). |
| `tour_reservations` | `confirm_reminder_sent_at`, `trip_reminder_sent_at`, `review_requested_at` | Each scheduled mail goes out once. |
| `tour_reservation_requests` | type `change` / `cancel` / `message`, new dates, message, state `open` / `done` / `declined`, answer, handled by / at | Guest requests from the manage page. They go with the reservation (CASCADE). |
| `tour_reviews` | tour, reservation (unique), user, name, rating 1–5, guide_rating, text, lang, published | One review per reservation. The guest can edit it. Links are NULLed when the tour, reservation or user is deleted. |
| `guide_days_off` | user, date_from, date_to, note | A guide's days off. They go with the user (CASCADE). |

Timings live in `config/shop.php`: `tour_reminder_days_before` (2), `tour_review_days_after` (1), `tour_confirm_reminder_hours` (24), `tour_unconfirmed_expire_days` (5).

## Daily capacity ("places left")

`booked_by_day(tour, from, to)` adds up `persons` per calendar day over the **open** reservations (status NULL), confirmed or not. A 3-day trip counts on each of its 3 days. For a new group of `n` persons starting on day `d`, it fits when `daily_capacity − max(booked on each trip day) ≥ n`.

- **Booking form:** `public_schedule.capacity = {daily, booked: {date: persons}}` (next 400 days) goes to the calendar. `start_problem(schedule, day, days, persons)` returns `few` / `full`. Those days are greyed out with the tooltip "Only N places left" / "Fully booked". Free days with 3 or fewer places left get an amber underline, and the chosen date shows "· N places left". Changing the group size re-checks the chosen date.
- **Server:** `TourReservationRequest::withValidator` → `capacity_problem()` → 422 on `form_data.check_in`. The staff "create reservation" uses the same request.
- Cancelled, no-show and expired reservations free their places.

## Reservation states

| State | Set by | Rules |
|---|---|---|
| `cancelled` | staff (`tour_reservation › edit`) or the **guide in charge**; also a guest cancel request answered "Done" (status_by `guest`) | Not on a completed trip. |
| `no_show` | staff / guide in charge | Only once the check-in day has come. |
| `expired` | `app:tour-tasks` only (the API refuses it) | Unconfirmed after `tour_unconfirmed_expire_days`, or the check-in date passed. |
| reopen (NULL) | staff / guide in charge | Button "Reopen" in the details modal. |

A closed reservation:

- shows grey (`cg-row-muted`, legend "Cancelled / no-show / expired") in every reservation table;
- shows a red status chip in the details modal;
- is left out of: the dashboard counts / calendar / money, the overview tiles, "Gear to prepare", "Waiting for confirmation", the trip sheet and the transfer seats.

"Mark completed" on a closed reservation is refused. The dashboard panel **Cancelled & no-shows (90 days)** shows the counts, "of N made" and the top 5 reasons (`state_stats`).

**Late confirmation:** a guest who clicks the confirm link after expiry gets the reservation back (reopened, then confirmed) when the trip is still ahead and the dates still have room. Otherwise the page shows "This reservation is closed" with **Book again** (HTTP 409). A cancelled reservation can never be confirmed.

## Guest manage page

`/my_reservation/{id}/{token}` on the shop. Token = `hash_hmac(sha256, "manage|id|email", app.key)`: it can't be guessed, and it is dropped automatically when the e-mail changes. The review token uses the purpose `review`, so neither token opens the other page. The route is `noindex` (SeoService).

The page shows:

- the status ("Waiting for your e-mail confirmation" + Confirm button / confirmed / finished / cancelled with reason / no-show / expired);
- tour, dates, persons, price, experience / gear / transfer (translated on the page);
- the meeting point + map link;
- the guide's name + phone (**only after the guest confirmed**);
- "Rate the trip" after the last day;
- the guest's requests with their answers.

**Requests** (while open and the trip isn't over):

- **Change dates** needs the new date (today or later), plus optional days / persons;
- **Cancel** and **Message** need a message.

At most 10 open requests per reservation, throttle 6/min. Each request mails the guide in charge (guide panel link) and the site address (admin link): `TourGuestRequestNotification`, English, staff wording.

**Answering** (details modal → Guest requests, or Trip tools → Guest requests → Open reservation): staff with edit, or the guide in charge, writes an optional answer and presses **Done** or **Decline**. The guest gets `TourRequestAnswerNotification` in their language.

- **Done on a cancel request** cancels the reservation.
- **Done on a change request** does **not** move the dates. Edit the reservation first, the hint says so.

The open count is the overview tile `tour_requests_open` (urgent).

The link is in the trip reminder, request answer and confirm-success page. Staff can copy it from the details modal ("Copy the guest's reservation link").

## Mails

All mails are queued on `emails`, use the `climbing` theme and are in the guest's language (`reservations.lang`).

| Mail | When | Content |
|---|---|---|
| Trip reminder `TourTripReminderNotification` | confirmed, open, not completed; check-in within `tour_reminder_days_before` days (today included) | "Your trip starts in N days / tomorrow / today": trip block (tour, dates, persons, meeting point + time + map, guide), transfer line, gear we prepare, "Don't forget" list, manage button, **`.ics` attachment** (all-day event over the trip days, location = meeting point) |
| Review request `TourReviewRequestNotification` | confirmed, open; `tour_review_days_after` days after the last day, at most 30 days back; skipped (but marked) when a review already exists | "How was your trip?" + Rate button |
| Confirmation reminder | unconfirmed, open, `tour_confirm_reminder_hours` after booking | the existing confirm mail once more (`resend_verify_mail`), once |
| Expired `TourReservationExpiredNotification` | at expiry | "We freed the places — Book again" (tour page) |
| Request answer `TourRequestAnswerNotification` | staff answered | done / declined + the answer + manage button |

## Scheduled jobs

`app:tour-tasks`, hourly at :10 (`withoutOverlapping`). Order:

1. **Expire.** Old reservations expire **silently**: only those that reached the age in the last 2 days get the mail, so the first run on old data doesn't mail years of guests.
2. Confirmation reminder.
3. Trip reminder.
4. Review request.

A failed send is reported and retried the next hour (the mark is only set after a successful send).

## Reviews

- **Review page** `/tour_review/{id}/{token}` (noindex): trip stars (required), guide stars, text, display name. Allowed once the trip has started, for confirmed, open reservations. Saving again updates the same row.
- **Tour page:** "What climbers say", hidden without reviews. It shows the average, 5→1 bars, cards (first name + initial, month, stars, guide stars, text) and "More reviews". Near the title there is a "★ 4.8 · 12 reviews" link to it. API: `GET tour_guest/tour_reviews/{tour_id}` (published only, no e-mail / reservation data).
- **SEO:** with at least one published review, the tour JSON-LD becomes `@type: [TouristTrip, Product]` with `aggregateRating`. `Trip` has no `aggregateRating` in schema.org, so the second type is needed.
- **Moderation:** Trip tools → Reviews (staff with `tour_reservation › show`). **Hide** / **Show** needs edit, **Delete** needs del. Reviews start published.
- The details modal shows the reservation's review.

## Trip sheet

Trip tools → **Trip sheet**. On top is the shared [booking calendar](../../FRONTEND/FRONTEND.md#booking-calendar) (`day` mode), the same look as the guide dashboard calendar: every trip as a bar, my days off striped. Click a day and its sheet loads below; click a bar to open the reservation. Staff can filter by guide, which filters the calendar too (`calendar[].guide_id`). Under the calendar, a day header shows the full day name and "today / tomorrow / in N days", with ◀ ▶, Today and Tomorrow buttons and a date field. Staff can also filter by guide (`guide_id`). The sheet lists every open reservation that is on a trip that day (check-in ≤ date ≤ last day):

- **Stat cards** on top: trips (bookings), guests, transfer seats, gear to prepare, not confirmed. Each card turns green, yellow or red with its state.
- **One panel per tour:** persons, transfer seats, meeting point (Georgian when the panel is in Georgian), and a "N group(s) still waiting for gear" pill.
- **One card per guest:**
  - name (opens the reservation) and "Day n of m";
  - persons, tour language, reservation number;
  - a red edge and "not confirmed" while the guest hasn't confirmed;
  - phone and email links, trip answers (experience, gear, transfer);
  - gear ready / not ready (`gear_choice` rent / partial);
  - emergency contact and health notes in a red safety box, the guest's message;
  - for staff, the guide in charge.
- An empty day shows "No trips" with a "See tomorrow" button.

**My reservations** (under My tours, same data `get_guide_panel` → `reservations`, i.e. the Guide page rows): a table with date, tour, guest + tap-to-call/mail contacts, persons, gear, transfer, price (tour + gear, or "on request"), confirmation. Rows have the Guide page colours (red not confirmed, yellow confirmed, green fee unpaid). Filters: Upcoming (default) / Not confirmed / Past / All, with counts. A search box looks in name, phone, email, tour and #id. Clicking a row opens the reservation details. It reloads with the page refresh (after confirming, editing or adding).

**My tours** (bottom of the sheet, for guides; `tour_guide › show`, data `get_guide_panel` → `tours` with `stats`): one card per tour.
- **Card:** role (★ general / helper / in charge only), category, not published, number of guides.
- **Next trip** button: jumps the calendar and the sheet to that day, scrolled up.
- **Results:** bookings, guests, done, rating, this year's money.
- **Buttons:** Details (`GuideTourDetailsModal`), Add reservation with the tour preselected (`TourManualReservationModal`; not for "in charge only" tours unless staff), public tour page.
- **Filters:** All / With upcoming trips / I'm the general guide. Sorted by next trip, then by bookings.

**Print** opens a print-ready page (`tripSheetPrint.js`). Guides see only the reservations in their charge. Staff with `tour_reservation › show` see all of them.

## Transfer seats

Dashboard panel **Transfer seats (next 30 days)**: confirmed, open, not completed reservations with transfer = Tbilisi, summed per check-in date with the tour names (`transfer_seats`). On the guide dashboard it covers only the guide's own reservations. The trip sheet shows seats per tour for the day.

## Guide days off & who gets a new reservation

Trip tools → **Days off**: periods from today on, with a note. Adding one lists the trips the guide already has on those days ("ask the office to switch them"). Staff with `tour_reservation › edit` can manage anyone's periods (`?user_id=`).

`pick_guide(tour, check_in, days)` replaces `main_guide_id` in `TourReservationService::create`. It picks, in order:

1. the general guide, unless off on any trip day;
2. otherwise the first tour guide who is neither off nor busy (in charge of another open trip overlapping those days);
3. otherwise one who is only busy;
4. otherwise the general guide anyway.

Another guide than the general one gets the 15 % fee (`apply_commission`), as with a manual switch.

## Fee statement

Trip tools → **Fee statement**: month picker. Staff with `tour_reservation › show` can also pick a guide from the "per guide" list. It shows:

- the completed reservations with a fee whose `completed_at` falls in the month (tour, guest, persons, price, fee %, paid / unpaid);
- totals per currency: month, paid, unpaid, unpaid in total (all months);
- a Print button.

A guide can only open their own statement (403 otherwise).

## API

| Route | Who | |
|---|---|---|
| `GET tour_guest/manage/{id}?token=` | guest token | manage page data |
| `POST tour_guest/request/{id}` | guest token | new request (throttle 6/min) |
| `GET/POST tour_guest/review/{id}` | review token | review form / save |
| `GET tour_guest/tour_reviews/{tour_id}` | public | published reviews + average |
| `POST set_tour/trip/set_state/{id}` | staff edit / guide in charge | `state`: cancelled / no_show / null, `reason` |
| `POST set_tour/trip/handle_request/{id}` | staff edit / guide in charge | `state`: done / declined, `answer` |
| `GET set_tour/trip/open_requests` | staff (all) / guide (own) | |
| `GET set_tour/trip/trip_sheet?date=&guide_id=` | staff (all, optional guide) / guide (own) | |
| `GET/POST/DELETE set_tour/trip/days_off` | own; others with tour_reservation edit | |
| `GET set_tour/trip/fee_statement?month=&guide_id=` | own; others with tour_reservation show | |
| `GET set_tour/trip/reviews`, `POST/DELETE set_tour/trip/reviews/{id}` | tour_reservation show / edit / del | |

The Season & duration endpoints (`get/save_tour_schedule`) carry `daily_capacity` and the meeting fields. `get_reservation` and `get_guide_reservation` add `status*`, safety fields, `lang`, `requests`, `review`, `manage_url` and the mail marks (`TourReservationService::trip_tool_data`). The dashboard stats add `transfers` and `states`.

## Frontend

- **Shop:**
  - `TourMessageFormComponent` (safety fields, `lang`, capacity check);
  - `TourDatePickerComponent` (`persons` prop, places left);
  - `pages/TourManagePage.vue`, `pages/TourReviewPage.vue`;
  - `items/tour/TourReviewsComponent.vue` on `TourPage`;
  - the confirm page has a closed state + "My reservation".
- **Panel:**
  - Season & duration tab (capacity, meeting point);
  - `TourReservationDetailsModal` (Safety, Guest requests, Reservation state cards);
  - `tour/trip/TourTripToolsPage.vue` (route `tourTripTools`, menu "Tour guide → Trip tools", permissions `tour_guide › show` or `tour_reservation › show`; `?tab=sheet|requests|off|fees|reviews`). It uses the Guide page layout: display-font title, pill tabs with icons and counters (bookings that day, open requests, days off), and under the tabs one line saying what the open tab is for (`admin.tour_trip_tools.help_*`). White panels and stat cards follow the reservations dashboard. Per tab:
    - **requests:** coloured type badge (change / cancel / message), what the guest wants, their message, "Open & answer";
    - **days off:** pick the days on the shared calendar (`range` mode: click the first day, then the last; days before today are locked). Your trips are shown on it, so clashes are visible before you add. The labelled form fields fill in from the calendar and can also be typed. A list shows the length in days;
    - **fees:** a month switcher, cards for the month total, paid, unpaid and unpaid in total, then the table;
    - **reviews:** cards for average rating and hidden reviews, then the reviews list with stars.
  - the reservations dashboard (Transfer seats, Cancelled & no-shows panels);
  - overview tile `tour_requests_open`.

## Online prepayment (evaluated, not built)

Tours could take a deposit through TBC Pay ([online_payment.md](online_payment.md)). Not built yet, because it needs decisions only the business can make:

- deposit % vs full price;
- the refund policy on cancel / change;
- whether "price on request" tours can prepay at all;
- which merchant channel (a tour payment is the guide's money when a helper guide runs the trip, and that channel splits differently from shop orders).

When decided, the plan:

- `tour_payments` rows like `order_payments`;
- a "Pay deposit" button on the manage page after confirmation;
- the gateway callback marks it paid;
- a cancel request answered "Done" asks staff whether to refund;
- no state change for unpaid reservations (the expiry rule stays e-mail based).

## Tests

`tests/Feature/Tours/TourTripToolsTest.php`:

- safety + lang saved;
- capacity (overlap, closed reservations free places);
- state rules + dashboard exclusion;
- guide / stranger permissions;
- guest page tokens + request → staff mail → answer → cancel;
- `app:tour-tasks` (expire with / without mail, confirm reminder, trip reminder once + `.ics`, review request);
- review flow + public list privacy;
- trip sheet scope + day number;
- days off → guide pick + fee;
- fee statement totals + access;
- late confirmation after expiry vs cancelled.
