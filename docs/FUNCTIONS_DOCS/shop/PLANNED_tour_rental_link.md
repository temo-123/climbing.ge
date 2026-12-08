# PLANNED — tour gear ↔ gear rental link

> **Status: not built.** This is the design analysis for a later step. Nothing on this page exists in the code yet. Read it before building the link, and turn it into a normal function page once it's built.

## The problem today

There are two separate gear systems:

| | Tour gear ([tour_gear.md](tour_gear.md)) | Gear rental ([gear_rental.md](gear_rental.md)) |
|---|---|---|
| Catalogue | `tour_gears` (names, note, `rentable`) | `rental_gear` (names, code, deposit, prices per period) |
| Stock | none | `rental_warehouse_gear` per warehouse |
| Who needs what | `tour_reservations.gear_rent` snapshot (items the guest doesn't have) | `rental_items` of a rental |
| Workflow | "Gear to prepare" alert → **Mark gear prepared** | desk: **New rental** form → return at the shop |

When a tour guest needs gear, staff:

1. read the reservation;
2. type the same person and gear again into a new rental;
3. guess whether the gear will be free on the trip dates.

Nothing stops a walk-in customer from renting the last ice axe that a tour guest needs next week.

## Goal

1. Each tour gear item can point to one rental gear item.
2. From a reservation that needs gear, **one click makes the rental**, filled in from the reservation.
3. The pieces are **held for the trip dates**, so the desk can't rent them out.
4. Optional, shown to guests: the rent price per item in the reservation form's gear step.

Gear still goes out and comes back **at the shop**, as now. There is no guest booking form for rentals.

## Data

| Change | Why |
|---|---|
| `tour_gears.rental_gear_id` nullable FK → `rental_gear.id`, `ON DELETE SET NULL` | the link. NULL = not linked (today's behaviour) |
| `rentals.tour_reservation_id` nullable FK → `tour_reservations.id`, `ON DELETE SET NULL` | the rental made for a reservation. A company record, never cascaded |
| `tour_reservations.gear_rent[*].rental_gear_id` | written into the snapshot at reservation time, so a later re-link doesn't change old reservations |

Don't merge the two catalogues. A tour item like "warm gloves" may have no rental counterpart, and rental gear is not all tour gear.

## Algorithm

### 1. Linking (admin)

Edit tour → **Gear** tab → New/Edit gear: a "Rental gear" select from `rental_gear`, with "N in stock" next to each item. A linked item is `rentable = 1` by definition. Unlinking keeps old snapshots unchanged.

### 2. Availability for a period

This needs the **date-based availability** of gear rental, which is built: a rental holds its pieces only from `start_at` to `due_at` (`GearRentalService::rented_map($wh, $except, $from, $to)`).

For a reservation with `check_in = D` and `days = N`:

```
from = D 00:00 − prep_hours   (config shop.tour_rental_prep_hours, default 18: gear goes out the evening before)
to   = D + N days 12:00       (back the next noon)
free(g) = stock(warehouse, g) − Σ quantity of rental_items of g whose rental is
          active AND overlaps [from, to]
```

Two periods overlap when `a.start < b.due AND b.start < a.due`.

### 3. "Make rental from this reservation"

This is a button in `TourReservationDetailsModal` → Trip details, admin only (`gear_rental › add`). It shows only when the reservation is:

- confirmed (`verificate = 1`);
- `gear_choice` is rent or partial;
- has no rental yet (`rentals.tour_reservation_id`).

```
items = reservation.gear_rent where rental_gear_id is set
qty   = reservation.persons for each item       ← the form asks per reservation, not per person:
                                                  default qty = persons, staff can change it
warehouse = the general rental warehouse (select in the form)
form prefill:
  name / surname / phone / email ← reservation contact (+ user_id = reservation.user)
  start_at = from (above), days = N + 1 (check-in day to the day after the trip)
  items    = [{gear_id, quantity}], prices from price_for() as usual
  notes    = "Tour: <title> · <check_in>"
open RentalFormModal with this prefill → staff check → Save
on save: rentals.tour_reservation_id = reservation.id
         reservation.gear_ready_at = now()  (the gear-to-prepare alert clears)
```

Items without a rental link stay in a "Prepare by hand" list in the modal.

**Shortage:** `free(g) < qty` shows a red "only N free on these dates" on the line. The normal save check (422) stops overbooking.

### 4. Holding before the rental exists (optional, phase 2)

A confirmed reservation that needs linked gear can count as a **soft hold** in `rented_map` for its period. It drops out once the rental is made, or the reservation is cancelled or completed.

Phase 1 has no soft holds, only the alert. Soft holds touch every availability number and need their own tests.

### 5. Price in the reservation form (optional)

`GET get_tour/get_tour_prices/{id}` → `gear[*].rent_price = price_for(prices of rental_gear, days)` for the chosen duration. It's computed in JS on duration change from `gear[*].rental_prices`. The form shows "Ice axe — 20 ₾ for 2 days" next to "I need to rent it", and a "Gear rent ≈ X ₾ (paid at the shop)" line under the price. It is **not** added to the tour price. Rent is paid at the shop.

### 6. Return

Return works the same as any rental. A rental with `tour_reservation_id` shows the tour name in the rentals list and links to the reservation. Completing the reservation doesn't close the rental. The gear has to come back at the shop.

## Also later: "Gear for this tour" in the shop

A tour gear item can point to shop products (`tour_gear_products`: `tour_gear_id`, `product_id`). The tour page then shows "Want your own? Buy it in the shop" cards (`MailProductService::product_card` data). The reservation confirmation mail lists them for the items the guest doesn't have.

## Tests to write

- linking / unlinking keeps old snapshots
- overlap: a rental in another period doesn't reduce `free`, an overlapping one does
- making the rental pre-fills, links, marks gear prepared, and refuses a second rental
- the desk can't rent the last piece held by the tour rental for its dates
- permissions: `gear_rental › add` for the button, the guide view never shows it

## Edge cases

- **The reservation date changes** after the rental is made: warn in the modal ("rental dates differ"), don't move the rental by itself.
- **Persons change:** the same warning.
- **A cancelled reservation** with an active, not-yet-started rental: suggest cancelling the rental.
- **The rental gear is deleted:** `tour_gears.rental_gear_id` → NULL. The snapshot keeps the name.
