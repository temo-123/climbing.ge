# Shop online payment (TBC / Keepz) & payment config

Buyers can pay a shop order online, as an alternative to cash on delivery, through the **active gateway** — TBC Pay (default) or Keepz, picked with `PAYMENT_GATEWAY` / `PAYMENT_GATEWAY_SHOP`. The option only appears when that gateway's shop channel is configured.

TBC merchant account, API key, `.env`, callback URL and IP allow-list: [TBC_PAYMENT_SETUP.md](../../TBC_PAYMENT_SETUP.md). Keepz credentials, keys, testing and switching back and forth: [KEEPZ_PAYMENT_SETUP.md](../../KEEPZ_PAYMENT_SETUP.md). Order placement itself (prices, stock, shipping, discounts): [order_placement.md](order_placement.md). This page covers the configuration switches and the payment part of checkout.

---

## Configuration

### `.env` → `config/services.php`

| `.env` | Config key | Used for |
|---|---|---|
| `TBC_PAY_BASE_URL` | `services.tbc_pay.base_url` | TBC API base, default `https://api.tbcbank.ge/v1/tpay` |
| `TBC_PAY_API_KEY` | `services.tbc_pay.api_key` | Developer-portal key (`apikey` header), shared by both channels |
| `TBC_PAY_SHOP_API_KEY` | `services.tbc_pay.shop.api_key` | Optional — overrides the shared key for the shop |
| `TBC_PAY_SHOP_CLIENT_ID` | `services.tbc_pay.shop.client_id` | Shop merchant client ID |
| `TBC_PAY_SHOP_CLIENT_SECRET` | `services.tbc_pay.shop.client_secret` | Shop merchant client secret |
| `TBC_PAY_DONATION_*` | `services.tbc_pay.donation.*` | Same three for donations — see [donations.md](../global/donations.md) |
| `APP_SSH`, `USER_PAGE_URL` | read with `env()` | Build the return URL `https://<USER_PAGE_URL>/payment/success` |

The shop channel is **on** only when `TbcPaymentService('shop')->isConfigured()` — API key (shop or shared) + client ID + client secret all non-empty. Shop and donations can be separate merchant accounts or share the same credentials.

After changing values: `php artisan config:clear` (dev) / `php artisan config:cache` (production). If you changed the client ID/secret, also `php artisan cache:forget tbc_pay_token_shop` — the access token is cached for 270 s per channel.

### Gateway switch

| `.env` | Config key | Used for |
|---|---|---|
| `PAYMENT_GATEWAY` | `services.payment.gateway` | `tbc` (default) or `keepz` — takes new payments on both channels |
| `PAYMENT_GATEWAY_SHOP` | `services.payment.shop_gateway` | Optional — overrides it for the shop only |
| `KEEPZ_*` | `services.keepz.*` | Keepz settings — see [KEEPZ_PAYMENT_SETUP.md](../../KEEPZ_PAYMENT_SETUP.md#step-4--fill-in-env) |

`App\Services\Payment\PaymentGateways::active('shop')` returns the gateway for new payments; `forRecord($order->payment_gateway)` the one an existing payment was started with (NULL = tbc). Each order stores its gateway in `orders.payment_gateway`, so switching never strands a pending payment. Check a setup with `php artisan app:payment-check shop [--gateway=keepz] [--create]`.

### The switch the frontend reads

```
GET /api/payment/status   (public, routes/api/general.php → PaymentStatusController)
→ { "shop_enabled": bool, "shop_gateway": "tbc"|"keepz", "shop_gateway_label": "TBC"|"Keepz",
    "donation_enabled": bool, "donation_card_enabled": bool, "donation_bank_enabled": bool,
    "donation_gateway": …, "donation_gateway_label": … }
```

`resources/js/services/shop/checkout.js` → `online_payment_info()` returns `{ enabled, gateway, label }` (`enabled: false` on any error); `online_payment_enabled()` is its boolean. The checkout shows `label` as the badge after "Pay online" (`.co-tbc`, `.co-tbc--keepz`) and in the `user.co.online_desc` / `after_online` texts (`{gateway}`). Nothing else in the shop UI reads the credentials.

### Related shop settings (not the gateway)

Delivery prices, free-shipping thresholds and minimum order per region (`shiped_regions`), the delivery-period day ranges (`delivery_*` [coefficients](../../COEFFICIENTS.md)) and partner / sale-code discounts are separate settings — see [SHOP.md](../../SHOP.md) and [order_placement.md](order_placement.md). They decide the amount the gateway is asked to charge.

---

## Design concept

- **Hide what can't work.** No shop credentials → the "Pay online · TBC|Keepz" option isn't rendered, and a stale `online payment` choice carried in the URL falls back to cash on delivery.
- **Paying is confirming.** Cash-on-delivery orders need the buyer's e-mail confirmation; an online order is confirmed by the successful payment itself, and the seller is notified at that moment.
- **The server decides the amount.** The total sent to the gateway is recomputed from the price snapshot stored with the order lines, not from the browser.
- **The gateway is the source of truth.** Callback and status endpoints both re-fetch the payment from the gateway it was started on before changing the order.
- **Gateways are swappable.** Controllers only talk to `PaymentGateway`; one `.env` value moves new payments between TBC and Keepz.

---

## Flow

### 1. Choose the payment method — checkout step 2

`user/pages/orders/decloration/orderPaymentPageComponent.vue` (`/order/decloration/order_payment`):

| Option | Value sent (`payment_tupe`) | Shown when |
|---|---|---|
| Cash on delivery | `deliverd payment` | always (default) |
| Pay online · <gateway label> | `online payment` | `online_payment_info().enabled` is true |

The chosen value is passed in the route params to the review page.

### 2. Review & place — checkout step 3

`orderDeclorationPageComponent.vue` (`/order/decloration/order_decloration/:payment/:adres/:discount?`) re-checks `online_payment_enabled()` and falls back to cash on delivery if it's now off. The payment card reads "Pay online · <gateway label>"; the button reads "Redirecting to payment…" while working.

`place_order()`:

1. `POST set_order/create_order` → `OrderController::create_order` → `OrderPlacementService::place_website()` — creates the order with `status = pending`, `confirm = 0`, reserves stock, clears the cart. **No confirmation e-mail** is sent for `online payment` (it is for cash on delivery).
2. If online: `POST payment/shop/initiate/{order_id}` → `window.location.href = payment_url` (the gateway's payment page).
3. Otherwise: go to the placed-order page (`confirmOrder`).

### 3. Initiate the payment

`POST /api/payment/shop/initiate/{order_id}` (`auth:sanctum`, `banned`) → `OrderPaymentController::initiate`:

1. Shop channel not configured → `503 "Online payment is currently unavailable."`
2. Order must belong to the logged-in user → else `404`.
3. Order already has a `tbc_pay_id` → `400 "Payment already initiated for this order"` (one gateway payment per order).
4. Amount = sum of `order_products.total_price` (snapshot; falls back to the option's current sale price × quantity for old rows) + `orders.shiping`, then `orders.discount` % off, rounded to 2 decimals.
5. `PaymentGateways::active('shop')->createPayment()` with amount, return URL `https://<USER_PAGE_URL>/payment/success?order_id=<id>`, callback `url('/api/payment/shop/callback')`, reference `<order id>`, language `KA`. TBC: `merchantPaymentId = <order id>`; Keepz: a new UUID `integratorOrderId`, the return URL as both success and fail redirect.
6. Save `payment_gateway`, `tbc_pay_id` (gateway pay id), `tbc_pay_status`, `payment_amount` on the order → return `{ payment_url, pay_id, gateway }`. Gateway error / no payment URL → `502`, nothing saved, so the buyer can retry.

### 4. Callback

`POST /api/payment/shop/callback` (public, called by TBC or Keepz):

1. Find the order by `MerchantPaymentId` (TBC), falling back to the gateway pay id → `tbc_pay_id` (TBC `PaymentId`, Keepz `integratorOrderId` — plain JSON or encrypted envelope). Not found → `404`.
2. `getStatus(tbc_pay_id)` from the order's stored gateway. Fails → `500`.
3. Apply the status (table below). On the **first** time the order becomes `confirm = 1`, send the seller/site notification (`OrderController::send_order_mail_ot_admin`).

### 5. Return page

`user/pages/orders/PaymentSuccessPage.vue` (`/payment/success?order_id=…`, user panel, logged in) calls `GET /api/payment/shop/status/{order_id}` once. That endpoint re-checks the order's gateway, applies the same status update and the same first-confirmation notification as the callback (so a missed callback still completes the order), and returns `{ tbc_pay_status, payment_state, gateway, status, total }`. The page reads `payment_state` (`paid` / `failed` / `expired` / `pending` / `refunded`), normalised for every gateway.

On success the page sends one GA4 `purchase` event (`transaction_id` = order id, `value` = total), guarded by `sessionStorage` key `ga_purchase_<order_id>` so a reload doesn't double-count.

`/payment/cancel` (`PaymentCancelPage.vue`) exists but nothing sends buyers there (TBC has no cancel URL; Keepz's fail redirect goes to the success page, which shows the failure).

---

## Statuses

| `payment_state` | TBC status (case-insensitive) | Keepz status | `orders.status` | `orders.confirm` | Stock | Mail |
|---|---|---|---|---|---|---|
| paid | `Succeeded` | `SUCCESS` | `paid` | `1` | stays reserved | seller notified once |
| failed / expired | `Failed` / `Rejected` / `Cancelled` / `Expired` | `FAILED` / `CANCELED` / `EXPIRED` | `payment_failed` (set once, never over `paid`) | unchanged | released via `OrderPlacementService::release_stock()` — only lines that reserved stock, never twice | — |
| refunded | `Returned`… | `REFUND_*`, `PARTIALLY_REFUNDED`, `REFUNDED_*` | unchanged | unchanged | unchanged | — |
| pending | anything else (`Created`, `Processing`…) | `INITIAL`, `PROCESSING` | unchanged (`pending`) | unchanged | reserved | — |

`status_updating_data` is set to `now()` on each change. `tbc_pay_status` always stores the gateway's raw value.

Admin lists map `orders.payment` to a method label with `OrderService` (`online payment` / `online_payment` → `online`). Manual admin orders (`OrderPlacementService::place_manual`) can be marked `online_payment` — those are recorded as already paid elsewhere (`Order Complete`, `confirm = 1`) and never go through a gateway.

---

## Data

`orders` columns added by `2026_06_15_000001_add_tbc_pay_columns_to_orders_table.php`:

| Column | Meaning |
|---|---|
| `tbc_pay_id` | Gateway pay id (TBC `payId` / Keepz `integratorOrderId`); set once — blocks a second initiate |
| `tbc_pay_status` | Last raw status from the gateway |
| `payment_amount` | Amount sent to the gateway (GEL) |
| `payment_gateway` | `tbc` / `keepz` (NULL = tbc, older rows) — `2026_11_15_120000_add_payment_gateway_to_orders_and_donations.php` |

---

## Endpoints

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/api/payment/status` | — | `shop_enabled` switch |
| POST | `/api/set_order/create_order` | sanctum | Place the order (`payment_tupe: online payment`) |
| POST | `/api/payment/shop/initiate/{order_id}` | sanctum + banned | Start the payment on the active gateway, return `payment_url` |
| GET | `/api/payment/shop/status/{order_id}` | sanctum + banned | Status for the return page (re-checks the stored gateway) |
| POST | `/api/payment/shop/callback` | — (TBC / Keepz) | Server-to-server result |

Routes: `routes/api/get_shop_routes.php`. Code: `app/Services/Payment/*` (gateway layer, Keepz), `app/Services/TbcPaymentService.php`, `app/Http/Controllers/Api/Shop/Payment/OrderPaymentController.php`. Tests: `tests/Feature/Orders/OnlinePaymentTest.php` (TBC), `tests/Feature/Payments/KeepzShopPaymentTest.php` (Keepz + switching).

---

## Rules

- Currency is always **GEL**.
- One gateway payment per order (`tbc_pay_id` is never cleared).
- Never mark an order paid from callback data alone — always via `getStatus()` on the stored gateway.
- A failed payment releases stock exactly once; a later success after a failure still sets `paid` but does **not** re-reserve stock.
- Logs: `TBC Pay [shop]` / `Keepz [shop]` (gateway), `Shop payment callback` / `Shop payment initiate failed` (controller).

---

## Known issues

- **Initiate failure leaves an unpaid order.** If `create_order` succeeds but `initiate` fails (gateway down), the order stays `pending` with stock reserved and the cart already cleared; the buyer only sees an error. Nothing releases it automatically. (A retry of `initiate` is allowed — no pay id is saved on failure.)
- **Abandoned payments.** A buyer who closes the payment page leaves the order `pending` until the gateway reports `Expired` through the callback (or someone opens the return page) — stock stays reserved meanwhile.
- `initiate` always sends `language: KA`, even for English-speaking buyers.
- Refunds are done in the gateway's dashboard; a refunded order stays `paid` here.
- The return page checks once; a slow `Processing` status needs a manual reload.
