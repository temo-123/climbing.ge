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
| Switch / handover / guide removed | **exactly two mails:** the new guide + info@ (the info@ copy has office wording: "🧭 Reservation #N is now with <guide>") | `guide_assigned`: "🧭 A reservation is now yours". Previous guide, who changed it, an optional note, Call / Email buttons when confirmed, the trip card, dashboard link. |
| Reservation confirmed | the guest | `reservation_confirmed_client`: "Your guide" = the guide in charge |

A failing mail is logged (`Tour guide switch mail failed`) and never blocks the switch.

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
- **"My tours reservations"** (`get_user_reservations`): only the reservations in my charge (see [Guide role & Guide page](#guide-role--guide-page)). Unconfirmed rows are yellow.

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
| GET | `set_tour/get_reservation/get_guide_reservation/{id}` | the guide in charge, or `tour_reservation › show`. Read-only details, guest contacts only after confirmation |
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
  - **My reservations on this tour** (`my_reservations` = `TourGuideService::guide_reservations($me, $tour)`, same 60-day window as the page) in the shared admin table: #, date, guest, contact (only after the guest confirms), persons, days, language, price, fee, message (only after confirmation), confirmed ✓/✗, completed ✓/✗. Unconfirmed rows are yellow, past trips muted.
  - "Open the tour page" link, only when the tour is published
- **my reservations table** (`reservations_table`, `TabsComponent`, no bulk selection): upcoming first, then past trips of the last 60 days. Columns: #, tour (click → tour details), check-in, days, persons, guest (click → reservation details modal), contact (**only after the guest confirms**), language, price, fee, confirmed ✓/✗, completed ✓/✗, 👁 details. Unconfirmed rows are yellow, past rows muted. It replaced the upcoming cards and the folded past table.
- the tour details modal photo fills its 16:9 frame (max 420px high) and the thumbs fill theirs. `<site-img>` wraps the `<img>` in `div#image`, which the modal stretches with `:deep(#image)`.
- only reservations with a date are listed

"My tours reservations" (`/user_tours_reservations_list`, menu "Tour guide" → "My tours reservations", `GET set_tour/get_reservation/get_user_reservations`) works for any logged-in guide without admin permissions; the guide mails link there.
- Rows: **only my reservations** — the ones where I'm the guide in charge (`guide_id` = me), on any tour. Other guides' reservations of the same tour are not listed (admins use "All tours reservations").
- Guest email / phone / address / message are **null until the guest confirms** (unless I have `tour_reservation › show`), same rule as the Guide page.
- The guide's reservations dashboard (cards + calendar, `mine`) above the table, as on the admin reservations page.
- Admin table (`TabsComponent`, no bulk selection): #, tour (click → tour details modal), check-in, days, persons, guest (click → details), contact, language, price, fee, confirmed ✓/✗, completed ✓/✗, 👁 details. Rows: unconfirmed yellow, past muted.
- **Reservation details modal** (`user/pages/tour/modal/GuideReservationDetailsModal.vue`, `GET set_tour/get_reservation/get_guide_reservation/{id}` → `TourGuideService::guide_reservation_details`). Allowed only for its guide in charge (`can_see_reservation`), or `tour_reservation › show`. Read-only:
  - status bar (waiting / confirmed / check-in passed / completed, with "in N days")
  - trip: tour (click → tour details modal), location, check-in, duration, persons, language, price (+ per person for group prices), fee, completed
  - guest: name, then phone / email / from, Call / Email buttons and message, but only after confirmation ("Waiting for the guest to confirm" before)
  - guide in charge with ★ and contacts, the tour's other guides, guide change history
  - made / confirmed dates

## Fee & completion

Migration `2026_11_11_120000_add_language_completion_commission_to_tour_reservations.php`.

| Column | Meaning |
|---|---|
| `commission_percent` / `commission_amount` | climbing.ge fee snapshot: **15 %** (`TourGuideService::COMMISSION_PERCENT`) of `price_total` when the guide in charge is **not** the tour's general guide. Amount NULL when the price is "on request" |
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
  - **Reservations table:** Fee ("81 € · unpaid / paid ✓") and Completed columns. Row colours: red = fee unpaid, green = completed, grey = ended but not marked.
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

## i18n

`admin.tour_guides.*`, `admin.tour_fee.*`, `shop.tour.lang.*`, `shop.tour.message.err_language`, `admin.tour_dashboard.by_guide / trips`: en + ka.
