# Keepz Payment Setup

Step-by-step guide for taking shop and donation payments through **Keepz** (keepz.me) instead of TBC — and for switching back. Both gateways stay in the code; one `.env` value picks which one takes new payments.

TBC setup: [TBC_PAYMENT_SETUP.md](TBC_PAYMENT_SETUP.md). How the shop and donation flows behave: [FUNCTIONS_DOCS/shop/online_payment.md](FUNCTIONS_DOCS/shop/online_payment.md), [FUNCTIONS_DOCS/global/donations.md](FUNCTIONS_DOCS/global/donations.md).

Official API reference: [developers.keepz.me](https://www.developers.keepz.me) → eCommerce (single-page site — use the left menu, deep links 404).

---

## Table of Contents

- [Overview](#overview)
- [Switching gateways](#switching-gateways)
- [Setup Checklist](#setup-checklist)
- [Step 1 — Agreement with Keepz](#step-1--agreement-with-keepz)
- [Step 2 — What to ask Keepz for](#step-2--what-to-ask-keepz-for)
- [Step 3 — RSA keys](#step-3--rsa-keys)
- [Step 4 — Fill in `.env`](#step-4--fill-in-env)
- [Step 5 — Callback URLs and firewall](#step-5--callback-urls-and-firewall)
- [Step 6 — Test on the Keepz test environment](#step-6--test-on-the-keepz-test-environment)
- [Step 7 — Go live](#step-7--go-live)
- [Switching back to TBC](#switching-back-to-tbc)
- [Troubleshooting](#troubleshooting)
- [How It Works in Code](#how-it-works-in-code)

---

## Overview

| | TBC | Keepz |
|---|---|---|
| Shop orders | ✅ | ✅ |
| Donations (card) | ✅ | ✅ |
| Donations (bank transfer tab, `DONATION_TBC_IBAN`) | display only — works with either gateway | same |
| Payment methods the buyer sees | card, Apple Pay, Google Pay | Keepz checkout: card, open banking (pay from bank app), crypto, instalments — whatever Keepz enables for your account |
| Credentials | API key + client ID / secret | integrator ID, receiver (branch) ID, RSA keys |
| Requests | plain JSON + OAuth token | every request and response encrypted (AES-256-CBC + RSA-OAEP) — done by `KeepzCrypto`, nothing to do by hand |

Nothing changes for buyers except the payment page they land on and the badge next to "Pay online" (TBC / Keepz). URLs, return pages and admin tables stay the same.

---

## Switching gateways

```env
# Which gateway takes NEW payments: tbc (default) or keepz
PAYMENT_GATEWAY=keepz

# Optional — per channel, overrides PAYMENT_GATEWAY
# PAYMENT_GATEWAY_SHOP=keepz
# PAYMENT_GATEWAY_DONATION=tbc
# PAYMENT_GATEWAY_TRAINING=keepz   # training-app subscriptions (docs/FUNCTIONS_DOCS/training/paid_categories.md)
```

The **training** channel (paid training categories) uses the shop's credentials unless `KEEPZ_TRAINING_RECEIVER_ID` / `TBC_PAY_TRAINING_*` are set; its callback is `https://<api-host>/api/user_training/payments/callback`. Check it with `php artisan app:payment-check training --gateway=keepz`.

Then `php artisan config:clear` (dev) or `php artisan config:cache` (production).

- **Safe to flip any time.** Every order / donation stores the gateway it was started with (`payment_gateway` column). A payment started on Keepz is always checked with Keepz, even after you switch back to TBC, and vice versa. Old rows (before the column existed) count as TBC.
- **Both gateways' callback URLs stay live.** The callback endpoints recognise either gateway's request.
- **Unknown value** (typo) → falls back to `tbc` with a warning in the log.
- **Gateway not configured** → the shop hides "Pay online" and the donation card tab disappears, exactly as with TBC.

A good way to try Keepz with little risk: move **donations only** first (`PAYMENT_GATEWAY_DONATION=keepz`), keep the shop on TBC, then move the shop when you're happy.

---

## Setup Checklist

- [ ] Agreement with Keepz signed (merchant / integrator)
- [ ] Received from Keepz: **integrator ID**, **receiver (branch) ID** for shop and for donations, **Keepz public key**, test-environment access
- [ ] Our RSA key pair in `storage/keepz/` (generated here or given by Keepz) — public key sent to Keepz if they asked for it
- [ ] Keepz allowed per-order `successRedirectUri` / `failRedirectUri` / `callbackUri` (or configured static ones — Step 5)
- [ ] `.env` filled in, config reloaded
- [ ] `php artisan app:payment-check --gateway=keepz` all green on the **test** environment
- [ ] Test payment done end to end (`--create`) for shop and donations
- [ ] Switched `KEEPZ_BASE_URL` to live + live credentials, check again
- [ ] `PAYMENT_GATEWAY=keepz` (or per channel), config cached

---

## Step 1 — Agreement with Keepz

Contact Keepz ([keepz.me](https://keepz.me), `info@keepz.me`, or "Request API keys" on developers.keepz.me) and ask for **eCommerce integration**. You need a registered business (LLC or individual entrepreneur) and a bank account for payouts.

Things worth agreeing on up front (they are not published):

- **Fees** per method (card, open banking…) and any **monthly minimum** — matters most at low volume.
- **Payout** timing and account.
- **Refunds** — they must be switched on for your integrator account.
- Whether the **shop and donations** get **two receivers (branches)** — recommended, so they are separate in Keepz reports — or one.

---

## Step 2 — What to ask Keepz for

| Item | Goes to | Notes |
|---|---|---|
| Integrator ID (UUID) | `KEEPZ_INTEGRATOR_ID` | Identifies us; also sent as `identifier` on every request |
| Receiver ID for the shop (UUID, type `BRANCH`) | `KEEPZ_SHOP_RECEIVER_ID` | Where shop money goes |
| Receiver ID for donations | `KEEPZ_DONATION_RECEIVER_ID` | Same value as the shop if you have one branch |
| Keepz's RSA public key | `storage/keepz/keepz_public.pem` | Encrypts our requests |
| Our RSA key pair, or "send us your public key" | `storage/keepz/private.pem` | Decrypts Keepz's responses — see Step 3 |
| Test environment credentials | same `.env` keys, test values | Test base URL is the default |
| Permission for per-order URLs | — | `successRedirectUri`, `failRedirectUri`, `callbackUri` need a permission on the Keepz side |
| (optional) RSA MGF1 digest | `KEEPZ_RSA_MGF1_HASH` | Docs say `OAEPWithSHA-256AndMGF1Padding`; we use SHA-256 for MGF1 too. Ask if unsure |

---

## Step 3 — RSA keys

Keepz uses **two** key pairs:

| Key | Who owns the private half | File | Used for |
|---|---|---|---|
| Keepz public key | Keepz | `storage/keepz/keepz_public.pem` | We encrypt requests with it |
| Our private key | us | `storage/keepz/private.pem` | We decrypt Keepz's responses |
| Our public key | us (sent to Keepz) | `storage/keepz/public.pem` | Keepz encrypts responses with it |

**If Keepz asks for your public key**, generate the pair here and send them `public.pem`:

```bash
php artisan app:keepz-generate-keys
# → storage/keepz/private.pem  (secret, chmod 600)
# → storage/keepz/public.pem   (send to Keepz)
```

**If Keepz hands you a key pair**, save their private key as `storage/keepz/private.pem` instead.

Either way, save **Keepz's** public key as `storage/keepz/keepz_public.pem`.

`storage/keepz/` is git-ignored — never commit keys. Copy them to the server by hand (`scp`), readable by the web user only:

```bash
chown -R www-data:www-data storage/keepz && chmod 700 storage/keepz && chmod 600 storage/keepz/private.pem
```

Prefer files. If you must put a key in `.env`, use one line with literal `\n`:
`KEEPZ_PRIVATE_KEY="-----BEGIN PRIVATE KEY-----\nMIIE...\n-----END PRIVATE KEY-----"`. Key paths can also point elsewhere (`KEEPZ_PRIVATE_KEY=/etc/climbing/keepz_private.pem`).

---

## Step 4 — Fill in `.env`

```env
# ── Gateway switch ─────────────────────────────
PAYMENT_GATEWAY=tbc                # keep tbc until Keepz is tested (Step 6), then keepz
# PAYMENT_GATEWAY_SHOP=
# PAYMENT_GATEWAY_DONATION=

# ── Keepz ──────────────────────────────────────
# test: https://gateway.dev.keepz.me/ecommerce-service  (default)
# live: https://gateway.keepz.me/ecommerce-service
KEEPZ_BASE_URL=https://gateway.dev.keepz.me/ecommerce-service

KEEPZ_INTEGRATOR_ID=
KEEPZ_SHOP_RECEIVER_ID=
KEEPZ_DONATION_RECEIVER_ID=

# Key files (defaults shown — only set these to use other paths)
# KEEPZ_PUBLIC_KEY=storage/keepz/keepz_public.pem
# KEEPZ_PRIVATE_KEY=storage/keepz/private.pem

# Optional
# KEEPZ_COMMISSION_TYPE=           # SENDER | RECEIVER | BOTH — who pays the fee (empty = Keepz account default)
# KEEPZ_DIRECT_LINK_PROVIDER=      # empty = Keepz checkout with every method; DEFAULT/BOG/TBC/CREDO = straight to the card page
# KEEPZ_SEND_URLS=true             # false if Keepz set static redirect/callback URLs for you (Step 5)
# KEEPZ_RSA_MGF1_HASH=sha256       # sha1 only if Keepz says so

# Only if shop and donations are SEPARATE Keepz integrators (rare)
# KEEPZ_SHOP_INTEGRATOR_ID=
# KEEPZ_SHOP_PUBLIC_KEY=
# KEEPZ_SHOP_PRIVATE_KEY=
# KEEPZ_DONATION_INTEGRATOR_ID=
# KEEPZ_DONATION_PUBLIC_KEY=
# KEEPZ_DONATION_PRIVATE_KEY=
```

Also check `APP_SSH` (`https://` in production), `USER_PAGE_URL` and `SITE_URL` — they build the return URLs.

A Keepz channel counts as configured only when the **integrator ID, that channel's receiver ID and both keys** are present and readable.

Reload: `php artisan config:clear` (dev) / `php artisan config:cache` (production).

---

## Step 5 — Callback URLs and firewall

Keepz POSTs the result to the callback (server to server) and sends the buyer's browser to the success / fail URL. By default the code sends all three **per order**:

| Channel | `callbackUri` | `successRedirectUri` = `failRedirectUri` |
|---|---|---|
| Shop | `https://<api-host>/api/payment/shop/callback` | `https://<USER_PAGE_URL>/payment/success?order_id=…` |
| Donation | `https://<api-host>/api/set_donation/callback` | `https://<SITE_URL>/donation-success?donation_id=…` |

Same URLs as TBC. Success and fail go to the same page on purpose — it asks the server for the real status and shows paid / failed.

**If Keepz doesn't give the per-order URL permission**, ask them to configure static URLs for your account (the callback URL above for each receiver) and set `KEEPZ_SEND_URLS=false`. Payments still complete through the callback, but a static return URL can't carry `?order_id=` / `?donation_id=`, so the return page can't show the result — the buyer has to look in their orders. Per-order URLs (the default) are strongly preferred; ask for that permission first.

**Firewall / Cloudflare / rate limiter:** allow POSTs from Keepz's servers to both callback paths (ask Keepz for their IP list). The callback must be reachable over public HTTPS — not on `*.loc`. Locally either use a tunnel (ngrok, Cloudflare Tunnel) or rely on the return page, which checks the status itself, so a payment still completes without the callback.

The callback carries no signature. That's fine: the body is only used to find **which** payment changed — the status is always fetched from Keepz's API with our encrypted request before anything is marked paid. A forged callback can't mark an order paid.

---

## Step 6 — Test on the Keepz test environment

Keep `KEEPZ_BASE_URL` on the test URL (default) and test without switching the live site: the check command takes `--gateway=keepz` regardless of `PAYMENT_GATEWAY`.

**1. Configuration + encryption check (charges nothing):**

```bash
php artisan app:payment-check --gateway=keepz
```

```
── shop: Keepz (not active)
  base URL: https://gateway.dev.keepz.me/ecommerce-service   ← TEST environment
  ✓ all settings present
  ✓ RSA keys load
  ✓ API reachable, request decrypted by Keepz ("order not found" for the probe, as expected)
```

It asks Keepz for the status of a random order id. "Order not found" means Keepz decrypted and understood our request — keys, IDs and URL are right. Anything else prints Keepz's message and code (see [Troubleshooting](#troubleshooting)).

**2. A real test payment, outside the site:**

```bash
php artisan app:payment-check shop --gateway=keepz --create
#   pay id:   3fa85f64-…
#   checkout: https://…        ← open, pay with Keepz test card / test bank
php artisan app:payment-check shop --gateway=keepz --status=3fa85f64-…
#   status of 3fa85f64-…: SUCCESS → paid
```

1 GEL, not linked to any order. Repeat with `donation`.

**3. Through the site (still on the test environment):**

```env
PAYMENT_GATEWAY=keepz
```

`php artisan config:clear`, then:

- `curl -s https://climbing.ge/api/payment/status` → `"shop_gateway":"keepz","shop_enabled":true,"donation_gateway":"keepz","donation_card_enabled":true`
- **Shop:** add to cart → checkout → the payment step shows "Pay online **Keepz**" → place order → Keepz page → pay → `user.climbing.ge/payment/success` shows success → admin orders: status `paid`, seller mail received.
- **Failed payment:** start another order, cancel / fail on Keepz → return page shows failed → stock is back.
- **Donation:** "Support" button → card tab → pay → `/donation-success` shows thanks → admin donations: `paid`.
- **Callback:** `tail -f storage/logs/laravel.log` while paying — no `Keepz [...]` errors; the order turns paid even before you open the return page.

**4. Automated tests** (fake Keepz server with real encryption — no network):

```bash
php artisan test tests/Feature/Payments tests/Unit/KeepzCryptoTest.php
php artisan test tests/Feature/Orders          # TBC shop flow still works
```

They cover: encrypted request format and payload fields, optional settings, Keepz errors (502 + retry allowed), wrong key, success / failure / cancel / expiry / refund states, stock released once, seller notified once, forged callbacks, encrypted callback envelope, switching back to TBC with a pending Keepz payment, legacy rows, per-channel switch, donations on both gateways.

---

## Step 7 — Go live

1. Get **live** credentials from Keepz (integrator ID, receiver IDs, live Keepz public key; your key pair may be the same or new — ask).
2. Put them in `.env` / `storage/keepz/` on the production server, and:

   ```env
   KEEPZ_BASE_URL=https://gateway.keepz.me/ecommerce-service
   PAYMENT_GATEWAY=keepz            # or per channel
   ```

3. `php artisan config:cache`
4. `php artisan app:payment-check` → both channels show `Keepz (active)`, `← LIVE environment`, all ✓.
5. One small real payment per channel; refund it from the Keepz dashboard if you like.

---

## Switching back to TBC

```env
PAYMENT_GATEWAY=tbc
```

`php artisan config:cache` — done. TBC credentials must still be in `.env` (leave them there while trying Keepz). Payments started on Keepz before the switch still finish through Keepz (the callback and status checks use the stored `payment_gateway`), so keep the Keepz settings in `.env` for a few days after switching back, until no Keepz payment is pending:

```sql
SELECT id, status, tbc_pay_status FROM orders    WHERE payment_gateway = 'keepz' AND status NOT IN ('paid','payment_failed');
SELECT id, status, tbc_pay_status FROM donations WHERE payment_gateway = 'keepz' AND status = 'pending';
```

To drop Keepz entirely later: remove the `KEEPZ_*` lines and `storage/keepz/`. The code can stay — with no settings it is simply off.

---

## Troubleshooting

All Keepz errors are logged with the prefix `Keepz [shop]` / `Keepz [donation]`, including Keepz's `code` and `message`:

```bash
tail -f storage/logs/laravel.log | grep "Keepz \["
```

| Symptom | Cause / fix |
|---|---|
| `app:payment-check` lists missing values | Fill them in; key files must exist and be readable by the user running PHP. `config:clear` after editing `.env`. |
| `key problem: …` | A key file isn't a valid PEM RSA key (copied wrong, extra characters). |
| `RSA decryption failed (wrong private key?)` | Keepz encrypted the response with a public key that isn't ours — they have an old/other public key, or `private.pem` is from a different pair. Send them `storage/keepz/public.pem` again. |
| Keepz says it can't decrypt our request | Wrong `keepz_public.pem` (test vs live key!), or MGF1 digest mismatch — try `KEEPZ_RSA_MGF1_HASH=sha1` after asking Keepz. |
| `6004 / 6008 Active integrator not found` | Wrong `KEEPZ_INTEGRATOR_ID`, or test credentials against the live URL (or the other way round). |
| Receiver not found | Wrong `KEEPZ_*_RECEIVER_ID` for that channel. |
| Permission error mentioning redirect / callback URI | Keepz hasn't enabled per-order URLs — ask them, or use static URLs + `KEEPZ_SEND_URLS=false` (Step 5). |
| `6031 No permission …` with `KEEPZ_DIRECT_LINK_PROVIDER` set | Pre-selecting the method needs a permission — clear the setting to use the normal Keepz checkout. |
| Buyer paid but the order stays pending | Callback blocked (firewall, wrong host) — the return page still fixes it on visit. Check the log for `Shop payment callback`. |
| "Pay online" still says TBC | `PAYMENT_GATEWAY` not reloaded (`config:cache`), or the Keepz shop channel isn't configured (then online payment is hidden entirely). Check `/api/payment/status`. |
| Return page goes to `http://` or a wrong host | `APP_SSH`, `USER_PAGE_URL`, `SITE_URL`. |

---

## How It Works in Code

```
app/Services/Payment/
  PaymentGateway.php       interface: createPayment / getStatus / state / cancel / payIdFromCallback
  PaymentGateways.php      picks the gateway: active($channel) for new payments, forRecord($stored) for existing ones
  TbcGateway.php           wraps the existing TbcPaymentService
  KeepzGateway.php         Keepz eCommerce API (create, status, cancel, callback parsing)
  KeepzCrypto.php          AES-256-CBC + RSA-OAEP(SHA-256) envelope (phpseclib)
  KeepzApiException.php    Keepz error {message, statusCode}
app/Console/Commands/
  PaymentGatewayCheck.php  php artisan app:payment-check
  KeepzGenerateKeys.php    php artisan app:keepz-generate-keys
```

Controllers (`OrderPaymentController`, `DonationPaymentController`, `PaymentStatusController`) only use the interface.

**Keepz API calls** (`KEEPZ_BASE_URL` + path). Each sends `{identifier: integratorId, encryptedData, encryptedKeys, aes: true}` — in the JSON body for POST, in the query string for GET / DELETE:

| Call | Method + path | Payload (encrypted) |
|---|---|---|
| Create | `POST /api/integrator/order` | `amount, currency GEL, receiverId, receiverType BRANCH, integratorId, integratorOrderId, language, successRedirectUri, failRedirectUri, callbackUri` (+ `commissionType`, `directLinkProvider` when set) → `urlForQR` |
| Status | `GET /api/integrator/order/status` | `integratorId, integratorOrderId` → `status` |
| Cancel | `DELETE /api/integrator/order/cancel` | `integratorId, integratorOrderId` |

`integratorOrderId` is a UUID we generate per payment and store in `tbc_pay_id` (the column names `tbc_pay_id` / `tbc_pay_status` are historical — they hold the id and raw status of whichever gateway is in `payment_gateway`).

**Status mapping** (`KeepzGateway::state()`):

| Keepz status | State | Order | Donation |
|---|---|---|---|
| `INITIAL`, `PROCESSING` | pending | unchanged | `pending` |
| `SUCCESS` | paid | `paid`, confirmed, seller notified once | `paid` |
| `FAILED`, `CANCELED` | failed | `payment_failed`, stock released once | `declined` |
| `EXPIRED` | expired | `payment_failed`, stock released once | `expired` |
| `REFUND_REQUESTED`, `PARTIALLY_REFUNDED`, `REFUNDED_BY_*`, `REFUNDED_FAILED` | refunded | unchanged (stays `paid`) | unchanged |

**Callback** (`POST` to our callback URL): Keepz sends plain JSON `{integratorOrderId, status, amount, …}` (an encrypted envelope is accepted too). We find the row by `integratorOrderId`, then re-check the status with the API.

The shop status endpoint also returns `payment_state` (`pending` / `paid` / `failed` / `expired` / `refunded`) and `gateway`; the return page uses `payment_state`. `/api/payment/status` adds `shop_gateway`, `shop_gateway_label`, `donation_gateway`, `donation_gateway_label`.
