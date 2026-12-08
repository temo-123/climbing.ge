# Complete your profile (social sign-up data + order gate)

Google and Facebook give climbing.ge only **name, e-mail and photo** (and Google first / last name). Birthday, phone and city would need extra permissions (Google People API sensitive scopes + Google verification; Facebook `user_birthday` / `user_location` + App Review; Facebook never shares a phone) and most people never fill them in there — so they are asked for on the site instead.

## Required fields

`ProfileCompletionService::REQUIRED` = `name`, `surname`, `birthday`, `phone_number`, `country`, `city` (same limits as registration; phone `^\+?[0-9 ()\-.]{6,30}$`).

| Where | What |
|---|---|
| `GET /api/auth_user` | `profile_missing: [...]` (empty fields), `profile_required: bool` |
| social login / sign-up responses | `profile_missing` too (the app can show its own form) |
| `POST /api/get_options/complete_profile` | body: the missing fields (others may be sent to correct them) → `{ profile_missing: [], is_underage }`; `422` Laravel errors. In the e-mail gate's `ALWAYS_OPEN` (`api/get_options/*`). |
| shop order | `OrderPlacementService::place_website()` throws `profile_incomplete` (create_order → `400 { code: "profile_incomplete" }`); `quote_website()` adds the issue `{ code: "profile_incomplete", missing: [...] }` → `can_place: false` |

## The form — `ProfileCompleteNoticeComponent.vue` (root of every subdomain, `boot/core.js`)

- **Required mode:** `profile_required` = a Google / Facebook account (`social_accounts` row) with something missing. A modal that can't be closed, asking only for the missing fields; "Log out" is the way out. Not shown on the social password step, legal pages, delete-account and verify pages, or for under-13 accounts (the age notice wins).
- **Checkout mode:** bus event `profile-incomplete` `{ missing }` — any account (also e-mail sign-ups, whose phone / country / city are optional at registration). Can be closed. Checkout step 2 (`orderPaymentPage`) opens it on arrival; step 3 (`orderDeclorationPage`) shows a warning banner with "Complete profile", the summary's block reason, and opens it once on arrival or when create_order answers `profile_incomplete`. On save it emits `profile-completed` → step 3 reloads the quote.

## Profile photo from Google / Facebook

`users.image` is a **file name** in `public/images/user_profil_img/` — until Nov 2026 a social sign-up stored the provider's photo URL there, which showed nowhere. Now `ImageControllService::image_from_url()` downloads it (https only, image, ≤ 5 MB, 8 s) and stores a 1080² webp like an upload. Google photos are asked for at 400 px (`=s400-c`), Facebook `picture.width(400)` (Facebook's default silhouette is skipped). An existing account gets the photo (and name / surname) on its next social login when it has none or still has a URL. Old URL rows: `php artisan app:import-social-avatars [--dry-run]`.

Tests: `tests/Feature/ProfileCompletionTest.php`.
