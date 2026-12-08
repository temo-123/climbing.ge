# Tour gear & trip details

Before the guide locks in a date they need to know three things: has the guest climbed before, do they have their own gear, and how will they get to the start. The reservation form asks all three, so the guide doesn't have to email for them. Each tour has a **gear list**. Its items come from one **shared catalogue**, so an item made for one tour can be picked for any other tour.

**Code:**
- `app/Services/TourGearService.php`: catalogue, tour list, rent snapshot.
- Model `app/Models/Shop/Tour_gear.php`, `Tour::gears()`.
- `TourReservationService` (`EXPERIENCE`, `GEAR_CHOICES`, `TRANSFERS`, `trip_lines()`).
- Admin tab `user/pages/tour/forms/TourGearEditorComponent.vue` (Edit tour → **Gear**).
- Form `shop/items/reservation_forms/TourMessageFormComponent.vue` (step 2 "Your trip").
- Modals `user/pages/tour/modal/TourReservationDetailsModal.vue` (admin + `guide`).

Migration `2026_12_07_120000_add_tour_gear_and_reservation_trip_details.php`.

## Data

| Table / column | Meaning |
|---|---|
| `tour_gears` | the catalogue: `us_name` (required), `ka_name`, `us_description` / `ka_description` (short note, max 500), `rentable` (guests can rent it from us, default 1) |
| `tour_gear_relations` | which gear a tour needs: `tour_id`, `tour_gear_id` (both CASCADE), `required` (1 = required, 0 = recommended), `sort_order`. Unique per tour + item |
| `tour_reservations.climbing_experience` | `first_time` / `some` / `experienced`. Nothing sent = `first_time`. NULL only on reservations made before this question |
| `tour_reservations.gear_choice` | **required.** With a gear list it is worked out from the answers: `own` = has every item, `rent` = needs every item, `partial` = needs some. Without a list the guest picks `own` / `rent`. NULL only on old reservations |
| `tour_reservations.gear_rent` | JSON snapshot `[{id, us_name, ka_name, rentable}]` of the items the guest **doesn't have** (only items of this tour count). `rentable: false` = missing and not for rent, so the guest must get it elsewhere. NULL when they have everything. The names stay when an item is renamed or deleted later |
| `tour_reservations.gear_ready_at` | "Gear prepared" mark (admin, details modal). NULL = still to prepare (only matters when `gear_choice` is `rent` / `partial`). Migration `2026_12_08_120000_add_gear_ready_at_to_tour_reservations.php` |
| `tour_reservations.transfer` | `tbilisi` (transfer from Tbilisi for the group's persons) / `self` (they drive and meet the guide at the spot). **Required** |

## Admin: Gear tab

Edit tour → **Gear** (6th tab). Every action saves at once, so the tour's main Save doesn't touch it.

- **Gear for this tour:** the list in order (▲▼), "can be rented / bring own", a **Required / Recommended** switch, edit ✏, remove ✕ (removes it from this tour only).
- **Add gear you already have:** the catalogue minus what's already on the tour, with a search box and "on N tour(s)". **Add**, edit, or 🗑 delete from the catalogue (asks first: it leaves every tour; reservations keep the names).
- **New gear / Edit gear:** EN name *, KA name, EN / KA note, "Guests can rent it from us", and for a new item "Required for this tour". Creating it also adds it to this tour. An edit changes the item on every tour that uses it, and the tab says on how many.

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
| POST | `set_tour/add_gear` `{us_name, ka_name?, us_description?, ka_description?, rentable?, tour_id?, required?}` | `tour › edit`: with `tour_id` also adds it to that tour |
| POST | `set_tour/edit_gear/{gear_id}` | `tour › edit` |
| DELETE | `set_tour/del_gear/{gear_id}` | `tour › edit`: links CASCADE |
| GET | `get_tour/get_tour_prices/{tour_id}` | public: `gear` = the tour's list |

## Tests

`tests/Feature/Tours/TourGearAndTripDetailsTest.php`:
- transfer is required, experience defaults to first time
- every gear item must be answered; the missing items (rentable or not) are kept and survive deleting an item
- the gear-to-prepare alert counts confirmed upcoming reservations that need gear, until marked prepared / completed (admin-only mark)
- the catalogue is shared between tours and needs permissions
- the guide details and rows show all data (contacts, message, trip answers, confirmation state), also before the guest confirms
- **every reservation mail renders** with a working confirm link and the trip rows (resend, and nothing sent after confirmation)

## i18n

`shop.tour.trip.*`, `shop.tour.message.err_transfer / err_gear`, `admin.tour_gear.*`, `admin.tour_trip.*`: en + ka.
