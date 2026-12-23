# Mail design (all emails)

Every email climbing.ge sends uses one look that matches the site, and one friendly tone. Laravel's mail layout is published to `resources/views/vendor/mail/` and themed with `climbing` (`config/mail.php` → `markdown.theme`), so **any** `->markdown(...)` mail, and also the default `->line()` notification layout, gets it automatically.

## Look

| Part | File | What |
|---|---|---|
| Theme CSS | `vendor/mail/html/themes/climbing.css` | site palette: ink `#15212b`, stone `#56646e`, chalk `#f5f3ee` page, line `#e3ded4`, guide blue `#1f93b0`, shop green `#18a06f`, hold yellow `#ffc233`, footer `#484848`. Manrope body, Barlow Condensed `h1`, uppercase `h2` section labels, round pill buttons, chalk panels with a blue left edge. Laravel inlines it into each mail. |
| Header | `vendor/mail/html/header.blade.php` | **full-width** dark granite band, white logo, "CLIMBING IN GEORGIA", then the blue / yellow "rope" stripe (70 / 30), like the site navbar |
| Body | `vendor/mail/html/layout.blade.php` | white rounded card, 600 px wide (100 % on phones), Google Fonts link (Apple Mail etc. show it; others fall back to system fonts) |
| Footer | `vendor/mail/html/footer.blade.php` | **full width like the site footer:** the mountain ridge across the whole mail over the `#484848` band (content centred, 600 px), the logo, links (Guidebook • Shop • Blog • Summits, built from `APP_SSH` + `*_URL`), a note ("You're getting this email because…" — set in `message.blade.php`), © line |

Buttons: `['color' => 'primary']` (blue, default), `success` (green), `error` (red), `dark`.

### Delivery guard (`app/Services/MailGuardService.php`)

It runs on every outgoing mail (`MessageSending`, registered in `AppServiceProvider`):
1. **Banned users get no mail.** Any To / Cc / Bcc address of a user with the `ban` role is removed, and the mail is cancelled when no To is left. This covers notifications, mailables and on-demand routes.
2. **Images are embedded.** The theme images (`/images/email/*.png`) are attached as CID inline images, so the header logo and the mountain footer show in every client even when the site URL can't be reached (local dev, Mailtrap, image proxies).

Also step **1b**: a mail carrying `X-CG-Notification` (every notification mail) skips recipients who turned all notification e-mails off — [user/notification_mute.md](../user/notification_mute.md).

### Images

Mail clients (Gmail, Outlook) don't show SVG, so the footer uses PNGs made from the site files, served from `config('app.url')`:

- `public/images/email/mountains.png`: 2400×340, a transparent 2× render of `public/images/svg/mountains.svg` repeated like the site footer (`background-size: 800px 170px`)
- `public/images/email/logo-white.png`: the header logo (`images/site_img/site_logo/header logo.png`) inverted to white, 2×

To rebuild them, render the same HTML in headless Chromium with `deviceScaleFactor: 2` and `omitBackground: true`.

## Tone

Every mail follows the same pattern:
- a friendly title with one emoji
- a greeting by name when the mail has it
- short plain sentences
- what happens next / what to do, with one clear button
- a small grey "didn't do this? ignore it" line on confirmation mails
- the sign-off "The climbing.ge team"

Subjects follow the same style.

| Mail | Template | Subject |
|---|---|---|
| Welcome (when the address is confirmed: [welcome_email.md](welcome_email.md)) | `emails/userWelcomeMessage` | Welcome to climbing.ge! 🎉 |
| Confirm account email | `emails/auth/verify_email` (`App\Notifications\VerifyEmail::toMail`) | Please confirm your email ✉️ |
| Password reset | `emails/auth/reset_password` (`ResetPassword::toMailUsing` in `AppServiceProvider`) | Reset your climbing.ge password 🔑 |
| Comment: confirm email | `emails/comment/comment_email_varification` | One click to publish your comment ✍️ |
| Comment: reply | `emails/comment/comment_answer_notificatione` | 💬 Someone replied to your comment (KA: 💬 შენს კომენტარს უპასუხეს, for `lang = ka` authors) |
| Comment: hidden | `emails/comment/hide_comment_notification` | Your comment was hidden |
| Comment: report decision | `emails/comment/comment_complaint_decision_to_decisione_notification` | We looked at your report ✅ |
| Comment reported (admin) | `emails/comment/admin_complaint_notification` | 🚩 A comment was reported |
| Order: confirm | `emails/order/order_confirm` | Please confirm your order 🛒 |
| Order: status (every status except "Order Complete") | `emails/order/order_status_notification` | Your order #N has an update 📦 |
| Order: complete + review request (once) | `emails/order/order_completed` | Your order #N is complete 🎉 How did it go? |
| New order (admin) | `emails/order/admin_order_decloration_notification` | 🛒 New order #N from <name> |
| Custom product: buyer | `emails/order/castom_prodaction/castom_prodactio_completed` | Thanks for your request! 🙌 |
| Custom product: seller | `emails/order/castom_prodaction/seler_castam_prodaction` | 📦 New order request: <product> |
| Role / permission change | `emails/permission/reservation_completed` | Your access on climbing.ge was updated 🔑 |
| Tasks | `emails/task/task` | New task for you 📋 / Your task is done ✅ |
| Content notifications, back in stock (footer link "Choose which alerts you get" + `List-Unsubscribe` header → user page `/options?tab=notifications`) | `emails/user_notifications/article_event_notification` | (set by the sender) |
| Seasonal campaign picks ([user/seasonal_campaigns.md](../user/seasonal_campaigns.md)) | `emails/seasonal/seasonal_campaign` | (set per campaign, EN / KA) |
| Following a service | `emails/FollowingNotificationMessage` | (set by the sender) |
| Contact form message | `emails/message` | (set by the sender) |
| Tour reservations (4 mails) | `emails/tour/*` | see [shop/tour_reservation_verification.md](../shop/tour_reservation_verification.md) |
| Tour guide switch (3 mails) | `emails/tour/guide_assigned`, `guide_unassigned`, `guide_changed_client` | 🧭 A reservation is now yours… / Reservation #N moved to another guide / Meet your new guide… 🧭 — [shop/tour_guides.md](../shop/tour_guides.md) |

Removed as unused: `emails/UsersAndFollowersNotificationsMessage` and `emails/tour/reservation_completed`. The contact form mail (`emails/message`) used to be indented, so it showed as a raw code block; it's fixed.

## Product cards

Every mail about products shows them like a shop, not as plain text (`app/Services/MailProductService.php` + partials in `resources/views/emails/shop/partials/`):

| Partial | Looks like | Used by |
|---|---|---|
| `product_grid` | 3 per row: photo, red "−N%" pill, name (link), **sale price** + ~~old price~~; optional heading and "and N more →" link | "Sale is coming" ([shop/sale_campaigns.md](../shop/sale_campaigns.md)) |
| `product_card` | one big card: photo left, name, variant, price + ~~old price~~ + "−N%", "View product →" | Back in stock ("Back in stock 🎉", the awaited variant, link opens it with `?option=`), new product / favourite product alerts (`NotificationDispatchService::sendOnce` for a `Product`), custom-production request to the seller (the variant the buyer picked) |
| `order_lines` | the order's items: **the ordered option's own photo** (a combination: its own photo (`combinate_product_option_images`) → its first part with a photo → a part the order took (`order_products.combination_options`, survives a deleted combination); no photo → the product's first; only files on disk), name (link, opens the ordered option with `?option=`) + variant chip, "Includes: A + B" for a combination, "🛠 Made to order" for custom-production products, "2 × 30 ₾" + ~~old price~~ + "−N%" pill, line total; then Products / Discount (N%) / Delivery / **Total** | Order confirm, order status update, order complete, order auto-cancelled, new order (admin) |

- **Prices:** cards use today's shop price (own discount or a running big sale, never stacked, `ProductService::option_sale_price`). Order lines use the order's snapshot (`OrderService::line_items` / `totals`, the same numbers as the order screens), so a later price change never alters an order mail.
- **Photos:** the first option photo (the mail's variant first), absolute URL on the shop host (`/images/product_option_img/…`). Only photos whose file is on disk count (`MailProductService::photo_exists`): an `option_images` row whose file is gone is skipped, so the mail falls back to the option's next photo, then the product's other options, and never embeds a broken image. No photo → a 🧗 tile.
- **Money:** `MailProductService::money()`: "175 ₾", "17.50 ₾", "1 000 ₾".
- **Language:** product names in the mail's language (KA → EN fallback); the order mails are English.
- **Old queued jobs:** `UserNotifications` takes an optional 5th argument `['product' => card, 'heading' => …, 'product_cta' => …]`; jobs queued before it render the plain mail. The admin "new order" mail without an order id renders without the list.
- Tests: `tests/Feature/Orders/ProductMailCardsTest.php`.

## Tour cards

The tour twin of the product cards (`app/Services/MailTourService.php` + `resources/views/emails/tour/partials/`). Data: `MailTourService::card($tour, $loc, $utm, $reservation)` → `{title, category, place, duration, price, url, image, trip, labels}` in the mail's language (KA → EN fallback); `for_reservation($r, $loc)` returns null when the tour is gone and never throws (a broken card never stops a mail).

| Partial | Looks like | Used by |
|---|---|---|
| `tour_card` | one big card: tour photo left (🏔 tile without one), green category pill, name (link), 📍 place · ⏱ duration, "Trip: 12 Jul 2026 · 2 days · 3 persons" (reservation mails), "from 100 EUR" / "100 EUR-დან", "View tour →" | **every tour mail about one reservation**: new reservation (admin), guest confirmed (guide), guide assigned, reservation confirmed (guest), verify e-mail, expired, request answered, guest request (staff), trip reminder, review request; the "new tour" alert (`NotificationDispatchService::sendOnce` for a `Tour` → `article_event_notification`); a seasonal tour campaign with one tour |
| `tour_grid` | 2 per row: photo, category pill, name, place, "from" price, "View tour →" | seasonal tour campaigns with 2–3 tours |

- Reservation mails using `partials/reservation_table` get the card from `TourReservationService::mail_data()['tour_card']` (the table then drops its own "Tour" row; "About the tour" in the guest confirmation keeps only the description and button). Guest mails get it from `TourGuestMailService::data()['tour_card']` via `guest/trip_block` (or directly in `review_request`); the staff guest-request mail gets `$tour_card`.
- Photo: the tour's first `tour_images` row, absolute on the shop host (`/images/tour_img/…`). Price: `tours.min_price` in the tour's currency (`TourPriceService::format`, currency code — the ₾ sign is missing in many mail fonts).

## Language of the order mails

The buyer's order mails are in Georgian when the buyer's account has `users.lang = 'ka'`, otherwise in English:

- order confirm (`OrderConfirm`);
- status update (`OrderStatusNotification`);
- order complete + review request (`OrderCompletedNotification`);
- the custom-production thank-you (`BuyerCastamProdactionNotification`).

The texts and subject are chosen in the notification class and passed to the template as `$l`. The language comes from `MailProductService::buyer_locale($notifiable, $order)`, which uses the notified user. A mail routed to an address only (custom orders) uses the order's buyer (`OrderReviewService::buyer`).

In Georgian mails:

- product names, the item list's totals labels (`order_lines` → `labels`) and the status (`MailProductService::order_status_label`) are in Georgian;
- product links open `/ka/product/…`.

The admin "new order" and seller mails stay in English.

## Adding a mail

Use `->markdown('emails/...')` with `@component('mail::message')` and follow the tone above. Don't indent lines inside the template (Markdown turns indented lines into code blocks), and use `@component('mail::panel')` for a facts box. The header, footer and theme come for free.
