# Tour reservation: email confirmation & admin notice

Every tour reservation has to be confirmed by the person who made it, from a link mailed to the reservation email (like order confirmation). Until then it is a *declaration*: the guide gets nothing, and the tables show it red. The site address (`sites.email` = info@climbing.ge) gets a "New tour reservation" mail as soon as it is made, like a new order.

**Code:** `app/Services/TourReservationService.php` (the whole flow), `Api/Shop/UserTourReservationController.php` (public), `Api/User/Admin/Shop/TourReservationController.php` (admin), shop page `components/shop/pages/pages/verivficatione_pages/TourReservationVerificationePage.vue`, form `components/shop/items/reservation_forms/TourMessageFormComponent.vue`, admin `user/pages/tour/list/for_admin/AllToursReservationsPage.vue` + `modal/TourReservationDetailsModal.vue`.

## Flow

```
tour page form ──POST create_reservation──► row (verificate = 0)
                                             ├─ mail to reserver: "Please confirm your tour reservation" + button
                                             └─ mail to sites.email: "New tour reservation: <tour>" (says "not confirmed yet")
reserver opens  shop /confirm_reservation/{id}/{token}
   page ──POST reservation_status──► shows tour, date, persons, name, email
   "Confirm reservation" ──POST verify_reservation──► verificate = 1, verified_at = now, verify_method = 'email'
                                             ├─ linked to the account with that email (if there is one)
                                             ├─ mail to reserver: "Your reservation is confirmed" (tour info, trip, price, guide contacts)
                                             └─ mail "Confirmed tour reservation" to info@climbing.ge (sites.email) + the guide in charge ([tour_guides.md](tour_guides.md))
```

- **Logged-in reserver:** the reservation is linked to the account at once (`tour_reservations_users`), but the email still has to be confirmed — same rule for everybody.
- **Guest whose email has an account:** linked on confirmation, not before. (The old code linked and auto-verified any reservation whose email matched an account, so anybody could book in someone else's name.)
- **Added by hand** (phone / WhatsApp… bookings, [tour_manual_reservations.md](tour_manual_reservations.md)): "Confirmed with the guest" means verified at once (`verify_method = 'manual'`). The guide in charge and the site address are mailed; the guest only when "Send the guest an email" is on. Never linked to an account by email. Unconfirmed bookings wait for Verify, or the confirm-link mail if the guest gets an email.
- **Admin "Verify" button** (details modal): `verify_method = 'admin'`, sends the guide + reserver mails.
- **"Resend confirmation email"** (details modal, only while not confirmed): `set_tour/set_reservation/resend_verification/{id}`.
- Confirming twice does nothing the second time (`already_verified`), so no mails are sent twice. `verify()` sets the flag with **one atomic UPDATE** (`WHERE verificate != 1`), so two clicks at the same moment (double click, two tabs) can't both send the mails.
- The form also asks climbing experience, gear and transfer (required). They show in every mail's trip card, on the confirmation page and in the details modals — [tour_gear.md](tour_gear.md).

## Link token

`hash_hmac('sha256', 'tour_reservation|{id}|{lowercased email}', app.key)` — nothing stored; the same idea as the order (`OrderConfirm`) and comment links. Checked with `hash_equals`. A wrong token or a deleted reservation → 404 → the page shows "Link is not valid". The link has no expiry.

URL: `APP_SSH + SHOP_URL + /confirm_reservation/{id}/{token}` (shop route `confirm_tour_reservation`). The old link (`/confirm_reservation/{id}/{email}` on whatever host made the request) had no page behind it and no secret.

## Database (`tour_reservations`)

| Column | Meaning |
|---|---|
| `verificate` | 0 / NULL = waiting for confirmation, 1 = confirmed (old column, still the flag everything reads) |
| `verified_at` | when it was confirmed (new) |
| `verify_method` | `email` (reserver clicked the link) / `admin` (verified or created in the panel) (new) |
| `text` | now `TEXT` (was varchar 191 — the form allows 1000 characters) |
| `verify_sent_at` / `verify_sent_count` | last time the confirmation mail went out / how many times (first send + resends) — the admin timeline (new) |
| `tour_title` / `tour_title_ka` | the tour's title when the reservation was made. Deleting a tour keeps its reservations (`tour_id` → NULL, was `CASCADE`); table and modals then show this title with "(tour deleted)". [Data deletion](../../BACKEND/DATA_DELETION.md) |

Migrations `2026_11_10_120000_add_verification_fields_to_tour_reservations.php`, `2026_11_10_150000_add_verify_mail_tracking_to_tour_reservations.php` (count only goes up when the mail did not throw). Old confirmed rows have `verified_at = NULL`; the table then shows only ✓. Optional backfill:

```sql
UPDATE tour_reservations SET verified_at = updated_at, verify_method = 'admin' WHERE verificate = 1 AND verified_at IS NULL;
```

Rows are now saved with Eloquent, so `created_at` / `updated_at` are filled (the old `insertGetId` left them NULL).

## Endpoints

| Method | Path | Notes |
|---|---|---|
| POST | `/api/set_user_reservation/create_reservation/{tour_id}` | public, reCAPTCHA v3, `throttle:10,1`. Returns `{status: 'verify_email', email, message}` |
| POST | `/api/set_user_reservation/reservation_status/{id}` | public, body `{token}`, `throttle:30,1`. Safe summary only (no phone / address) |
| POST | `/api/set_user_reservation/verify_reservation/{id}` | public, body `{token}`, `throttle:10,1`. `{status: 'verified' \| 'already_verified', reservation}` |
| GET | `/api/set_tour/get_reservation/get_reservation/{id}` | admin, `tour_reservation.show` — details modal: row + `tour` (titles, location, duration, `min_price`, `published`, `public_url`), `guides` (name, email, phone), `accounts` (linked users), `same_email_count` (`TourReservationService::admin_details`) |
| POST | `/api/set_tour/set_reservation/verifiation_reservation/{id}` | admin, `tour_reservation.edit` |
| POST | `/api/set_tour/set_reservation/resend_verification/{id}` | admin, `tour_reservation.edit`; 422 when already confirmed |

## Mails

| Mail | To | When | Template |
|---|---|---|---|
| `ReservationVerifyEmail` | reserver | created (not admin) / resend | `emails/tour/reservation_varification` — details without phone + "Confirm reservation" button |
| `AdminNewReservationNotification` | `sites.email` (fallback `mail.from.address`) | created | `emails/tour/admin_new_reservation` — full details, confirmed or not, "Open reservations" button → user panel `/all_tours_reservations_list` |
| `ReservationSacsesfulNotification` | reserver | confirmed | `emails/tour/reservation_confirmed_client`: "Your reservation is confirmed: <tour>" with the trip (check-in, duration, persons, **price**), about the tour (short description, location, tour length, "Open the tour page"), guide contacts, next steps |
| `ReservationCreatingGuideNotification` | `sites.email` (info@climbing.ge) **and** the guide in charge (`guide_id`). Every guide of the tour only when nobody is in charge. No duplicates. | confirmed | `emails/tour/reservation_confirmed_guide`: "Confirmed tour reservation: <tour> — <date>" with full reserver contact (mailto / tel links), trip, price, message, guide names, "Open reservations" |

**Tone and design:**
- Every mail has a friendly greeting by first name, short plain sentences and a "What happens next" part. It signs off "The climbing.ge team".
- Subjects:
  - "One click left — please confirm your tour reservation 🏔"
  - "You're all set! Your reservation is confirmed: <tour> 🎉"
  - "📬 New reservation request: <tour>"
  - "🎒 New confirmed reservation: <tour> — <date>"
- The trip summary is a rounded card (inline styles, for mail clients) with the tour name on top and rows for 📅 date, ⏱ duration, 👥 group, name, email (plus phone and location for the guide and admin), the message in a white box, and the price in a green box ("On request" when there is no price).
- The guide mail has **Call** and **Email** buttons, and the admin notice has a ✅ / ⏳ status pill.

All share `emails/tour/partials/reservation_table` (tour name, duration, price — see [tour_price_calculator.md](tour_price_calculator.md)). `emails/tour/reservation_completed` was removed (unused). Look and tone of all mails: [global/mail_design.md](../global/mail_design.md). A failing mail is logged (`Tour reservation mail failed`) and never breaks the reservation. Mails are sent in the request (not queued), so the confirm button takes a few seconds.

## Shop page states

`loading` → `invalid` (bad link) · `ready` (details + **Confirm reservation**) → `done` · `already` (opened again later). Done / already show the confirmation time and an "Open my account" button. Phone: the details list stacks.

## Booking form

`TourMessageFormComponent.vue` (tour page).

Laid out as **"Calculate the price and reserve your tour"**: step 1 calculator (duration chips, persons stepper capped by the tour's max group, season calendar — [tour_price_calculator.md](tour_price_calculator.md), [tour_schedule.md](tour_schedule.md)), step 2 your details, then "Reserve · 540 €". The form is full width.

- **Every field is required** — duration, **tour language** (ka / ru / en, see [tour_guides.md](tour_guides.md#tour-language)), check-in date, persons (1 – the tour's max, 100 at most), name, email, phone, country, city and the message (5–1000 characters). Labels have a red `*`, "All fields are required" on top. The same rules are in `TourReservationRequest` (server) and `validate()` (client), so mistakes show under the field before sending; server 422 `errors` (`form_data.email` → `email`) land under the same fields. The first wrong field gets focus.
- Logged in with a complete profile: the contact fields are not shown — a "booking as" box shows name · email · phone · city with an "Edit your profile" link. Incomplete profile: a warning + "Complete my profile" button instead of the form.
- Under the form: "After sending you will get an email — the reservation is complete only after you confirm it".
- **After sending** the form is replaced by a "Check your email to finish the reservation" panel: the email the link went to, 3 steps (open the mail → press Confirm → only then the guide gets it), a spam-folder hint and "Make another reservation" (logged-in users keep their profile fields). The panel scrolls into view.
- No `alert()` any more; errors (reCAPTCHA, server) show inside the form. No reCAPTCHA key configured → the form still sends (the server skips the check too).
- The user comes from `get_auth_user()`.

## reCAPTCHA

A failed reCAPTCHA must not lose a real booking. On 2026-12-20 a guest was stuck on "reCAPTCHA failed to load" with a disabled **Reserve · 400 €** button. A blocked script or a low score (ad blocker, privacy browser, VPN) got `422`, and the form then disabled the button for good.

**Browser** (`services/recaptcha.js`, also usable by other forms):
- The script starts loading when the form opens. It tries `www.google.com`, then `www.recaptcha.net` (Google's other host, open where google.com is blocked). Each host has a 6 s limit, `ready` + `execute` together 8 s.
- `get_recaptcha_token(action)` always resolves with `{token, reason}`; `reason` is `null`, `blocked`, `timeout`, `error` or `not_configured`. A failed load is retried on the next submit.
- The form always sends, with `recaptcha_token` (or null), `recaptcha_reason` and the hidden bot-trap field `website`. The **Reserve** button is never disabled by reCAPTCHA. The notice (`shop.tour.message.captcha_failed`) says what helps (ad blocker / VPN off, reload, or write to info@climbing.ge) and is cleared on the next try.

**Server** (`UserTourReservationController::create_reservation`):

| Case | Result |
|---|---|
| reCAPTCHA not configured / key broken (`ReCaptchaV3Service::isConfigured()` false) | booked as before |
| Token passes (score ≥ 0.5) | booked; the bot-trap field is ignored (browser autofill) |
| No token or score too low, within the limits | **booked**, still needs the e-mail confirmation like every reservation; `Log::warning` + `Log::info` with the reservation id |
| Same, but a limit is used up, or the bot-trap field is filled | `422 {code: captcha_required}`: the form shows the reCAPTCHA notice |

Limits for reservations without a passed reCAPTCHA (`RateLimiter`, counted only when a reservation is **created**, so field mistakes or a full date don't use them up): **3 per IP per hour**, **3 per e-mail per day** (case-insensitive), **20 on the whole site per hour** (constants `UNVERIFIED_*`). The route keeps its `throttle:10,1`; a `429` shows `shop.tour.message.err_too_many`.

Logs: `Tour reservation without a passed reCAPTCHA` (`client_reason`, `had_token`, `result`: `allowed` / `limit_ip` / `limit_email` / `limit_site` / `bot_trap`). Many `limit_site` lines = a bot wave; many `blocked` = something blocks Google for real visitors.

Tests: `tests/Feature/Tours/TourReservationCaptchaTest.php`.

## Admin table

- Column **Confirmation** (`confirm_label`, `services/shop/tourTrip.js`): "✓ Confirmed · 12 Nov, 14:05 · by email" or "⏳ Waiting for the guest · mail sent 12 Nov, 10:00 · 2 times". The same column is in the guide tables (Guide page, My tours reservations, tour details modal).
- Row colors via the table's [`row_marks`](../../FRONTEND/USER_PANEL_TABLE.md#row-marks-row-colors): **red** = not confirmed, **blue** = with another guide, **yellow** = confirmed, **green** = finished but fee unpaid, plain = finished, with a legend ([tour_guides.md › Reservation row colours](tour_guides.md#reservation-row-colours)).
- The "Declarations" tab = not confirmed ones (`get_declarations`).

## Admin details modal

`TourReservationDetailsModal.vue` — opens with the table row at once, then loads `get_reservation/{id}` (small spinner in the head).

| Part | Shows |
|---|---|
| Head | status pill (**Waiting for email confirmation** yellow / **Confirmed** green / **Check-in passed** grey), tour title, `#id · made <date>` |
| Fact tiles | check-in (weekday date, time only when the row has one, "in 12 days" / "today" / "5 days ago"), persons, **duration** (reserved days + the tour's own length text), **price** (the saved `price_total` with "180 € × 3", or "on request" + the tour's "from" price) |
| Email confirmation | timeline: reservation made → confirmation email sent (time, "sent N times"; "not needed" for admin ones; "no record" for old rows) → confirmed (time · by email / by admin) or waiting; **Verify** and **Resend confirmation email** while waiting |
| Reserver | name, email, phone (mailto / tel), from (city, country), linked account(s) or "Guest", "N other reservations from this email" |
| Tour | title → public tour page, "unpublished" chip, location, guide(s) with email / phone |
| Message | the reserver's text, line breaks kept |
| Actions | Send email (mailto with subject "Your reservation: <tour>"), Call, Add to Google Calendar (check-in time or 09:00, 8 h, with tour location), Delete (only with `tour_reservation.del`, inline confirm) |

Design-system tokens only (the old purple / pink gradients, Bootstrap 4 `badge-*` classes and Font Awesome 5 icon names that render nothing in FA4 are gone). Two columns on desktop, one on phones. The eye button passes only the row id — the page finds the row and opens the modal with it (it used to open empty). Verify / delete refresh the list (`@verified`, `@deleted`).

## Other fixes on the way

- `User::reservation()` pointed at a non-existent `tour_reservation_users` table → `tour_reservations_users`.
- `Tour_reservation::users()` relation added.
- "My tours reservations" page (`UserToursReservationsPage.vue`) called a route that does not exist → `set_tour/get_reservation/get_user_reservations`.
- Guide lookup no longer crashes when a tour has no guide.
- `get_reservation/{id}` was a route with no controller method (listed as dead in SECURITY_AND_PITFALLS) — it now serves the details modal.

## i18n

`shop.tour.message.*` (form: placeholders, `err_*`, `sent_*`, `verify_notice`, `all_required`…), `shop.tour.verification.*` (page), `admin.tour.verified_at_col, verified_colon_label, verified_yes, waiting_email_confirm, verify_method_email, verify_method_admin, row_unverified, row_past, resend_confirm_btn, resend_confirm_success, resend_confirm_failed`, `admin.tour.rd_*` (details modal) — en + ka.

## Checking that the mails work

Last full check 2026-12-07 (`TourGearAndTripDetailsTest::test_every_reservation_mail_renders_with_a_working_confirm_link_and_trip_details`). It renders every mail for real (subject + Markdown), because a broken template in a queued mail only fails inside the worker. It checks:
- the confirm button holds `confirm_url()` on `shop_url` with a token that `token_valid()` accepts
- the guest's confirm mail has no phone
- the office notice, the guest and guide "confirmed" mails, and the guide-switch mail all render with the trip rows
- resend counts up while waiting and sends nothing after confirmation
- two racing confirmations send the mails once

All the mails are queued on the `emails` queue. Production's worker runs `--queue=emails,default` ([QUEUE_WORKER.md](../../QUEUE_WORKER.md)). Use the admin Mail page's **Supervisor test** to check a server.

Running the tests as a non-web user: `storage/framework/views` belongs to `www-data`, so a changed Blade template can't be recompiled there ("Permission denied"). Run them with `VIEW_COMPILED_PATH=<some writable dir> php artisan test …`. The web server and the worker (www-data) recompile changed templates themselves.
