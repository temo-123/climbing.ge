# reCAPTCHA v3

Every public form checks a reCAPTCHA v3 token on the server: login, register, quick sign-up, comments, product reviews, route / MTP reviews and ascents, summit ascents, tour reservations, contact message, follow. Service: `App\Services\ReCaptchaV3Service`.

## Keys (.env)

| Key | Use |
|---|---|
| `GOOGLE_CAPTCHA_V3_SITE_KEY` → `MIX_GOOGLE_CAPTCHA_V3_SITE_KEY` | browser (`api.js?render=`); **built into the JS bundle** — restart `npm run watch` / rebuild after a change |
| `GOOGLE_CAPTCHA_V3_SECRET_KEY` | server check, score ≥ 0.5 |
| `GOOGLE_CAPTCHA_V3_MOBILE_SITE_KEY` / `_MOBILE_SECRET_KEY` | mobile app WebView key, score ≥ 0.3 (`verifySmart()` tries web, then mobile) |
| `RECAPTCHA_FAIL_OPEN` (default `true`) | see below |

The key's domain list in https://www.google.com/recaptcha/admin must contain `climbing.ge` (covers every subdomain) and, for local work, `climbing.loc`. After a key change: `php artisan config:clear`.

## Broken key = fail-open (Nov 2026)

In Nov 2026 Google deleted the project behind the web key (`siteverify` → `"Project #… has been deleted."`), and every form on the site failed for every visitor.

Now `isConfigured()` is `false` while the **secret itself** is unusable:
- `secretIsBroken()` sends a dummy token to `siteverify`, cached 10 min (`recaptcha_secret_health:*`). A working key answers `invalid-input-response`; any other code (`invalid-input-secret`, deleted project…) means broken. Network errors count as "unknown", so normal checks keep running.
- While it is broken, the checks are skipped and a `CRITICAL` log line is written at most once an hour ("reCAPTCHA web secret rejected by Google…"). Protection comes back by itself within 10 minutes of fixing `.env`.
- `RECAPTCHA_FAIL_OPEN=false` keeps the old fail-closed behaviour. Tests never call Google.

## Browser

Forms never refuse to submit only because they couldn't get a token (ad-blocker, broken key, script not loaded). They send `recaptcha_token: null`, and the server decides: a missing or low-score token is still refused with 422 while the key works, and the form then shows its reCAPTCHA notice. `FormCapchaComponent` emits `recaptcha-verified` with `null` in that case.

**Tour reservations are the exception** (since 2026-12-23): a missing or low-score token does **not** refuse the booking. It is accepted within strict limits (3 / IP / hour, 3 / e-mail / day, 20 site-wide / hour) plus a bot-trap field, because every reservation is confirmed by e-mail anyway and a refused tourist is a lost booking. Details: [tour_reservation_verification.md#recaptcha](../FUNCTIONS_DOCS/shop/tour_reservation_verification.md#recaptcha).

**Loader:** `resources/js/services/recaptcha.js` loads the script from `www.google.com`, falls back to `www.recaptcha.net`, and never hangs (`get_recaptcha_token(action)` → `{token, reason}`). The tour form uses it; `FormCapchaComponent` and the other forms still load only from google.com and could move to it.

## Which check (web-only vs web + mobile)

Endpoints the mobile app calls use **`verifySmart()`** (web key, then mobile key): login, register, route / MTP ascents, summit ascents, and since Nov 24 2026 also **route reviews** (`set_route/set_route_review/create_route_review`), **MTP reviews** (`set_mtp_review/create_mtp_review`) and **comments** (`CommentService::create_comment`) — plain `verify()` refused every mobile-key token there with `422 "reCAPTCHA verification failed"`. The **contact message** (`MessageController::store`) switched to `verifySmart()` on Nov 24 2026 too. Still web-only `verify()`: tour reservations, service following — switch them too if the app starts sending those forms. `POST /api/content_report` has no reCAPTCHA at all ([content_reports.md](../FUNCTIONS_DOCS/user/content_reports.md)).
