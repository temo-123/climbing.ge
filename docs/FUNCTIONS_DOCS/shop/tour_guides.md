# Tour guides: general guide & guide in charge

Every tour has up to 4 guides. One of them is the **general guide**, who gets new reservations. Every reservation has one **guide in charge**, always one of that tour's guides. That guide can be switched, a whole tour can be handed over, and every change is mailed and logged.

**Code:**
- `app/Services/TourGuideService.php`: all rules.
- Models: `User_tour` (`is_main`), `Tour_reservation` (`guide_id`, `guide()`), `Tour_reservation_guide_change`.
- Admin modal: `user/items/modal/tab_modals/TourGuideRelationModalComponent.vue` (tours list → guides button).
- Details modal card: `TourReservationDetailsModal.vue`.

## Data

| Where | What |
|---|---|
| `user_tours.is_main` | the tour's general guide (one per tour) |
| `tour_reservations.guide_id` | guide in charge (FK users, `nullOnDelete`) |
| `tour_reservation_guide_changes` | history: `reservation_id, from_user_id, to_user_id, changed_by, reason (manual / handover / guide_removed), note` |

Migration `2026_11_11_100000_add_tour_guide_roles_and_reservation_guide.php` backfills existing data: the first guide added (lowest `user_tours.id`) of every tour becomes general, and every reservation gets its tour's general guide.

## Rules

- **Who gets a new reservation:** the general guide, unless they marked those days as days off, then a free guide of the tour (with the 15 % fee). See [tour_trip_tools.md](tour_trip_tools.md#guide-days-off--who-gets-a-new-reservation).
- **Guide in charge may also** cancel / mark no-show / reopen and answer guest requests on their reservations ([tour_trip_tools.md](tour_trip_tools.md#reservation-states)).

- **First guide = general.** `add_guide` sets `is_main` when the tour had no guide, and then also gives reservations that had nobody in charge to that guide. A new tour's creator is its first guide.
- **New reservation** → `guide_id` = the general guide (`TourReservationService::create`).
- **Switch** (`assign`) only to a guide of the reservation's tour, otherwise 422 "This user is not a guide of this tour". It is logged, and mails go out (see below). Switching to the same guide does nothing.
- **Make general** (`set_main`): only the flag changes; reservations stay with their guides.
- **Hand over** (`handover`): a guide becomes general, and optionally every *open* reservation of the previous general guide moves to them (`reason = handover`). The guests can optionally be notified.
- **Remove a guide** (`remove_guide`):
  - if they were general, the next guide (by add order) becomes general
  - their open reservations move to the (new) general guide, with mails (`reason = guide_removed`)
  - past reservations point to the new general guide without mails
  - with no guide left, `guide_id` becomes NULL
- **Open** = check-in today or later, or no date.
- Max 4 guides per tour.

## Mails

| When | To | Template |
|---|---|---|
| Reservation confirmed by the guest (subject "✅ Guest confirmed reservation #N") | **guide in charge** + info@ (sites.email). All tour guides only when nobody is in charge. | `emails/tour/reservation_confirmed_guide`. The trip card shows "🧭 Guide" (name, email, phone). |
| New reservation (admin notice) | info@ | `emails/tour/admin_new_reservation`, also with the 🧭 Guide row |
| Switch / handover / guide removed | **exactly two mails:** the new guide + info@ (the info@ copy has office wording: "🧭 Reservation #N is now with <guide>") | `guide_assigned`: "🧭 A reservation is now yours". Previous guide, who changed it, an optional note, Call / Email buttons and the guest's contacts **also before the guest confirmed** (the text then says they haven't confirmed yet and that another mail follows when they do), the trip card, dashboard link. |
| Reservation confirmed | the guest | `reservation_confirmed_client`: "Your guide" = the guide in charge |

A failing mail is logged (`Tour guide switch mail failed`) and never blocks the switch.

Every tour mail opens with the **tour card** (photo, category, place · duration, the trip's dates · days · persons, "from" price, link) — see [mail_design.md#tour-cards](../global/mail_design.md#tour-cards).

**Guide menu dot:** a guide (`tour_guide › show`) sees a badge on **Guide page** in the left menu: `GET set_tour/get_guide_badge` → `TourGuideService::guide_badge()` = their open reservations (in charge, not cancelled / completed, check-in today or later): orange count for check-in within 7 days, accent for later ones (`services/menuBadges.js`).

## Admin: "Manage tour & guides" modal

Tours list (`AllToursListPage.vue`) → the 👥 button in the **"Manage tour & guides"** column (it was labelled "Guides"; it now carries the modal's name). All editing of guides and reservations is here. The list shows the general guide's name in its "General guide" column.

Next to it, the 👁 **"Tour details"** column (`tour › show`) opens the read-only tour details modal (`GuideTourDetailsModal` with `admin`, the same modal as the Guide page, without "My reservations" and my role). It has no editing functions: guides → "Manage tour & guides", texts / prices → ✏ Edit.

- **Guides:**
  - avatar, name, email / phone
  - a **★ General guide** badge
  - "N open reservation(s) · M in total"
  - **Make general** and remove buttons
  - add a guide with a name / #id search box, plus hints for the first guide and helpers
- **Hand over the tour** (with 2+ guides): choose a guide, "Also move <general>'s N open reservations".
- **Open reservations:** a table with a guide select per row, which switches immediately.
- Also opened from the reservations dashboard table (the **Tour & guides** column, `tour › show`).
- **Permissions:**
  - editing guides needs `tour › edit`
  - the reservations list needs `tour_reservation › show`
  - switching needs `tour_reservation › edit`
  - removing a guide asks for confirmation (and warns that the general guide's reservations will move)

## Admin: reservations

- **Table:** a "Guide in charge" column (`guide_name` from `get_all_reservations` / `get_declarations`).
- **Details modal:**
  - a **Guide in charge** card with name, ★ when general, and email / phone
  - a "Switch to another guide of this tour" select (only that tour's guides) with an optional note for the new guide
  - "Email the guest" (only offered for confirmed reservations)
  - the history, e.g. "Temo → Manana · 10 Nov 2026, 13:26 · switched · by Temo · “note”"
  - the Tour card lists the tour's guides with ★
- **Dashboard:**
  - a **By guide (open trips)** panel with trips, confirmed and persons per guide in charge ("Nobody in charge" in orange)
  - calendar tooltips show 🧭 guide
- **"My tours reservations"** (Guide page → tab 2, `get_user_reservations`): only the reservations in my charge (see [Guide role & Guide page](#guide-role--guide-page)). Row colours: see [Reservation row colours](#reservation-row-colours).

## Endpoints

| Method | Path | Permission |
|---|---|---|
| GET | `set_tour/get_tour_users/{tour_id}` | `tour › show`: guides with `is_main`, contact, open / all reservation counts |
| POST | `set_tour/add_tour_user/{tour_id}` `{user_id}` | `tour › edit` |
| DELETE | `set_tour/remove_tour_user/{tour_id}/{user_id}` | `tour › edit`, returns `moved` |
| POST | `set_tour/set_main_guide/{tour_id}` `{user_id}` | `tour › edit` |
| POST | `set_tour/handover_tour/{tour_id}` `{user_id, move_reservations, notify_clients}` | `tour › edit`, returns `moved` |
| GET | `set_tour/get_tour_open_reservations/{tour_id}` | `tour_reservation › show` |
| POST | `set_tour/set_reservation/assign_guide/{reservation_id}` `{user_id, note?, notify_client?}` | `tour_reservation › edit`, returns fresh details |
| GET | `set_tour/get_reservation/get_guide_reservation/{id}` | the guide in charge, or `tour_reservation › show`. Read-only, all data: contacts, message, trip answers, confirmation status (also before the guest confirms) |
| GET | `set_tour/get_reservation/get_guide_reservation_stats` | `tour_guide › show` or `tour_reservation › show`. The reservations dashboard (`TourReservationService::dashboard_stats($me)`) for **only the reservations in my charge**; tour names only for those tours |
| GET | `set_tour/get_guide_tour/{tour_id}` | `tour_guide › show` **and** a guide of that tour or in charge of one of its reservations, or `tour › show`. Read-only tour details for the Guide page modal (`TourGuideService::guide_tour`) |

## Guide role & Guide page

Migration `2026_11_12_100000_sync_tour_guide_permission_and_guide_role.php`:
- adds the permission `tour_guide › show` and the role **Guide** (slug `guide`)
- grants the permission to Guide and admin
- gives the Guide role to everyone who already guides a tour

Rules:
- **Only users with `tour_guide › show`** (role Guide / Admin, banned users excluded) can be added as tour guides. "Add a guide" lists only them (`GET set_tour/get_guide_candidates`), and `add_guide` refuses anyone else with a 422.
- A new tour's creator is added as its first guide without this check, and then **gets the Guide role automatically** (`TourGuideService::ensure_guide_role`, called by `add_guide` and the legacy `change_user_relation`). Banned users never get it. Without the role the Guide page would refuse them.
- Migration `2026_11_30_120000_sync_guide_role_for_tour_guides.php` repaired old data: everyone in `user_tours` or in charge of a reservation (`guide_id`) without `tour_guide › show` got the Guide role (banned users skipped, idempotent).
- A reservation can be switched only to guides of its tour, as before.

**Guide page** `/guide_page` (route `guidePage`, menu group "Tour guide" (right after Shop Dashboard) → "My tour guide page", `tour_guide › show`, `GET set_tour/get_guide_panel`):
- **same structure as the admin reservations page:** at the top the reservations dashboard (`ReservationsDashboardComponent` with `mine` → `get_guide_reservation_stats`). It shows stat cards (upcoming, waiting, confirmed, expected revenue, unpaid fees, new in 7 days), the **month calendar of my trips** (click a trip → reservation details modal), the month chart and top tours. The "per guide" panel is hidden. It replaces the old three cards.
- **my tours table** — the shared admin table (`TabsComponent`, rows flattened in `tours_table`, no bulk selection) (`TourGuideService::guide_tour_ids`), columns: #id, tour (click → details), category, my role, published ✓/✗, guides count, my upcoming trips (reservations in my charge from today), 👁 Tour details. General-guide rows are accented. Rows: tours I guide **plus tours where I'm only in charge of a reservation** (badge "Reservations in my charge", `in_charge_only`), with a ★ General / Helper badge. Clicking a tour (or a reservation's tour name) opens the **tour details modal** (`user/pages/tour/modal/GuideTourDetailsModal.vue`, `GET set_tour/get_guide_tour/{id}`). It also works for unpublished tours, which have no public page. Guides normally lack `tour › show`, so they can't open the tour editor. The modal is read-only:
  - EN / KA switch for the texts (falls back to English), category, unpublished badge, my role (★ General / Helper)
  - photos with thumbnails, short description and full text
  - facts: location, duration, season, start weekdays, booking lead days, max group size
  - the price list (days × group size, per person / per group / on request)
  - the tour's guides with ★ and phone / email
  - **My reservations on this tour** (`my_reservations` = `TourGuideService::guide_reservations($me, $tour)`, same 60-day window as the page) in the shared admin table: #, date, guest (click → reservation details modal), contact, persons, days, language, experience, gear, getting there, price, fee, message, confirmation, completed ✓/✗, 👁 details. Row colours: [Reservation row colours](#reservation-row-colours).
  - "Open the tour page" link, only when the tour is published
- **my reservations table** (`reservations_table`, `TabsComponent`, no bulk selection): upcoming first, then past trips of the last 60 days. Columns: #, tour (click → tour details), check-in, days, persons, guest (click → reservation details modal), contact, language, experience, gear, getting there, price, fee, confirmation, completed ✓/✗, 👁 details. Row colours: [Reservation row colours](#reservation-row-colours). It replaced the upcoming cards and the folded past table.
- the tour details modal photo fills its 16:9 frame (max 420px high) and the thumbs fill theirs. `<site-img>` wraps the `<img>` in `div#image`, which the modal stretches with `:deep(#image)`.
- only reservations with a date are listed

**My tours: results and table.** Above the tours table are cards for:
- my tours (general guide of N);
- trips done (N upcoming);
- guests this year (total);
- guest rating (average ★, number of reviews, guide stars);
- earned this year: tour price + gear rent of confirmed trips starting this year, with ⚠ "N confirmed without a price" when some can't be counted.

The tours table adds next trip, bookings, guests (confirmed), done, rating and this year's money per tour. It is sorted by next trip, then by bookings. Everything counts only reservations in my charge that aren't cancelled, no-show or expired. The data is `guide_panel()` → `stats` and `tours[].stats`. Reviews are linked to the guide through their reservation (`tour_reviews.reservation_id` → `guide_id`).

"My tours reservations" is now the **Guide page → reservations → tab 2 "All my reservations (full history)"** (`/guide_page?tab=2`, `GET set_tour/get_reservation/get_user_reservations`; tab 1 = 60 days back … ahead from `get_guide_panel`). The old `/user_tours_reservations_list` URL and its menu entry are gone: the URL redirects there, and the guide mails (`TourReservationService::guide_url()`) link there.
- Rows: **only my reservations** — the ones where I'm the guide in charge (`guide_id` = me), on any tour. Other guides' reservations of the same tour are not listed (admins use "All tours reservations").
- Guides see **all guest data from the start**, also before the guest confirms: email, phone, where they're from, message, trip answers. The **Confirmation** column (`confirm_label`, `services/shop/tourTrip.js`) says "✓ Confirmed · 12 Nov, 14:05 · by email" or "⏳ Waiting for the guest · mail sent 12 Nov, 10:00 · 2 times". Row colours: [Reservation row colours](#reservation-row-colours).
- The guide's reservations dashboard (cards + calendar, `mine`) above the table, as on the admin reservations page.
- Admin table (`TabsComponent`, no bulk selection): #, tour (click → tour details modal), check-in, days, persons, guest (click → details), contact, language, experience, gear, getting there, price, fee, confirmation, completed ✓/✗, 👁 details. Row colours: [Reservation row colours](#reservation-row-colours).
- **Reservation details modal**: the **same modal as the admin** (`user/pages/tour/modal/TourReservationDetailsModal.vue` with the `guide` prop; the old `GuideReservationDetailsModal.vue` is gone). It loads `GET set_tour/get_reservation/get_guide_reservation/{id}` → `TourGuideService::guide_reservation_details`, allowed only for the guide in charge (`can_see_reservation`) or `tour_reservation › show`. It shows the same layout as the admin modal:
  - head: status, tour (click → tour details modal), reservation number and date
  - **the guest's message**, full width under the facts (before confirming too)
  - facts: check-in ("in N days"), persons, duration (+ the tour's length text), language, price + breakdown
  - confirmation timeline
  - guest: name, email, phone, from — always (unconfirmed: the note "Waiting for the guest to confirm the reservation by email")
  - **Trip details:** experience, gear, transfer and the tour's gear list ([tour_gear.md](tour_gear.md))
  - tour + its guides (with a **Tour details** button)
  - guide in charge + change history
  - completion & fee
  - Email / Call / Add to Google Calendar
  
  **Read-only:** no verify / resend, no linked accounts or "same email" note, no guide switch, no completion / fee buttons, no delete. `guide_reservation_details` sends the admin field names (`verificate`, `verify_method`, `verify_sent_at/count`, `tour_id`, `tour_title(_ka)`, tour `us/ka_duration`, `min_price`), plus `climbing_experience`, `gear_choice`, `gear_rent`, `transfer`, `tour_gear`. The trip details aren't private, so the guide sees them before confirmation too.
- Opened from: the guide's dashboard calendar, the "My reservations" table (guest / 👁), and the **tour details modal → My reservations on this tour** (guest name / 👁, the modal emits `show_reservation`).
- Admin: a calendar trip that isn't in the current table rows opens by id (`open_by_id`).

## Fee & completion

Migration `2026_11_11_120000_add_language_completion_commission_to_tour_reservations.php`.

| Column | Meaning |
|---|---|
| `commission_percent` / `commission_amount` | climbing.ge fee snapshot: **15 %** (`TourGuideService::COMMISSION_PERCENT`) of `price_total + gear_price_total` (tour price + gear rent, `TourReservationService::amount()`) when the guide in charge is **not** the tour's general guide. Amount NULL when the tour price is "on request". The fee statement's `price` is the same amount |
| `commission_paid_at` | the guide paid the fee |
| `completed_at` | the tour took place. Used for **every** reservation, the general guide's too, which simply have no fee |

- **When the fee is set** (`apply_commission`, on every switch):
  - set when the new guide isn't the general guide
  - cleared when the reservation is (back) with the general guide
  - a handover or a removed guide moves reservations to the general guide, so no fee
  - a **paid** fee is never changed
  - later "Make general" doesn't touch existing snapshots
- **Marking** (`POST set_tour/set_reservation/set_status/{id}` `{completed?, commission_paid?}`, `tour_reservation › edit`, each can be undone): "paid" is refused (422) when the reservation has no fee.
- **Where:**
  - **Details modal:** a "Completion & fee" card with Mark completed / Mark fee paid and the rule text.
  - **Manage tour & guides modal:** a **To settle** list with confirmed past trips not marked completed and unpaid fees, each with buttons.
  - **Reservations table:** Fee ("81 € · unpaid / paid ✓") and Completed columns. Row colours: [Reservation row colours](#reservation-row-colours).
  - **Dashboard:** a **Fees unpaid** card (sum, count, trips to mark completed).
  - **Guide's own page:** a Fee column.
- **Mails:** staff mails (`guide_assigned`, `reservation_confirmed_guide`, `admin_new_reservation`) show an amber **climbing.ge fee · 15%** box ("81 EUR", ✓ paid, "please pay it after the tour"). `guide_assigned` adds a one-line explanation. **Guest mails never show the fee.**

## Tour language

`tour_reservations.tour_language`: `ka` | `ru` | `en`, **required** in the reservation form (`form_data.tour_language`, `in:ka,ru,en`).
- **Form:** chips ქართული / English in step 1.
- **Shown in:** the confirmation page; every reservation mail (a "🗣 Language" row in the trip card, guest and staff); the admin table column; a details modal tile; the Manage tour modal's open reservations; calendar tooltips; the guide's own page.
- Labels: `TourReservationService::LANGUAGES` (mails, English names) and `shop.tour.lang.*` (UI).

## Privacy fix along the way

The public `get_tour/get_all_tours` and `get_tour/{lang}/{url_title}` used to send every guide's **whole** user row (email, phone, address…) to anyone. They now send only `id, name, surname, image`, general guide first. `get_tour/get_guide/{id}` (the public guide profile) returns the same public fields as team members: `name, surname, image, member_status, city, country, my_bio, email, sites`.

## Toasts

The tour admin components (details modal, Prices tab, Season & duration tab) used `this.$notify`, which the user panel doesn't have, so their success and error messages never showed. They now use the app toast: `this.$bus.$emit('toast', { type, message })`.

## Reservation row colours

Cancelled / no-show / expired reservations are grey (`cg-row-muted`), before every other colour ([tour_trip_tools.md](tour_trip_tools.md#reservation-states)).

Every reservation table uses the same colours, one per row, first match wins (`reservation_state()` / `reservation_row_marks()` / `reservation_row_class()` in `resources/js/services/shop/tourTrip.js`):

| Colour | When |
|---|---|
| 🟢 green (`table-success`) | the trip is **finished** and the guide hasn't paid the climbing.ge fee yet |
| plain | the trip is **finished** (fee paid, or no fee) |
| 🔴 red (`table-danger`) | **not confirmed** by the guest yet |
| 🔵 blue (`table-info`) | **with another guide**: a helper guide (not the tour's general guide) is in charge, so there is a fee. **Admin tables only** |
| 🟡 yellow (`table-warning`) | **confirmed** |

"Finished" = marked completed, or the trip's last day (check-in + days − 1) is before today. Tables: All tours reservations + Declarations (admin), Manage tour & guides → open reservations / To settle (admin), My tours reservations, Guide page, tour details modal → My reservations (guides). The table legend shows the chips with counts.

## i18n

`admin.tour_guides.*`, `admin.tour_fee.*`, `shop.tour.lang.*`, `shop.tour.message.err_language`, `admin.tour_dashboard.by_guide / trips`: en + ka.
