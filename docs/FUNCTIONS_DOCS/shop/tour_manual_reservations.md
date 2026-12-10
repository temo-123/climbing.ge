# Manual (custom) tour reservations

A guest books outside the website: a phone call, WhatsApp, Viber, Messenger, Instagram, an email, in person, through a partner agency. Staff, or the guide the guest contacted, add the booking in the user panel. From then on it behaves like a website reservation: it shows in every reservation table, the dashboards and calendar, the daily capacity count, trip sheets and transfer seats, the guide's fee, and the revenue and order stats.

## Where

| Who | Where | Can do |
|---|---|---|
| Staff with `tour_reservation › add` | **All tours reservations** → **Add reservation** (above the table) | Any tour, any guide of the tour in charge (or automatic) |
| Staff with `tour_reservation › edit` | Reservation details → **Edit details** | Edit any reservation, website ones too (typos, other dates, group size, agreed price) |
| A guide (`tour_guide › show`) | **Guide page** → My reservations → **Add reservation** | Only tours they are a guide of. The guide is always in charge of their own booking. They can edit only the manual reservations they added. |

## The form (`user/pages/tour/modal/TourManualReservationModal.vue`)

1. **Booking:** tour (`*`) and **Booked via** (`*`): phone, whatsapp, viber, messenger, instagram, email, walk_in, partner, other. There is also a free note, for example "WhatsApp +995 …" or "via agency X".
2. **Guest:** name (`*`) plus a phone **or** an email. Country and city are optional.
3. **Trip & price:**
   - Start date (`*`): any date, so a past trip can be recorded.
   - Days and persons (`*`). Days is a list of the tour's durations, or a number when the tour has no price table.
   - Tour language. Staff can also pick the guide in charge.
   - **Price:** calculated live from the tour's price rules (`quote_price`, the same rule as the server), or switch on **Agreed price** and type it. Gear rent is shown as "+ gear rent X".
   - When the tour has no price for that duration or group size and no agreed price is set, a warning says the booking won't count in the money cards, revenue or guide fee.
   - Over the tour's **daily capacity**, the date is refused with the usual message plus an **Add anyway** tick box (`ignore_capacity`).
4. **Trip details (optional, folded):** experience, transfer, gear per item (? / has it / needs it, or own / rent without a list), emergency contact and phone, health notes, notes. Nothing answered is stored as unknown (`NULL`), not as a default answer.
5. **Status & emails** (add only):
   - **Confirmed with the guest** is on by default. The reservation is verified at once with `verify_method = manual`, and the guide in charge and the site address get the "Confirmed reservation" email.
   - **Off:** it stays "waiting for the guest" (red row) until someone presses Verify in the details.
   - **Send the guest an email** (only with an email):
     - if confirmed, the guest gets "Your reservation is confirmed";
     - if not confirmed, the guest gets the normal email with the confirm link;
     - if this is off, the guest gets nothing.

After saving, the table and dashboard reload and the new reservation's details modal opens.

## Backend

- `POST /api/set_tour/manual_reservation/add/{tour_id}`, `POST …/edit/{reservation_id}`, `GET …/form_data` (tours the user may book, their guides, the sources, `can_pick_guide`). These are in `routes/api/admin/set_shop_routes.php` (`auth:sanctum`) and handled by `Api\User\Admin\Shop\TourManualReservationController`.
- Validation is in `App\Http\Requests\TourManualReservationRequest`. It is looser than the website `TourReservationRequest`. Capacity is checked against the other reservations; when editing, the reservation's own seats are left out.
- Logic is in `App\Services\TourManualReservationService`:
  - `create()` fills the row, applies the tour's price rules or the agreed price, records gear answers and gear rent, and picks the guide in charge (chosen by staff, the guide themselves, or `TourTripService::pick_guide`). It then applies the fee (`apply_commission`), saves, and verifies or sends the confirm mail.
  - `update()` changes the same fields and recalculates price, gear rent and fee. The guide in charge is changed with the existing switch (`assign_guide`, which has its own mails). The source of a website booking can't be set.
  - Permission checks: `can_add()` / `can_edit()`. `allowed_tour_ids()` returns all tours for staff, and only `user_tour` rows for a guide.
- `TourReservationService::verify($r, $method, $mails, $link_account)` chooses which "confirmed" mails go out (`client` / `staff`). Manual reservations pass `link_account = false`: staff typed the email and the guest never confirmed it, so the reservation is **not** linked to an account with that email. The same guard applies to website guests; see [tour_reservation_verification.md](tour_reservation_verification.md).
- The old `set_tour/set_reservation/create_reservation` admin endpoint is removed; nothing called it.

## Data (`tour_reservations`, migration `2026_12_10_130000_add_manual_reservation_fields_to_tour_reservations`)

| Column | |
|---|---|
| `source` | `NULL` = the website form, otherwise one of the sources above |
| `source_note` | free text, max 255 |
| `created_by` | the user who added it. FK to `users`, `NULL` on delete (the reservation is a company record and stays) |
| `price_manual` | 1 = agreed price. `price_details` then holds `{manual: true, total, rule_total}` (`rule_total` = what the price rules would say) |
| `verify_method` | `manual` when added as confirmed |

## Where it shows

- **Details modal:** under the title, an "Added by hand" badge, "via WhatsApp", the note and "Added by Name". The confirmation timeline shows "mail skipped" as for admin-verified bookings. There is an **Edit details** button: staff see it on every reservation, a guide only on the ones they added (`can_edit` in the guide payload).
- **Tables:** the Confirmation column (`confirm_label`, `services/shop/tourTrip.js`) adds "via WhatsApp".
- **Stats, fee, revenue, capacity, trip sheet:** no special case. A manual reservation counts like any other (price + gear rent via `TourReservationService::amount()`).

## Tests

`tests/Feature/Tours/TourManualReservationTest.php` covers:
- a phone booking with only a name and a phone: price from the rules, verified, guide mailed, no account link;
- an agreed price, the guest email on and off, and an unconfirmed booking;
- validation, past dates, and the capacity override;
- guides: own tours only, always in charge, edit only their own manual bookings; plain users refused.
