# TBC Payment Setup

The full guide to switching on card payments through **TBC Pay** (TBC Checkout / TBC E-Commerce API): what to ask TBC for, where every value comes from, what goes in `.env`, how to test, how to go live, and what to do day to day.

**TBC is the only gateway.** Shop orders, donations and training-app web checkout all go through TBC Pay. Keepz and Flitt were removed on 2026-12-19. The controllers still use the `PaymentGateway` interface, so another provider could be added later without changing them ([How it works in code](#how-it-works-in-code)).

Everything is optional: with nothing configured the site still works. The donation button and the shop's "Pay online" option are hidden, and training checkout answers "unavailable" ([Graceful degradation](#graceful-degradation)).

Facts about TBC below come from [developers.tbcbank.ge](https://developers.tbcbank.ge) (read 2026-12-23). Fees, limits and the activation steps can change, so confirm them with TBC when you sign.

---

## Table of Contents

- [Overview](#overview)
- [Setup checklist](#setup-checklist)
- [Step 1 — Before you apply](#step-1--before-you-apply)
- [Step 2 — Apply for TBC E-Commerce](#step-2--apply-for-tbc-e-commerce)
- [Step 3 — Merchant dashboard: client ID, secret, callback URL](#step-3--merchant-dashboard-client-id-secret-callback-url)
- [Step 4 — Developer portal: API key](#step-4--developer-portal-api-key)
- [Step 5 — Server: firewall, Cloudflare, HTTPS](#step-5--server-firewall-cloudflare-https)
- [Step 6 — Fill in `.env`](#step-6--fill-in-env)
- [Step 7 — Test (test mode, 100 GEL limit)](#step-7--test-test-mode-100-gel-limit)
- [Step 8 — Go live](#step-8--go-live)
- [Bank transfer for donations (optional)](#bank-transfer-for-donations-optional)
- [Day-to-day operations](#day-to-day-operations)
- [Fees, limits and payouts](#fees-limits-and-payouts)
- [Features to ask TBC for later (tours, gear rent)](#features-to-ask-tbc-for-later-tours-gear-rent)
- [Troubleshooting](#troubleshooting)
- [How it works in code](#how-it-works-in-code)

---

## Overview

### What uses TBC

| Channel | What is paid | Where | `.env` prefix | Callback (server to server) | Buyer returns to |
|---|---|---|---|---|---|
| `shop` | Shop orders ("Pay online") | `shop.climbing.ge` checkout | `TBC_PAY_SHOP_*` | `/api/payment/shop/callback` | `https://<USER_PAGE_URL>/payment/success?order_id=…` |
| `donation` | Card donations | Donation modal, every subdomain | `TBC_PAY_DONATION_*` | `/api/set_donation/callback` | `https://<SITE_URL>/donation-success?donation_id=…` |
| `training` | Paid training categories (web checkout from the training app) | Training app → browser | `TBC_PAY_TRAINING_*`, **falls back to the shop's values** | `/api/user_training/payments/callback` | `/api/user_training/payments/return?payment_id=…&token=…` → back to the app |

Donations also have a **bank transfer** tab (IBAN shown to Georgian visitors). It is display only and doesn't use the API ([Bank transfer](#bank-transfer-for-donations-optional)).

### The three values per channel

| Value | What it is | Where you get it | `.env` |
|---|---|---|---|
| **API key** | Identifies our app to TBC's API gateway, sent as the `apikey` header on every request | Developer portal [developers.tbcbank.ge](https://developers.tbcbank.ge) | `TBC_PAY_API_KEY` (shared), or per channel `TBC_PAY_{SHOP,DONATION,TRAINING}_API_KEY` |
| **Client ID** | Identifies the merchant / website | Merchant dashboard [ecom.tbcpayments.ge](https://ecom.tbcpayments.ge) → Website management | `TBC_PAY_{CHANNEL}_CLIENT_ID` |
| **Client secret** | Password for the client ID | Same place | `TBC_PAY_{CHANNEL}_CLIENT_SECRET` |

A channel is **on** only when all three are non-empty.

### One merchant or several?

| Setup | Pros | Cons |
|---|---|---|
| **One merchant / website for everything** (recommended to start) | One contract, one dashboard; the 50 GEL monthly minimum is paid once | Shop, donation and training money arrive together; tell them apart in reports by the payment's reference (`<order id>`, `donation_<id>`, `training_<id>`) |
| **Separate website entries per channel** | Separate reports, payouts and callback URLs | More to set up; ask TBC whether each entry has its own monthly minimum |

With one merchant, put the **same client ID / secret** in all channels, or fill in only the shop values: training falls back to the shop's automatically, but donations don't.

---

## Setup checklist

- [ ] Company (LLC or individual entrepreneur) with a TBC business account and business internet banking
- [ ] Website ready: prices, contacts, terms, privacy policy, **refund / cancellation policy** ([Step 1](#step-1--before-you-apply))
- [ ] Application sent at `tbcpayments.ge/order/ecom/3/1`; confirmation e-mail received ([Step 2](#step-2--apply-for-tbc-e-commerce))
- [ ] Asked TBC for: foreign cards, Apple Pay + Google Pay, limits, (later) EUR, recurring, pre-auth, split
- [ ] Client ID + secret copied from `ecom.tbcpayments.ge` → Website management ([Step 3](#step-3--merchant-dashboard-client-id-secret-callback-url))
- [ ] Callback URL entered in the dashboard (active the same day if entered before 18:00)
- [ ] Developer-portal app with the **E-commerce** product → API key copied ([Step 4](#step-4--developer-portal-api-key))
- [ ] Firewall / Cloudflare let TBC's callbacks through ([Step 5](#step-5--server-firewall-cloudflare-https))
- [ ] `.env` filled in, `php artisan config:cache` ([Step 6](#step-6--fill-in-env))
- [ ] `php artisan app:payment-check` all ✓; a 1 GEL test payment per channel ([Step 7](#step-7--test-test-mode-100-gel-limit))
- [ ] Live environment requested in the dashboard; one real payment per channel ([Step 8](#step-8--go-live))

---

## Step 1 — Before you apply

TBC (and the card networks behind it) check the business and the website. Have these ready:

**Business**
- A registered company: LLC (შპს) or individual entrepreneur (ი/მ).
- A **TBC business account** in GEL: payouts go there and fees are taken from it.
- Access to TBC **business internet banking** with the director's personal login. The merchant dashboard uses the same login, and add-ons (Apple Pay, recurring, split…) are requested through internet-banking messages.

**Website** (climbing.ge already has most of it — check the live pages)
- Clear prices in GEL, and what the buyer gets.
- Contact details: company name, address, phone, e-mail.
- Terms of use and privacy policy (published from `docs/BACKEND/legal_texts/` — see `docs/BACKEND/sql-imports/publish_legal_texts.sql`).
- A **refund / return / cancellation policy** that a buyer can find before paying. Card networks expect it and it protects you in chargeback disputes, especially with foreign cards.
- Delivery terms for the shop.
- HTTPS on every page (production has `FORCE_HTTPS`).

---

## Step 2 — Apply for TBC E-Commerce

1. Fill in the online application at **[tbcpayments.ge/order/ecom/3/1](https://tbcpayments.ge/order/ecom/3/1)**. If the company matches TBC's terms you get a confirmation e-mail, and activation details later go to the company e-mail. TBC's e-commerce line: **2 27 27 27** (24/7).
2. While talking to TBC, **ask for these up front** (each one is enabled per merchant):

| Ask for | Why | Needed now? |
|---|---|---|
| **Foreign cards** (Visa / Mastercard / UnionPay of any bank) | Tourists and buyers abroad | Yes. Note the **insurance reserve** for foreign cards ([Fees](#fees-limits-and-payouts)) |
| **Apple Pay** (method 9) and **Google Pay** (method 14) | Faster checkout on phones; not on by default | Yes |
| **Per-transaction limit** above 1,500 GEL | Default limit is 1,500 GEL per payment, 4,000 GEL per card per day | Shop: usually fine. Tours: yes |
| **Separate website entries** per channel | If you want separate reports ([One merchant or several?](#one-merchant-or-several)) | Optional |
| **Recurring payments / card saving** (`saveCard`) | Automatic renewal of training subscriptions | Later |
| **Pre-authorization** (`preAuth`) | Holding gear-rent deposits | Later |
| **Split payments** | Paying tour guides their share automatically | Later |
| **EUR / USD** | Tours are priced in EUR | Later |

3. Get the **fees and monthly minimum in writing** ([Fees](#fees-limits-and-payouts)).

---

## Step 3 — Merchant dashboard: client ID, secret, callback URL

Once TBC has activated the merchant in its back office:

1. Open **[ecom.tbcpayments.ge](https://ecom.tbcpayments.ge)** and log in with the **director's personal internet-bank login**.
2. Pick the **company** in the top-right corner.
3. Open **საიტების მართვა (Website management)**.
4. Copy the **Client ID** and **Client Secret** of the website. These go into `.env` ([Step 6](#step-6--fill-in-env)). Repeat for each website entry if you have more than one.
5. Fill in the **Callback** field. TBC: *"CallbackUrl must be added on the merchant dashboard"*. Without it you are not notified when a payment finishes. A callback saved before **18:00** is active the same day.

| Setup | What to put in the Callback field |
|---|---|
| One website entry for everything | `https://climbing.ge/api/payment/shop/callback` |
| Separate entries | shop: `https://climbing.ge/api/payment/shop/callback` · donation: `https://climbing.ge/api/set_donation/callback` · training: `https://climbing.ge/api/user_training/payments/callback` |

The code also sends the right `callbackUrl` **with every payment**, which TBC uses instead of the dashboard value. The dashboard value is the fallback, and it must exist. The return pages check the status themselves too, so a payment never stays "pending" because of a missed callback.

`<api-host>`: the code builds the callback with `url('/api/...')`, the host the frontend's API request went to. The routes exist on every subdomain, so `climbing.ge`, `shop.climbing.ge` or `user.climbing.ge` all work.

---

## Step 4 — Developer portal: API key

Every request to TBC carries an `apikey` header. Without it TBC answers `401 "Invalid Api Key"` even with a correct client ID / secret.

1. Sign up at **[developers.tbcbank.ge](https://developers.tbcbank.ge)** (create developer account).
2. **My Apps → Create app** (register app).
3. Pick the product **E-commerce** (TBC Checkout / tpay) for the app.
4. Copy the app's **API key** → `TBC_PAY_API_KEY`.

One key serves every channel. If you made separate apps, use `TBC_PAY_SHOP_API_KEY` / `TBC_PAY_DONATION_API_KEY` / `TBC_PAY_TRAINING_API_KEY`; they override the shared key for that channel.

TBC also publishes a Postman collection with sample requests: `https://myapps.tbcbank.ge/files/TBC_Checkout_Sample_Requests.zip`.

---

## Step 5 — Server: firewall, Cloudflare, HTTPS

TBC's servers POST the result to our callback URL. They must reach it.

**TBC's callback IPs**: allow POSTs from them in every firewall, WAF rule or rate limiter in front of the app:

```
193.104.20.44
193.104.20.45
185.52.80.44
185.52.80.45
```

**Cloudflare** (production is behind it):
- Security → WAF → **custom rule "Skip"** for requests where *URI path* is one of `/api/payment/shop/callback`, `/api/set_donation/callback`, `/api/user_training/payments/callback` **and** *IP source address* is in the list above. Skip: managed rules, rate limiting, Bot Fight Mode / Super Bot Fight Mode, browser integrity check.
- Bot Fight Mode challenges look like a 403 / HTML page to TBC, and the callback is lost silently.
- Our code doesn't check the caller's IP itself (behind Cloudflare it would only see Cloudflare's IPs). That is safe, because a callback only tells us *which* payment to look at. The status is always fetched from TBC's API before anything is marked paid, so a forged callback can't mark an order paid.

**HTTPS**: callback and return URLs must be public `https://` URLs. Production builds them as https through `FORCE_HTTPS` (see `CanonicalRequest`). Callbacks **can't reach `*.loc` local domains**. Locally either use a tunnel (ngrok, Cloudflare Tunnel) or rely on the return page, which checks the status itself.

The callback endpoints answer `200 {ok: true}` once handled, `404` for an unknown payment, and `500` if TBC's status API failed. TBC's docs only say to return 200, and don't document retries.

---

## Step 6 — Fill in `.env`

### All variables

| Variable | Required | Default | What it is |
|---|---|---|---|
| `TBC_PAY_BASE_URL` | no | `https://api.tbcbank.ge/v1/tpay` | API base. Don't change unless TBC gives you another URL |
| `TBC_PAY_API_KEY` | **yes** | — | Developer-portal API key, shared by all channels ([Step 4](#step-4--developer-portal-api-key)) |
| `TBC_PAY_SHOP_API_KEY` | no | `TBC_PAY_API_KEY` | Overrides the key for the shop |
| `TBC_PAY_SHOP_CLIENT_ID` | for the shop | — | Client ID ([Step 3](#step-3--merchant-dashboard-client-id-secret-callback-url)) |
| `TBC_PAY_SHOP_CLIENT_SECRET` | for the shop | — | Client secret |
| `TBC_PAY_DONATION_API_KEY` | no | `TBC_PAY_API_KEY` | Overrides the key for donations |
| `TBC_PAY_DONATION_CLIENT_ID` | for donations | — | Same as the shop's with one merchant |
| `TBC_PAY_DONATION_CLIENT_SECRET` | for donations | — | |
| `TBC_PAY_TRAINING_API_KEY` | no | `TBC_PAY_SHOP_API_KEY`, then `TBC_PAY_API_KEY` | |
| `TBC_PAY_TRAINING_CLIENT_ID` | no | `TBC_PAY_SHOP_CLIENT_ID` | Leave empty to use the shop merchant |
| `TBC_PAY_TRAINING_CLIENT_SECRET` | no | `TBC_PAY_SHOP_CLIENT_SECRET` | |
| `SITE_URL` | yes | `climbing.ge` | Builds the donation return URL |
| `USER_PAGE_URL` | yes | `user.climbing.ge` | Builds the shop return URL |
| `FORCE_HTTPS` / `APP_ENV=production` | production | on in production | Return URLs use `https://` |
| `TRAINING_APP_RETURN_SCHEMES`, `TRAINING_APP_DEEP_LINK` | training | `climbingtrainer` | Where the training return page sends the user back to the app ([paid_categories.md](FUNCTIONS_DOCS/training/paid_categories.md)) |

Config: `config/services.php` → `tbc_pay`. All values are read through `config()`, so they work with `config:cache`.

### Example — one merchant for everything (recommended)

```env
TBC_PAY_BASE_URL=https://api.tbcbank.ge/v1/tpay
TBC_PAY_API_KEY=xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx

TBC_PAY_SHOP_CLIENT_ID=1234567
TBC_PAY_SHOP_CLIENT_SECRET=xxxxxxxxxxxxxxxx

# same merchant — repeat the shop values (donations do NOT fall back automatically)
TBC_PAY_DONATION_CLIENT_ID=1234567
TBC_PAY_DONATION_CLIENT_SECRET=xxxxxxxxxxxxxxxx

# training: leave out → uses the shop values
```

### Example — separate website entries

```env
TBC_PAY_API_KEY=xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
TBC_PAY_SHOP_CLIENT_ID=1111111
TBC_PAY_SHOP_CLIENT_SECRET=aaaaaaaa
TBC_PAY_DONATION_CLIENT_ID=2222222
TBC_PAY_DONATION_CLIENT_SECRET=bbbbbbbb
TBC_PAY_TRAINING_CLIENT_ID=3333333
TBC_PAY_TRAINING_CLIENT_SECRET=cccccccc
```

### Apply

```bash
php artisan config:clear      # dev
php artisan config:cache      # production — re-run after EVERY .env change
```

With a cached config, editing `.env` alone changes nothing. If you changed a client ID / secret, also clear the cached token (it is kept 270 s per channel):

```bash
php artisan cache:forget tbc_pay_token_shop
php artisan cache:forget tbc_pay_token_donation
php artisan cache:forget tbc_pay_token_training
```

Never commit `.env` or paste secrets into tickets or chats. If a secret leaks, generate a new one in the dashboard / developer portal and update `.env`.

---

## Step 7 — Test (test mode, 100 GEL limit)

A new TBC website starts in **test mode with a 100 GEL limit**. Payments are real but small. There is no separate sandbox URL, so use the normal base URL and pay about **1 GEL** with a real card.

**1. Check the setup** (charges nothing: gets a token and asks for a made-up payment, which TBC answers "not found"):

```bash
php artisan app:payment-check            # shop, donation and training
php artisan app:payment-check shop       # one channel
```

```
── shop: TBC
  ✓ all settings present
  ✓ API reachable, access token issued (unknown probe payment, as expected)
```

Missing values are listed by name (`TBC_PAY_SHOP_CLIENT_ID`…).

**2. A real 1 GEL payment outside the site:**

```bash
php artisan app:payment-check shop --create
#   pay id:   abc123…
#   checkout: https://tpay.tbcbank.ge/checkout/choose-payment-method/abc123…   ← open and pay
php artisan app:payment-check shop --status=abc123…
#   status of abc123…: Succeeded → paid
```

**3. Flags the frontend reads:**

```bash
curl -s https://climbing.ge/api/payment/status
# {"donation_enabled":true,"donation_card_enabled":true,"donation_bank_enabled":true,"donation_gateway":"tbc",…,"shop_enabled":true,"shop_gateway":"tbc","shop_gateway_label":"TBC"}
```

**4. Through the site**, one per channel:

| Test | Do | Expect |
|---|---|---|
| Shop, paid | Cart → checkout → "Pay online · TBC" → pay 1 GEL | `user.climbing.ge/payment/success` shows paid; admin order `paid`, confirmed; seller mail sent once |
| Shop, failed | Start another order, close / cancel on TBC's page, or wait 12 min | Return page shows failed; order `payment_failed`; stock released |
| Donation | "Support" → card tab → 1 GEL | `/donation-success` thanks; admin donations `paid` |
| Training | From the app (or `POST /api/user_training/payments/checkout`) | Return page offers "back to the app"; entitlement active |
| Callback | `tail -f storage/logs/laravel.log` while paying | `Shop payment callback` without errors; the order turns paid **before** you open the return page |

**5. Refund the test payments** from the merchant dashboard.

**6. Automated tests** (fake TBC server, no network):

```bash
php artisan test tests/Feature/Orders/OnlinePaymentTest.php tests/Feature/Payments tests/Feature/Training/TrainingPaidCategoriesTest.php
```

---

## Step 8 — Go live

1. In the merchant dashboard request **live (production) environment activation** (რეალური გარემოს გააქტიურება). This lifts the 100 GEL test limit.
2. Check the callback URL in the dashboard is the **production** URL.
3. On the server: `.env` filled, `php artisan config:cache`, `php artisan app:payment-check` all ✓.
4. One small real payment per channel; refund it from the dashboard if you like.
5. Watch `storage/logs/laravel.log` (`TBC Pay [`) for the first days.

---

## Bank transfer for donations (optional)

Georgian visitors can also donate by manual bank transfer. These values are **display info only**, shown in the donation modal so the donor can transfer from their own banking app. Nothing is charged or verified automatically. The admin marks such donations by hand.

Bank details are returned only to Georgian IPs (`GET /api/get_donation/tbc_info`); others see a "Georgia only" note.

```env
# Your TBC account IBAN (GE + 2 digits + 16 characters) — setting this enables the Bank transfer tab
DONATION_TBC_IBAN=GE00TB0000000000000000
DONATION_TBC_ACCOUNT_NAME="Your Organization Name"
DONATION_TBC_BANK_CODE=TBCBGE22        # default is fine
DONATION_TBC_BANK_NAME="TBC Bank"      # default is fine
```

Read through `config('services.donation_bank.*')`.

---

## Day-to-day operations

| Task | How |
|---|---|
| **See payments** | Merchant dashboard `ecom.tbcpayments.ge` (TBC's side). In our admin: orders / donations / training payments tables. The pay id is `tbc_pay_id`, the raw TBC status is `tbc_pay_status` |
| **Find a payment** | Reference sent to TBC (`merchantPaymentId`): shop `<order id>`, donation `donation_<id>`, training `training_<id>` |
| **Refund** | From the **merchant dashboard**. The app has no refund button. TBC's status becomes `Returned` / `PartialReturned`; our status check maps it to `refunded`, but the **order stays `paid`**, so change the order by hand in the admin (e.g. cancel / return it) and put stock back if needed |
| **Payment stuck "pending"** | Open the return page again or call the status endpoint: it re-asks TBC. Or `php artisan app:payment-check shop --status=<tbc_pay_id>` |
| **Buyer abandoned the page** | TBC expires the payment after 12 minutes → order `payment_failed`, stock released. The buyer has to place a new order (one payment per order) |
| **Payouts** | Georgian cards: next day. Foreign cards: within 3 days. Fees are taken automatically |
| **Change secret / key** | Update `.env` → `config:cache` → `cache:forget tbc_pay_token_<channel>` |
| **Switch a channel off** | Empty its client ID in `.env` → `config:cache`. The UI hides the option |

---

## Fees, limits and payouts

From TBC's e-commerce page (2026-12). **Confirm in your contract**: they are negotiable and change.

| Item | Value |
|---|---|
| Georgian cards | 2% per transaction |
| Foreign cards | 2.5% per transaction |
| Apple Pay | +0.4% |
| Monthly minimum ("fillable commission") | 50 GEL: if the month's fees are lower, the difference is charged |
| Limit per transaction | 1,500 GEL (ask to raise) |
| Limit per card per day | 4,000 GEL |
| **Foreign-card insurance reserve** | 10% of each foreign-card transaction held for 6 months, plus a fixed 500 GEL. Not needed if you accept only Georgian cards |
| Payout | Georgian cards next day; foreign cards within 3 days |
| Currencies | GEL by default; USD / EUR only if TBC enables them (our code always sends GEL) |
| Refunds | The transaction fee is not returned |

---

## Features to ask TBC for later (tours, gear rent)

TBC's API has these. Each must be enabled by TBC, and our code needs work before using them.

| Feature | TBC API | Use | Code work |
|---|---|---|---|
| Pre-authorization | `preAuth: true`, then `POST /payments/{payId}/completion` within **30 days**; completing less returns the rest. Status `WaitingConfirm` until completed | Gear-rent deposit: hold, then take damage / nothing | `preauth` option + `complete()` in `PaymentGateway` |
| Split | `extra` (account) / `extra2` (amount); request through business internet banking | Tour guide's share to the guide's account, 15% fee to climbing.ge | Guide IBANs, split data per payment |
| Recurring | `saveCard: true` → `recId`, then `POST /payments/execution` | Automatic training renewals | Store `recId`, scheduled charging |
| Refund by API | `POST /payments/{payId}/cancel` (TBC's docs don't say how to give a partial amount) | Refund button in the admin | `refund()` in `PaymentGateway` |
| EUR | `amount.currency: "EUR"` | Tours are priced in EUR | Pass the currency through instead of fixed GEL |
| Installments / BNPL | methods 8 / 4 (installments GEL only) | Expensive gear | Product list in the request |

---

## Troubleshooting

All TBC errors are logged with the prefix `TBC Pay [shop]`, `TBC Pay [donation]` or `TBC Pay [training]`:

```bash
tail -f storage/logs/laravel.log | grep -E "TBC Pay|payment callback|initiate failed"
```

| Symptom | Cause / fix |
|---|---|
| Donation button / "Pay online" not shown | Channel not configured: all three values needed. `php artisan app:payment-check`, then `config:cache`. Check `/api/payment/status` |
| Changed `.env` but nothing changed | Production config is cached → `php artisan config:cache` |
| `401 Invalid Api Key` | `TBC_PAY_API_KEY` missing / wrong, or the developer app doesn't have the E-commerce product |
| `token error` / `400` on access-token | Wrong client ID / secret, or the merchant isn't activated yet. After fixing: `cache:forget tbc_pay_token_<channel>` |
| `create order error` in the log | Read the logged `body`. Common: amount over the test limit (100 GEL) or the transaction limit (1,500 GEL), currency not enabled, an invalid field |
| Payment works up to 100 GEL only | Still in test mode → request live activation ([Step 8](#step-8--go-live)) |
| Buyer paid but order stays pending | Callback blocked (Cloudflare bot fight, firewall, IP rule), or no callback in the dashboard. The return page fixes it when opened. Check the log for `Shop payment callback` |
| Callback logs `404` / "not found" | The callback reached the wrong endpoint (e.g. one dashboard callback for all channels and TBC ignored the per-payment URL). The return page still completes the payment; ask TBC or use separate website entries |
| Foreign card declined | Foreign cards not enabled for the merchant, or the buyer's bank refused 3-D Secure |
| Apple Pay / Google Pay missing on TBC's page | Not enabled for the merchant: ask TBC |
| Return goes to `http://` or a wrong host | `FORCE_HTTPS`, `SITE_URL`, `USER_PAGE_URL` |
| "Payment already initiated for this order" | One TBC payment per order. If it failed, the buyer places a new order |

---

## How it works in code

```
app/Services/
  TbcPaymentService.php              TBC HTTP client: token, create, get, cancel (per channel)
  Payment/PaymentGateway.php         interface: createPayment / getStatus / state / cancel / payIdFromCallback
  Payment/PaymentGateways.php        picks the gateway (always TBC): active($channel), forRecord($stored)
  Payment/TbcGateway.php             TBC behind the interface (request body, status mapping, callback parsing)
app/Http/Controllers/Api/
  Shop/Payment/OrderPaymentController.php          shop: initiate, status, callback
  Guide/Donations/DonationPaymentController.php    donations: process, status, callback, bank info
  User/Training/TrainingSubscriptionController.php training: checkout, status, return page, callback
  PaymentStatusController.php                      GET /api/payment/status (flags for the frontend)
app/Console/Commands/PaymentGatewayCheck.php       php artisan app:payment-check
```

Controllers only use the `PaymentGateway` interface. To add another provider later: implement the interface, add its name to `PaymentGateways::ALL` and a branch in `make()`.

### TBC API calls

Base `TBC_PAY_BASE_URL` (`https://api.tbcbank.ge/v1/tpay`). Every request sends the `apikey` header; all but the token request also send `Authorization: Bearer <token>`.

| Call | Request | Notes |
|---|---|---|
| Token | `POST /access-token` (form: `client_id`, `client_secret`) | TBC tokens last 1 day; we cache 270 s per channel (`tbc_pay_token_<channel>`) so new credentials apply quickly |
| Create | `POST /payments` `{amount: {currency: "GEL", total}, returnurl, callbackUrl, merchantPaymentId, language: KA\|EN, description?}` | Response `payId`, `status: Created`, `links[]`; we redirect to the `REDIRECT` link. `language` follows the buyer's page language (the frontend sends `lang`; `PaymentGateways::language()`). `description` is cut to 30 characters (TBC's maximum) |
| Status | `GET /payments/{payId}` | `status` |
| Cancel | `POST /payments/{payId}/cancel` | |

TBC's payment page expires after 12 minutes by default (`expirationMinutes`).

### Payment flow

1. Frontend calls the initiate endpoint → the controller creates the order / donation / training payment row (**the server computes the amount**, never the browser).
2. `PaymentGateways::active($channel)->createPayment()` → token (cached) → `POST /payments`.
3. We save `payment_gateway = 'tbc'`, `tbc_pay_id` (= TBC `payId`), `tbc_pay_status`, and send the browser to TBC's page.
4. After paying, TBC POSTs `{"PaymentId": "…"}` to the callback **and** sends the browser to `returnurl`. TBC has no separate cancel URL: success and failure both return to the same page.
5. Both the callback and the return page call `GET /payments/{payId}` and apply the result. Paid is never changed back. Stock is released once on failure. The seller is notified once.

### Statuses

TBC statuses (compared case-insensitively) → our state (`TbcGateway::state()`):

| TBC `status` | State | Shop order | Donation | Training |
|---|---|---|---|---|
| `Succeeded` | paid | `paid`, confirmed, seller notified | `paid` | `paid`, access activated |
| `Failed`, `Rejected`, `Cancelled` | failed | `payment_failed`, stock released | `declined` | `failed` |
| `Expired` | expired | `payment_failed`, stock released | `expired` | `failed` |
| `Returned`, `PartialReturned`, `Refunded` | refunded | unchanged (handle by hand) | unchanged | unchanged |
| `Created`, `Processing`, `WaitingConfirm`, `CancelPaymentProcessing`, `PaymentCompletionProcessing` | pending | unchanged | `pending` | `pending` |

### Graceful degradation

`TbcPaymentService::isConfigured()` is true only when the API key and both client credentials of the channel are non-empty. The controllers check it first and refuse instead of calling TBC with empty credentials. The frontend learns it ahead of time:

```
GET /api/payment/status   (routes/api/general.php, no auth)
→ { "donation_enabled", "donation_card_enabled", "donation_bank_enabled", "donation_gateway", "donation_gateway_label",
    "shop_enabled", "shop_gateway", "shop_gateway_label" }
```

- `donation_card_enabled`: donation channel configured. `donation_bank_enabled`: `DONATION_TBC_IBAN` set. `donation_enabled`: either. `DonationComponent.vue` (footer / About Us / article "Support" button) renders only when it is true; the modal shows Card / Bank-transfer tabs only when both are available.
- `shop_enabled`: the checkout hides "Pay online" otherwise, and a stale online choice falls back to cash on delivery.
- Training checkout answers `503 payments_unavailable`.

**Guests can donate without an account.** The card form has an optional "Log in" button that opens the login modal and reopens the donation modal afterwards with the amount and comment kept.

### Endpoints

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/api/payment/status` | — | Which payment methods are enabled |
| POST | `/api/payment/shop/initiate/{order_id}` | sanctum | Start a shop payment, returns TBC's URL |
| GET | `/api/payment/shop/status/{order_id}` | sanctum | Shop payment status (return page) |
| POST | `/api/payment/shop/callback` | — (TBC) | Shop callback |
| POST | `/api/set_donation/process` | — (guest or user) | Create a donation + start the payment |
| GET | `/api/set_donation/status/{id}` | — | Donation status (return page) |
| POST | `/api/set_donation/callback` | — (TBC) | Donation callback |
| GET | `/api/get_donation/tbc_info` | — | Bank-transfer details (Georgian IPs only) |
| POST | `/api/user_training/payments/checkout` | sanctum | Start a training payment |
| GET | `/api/user_training/payments/{id}/status` | sanctum | Training payment status (app polls) |
| GET | `/api/user_training/payments/return` | token in URL | Browser return page → back to the app |
| POST | `/api/user_training/payments/callback` | — (TBC) | Training callback |

Behaviour details: [online_payment.md](FUNCTIONS_DOCS/shop/online_payment.md), [donations.md](FUNCTIONS_DOCS/global/donations.md), [paid_categories.md](FUNCTIONS_DOCS/training/paid_categories.md).
