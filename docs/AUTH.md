# Authentication & Authorization

---

## Table of Contents

- [Registration](#registration)
- [Login](#login)
- [Social OAuth](#social-oauth)
- [Email Verification](#email-verification)
- [Password Reset](#password-reset)
- [Session & Token Management](#session--token-management)
- [Account Deletion](#account-deletion)
- [Middleware](#middleware)
- [Role & Permission System (CASL + Spatie)](#role--permission-system)
- [Frontend Auth Flow](#frontend-auth-flow)

---

## Registration

**Endpoint:** `POST /api/register`  
**Controller:** `App\Http\Controllers\Auth\RegisterController@apiRegister`

### Request

```json
{
  "name": "John",
  "surname": "Doe",
  "country": "Georgia",
  "city": "Tbilisi",
  "phone_number": "+995500000000",
  "birthday": "1995-04-21",
  "email": "john@example.com",
  "password": "secret123",
  "password_confirmation": "secret123",
  "lang": "us"
}
```

`birthday` (`YYYY-MM-DD`) is **required** (`date|before:today|after:1900-01-01`) since November 2026 — both web forms ask for it and the mobile app must send it. `country`, `city` and `phone_number` are **optional** (nullable) — the quick sign-up in the login modal only asks for name, surname, email and password; the profile checklist on the dashboard asks for the rest later. `password` requires `min:8` (not 6). `lang` is optional (`us` or `ka`, defaults to `us`) and sets the user's stored locale preference, used for email language later.

If `GOOGLE_CAPTCHA_V3_*` is configured (`ReCaptchaV3Service::isConfigured()`), the request must also include a `recaptcha_token` that passes `verifySmart()`, or registration fails with `422`.

### Process

1. Validates the fields above; the email-uniqueness check also rejects emails belonging to an already-banned user (`isBanned()`), even if that account no longer exists in a usable state.
2. Creates `User` record with hashed password.
3. Creates a `user_notification` record with all notification types enabled by default (only if one doesn't already exist for this user — relevant for the guest-linking case below).
4. Assigns the default `user` role.
5. **Links any pre-existing guest activity to the new account by email** — see [Guest Data Linking](#guest-data-linking) below. This runs on every registration, not just ones that had prior guest activity.
6. Fires `Registered` (queues the verification email) — wrapped in try/catch: **registration still succeeds even if the email fails to send** (SMTP down, rate-limited, etc.); the failure is only logged (`report($e)`), and the user can retry via "resend verification email" once logged in.
7. Logs the user in immediately and returns a Sanctum token + user data — the user can log in and browse before verifying, but every write (comments, reviews, ascents, follows, favorites, reservations, orders, the user panel…) is refused and the user panel shows only the "verify your e-mail" page until the email is verified — see [Unverified accounts](#unverified-accounts-what-is-gated).

### Response

```json
{
  "token": "1|abc123...",
  "user": { "id": 1, "name": "John", "email": "john@example.com", ... },
  "message": "Registration successful. Please check your email to verify your account."
}
```

Status `201`. Validation failures return `422` with `{ "message": "Validation failed", "errors": {...} }`.

### Guest Data Linking

**Service:** `App\Services\GuestDataLinkingService::link_all($user)` — called **only once the address is proven**: in `VerificationController::verify()` right after `markEmailAsVerified()`, and in social login (`SocialController::login_or_register()`, the provider has verified the address — for a new account and when an unverified account is claimed). Registration itself does **not** link anything: linking at sign-up let anyone register someone else's e-mail and take over what that person did as a guest (donations, comments, partner-organization membership and its member list).

Before an account exists, the site lets guests do a few things by just typing an email: submit a summit ascent (`POST /api/summit/ascent/{id}`, no auth), leave an article comment as a non-registered commenter, or make a donation. When that same email later becomes a verified account, this service retroactively attaches all of that prior activity to it, and cleans up the now-redundant guest record:

| Guest activity | Linked by matching `email` on... | Effect |
|---|---|---|
| Donations | `donations.email` where `user_id IS NULL` | Sets `donations.user_id` |
| Summit ascents | `summit_ascents.email` | Creates a `summit_ascent_users` row (so it shows up in the new account's ascent history / [Climber Profile](CLIMBER_PROFILE.md)) |
| Article comments | `comments.email` | Creates an `article_comment_user` row **and** force-publishes the comment if it wasn't already (`published = 1`) |
| Non-registered commenter record | `non_registered_commenters.email` | Deleted — the user now has a real account with its own notification preferences |

This means a climber who logged ascents or left comments as a guest, then registers later with the same email, sees that history appear on their profile immediately — no manual re-linking. Added by `database/migrations/2026_08_15_153533_add_user_id_to_donations_table.php` and the `2026-08-15` "Fixed registration buigs" commits; there is no equivalent teardown if a user later changes their email, so a changed email silently stops matching any *new* guest activity (existing linked rows are unaffected).

---

### Legal pages (Terms of Use, Privacy Policy)

The registration form requires two checkboxes — Terms of Use and Privacy Policy — before **Register** is enabled; each label opens a modal with the full text and an "I agree" button that ticks the box. This is frontend-only: `POST /api/register` does not receive or store the consent (the mobile app uses the same endpoint).

Texts live in `locale_sites` (site data, editable in the admin site-info page) under the slugs `terms_of_use` and `privacy_policy` (`us_data` / `ka_data`, HTML). Initial content: `privacy_policy` is added by migration `2026_10_18_130000_add_privacy_policy_to_locale_sites.php` (only if missing; contact email from `sites.email`); the full `terms_of_use` text is in `docs/BACKEND/sql-imports/legal_pages.sql` (set `@contact_email` first). They're rendered by `global_components/LegalDocumentComponent.vue`, which tries a subdomain-specific slug first (`shop_terms_of_use`, `user_privacy_policy`, …) and falls back to the shared one, and keeps line breaks for plain-text content. Every subdomain serves `/terms_of_use` and `/privacy_policy` with its own `TermsOfUsePage.vue` (`doc` route prop); both are linked from `FooterBottomTextComponent.vue` — the shared footer row on **every** service (guide, shop, blog, summit, films, user portal) with Terms of Use · Privacy Policy · Donation Terms (`/donation_terms`, same page component with `doc: 'donation_terms_of_use'`) · Delete account (link to `user.climbing.ge/delete-account`) — and from every About Us page (`global_components/LegalLinksComponent.vue`), and are public on `user.climbing.ge` (`userPublicRoutes` + `authNeutralRoutes` in `boot/core.js`). Play Console privacy policy URL: `https://climbing.ge/privacy_policy`.

**Current legal texts**: `docs/BACKEND/legal_texts/privacy_policy_{us,ka}.html` and `terms_of_use_{us,ka}.html`, published with `docs/BACKEND/sql-imports/publish_legal_texts.sql` — **not** through the admin site-info editor: it's Quill, which rewrites/drops `<ul>`, nested lists and `<code>` on paste (this emptied the live policy's lists in October 2026). The SQL backs up the rows it overwrites (`<slug>_backup_20261019`) and also sets `guide_terms_of_use` (the override actually shown on climbing.ge/terms_of_use) to the new terms + the existing "Part II: UIAA Mountain Ethics Code of Conduct"; the other `*_terms_of_use` overrides (shop, blog, films, summit, user) are left as they are. Texts — minimum age 16 in both, camera for summit QR codes and offline-upload notifications in the privacy policy, content rules + reporting in the terms. Earlier **privacy policy updates** shipped as a new migration that overwrites the text (latest: `2026_10_19_100000_update_privacy_policy_for_mobile_apps.php`, contact email from `sites.email`; `down()` is a no-op); `docs/BACKEND/sql-imports/privacy_policy_update.sql` holds the same text as a manual alternative. Earlier migrations are never edited. Current version covers the website and both apps — **Climb Georgia** (guidebook, `ge.climbing.app`) and the training app — with sections for donations, mobile-app permissions and on-device data, analytics (Google Analytics on the web, Google Analytics for Firebase in the apps: pseudonymous, app-instance id), and account deletion including the keep-anonymously option. Keep it in sync with the Play Console Data safety form.

**Donation legal texts** — **set aside until the legal details are available**: migration `database/migrations_pending/2026_10_19_110000_update_donation_legal_texts.php` (outside `database/migrations`, so a plain `php artisan migrate` and deploys skip it). Values from `ORGANIZATION_*` in `.env` via `config/organization.php` (legal name us/ka, registration number and address us/ka are required — the migration throws if they're missing, so placeholders are never published; tax status and email are optional). To apply: set the values, `php artisan config:clear`, then `php artisan migrate --path=database/migrations_pending/2026_10_19_110000_update_donation_legal_texts.php`. `docs/BACKEND/sql-imports/donation_legal_texts.sql` is the manual alternative. The texts: `organization_legal_info` (legal name, NNLE / ა(ა)იპ form, identification code, address, email — shown under "Organization Contacts" on the guide About page, hidden while empty; row created empty by `2026_10_18_150000_add_organization_legal_info_to_locale_sites.php`), `donation_terms_of_use` (donation modal + mobile app: voluntary, gift with nothing in return, refund rule, TBC Bank handles card payments), and the privacy policy's "Donations" section (form fields name/surname/email/phone/country/age/comment + amount; card data only at TBC Bank). The privacy policy's Donations section is part of `privacy_policy_update.sql`.

---

## Login

**Endpoint:** `POST /api/login`  
**Controller:** `App\Http\Controllers\Auth\LoginController@apiLogin`

### Password Encryption

Passwords are encrypted client-side before transmission using **RSA + JSEncrypt**. The public key is **fetched**, not hard-coded: `GET /api/login/public_key` → `{ public_key }` (cached 1 h; frontend helper `services/auth/loginKey.js`).

```javascript
import { get_login_public_key } from '../../services/auth/loginKey.js'
const encrypt = new JSEncrypt()
encrypt.setPublicKey(await get_login_public_key())
const encryptedPassword = encrypt.encrypt(plainPassword)
```

**Key pair** (`App\Services\Auth\LoginRsaService`, config `auth.login_rsa`):
- current pair: `storage/app/keys/login_private.pem` / `login_public.pem` — git-ignored, created with `php artisan auth:login-keys` (`--force` to rotate). The web server user must be able to read the private key (`chown www-data`); until it can, the endpoint keeps serving the legacy public key so login never breaks.
- legacy pair: `storage/framework/private.key` / `public.key` — it was committed to the public repo, so treat it as known. It is still tried after the current key while `LOGIN_RSA_ALLOW_LEGACY` is true (default), because older mobile-app builds embed its public key. Set `LOGIN_RSA_ALLOW_LEGACY=false` once every client fetches `/api/login/public_key`, then delete the legacy files.
- The RSA layer only hides the password inside the request; HTTPS is what actually protects it.

### Request

```json
{
  "email": "john@example.com",
  "password": "<RSA-encrypted-base64-string>"
}
```

### Process (`LoginController::apiLogin`)

1. If `GOOGLE_CAPTCHA_V3_*` is configured, requires a `recaptcha_token` that passes `ReCaptchaV3Service::verifySmart()` — same as registration, `422` on failure. The frontend (`LoginComponent.vue`) fetches this token client-side via `grecaptcha.execute(key, {action:'login'})` before ever POSTing.
2. `LoginRsaService::decrypt()` — current key, then the legacy key (see above). No readable key → `500 {"message":"Server configuration error"}`; decrypt failure → `400 {"message":"Invalid encrypted password"}`.
3. Validates credentials with `auth()->attempt($credentials, $request->remember)` — this uses Laravel's **default** guard purely to verify the email/password pair against the `users` table; it is not the same as being authenticated for the rest of the request (see [Common Backend Pitfalls](../CLAUDE.md#common-backend-pitfalls) for why the default guard is generally *not* safe to rely on elsewhere in this codebase — login is the one legitimate exception, since it's establishing identity fresh, not reading an already-authenticated user).
4. On success, checks `$user->isBanned()` — if banned, logs the just-established session back out (`auth()->logout()`) and returns `403` with an `alert` object (`type/title/message/icon`) the frontend renders as a toast.
5. **`$user->tokens()->delete()`** — every prior Sanctum token for this user is revoked before a new one is issued. Logging in on a new device/browser silently invalidates every other active session for that account; there is no "active sessions" list to review this or opt out of it.
6. Creates a new token (`createToken('authToken')->plainTextToken`) and returns it.
7. Every attempt is logged: a successful login logs `Login successful for user: {email}`, a bad-credentials attempt logs `Login failed for email: {email}` and returns `422 {"message":"auth.failed"}` (a raw translation key string, not a human-readable message — the frontend is expected to run it through i18n), and an unexpected exception is caught, logged with file/line, and returns a generic `500`. The handler also logs every incoming request's IP, scheme, `X-Forwarded-Proto`/`X-Forwarded-Ssl`, user agent, and referer up front (`'API Login request'` log entry) — added specifically to debug mixed-content/HTTPS-detection issues behind a reverse proxy; check `storage/logs/laravel.log` for this line first if login works locally but not behind production's proxy.

### Response

```json
{
  "token": "2|xyz789...",
  "user": { "id": 5, "name": "John", "surname": "Doe", "email": "john@example.com", ... },
  "message": "Login successful"
}
```

That's the **entire** response shape — `user` is the raw `User` model (Eloquent's `$hidden` still strips `password`/`remember_token`), and there is **no** `roles` or `casl_permissions` key inline despite older versions of this doc claiming otherwise. Those come from two separate follow-up calls the frontend makes immediately after login succeeds (see below) — `GET /api/auth_user` is a third source of the same permissions data, used on every subsequent page load rather than right after login.

### Frontend token storage (`LoginComponent.vue`)

```javascript
// .then(response => { ... })
localStorage.setItem('auth_token', response.data.token)                                  // the Sanctum Bearer token from the login response
localStorage.setItem('x_xsrf_token', response.config.headers['X-XSRF-TOKEN'])             // NOT the login token — the CSRF token Laravel's stateful-domain cookie middleware attached to the outgoing request itself

// then, still inside the same .then(), before redirecting:
axios.get('get_user/get_auth_user_permissions/', { headers: { Authorization: 'Bearer ' + response.data.token } })
  .then(permResponse => {
    localStorage.setItem('user_permissions', JSON.stringify(permResponse.data))  // 3rd localStorage key, permissions-only cache
    this.$ability.update(permResponse.data)                                       // CASL updated immediately, before the redirect
    this.$bus.$emit('permissions-loaded', permResponse.data)
    this.$router.push(this.$route.query.redirect || { name: 'home' })
  })
```

`auth_token` and `x_xsrf_token` end up holding **different values from different sources** — don't assume they're the same token under two names. `Api\User\UsersController::get_auth_user_permissions` (`GET get_user/get_auth_user_permissions`, `auth:sanctum`+`banned`) exists specifically so the frontend can populate CASL synchronously right after login without waiting for the next page's `/api/auth_user` round-trip; there's also an admin-namespaced duplicate registered under `routes/api/admin/set_user_routes.php` (`Api\User\Admin\User\UsersController::get_auth_user_permissions`) with the same method name — check which one a given call site actually resolves to via the URL prefix (`get_user/...` vs `set_user/...`), not just the method name.

---

## Social OAuth

**Provider support:** Facebook, Google (via Laravel Socialite)

### Endpoints

| Method | Path | Description |
|---|---|---|
| GET | `/api/login/{provider}` | Redirect to OAuth provider |
| GET | `/api/login/{provider}/callback` | OAuth callback |
| POST | `/api/login/social/create_password/{email}` | Set password after first social login |
| POST | `/api/login/{provider}/mobile` | Mobile app: native SDK token → login / sign-up — see [Mobile social login](#mobile-social-login) |
| GET | `/api/login/{provider}?mobile=1&nonce=…` | Mobile app: start the browser-redirect flow — see [Mobile browser login](#mobile-browser-login) |
| GET | `/api/login/{provider}/mobile_callback` | Provider redirect target for the app → 302 `climbinggeorgia://oauth-callback?code=…` |
| POST | `/api/login/mobile/exchange` | Mobile app: one-time code + nonce → login / sign-up |

**Controller:** `App\Http\Controllers\Auth\SocialController`

### Flow (`SocialController::callback`)

1. Frontend calls `GET /api/login/{provider}?return=<current page URL>` → JSON `{url}` → browser goes to the provider's consent screen. The login modal (every site) sends `window.location.href`; the user-page `/login` sends its `?redirect=` path. `return` is kept only if it is an http(s) URL on `SITE_URL` or one of its subdomains (`safe_return_url()`), and travels base64url-encoded in the OAuth `state` param.
2. Provider redirects back to `user.climbing.ge/login/{provider}/callback?code=…&state=…`; the Vue route renders `CallbackComponent.vue`, which calls `GET /api/login/{provider}/callback?code=…&state=…` (Socialite `stateless()`). The server decodes and re-validates `state` → `return_url` in the response.
**Photo, names, missing data (Nov 24 2026):** the provider's photo is downloaded into `images/user_profil_img/` (if that download fails the provider's https URL is stored instead and swapped for a file on the next sign-in / `app:import-social-avatars`; a photo the user uploaded is never replaced), Google's first / last name are used for name / surname, and every response carries `profile_missing` — see [FUNCTIONS_DOCS/user/profile_completion.md](FUNCTIONS_DOCS/user/profile_completion.md).

3. **Existing user** (matched by email): checked for a ban first (`403` if banned, same as regular login). Google's `email_verified = false` is refused (`422`; the mobile browser flow redirects with `error=email_not_verified`). **If the account was never verified**, someone else may have registered this address with their own password ("pre-account hijacking"), so the password is replaced with a random one (`password_is_random = 1`), `remember_token` rotated and every token deleted before the owner is logged in; guest data is then linked (`GuestDataLinkingService::link_all()`). Otherwise the e-mail is marked verified, a `social_accounts` row for this provider is created if missing (`firstOrCreate` — accounts made with e-mail + password get linked on their first social login; before Nov 2026 only new social sign-ups got a row, so the dashboard Google / Facebook counters missed them), and a new Sanctum token is created and returned in the JSON body: `{status:'login', token, return_url}`. The callback also logs the user into the **web session** (`start_shared_session()`), whose cookie is shared by every subdomain (`SESSION_DOMAIN`) — exactly like email/password login — so the page on climbing.ge / shop / blog … that the user came from recovers its own token via `GET /api/token` on load. The frontend stores the token and goes to `return_url` (or `/` of the user page). `x_xsrf_token` is not set by this path.
4. **New user**: created with `email_verified_at = now()` immediately (the provider already verified the email, so no verification mail; the [welcome email](FUNCTIONS_DOCS/global/welcome_email.md) is queued right away). Full name is split into `name`/`surname` on the first space; photo saved via `forceFill` (file name, or the provider URL when the download failed); a `Social_account` row links provider + provider user id; default `user` role and `user_notifications` row via `createUserPermissionsAndNotifications()`. Response: `{status:'registratione', new_user_email, setup_key, return_url}` — no token yet. `setup_key` is a one-time random key (cache `social_pw:<sha256>` → user id, 1 hour).
5. The callback page keeps `{email, key, return_url}` in `sessionStorage.cg_social_setup` and opens `/create_password/{email}` → `POST /api/login/social/create_password/{email}` with `{data:{password,password_confirmation}, setup_key}`. The key must exist and belong to that e-mail (else `403`); it is deleted on use. On success: token + shared web session, then the user goes to `return_url`. **Before November 2026 this endpoint accepted any e-mail without a key — anyone could set any user's password.**
6. **Stale tokens on other subdomains.** Every subdomain has its own `localStorage.auth_token`. If it holds an old token (a later password login revoked it, an earlier account…), the first 401 no longer logs the user out: `bootstrap.js` drops the dead token, asks `GET /api/token` once for a fresh one from the shared session cookie (one attempt per burst of 401s), retries the request and emits `logged-in`. Only when that fails is the user treated as logged out. Requests flagged `_tokenRecovery` are never handled as "session died".
6b. **Why "logged in on user, logged out on shop" happened (fixed Dec 2026).** Tokens live 7 days (`sanctum.expiration`) in each subdomain's localStorage, but the shared web session died after `SESSION_LIFETIME` (120 min idle) because password login passed `remember = false` (the login modal always did). After that, sites without their own token could not recover one. Fixes: (a) `LoginController::apiLogin()` always logs the web guard in with **remember** (cookie on `SESSION_DOMAIN`, cleared by logout) — social login already did; (b) **self-healing**: `GET /api/auth_user` authenticated by a Bearer token from a stateful origin whose web session has no user logs the web guard in again (`AuthenticationController::heal_shared_session()`), so opening any page where you're logged in makes every other subdomain recognise you; (c) the site roots (guide, shop, blog, summit, films) use `recover_shared_token()` / `watch_shared_login()` from `services/authUser.js`: rejects non-token answers, emits `logged-in` so the header re-reads the user (it mounts before the root and may have asked as a guest), and retries when the tab becomes visible again (logged in on another tab); (d) `NavBadgesComponent` only clears tokens on 401 / 403 — a network error or 500 used to log the user out. Tests: `tests/Feature/SharedSubdomainLoginTest.php`.
7. **Production checklist:** `SESSION_DOMAIN=.climbing.ge`, `SANCTUM_STATEFUL_DOMAINS` lists every subdomain, `SESSION_SECURE_COOKIE=true` on https, `GOOGLE_URL` / `FACEBOOK_URL` = `https://user.climbing.ge/login/{provider}/callback`, also registered in the Google / Facebook app.

### Environment Variables

```env
# Local dev
FACEBOOK_CLIENT_ID=your_app_id
FACEBOOK_CLIENT_SECRET=your_app_secret
FACEBOOK_URL=http://user.climbing.loc/login/facebook/callback

GOOGLE_CLIENT_ID=xxxxxxxxxxxx.apps.googleusercontent.com
GOOGLE_CLIENT_SECRET=GOCSPX-xxxxxxxxxxxxxxxxxxxx
GOOGLE_URL=http://user.climbing.loc/login/google/callback

# Production
# FACEBOOK_URL=https://user.climbing.ge/login/facebook/callback
# GOOGLE_URL=https://user.climbing.ge/login/google/callback
```

See [OAUTH_SETUP.md](OAUTH_SETUP.md) for step-by-step Google / Facebook / Strava app setup.

---

## Email Verification

> Under-13 accounts (by `birthday`) are locked by a separate gate that runs first — see [FUNCTIONS_DOCS/global/age_restriction.md](FUNCTIONS_DOCS/global/age_restriction.md).

**Controller:** `App\Http\Controllers\Auth\VerificationController`

| Method | Path | Description |
|---|---|---|
| GET | `/api/email/verify/{user_id}/{hash}` | Verify email link — public, no auth required. The first successful verify queues the [welcome email](FUNCTIONS_DOCS/global/welcome_email.md) |
| GET | `/api/email/resend` | Resend verification email (`auth:sanctum` + `banned` required) |
| POST | `/api/set_user/verify_user/{id}` | Admin: mark a user's email verified (`user › edit`) |
| POST | `/api/set_user/resend_verification/{id}` | Admin: send the user a new verification email (`user › edit`) |

The `User` model implements `MustVerifyEmail`, but verification does **not** use Laravel's built-in signed-URL mechanism. `{hash}` is a custom HMAC: `hash_hmac('sha256', "{email}|{id}", config('app.key'))`, generated identically in both the notification (`App\Notifications\VerifyEmail::verificationUrl()`) and the controller (`VerificationController::verify()`, via `hash_equals()`). There used to be a second, separate `Api\User\VerificationController` using Laravel's default `Crypt::decrypt()`-based signed URLs — it was **dead code** (never routed) and was deleted in the August 2026 registration/verification cleanup; if you find references to it elsewhere, they're stale.

`resend` now wraps `sendEmailVerificationNotification()` in a try/catch and returns `500 {"message": "Could not send verification email. Please try again in a moment."}` on failure instead of letting an SMTP error bubble up as an unhandled 500.

**Env vars that actually build the verification URL:**
```env
APP_SSH=https://
USER_PAGE_URL=user.climbing.ge
# VerifyEmail builds: rtrim(APP_SSH . USER_PAGE_URL, '/') . '/email/verify/{user_id}/{hash}'
```

`FRONTPAGE_VERIFY_URL` (and `config('frontent.email_verify_url')`, which reads it) still exists but is **dead** — nothing in the codebase consumes it anymore. Don't set it expecting it to change the verification link; edit `APP_SSH` / `USER_PAGE_URL` instead.

### Cross-device verification (Verify.vue)

**`resources/js/components/auth/Verify.vue`**

The verification link can now be opened on a *different* device/browser than the one used to register (e.g. checking email on a phone after registering on a laptop). The page checks `isLoggedInHere` (`!!(localStorage.getItem('auth_token') || localStorage.getItem('x_xsrf_token'))`) independently of the verification API call itself:

- Verification succeeds **and** this browser is already logged in (same device) → auto-redirects straight to the dashboard.
- Verification succeeds **and** this browser is *not* logged in (different device) → shows a "Log in to continue" button instead of a broken "Go to dashboard" link.

Relatedly, the global axios 401/419 interceptor in `resources/js/bootstrap.js` now only treats a 401 as "your session died" (clear tokens + redirect to login) if a token actually existed in `localStorage` first. Before this fix, a background `auth_user` poll (e.g. `NavBadges`) returning 401 on a guest-accessible page like `/verify` or `/register` would incorrectly yank a not-yet-logged-in visitor away from the page they were legitimately on.

### Unverified accounts: what is gated

`App\Http\Middleware\EnsureEmailVerifiedForActions` (in the `api` middleware group) is **closed by default**: every `POST`/`PUT`/`PATCH`/`DELETE` under `api/` from a token whose user has `email_verified_at = NULL` gets `403 {"code":"email_not_verified","email":"...","message":"...","alert":{...}}`, except the URIs in its `ALWAYS_OPEN` constant (account management, searches and other read-style POSTs, removing your own things, cart, contact message, donations, payment callbacks, the training-app sync). `GET`s and guests (no token) are never affected. The user is resolved with `auth('sanctum')`, so dual-flow routes work. Frontend: `bootstrap.js` turns the 403 into the `email-not-verified` bus event → `EmailVerifyNoticeComponent.vue` (root-level on every subdomain) opens a modal with a resend button and shows a reminder bar while unverified; on user.climbing.ge the route guard in `boot/core.js` sends unverified users to `/verify_email` (`VerifyRequiredPage.vue`) — only Options, Delete account, the legal pages and the verify link stay reachable. Full list, UX and rules: [FUNCTIONS_DOCS/global/email_verification.md](FUNCTIONS_DOCS/global/email_verification.md). Tests: `tests/Feature/EmailVerificationGateTest.php`.

**Re-verification:** changing the email in Options (`get_options/user_info_update`, now also checks the new address is unique → `422 errors.email`) or by an admin (`set_user/update_user_info`) sets `email_verified_at = NULL` and sends a new link (the old link dies with the old email, since the hash includes it). A case-only change keeps the verification. An existing unverified user who logs in with Google/Facebook is marked verified (the provider vouches for the address).

**Admin:** `POST set_user/verify_user/{id}` (mark verified) and `POST set_user/resend_verification/{id}` (send a new link) — both `user › edit`, buttons in the Manage-user modal (Profile tab) and the User-info modal header.

### Custom Notification

`App\Notifications\VerifyEmail` — overrides default Laravel verification email with custom branding and bilingual (EN/KA) content, and the custom HMAC URL scheme described above.

---

## Mobile social login

**Endpoint:** `POST /api/login/{provider}/mobile` (`SocialController::mobile`, `throttle:20,1`, no reCAPTCHA — the provider token is the proof). `provider` = `google` | `facebook`, anything else → `404`.

The app signs in with the **native** Google / Facebook SDK (or `expo-auth-session`) and sends the provider token; there is no browser redirect. The backend checks the token with the provider **and that it was issued to one of our apps** — a token a user gave to any other app must not log in here:

| Provider | Request | Check |
|---|---|---|
| Google | `{ "id_token": "..." }` | `GET oauth2.googleapis.com/tokeninfo` → `aud` ∈ `GOOGLE_MOBILE_CLIENT_IDS` (comma-separated Android / iOS / Expo client ids) or the web `GOOGLE_CLIENT_ID`, `iss` = accounts.google.com, not expired, `email_verified` |
| Facebook | `{ "access_token": "..." }` | `GET graph.facebook.com/debug_token` with the app token → `is_valid`, `app_id` = `FACEBOOK_CLIENT_ID`; then `/me?fields=id,name,email,picture` (id must match) |

Optional `birthday` (`YYYY-MM-DD`, same rules as registration) is stored for a **new** account so the [age limit](FUNCTIONS_DOCS/global/age_restriction.md) applies.

From there it is the same code as the web callback (`login_or_register()`): ban check (`403 is_banned`), e-mail marked verified, `social_accounts` row linked, Sanctum token `socialToken`.

Responses:
- existing user → `{ "status": "login", "token": "...", "is_underage": false }`
- new user → `{ "status": "registratione", "new_user_email": "...", "setup_key": "...", "is_underage": false }` → the app then calls `POST /api/login/social/create_password/{email}` with `{ setup_key, data: { password, password_confirmation } }` → `{ token }`
- bad / foreign token → `401`; provider gave no e-mail (Facebook user declined) → `422`; missing token → `422`

Tests: `tests/Feature/MobileSocialLoginTest.php` (Google / Facebook faked with `Http::fake`).

**Fixed Nov 2026 in the shared code:** new social sign-ups crashed with 500 (wrong `App\Models\…` imports for `user_notification` / `User_role` / `Role` — they live in `App\Models\User`), and `email_verified_at` passed to `User::create()` was silently dropped (not fillable), so new social accounts were stored unverified. Accounts left half-created by these bugs are repaired by migration `2026_11_12_150000_repair_broken_social_signups.php` (default role, notification settings, verified e-mail — idempotent, only social_accounts users still missing something).

**Also fixed Nov 2026:** `social_accounts.provider_user_id` was an `INT`, but Google user ids are 21-digit numbers (too large even for `BIGINT UNSIGNED`), so every Google login/sign-up failed with `SQLSTATE[22003] Out of range value for column 'provider_user_id'`. The column is now `varchar(191)` (migration `2026_11_12_220000_change_provider_user_id_to_string_on_social_accounts.php`); always treat provider ids as strings. New-user creation in `login_or_register()` (user + verified flag + social link + role + notifications) now runs in one `DB::transaction`, so a failing step no longer leaves a half-created user behind.

---

## Mobile browser login

Browser-redirect alternative to the native-SDK endpoint above (`SocialController::mobile_redirect` / `mobile_callback` / `mobile_exchange`). `GET /api/login/status` returns `"mobile": true` when it's available; the app shows its Google / Facebook buttons only then.

1. **Start:** `GET /api/login/{provider}?mobile=1&nonce=<random>[&app_scheme=<scheme>]` (`google` | `facebook`). The nonce is generated by the app and kept secret (`[A-Za-z0-9_.~-]`, 16–128 chars, else `422 Invalid nonce.`; unknown provider → `404`). `app_scheme` picks which app the deep link goes back to — several apps share this flow (Climbing In Georgia `climbinggeorgia`, Climbing Trainer `climbingtrainer`); it must be in `MOBILE_APP_SCHEMES` (default `climbinggeorgia,climbingtrainer`; `MOBILE_APP_SCHEME` is always allowed and is used when the param is missing), else `422 Unknown app scheme.` The backend stores `sha256(nonce)` and the scheme under a random one-time `state` (cache `social_m_state:<sha256>`, 15 min) and answers `{url}` — the provider consent URL with `redirect_uri=<host of GOOGLE_URL / FACEBOOK_URL>/api/login/{provider}/mobile_callback` (override: `GOOGLE_MOBILE_REDIRECT` / `FACEBOOK_MOBILE_REDIRECT`) and that `state`. The app opens it in the in-app browser (`WebBrowser.openAuthSessionAsync`).
2. **Callback:** the provider redirects to `GET /api/login/{provider}/mobile_callback` (`throttle:30,1`). The state is pulled (single use, must match the provider), the profile is fetched with Socialite, and stored under a random one-time `code` (cache `social_m_code:<sha256>`, 5 min). **No user is created and no token is minted here.** Always answers `302 <scheme>://oauth-callback?…` — the scheme stored with the state in step 1 (never one from the callback query), `MOBILE_APP_SCHEME` when the state is unknown:
   - success → `?code=…&provider=google`
   - `?error=invalid_state` (unknown / expired / reused state), `cancelled` (user denied), `provider_failed` (code exchange with the provider failed), `no_email` (provider shared no e-mail)
3. **Exchange:** `POST /api/login/mobile/exchange` `{ code, nonce, birthday? }` (`throttle:20,1`). The code is pulled first (so one wrong nonce burns it), then `sha256(nonce)` must match → same `login_or_register()` and same responses as [Mobile social login](#mobile-social-login) (`login` + token, or `registratione` + `setup_key` → `create_password`). Unknown / expired / used code → `410`; wrong nonce → `403`.

Why the nonce: a custom URL scheme can be registered by any app, so the deep link may be caught by another app — the code alone can't be redeemed without the nonce that only the app that started the flow knows.

Tests: `tests/Feature/MobileBrowserSocialLoginTest.php` (incl. `app_scheme=climbingtrainer` → `climbingtrainer://…` for success and errors, no param → `climbinggeorgia://…`, unknown scheme → 422, a scheme in the callback query is ignored, the exchange still needs the nonce). Social login can't work in Expo Go (no custom scheme) — only in EAS builds.

**Provider setup:** nothing changes per app — the provider redirect URI is always the backend's own `mobile_callback`. The `mobile_callback` URL must be added to the Google OAuth client's *Authorized redirect URIs* and to Facebook Login's *Valid OAuth Redirect URIs*, otherwise the provider refuses the redirect (`redirect_uri_mismatch`).

Tests: `tests/Feature/MobileBrowserSocialLoginTest.php` (Socialite mocked).

---

## Password Reset

**Controllers:** `ForgotPasswordController`, `ResetPasswordController`

| Method | Path | Description |
|---|---|---|
| POST | `/api/password/send_forget_mail` | Send reset link to email |
| POST | `/api/password/reset_password` | Submit new password with token |

Both are rate-limited (`throttle:auth_password`: 3 a minute per address, 10 per IP). Login is `throttle:auth_login` (5 a minute per address + IP, 20 per IP), registration `throttle:auth_register` (10 an hour per IP) — limiters in `RouteServiceProvider`. Per-IP limits need the real client IP: `TrustProxies` trusts `X-Forwarded-For` from Cloudflare's ranges only (`config/trustedproxy.php`).

**Reset link lifetime: 120 seconds.** `config/auth.php` → `passwords.users.expire = 2` (Laravel counts this in minutes; 2 = 120 s). The reset mail (`emails/auth/reset_password.blade.php`) and the "mail sent" page (`ForgetPasswordComponent.vue`) both tell the user the link is valid for 120 seconds; the mail's figure is passed as `expire_seconds` from `AppServiceProvider` (`expire × 60`). After deploy, run `php artisan config:cache` for the new value to take effect.

### Request: send reset mail

```json
{ "email": "john@example.com" }
```

Always `200 {"message":"If an account exists for this address, we have sent a password reset link to it."}` — the answer no longer tells whether the address is registered. A mail failure still surfaces as `500`.

### Request: reset password

```json
{
  "email": "john@example.com",
  "token": "abc123resettoken",
  "password": "newpassword",
  "password_confirmation": "newpassword"
}
```

A successful reset rotates `remember_token` and **deletes every Sanctum token** (all devices signed out).

### Change password (logged in)

`POST /api/user/update_password` `{data:{old_pass, new_pass}}` — wrong old password → `"Old Password Doesn't match!"` (200, string the page checks); new password under 8 characters → `422`. On success the password is saved through the model (so `password_is_random` is cleared), `remember_token` is rotated and **every other token is deleted** — only the device that changed it stays signed in.

---

## Session & Token Management

**Controller:** `App\Http\Controllers\Auth\AuthenticationController`

| Method | Path | Description |
|---|---|---|
| GET | `/api/auth_user` | Returns authenticated user + abilities |
| POST | `/api/logout` | Revokes current Sanctum token |
| GET | `/api/token` | Creates new Sanctum token |

**Related env vars:**
```env
SANCTUM_STATEFUL_DOMAINS=climbing.loc,user.climbing.loc,shop.climbing.loc,...
SESSION_DOMAIN=.climbing.loc
SANCTUM_TOKEN_EXPIRATION=10080   # minutes — default 10080 = 7 days
```

### `GET /api/auth_user`

Used on every page load to restore user state in Vue. Returns:

```json
{
  "id": 5,
  "name": "John",
  "surname": "Doe",
  "email": "john@example.com",
  "avatar": "avatars/john.jpg",
  "roles": ["admin"],
  "casl_permissions": [
    {"action":"add","subject":"article"},
    {"action":"edit","subject":"summit"}
  ]
}
```

Returns `401` if not authenticated — intercepted by axios to clear `localStorage` and redirect to login.

---

## Account Deletion

Self-service, permanent account deletion — required by the Google Play User Data policy (in-app path + public web URL).

**Endpoint:** `POST /api/account/delete` (`auth:sanctum` + `banned`)  
**Controller:** `App\Http\Controllers\Auth\AuthenticationController@deleteAccount` → `App\Services\AccountDeletionService::delete($user)`

### Request

```json
{ "confirm": "DELETE", "password": "secret123", "keep": ["reviews", "comments"] }
```

`confirm` must be exactly `DELETE` — typed by the user on the web page (the Delete button stays disabled until the password is filled and the field equals `DELETE`). `password` is plain text (not RSA-encrypted like login) and required — **except** for a Google / Facebook sign-up that never set its own password (`users.password_is_random = 1`, set in `SocialController::login_or_register()`; any later password change clears it in `User::booted()`): then `password` may be missing. `GET /api/auth_user` returns `has_password` (`false` → don't ask for it). Social accounts created before Nov 24 2026 have the flag `0` and still need a password — they use "Forgot password" first (linked on the page; `forget_pass` is in `authNeutralRoutes` so it works while logged in).

### Responses

- `200 {"message":"Account deleted"}` — all Sanctum tokens are revoked.
- `422` — missing `confirm`, or `errors.password` = `"The password is incorrect."`.
- (Until December 2026 a `409` refused users who authored blog posts; posts now stay with `posts.user_id = NULL`.)

### What is deleted vs kept

- **Deleted:** the user, tokens, social accounts, roles/permissions, notifications, unused addresses, favorites, cart, follows, training sync data, the `non_registered_commenters` row, the profile image file (own uploads only; before December 2026 a wrong path left it on disk) and the photo files of deleted ascents. Tables with an FK cascade to `users` are cleaned by the database.
- **User's choice — `keep`** (optional array, values from `AccountDeletionService::KEEPABLE`): `ascents` (summit + multi-pitch + route), `reviews` (route + MTP reviews), `product_feedbacks`, `comments` (article comments). Anything **not** in `keep` is deleted. Anything in `keep` stays public but anonymized: comments, product feedbacks and summit ascents get `name = "Deleted user"`, `surname = ""`, `email = NULL`; route reviews, MTP reviews, MTP ascents and route ascents get `user_id = NULL` (made nullable, `ON DELETE SET NULL` for the two FK tables, by `2026_10_18_140000_make_review_and_ascent_user_id_nullable.php`). The delete page shows these as four "Delete my …" checkboxes, all checked by default; public review/ascent modals label user-less rows `guide.route.deleted_user`.
- **Kept, detached (`user_id = NULL`):** `orders`, `donations`, addresses used by an order, `user_training_payments` and blog `posts` — company records. `2026_10_17_120000_make_user_adreses_user_id_nullable.php` and `2026_12_02_150000_fix_delete_rules_and_keep_company_records.php` make these nullable (`ON DELETE SET NULL`). Full rules: [BACKEND/DATA_DELETION.md](BACKEND/DATA_DELETION.md).

No soft-delete or grace period — deletion is immediate. Admin `set_user/del_user` and `bulk_delete` use the same service with every `KEEPABLE` kind kept (anonymized) — before December 2026 they deleted the row directly and failed with a 500 for users who had commented.

### Public web page

`https://user.climbing.ge/delete-account` (`DeleteAccountPage.vue`, route `delete_account`) — the URL for Play Console → App content → Data safety → Data deletion. Listed in both `userPublicRoutes` and `authNeutralRoutes` in `boot/core.js`, so it shows the explanation logged out (login button redirects back) and the confirmation form logged in. Linked from `optionsPageComponent.vue`.

---

## Middleware

### `auth:sanctum`

Laravel Sanctum token/session authentication. Applied to all admin and user routes.

### `banned` (Custom: `CheckBannedUser`)

Checks if the user has a role with `slug = 'ban'` in the `user_role` pivot table. If banned, it revokes all tokens and returns `403`. The ban is managed via `BanController` (attach/detach the `ban` role).

### `EnsureEmailVerifiedForActions` (api group)

Refuses every write from unverified emails, except an allow-list — see [Unverified accounts](#unverified-accounts-what-is-gated).

### `AjaxHeader`

Enforces `X-Requested-With: XMLHttpRequest` header on API calls. Set globally in axios config.

---

## Role & Permission System

### Backend: Custom Role/Permission Tables

Roles and permissions use **custom tables**, not Spatie:

| Table | Purpose |
|---|---|
| `roles` | Role definitions (`id`, `name`, `slug`) |
| `permissions` | Permission definitions (`id`, `subject`, `action`) |
| `user_role` | User ↔ Role pivot |
| `user_permissions` | Direct user ↔ permission grants |
| `role_permissions` | Role ↔ Permission pivot |

Roles and permissions are managed in the admin panel under User Management.

**Permission check:** `User::hasPermissionFor($subject, $action)` — loads all permissions once per request (no N+1) via `getAllPermissions()`.

**In controllers:** `PermissionService::authorize($subject, $action)` returns a 403 JSON response or `null` (allow).

**Default roles:**
- `admin` — full CMS access
- `ban` — special system role; having this role means the user is banned
- `user` — standard authenticated user
- `guide` — tour guide (shop tours)

**Permission naming:** separate `subject` and `action` columns.  
Examples: `subject='article', action='add'` | `subject='summit', action='edit'` | `subject='user', action='create_ban'`

### Frontend: CASL

**Location:** `resources/js/services/ability/ability.js`

Abilities are loaded from `/api/auth_user` → `casl_permissions: [{action, subject}]` and set into the CASL `Ability` instance via `updateAbility()`.

**Usage in templates:**

```html
<!-- Show button only if user can edit summits -->
<button v-if="$can('edit', 'summit')">Edit</button>

<!-- Show section only if user can add articles -->
<div v-if="$can('add', 'article')">...</div>
```

**Usage in scripts:**

```javascript
if (this.$ability.can('del', 'product')) { ... }
```

**Global registration in `boot/core.js`:**

```javascript
import { abilitiesPlugin } from '@casl/vue'
import ability from './services/ability/ability'
app.use(abilitiesPlugin, ability, { useGlobalProperties: true })
```

---

## Frontend Auth Flow

### Login sequence

```
User submits login form
        ↓
JSEncrypt encrypts password with RSA public key
        ↓
POST /api/login { email, password: <encrypted> }
        ↓
Server decrypts, validates, creates token
        ↓
localStorage.setItem('x_xsrf_token', token)
CASL abilities loaded from response
Pinia auth_user store updated
        ↓
Router redirects to dashboard
```

### Login / quick sign-up modal (public sites)

`global_components/modals/LoginModalComponent.vue` is mounted by every public root component. It has two tabs — **Log in** and **Sign up** (quick registration: name, surname, email, password + terms) — plus Google / Facebook when configured (`GET login/status`). Open it from anywhere with the bus:

- `this.$bus.$emit('open-login-modal', callback)` — log-in tab;
- `this.$bus.$emit('open-register-modal', { callback, reason })` — opens on the log-in tab (like `open-login-modal`) with a one-line `reason` shown on top ("Log in or create a free account to …").

`callback` runs after a successful login / sign-up (and immediately when the user is already logged in), so features gate themselves like this: condition reports, the partner board, "Share my trip plan", interested events, favourites, back-in-stock alerts.

The RSA library (jsencrypt, its own chunk) and the reCAPTCHA v3 script are **not** loaded on page load: `services/idle.js` `when_idle()` fetches them once the page is idle, and opening the modal loads them right away; submit waits for them if needed.

### Logout sequence

```
User clicks logout
        ↓
POST /api/logout (revokes token server-side)
        ↓
localStorage.clear()
CASL abilities reset
Pinia store cleared
        ↓
Redirect to login page
```

### 401 / 419 Interceptor (in `boot/core.js`)

```javascript
axios.interceptors.response.use(
  response => response,
  error => {
    if (error.response?.status === 401 || error.response?.status === 419) {
      localStorage.clear()
      router.push({ name: 'login' })
    }
    return Promise.reject(error)
  }
)
```

### Registration frontend flow

```
User fills RegisterComponent.vue
        ↓
POST /api/register
        ↓
Token stored in localStorage
Verification email sent (queued)
        ↓
User redirected to Verify.vue
        ↓
User clicks email link → GET /api/email/verify/:id/:hash
        ↓
Email verified, full access granted
```

---

[Go back](../README.md)

## No web (session) auth routes

`Auth::routes()` was removed in January 2027: its `POST /login` and `/register` worked without captcha and the ban message. All auth is in `routes/api/auth.php`. Only the route name `login` remains, as a redirect to the user panel.
