# Tour gear & trip details

Before the guide locks in a date they need to know three things: has the guest climbed before, do they have their own gear, and how will they get to the start. The reservation form asks all three, so the guide doesn't have to email for them. Each tour has a **gear list**. Its items come from one **shared catalogue**, so an item made for one tour can be picked for any other tour.

**Code:**
- `app/Services/TourGearService.php`: catalogue, tour list, rent snapshot.
- Model `app/Models/Shop/Tour_gear.php`, `Tour::gears()`.
- `TourReservationService` (`EXPERIENCE`, `GEAR_CHOICES`, `TRANSFERS`, `trip_lines()`).
- Admin tab `user/pages/tour/forms/TourGearEditorComponent.vue` (Edit tour → **Gear**).
- Form `shop/items/reservation_forms/TourMessageFormComponent.vue` (step 2 "Your trip").
- Modals `user/pages/tour/modal/TourReservationDetailsModal.vue` (admin + `guide`).

Migrations `2026_12_07_120000_add_tour_gear_and_reservation_trip_details.php`, `2026_12_10_120000_add_rent_price_to_tour_gear.php` (prices).

## Data

| Table / column | Meaning |
|---|---|
| `tour_gears` | the catalogue: `us_name` (required), `ka_name`, `us_description` / `ka_description` (short note, max 500), `rentable` (guests can rent it from us, default 1), `rent_price` (decimal, per person per day, NULL = free / included; only for rentable items) |
| `tour_gear_relations` | which gear a tour needs: `tour_id`, `tour_gear_id` (both CASCADE), `required` (1 = required, 0 = recommended), `sort_order`. Unique per tour + item |
| `tour_reservations.climbing_experience` | `first_time` / `some` / `experienced`. Nothing sent = `first_time`. NULL only on reservations made before this question |
| `tour_reservations.gear_choice` | **required.** With a gear list it is worked out from the answers: `own` = has every item, `rent` = needs every item, `partial` = needs some. Without a list the guest picks `own` / `rent`. NULL only on old reservations |
| `tour_reservations.gear_rent` | JSON snapshot `[{id, us_name, ka_name, rentable, price}]` (`price` = the item's rent price at booking time, null when free / not for rent) of the items the guest **doesn't have** (only items of this tour count). `rentable: false` = missing and not for rent, so the guest must get it elsewhere. NULL when they have everything. The names stay when an item is renamed or deleted later |
| `tour_reservations.gear_price_total` | gear rent of this reservation ([Gear prices](#gear-prices)), kept **apart** from `price_total`. NULL = nothing to pay for gear |
| `tour_reservations.gear_ready_at` | "Gear prepared" mark (admin, details modal). NULL = still to prepare (only matters when `gear_choice` is `rent` / `partial`). Migration `2026_12_08_120000_add_gear_ready_at_to_tour_reservations.php` |
| `tour_reservations.transfer` | `tbilisi` (transfer from Tbilisi for the group's persons) / `self` (they drive and meet the guide at the spot). **Required** |

## Admin: Gear tab

Edit tour → **Gear** (6th tab). Every action saves at once, so the tour's main Save doesn't touch it.

- **Gear for this tour:** the list in order (▲▼), "can be rented / bring own", a **Required / Recommended** switch, edit ✏, remove ✕ (removes it from this tour only).
- **Add gear you already have:** the catalogue minus what's already on the tour, with a search box and "on N tour(s)". **Add**, edit, or 🗑 delete from the catalogue (asks first: it leaves every tour; reservations keep the names).
- Each rentable item shows its price chip ("10 € / day" or "Free"), on the tour's list and in the catalogue.
- **New gear / Edit gear:** EN name *, KA name, EN / KA note, **Rent price (per person / day)** (€, empty = free, disabled when not for rent), "Guests can rent it from us", and for a new item "Required for this tour". Creating it also adds it to this tour. An edit changes the item on every tour that uses it, and the tab says on how many.

## Gear prices

The rent price of an item is **per person per day**: each person needs their own piece, and longer trips cost more.

`gear rent = Σ rent_price of the rentable items answered "I need to rent it" × persons × days`

- Free items (no price) and items that aren't for rent add nothing.
- Server: `TourGearService::gear_price($snapshot, $persons, $days)` → `{per_person_day, total}`, called by `answer_snapshot()` when the reservation is created. The prices are copied into the `gear_rent` snapshot, so a later price change doesn't touch existing reservations.
- Client: `gear_price()` in `services/shop/tourPrice.js` (same rule, live preview only; the server always recalculates).
- `price_total` stays the tour price alone. What the reservation is **worth** is `TourReservationService::amount()` = `price_total + gear_price_total` (null while the tour price is on request), and that amount is used for:
  - the **climbing.ge fee** (15 % for a helper guide, `TourGuideService::apply_commission`) and the guide's **fee statement** (`price`);
  - **revenue stats**: Paid overview / order statistics "Tour bookings" (`PaidRevenueService`) and the reservations dashboard's "Expected" money (`TourReservationService` stats);
  - the **Price** column of every reservation table (`reservation_amount()` in `services/shop/tourPrice.js`), so the fee next to it adds up.
- Mails and the details modal show the split ("Tour X + gear rent Y").

**Where it shows:**
- **Reservation form**, step 2: a "10 € / day" tag per rentable priced item; under the list "Gear rent: 105 € (17.5 € × 3 persons × 2 days)"; the footer summary says "+ gear rent 105 €", and the reserve button shows tour + gear. The "sent" panel shows the saved gear rent (`price.gear_total` in the create response).
- **Mails** (`reservation_table`): in the price box "🎒 + Gear rent 105 € (Ice axe 10 €, Boots 7.5 € × 3 persons × 2 days)" and "Total with gear". With the tour price on request, only the gear rent line. (`TourReservationService::gear_price_line()`, `price_lines()['with_gear']`.)
- **Guest confirmation page:** a "Gear rent" row.
- **Reservation details modal** (admin + guide): the price tile shows the total with gear and "Tour X + gear rent Y". Trip details has a **Gear rent** row (total + "17.5 € × 3 persons × 2 days", or "Free"), the price per day on each missing-item chip, and the price next to each item of the tour's gear list.
- **Tour details modal** (`GuideTourDetailsModal`, admin tours list + guide pages): a **Gear** card with the tour's list and each item's rent per person / day ("Free" / "not for rent"). Payload `get_guide_tour` → `gear`.
- **Reservation tables** (all tours / my tours / guide page / tour details → my reservations): the Gear column adds "+ gear rent 105 €" (`gear_label()` in `services/shop/tourTrip.js`).

## Shop: reservation form, step 2 "Your trip"

Between "Calculate the price" (1) and "Your details" (3):
- **Climbing experience:** chips First time (preselected) / A few times before / Experienced.
- **Climbing gear** * (required):
  - **with a gear list:** one row per item (name, "recommended" / "not for rent" tags, note), each with **I have it / I need to rent it**. For items that aren't for rent the second button says **I don't have it**. **Every** item must be answered, recommended ones too. "I have everything" / "I need everything" fill all rows. Under the list: "N of M answered". Unanswered rows get a red outline when sending.
  - **without a list:** chips "I have all my own gear" / "I need to rent gear".
- **Getting there** * (required): two cards, "Transfer from Tbilisi — We pick you up in Tbilisi (N persons)" and "We'll come ourselves — you drive yourselves and meet the guide at the spot".

The form gets the list from `GET get_tour/get_tour_prices/{id}` (`gear`, next to prices and schedule) and sends only the answers for items on that list. Client checks match the server: transfer required, every gear item answered.

**Validation** (`TourReservationRequest`, also the admin `create_reservation`):
- `climbing_experience` nullable `in:first_time,some,experienced`
- `gear` = `{gear_id: have|need}` (array, values `in:have,need`), `gear_choice` `in:own,rent`
- `withValidator` → `TourGearService::answer_problem()`. With a list, every item needs an answer (error on `form_data.gear`, naming the first unanswered item); `gear_choice` alone isn't enough. Without a list, `gear_choice` own / rent is required (error on `form_data.gear_choice`). The snapshot is built by `TourGearService::answer_snapshot()`.
- `transfer` required `in:tbilisi,self`

## Where the answers show

- **All reservation mails** (`emails/tour/partials/reservation_table`): rows after 🗣 Language, built by `TourReservationService::trip_lines()`:
  - 🧗 Experience
  - 🎒 Gear ("Has all the gear", or "Needs some gear: Ice axe, Gloves (not for rent)")
  - 🚐 Transfer ("Transfer from Tbilisi (3 persons)")
  
  The wording is neutral because the same rows go to guests and staff. Old reservations have no rows.
- **Reservation tables:** Experience, Gear and Getting there columns (labels from `resources/js/services/shop/tourTrip.js`: "✓ Has all the gear" / "Needs: Ice axe, Gloves (not for rent)", "Transfer from Tbilisi" / "Comes on their own") in All tours reservations (+ Declarations), My tours reservations, the Guide page table and the tour details modal → My reservations. Rows come from the reservation row (`toArray`) or `TourGuideService::guide_reservations()`, which carries the trip fields.
- **Guest confirmation page** (`/confirm_reservation/{id}/{token}`): experience, gear ("You need: …"), transfer.
- **Reservation details modal** (admin and guide): the guest's message first, full width; then a **Trip details** card with experience, gear + chips of the missing items ("not for rent" marked), transfer (+ "N seats"), and the tour's gear list with a mark per item: **has** (green) / **needs (rent)** or **doesn't have** (amber). Reservations made before these questions show "— (reserved before this question)".

## Gear to prepare alert

Like open shop orders: a reservation whose guest needs gear stays in an urgent alert until someone prepares it.
- **Counts** (`TourGearService::to_prepare_query()`): `gear_choice` rent / partial, `gear_ready_at` NULL, confirmed (`verificate = 1`), not completed, check-in today or later.
- **Admin home → Tours card** (and the shop dashboard's card): urgent tile "Gear to prepare for guests" (`get_dashboard/get_admin_overview` → `blocks.tours.tour_gear_to_prepare`, `tour_reservation › show`), linking to All tours reservations.
- **Left menu:** the same number as an orange (urgent) badge on "All tours reservations" (`services/adminAttention.js` → `services/menuBadges.js`).
- **Reservations table:** the Gear column adds "✓ Prepared" once marked (row colours follow the [shared rule](tour_guides.md#reservation-row-colours)).
- **Details modal → Trip details:** "Gear: To prepare" / "✓ Prepared · date", with **Mark gear prepared** / Undo (`tour_reservation › edit`, not in the guide view). It posts `set_tour/set_reservation/set_status/{id}` `{gear_ready: bool}` (422 when the guest has all the gear) and refreshes the menu badges (`$bus` `menu-badges-refresh`).

## Endpoints

| Method | Path | Permission |
|---|---|---|
| GET | `set_tour/get_tour_gear/{tour_id}` | `tour › show`: `{gear, catalog}` (catalog items carry `tours_count`) |
| POST | `set_tour/save_tour_gear/{tour_id}` `{items: [{id, required}]}` | `tour › edit`: replaces the list (order = array order, unknown ids skipped, max 50) |
| POST | `set_tour/add_gear` `{us_name, ka_name?, us_description?, ka_description?, rentable?, rent_price?, tour_id?, required?}` | `tour › edit`: with `tour_id` also adds it to that tour. `rent_price` nullable numeric 0–100000 (also on `edit_gear`) |
| POST | `set_tour/edit_gear/{gear_id}` | `tour › edit` |
| DELETE | `set_tour/del_gear/{gear_id}` | `tour › edit`: links CASCADE |
| GET | `get_tour/get_tour_prices/{tour_id}` | public: `gear` = the tour's list |

## Tests

`tests/Feature/Tours/TourGearAndTripDetailsTest.php`:
- transfer is required, experience defaults to first time
- every gear item must be answered; the missing items (rentable or not) are kept and survive deleting an item
- the gear rent is price × persons × days over rentable priced items, kept with the reservation (later price changes don't touch it), apart from the tour price; the fee is 15 % of tour + gear; rent price validation
- the gear-to-prepare alert counts confirmed upcoming reservations that need gear, until marked prepared / completed (admin-only mark)
- the catalogue is shared between tours and needs permissions
- the guide details and rows show all data (contacts, message, trip answers, confirmation state), also before the guest confirms
- **every reservation mail renders** with a working confirm link and the trip rows (resend, and nothing sent after confirmation)

## i18n

`shop.tour.trip.*`, `shop.tour.message.err_transfer / err_gear`, `admin.tour_gear.*`, `admin.tour_trip.*`: en + ka.
