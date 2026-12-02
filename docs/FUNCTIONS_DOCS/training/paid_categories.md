# Training app: paid categories (Pro / Elite)

Trainings can belong to a paid **category group** (Pro, Elite…). Free trainings stay open to everyone; paid ones come back **locked** (`isLocked: true`, no `steps`) until the user holds that group — bought on the web (TBC / Keepz), bought in the app (Google Play), or on a free trial.

Code: `app/Services/Training/TrainingEntitlementService.php` (who can open what), `TrainingPaymentService.php` (checkout, activation, trial, Google Play), `app/Http/Controllers/Api/User/Training/TrainingSubscriptionController.php`, `app/Http/Controllers/Api/Training/TrainingCategoryGroupController.php`. Seed + examples: `docs/BACKEND/sql-imports/training_category_groups_seed.sql`. Gateways: [KEEPZ_PAYMENT_SETUP.md](../../KEEPZ_PAYMENT_SETUP.md), [TBC_PAYMENT_SETUP.md](../../TBC_PAYMENT_SETUP.md).

Contract: the app repo's `docs/BACKEND_TRAINING_SUBSCRIPTIONS_CONTRACT.md` (ClimbingTimer) — shapes below follow it.

---

## Access model

```
no linked category                  → free (everyone)
linked to one or more (Pro, Gold…)  → needs a paid / trial payment running now for ANY of them,
                                      or for a higher tier whose group has includes_lower_tiers = 1
                                      (Elite tier 2 ⇒ also Pro tier 1)
```

### Several categories

A workout or plan can sit in several paid categories at once, e.g. **Pro AND Gold**: a subscriber of either opens it. Links live in `training_category_group_training` (training_id × category_group_id) and `training_category_group_training_plan` (training_plan_id × category_group_id) — migration `2026_12_03_120000_create_training_category_group_links.php`, which copied every existing single choice over. The link goes with its workout / plan (`CASCADE`); a linked category can't be deleted (`RESTRICT`).

`trainings.category_group_id` / `training_plans.category_group_id` stay as a **mirror** = the lowest-tier linked category (then lowest id), `NULL` when free — so older app builds reading `categoryGroupId` still show a sensible paywall target. Only `App\Services\Training\TrainingAccessService` writes links and mirror (`apply(kind, ids, set|add|remove, group_ids)`); raw SQL must write the link rows too (the mirror alone does not grant or lock anything). `TrainingEntitlementService::canOpen()` takes the item's `category_group_ids` (an int still works); `NextSessionPlanner::opens()` does the same for planner rows.

**Plans** follow the same rule (their links; the column from migration `2026_12_03_100000_add_category_group_id_to_training_plans_table.php` is the plan's mirror). A paid plan the caller can't open still comes back (name, schedule, `categoryGroupId`, `isLocked: true`) for the paywall, but **every workout inside it is locked** (`steps: []`), even workouts that are free on their own — the same training outside the plan stays free. The adaptive planner ignores an active plan the user doesn't hold (expired, refunded).

`TrainingEntitlementService::entitlements($user)` returns one row per accessible **published** group with its expiry (`null` = lifetime). Access needs a payment that has started (`starts_at ≤ now`); renewals already paid that start later (stacked periods) still count towards the reported `expiresAt`.

Where it's enforced:

- `GET /api/get_training/get_all_trainings`, `get_training_plan/*` (dual-flow, `auth('sanctum')`): every Workout has `categoryGroupIds` (all categories that open it, `[]` = free), `categoryGroupId` (lowest tier of them — older builds) + `isLocked`; locked ones keep the paywall metadata (name, description, type, difficulty, image, hang/rest/reps/sets) but have `steps: []`. Plans nest the same objects; a Plan also has `categoryGroupIds`, `categoryGroupId` + `isLocked` (added December 2026 — older app builds ignore them and simply see locked workouts).
- `GET /api/get_training/get_training_data/{id}` for a paid training the caller can't open → `403 {"message":"subscription_required","categoryGroupId":2,"categoryGroupIds":[2,3]}`. The app re-fetches by id before starting a training that was locked in a cached list.
- The [adaptive planner](adaptive_planner.md) never recommends a training the user can't open (filtered when planning and re-checked when the response is built).

---

## Endpoints

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/api/get_training/get_category_groups` | — | Published groups: `id, slug, tier, includesLowerTiers, name, description, features, translations.ka, color, icon, currency, prices{month,quarter,year,lifetime}, storeProductIds, trialDays, trainingCount, planCount, sortOrder` |
| GET | `/api/user_training/entitlements` | sanctum | `{ accessibleCategoryGroups: [{id, expiresAt}], subscriptions: [payment…], usedTrialGroupIds: [ids], serverTime }` — access after tier inclusion; `subscriptions` = the user's payment rows of the last 12 months (all statuses), newest first; times ISO-8601 UTC with `Z` |
| POST | `/api/user_training/payments/trial` | sanctum, verified e-mail | `{categoryGroupId?}` — default: highest-tier published group with a trial. → **the entitlements body**; `409 {"message":"trial_already_used"}`; `422 no_trial` |
| POST | `/api/user_training/payments/checkout` | sanctum, verified e-mail | `{categoryGroupId, period: month|quarter|year|lifetime, returnUrl?, lang?}` → `201 {paymentId, checkoutUrl, gateway, amount, currency}`; `422 period_not_offered`; `503` gateway not configured; `502` gateway error |
| GET | `/api/user_training/payments/{id}/status` | sanctum (own) | Re-checks the gateway → `{payment, …entitlements body}` — the app polls this after the browser returns (extension of the contract) |
| POST | `/api/user_training/payments/google_play/verify` | sanctum (open for unverified e-mail — the store already charged) | `{categoryGroupId, period, productId, purchaseToken}` → **the entitlements body**; `501` not configured; `422 unknown_product / product_mismatch / invalid_purchase`; `409 purchase_owned` |
| POST | `/api/user_training/payments/google_play/rtdn` | — (Cloud Pub/Sub push, OIDC / shared secret) | Real-time Developer Notifications: renewals, cancel, hold, expiry, refunds — see [Google Play](#real-time-developer-notifications-webhook) |
| POST | `/api/user_training/payments/callback` | — (TBC / Keepz server) | Finds the payment, re-reads its status from the gateway |
| GET | `/api/user_training/payments/return?payment_id=&token=` | — (the payer's browser) | Small HTML page: paid / processing / not completed + "Back to the app" deep link |

payment (in `subscriptions`) = `{id, categoryGroupId, period, status, provider, amount, currency, startsAt, expiresAt, autoRenew}`. Request bodies accept camelCase or snake_case. Refusals: `{message: "<machine code>", code, error: "<human text>"}` — the app switches on `message`, like the contract's `trial_already_used` / `subscription_required`.

---

## Flows

### Free trial

Once per user per group (any status counts as used), `period = trial`, `amount 0`, `provider = trial`, `status = paid`, `expires_at = now + trial_days`. Length is `training_category_groups.trial_days` — change it with SQL, no app update. Unverified e-mail → `403 email_not_verified` (closed by default against throwaway-account trial abuse).

### Web checkout (TBC / Keepz)

1. `checkout` creates a `pending` row (price snapshot) and starts a payment on the gateway for channel **`training`** — `PaymentGateways::active('training')`: `PAYMENT_GATEWAY_TRAINING` ?: `PAYMENT_GATEWAY`. Credentials default to the **shop** merchant (`TBC_PAY_TRAINING_*` ?: `TBC_PAY_SHOP_*`, `KEEPZ_TRAINING_RECEIVER_ID` ?: `KEEPZ_SHOP_RECEIVER_ID`). TBC reference: `training_<id>`.
2. The app opens `paymentUrl`. After paying, the browser lands on `/api/user_training/payments/return` (token-checked), which re-checks the status and offers a deep link: the app's `returnUrl` if its scheme is in `TRAINING_APP_RETURN_SCHEMES` (default `climbingtrainer`), else `TRAINING_APP_DEEP_LINK`, with `?paymentId=&status=` appended. Arbitrary web `returnUrl`s are ignored.
3. The gateway callback and the app's status poll both call `refresh()` → paid → `activate()`, failed / expired → `failed`.
4. **Activation stacks renewals:** a new month starts when the user's current access to the same group ends, not today. `expires_at` = start + 1 / 3 / 12 months (no day overflow), lifetime = `NULL`.

Check the setup: `php artisan app:payment-check training [--gateway=keepz] [--create]`.

### Google Play

Code: `app/Services/Training/GooglePlayBillingService.php` (verify, RTDN, push auth). `.env`: `GOOGLE_PLAY_PACKAGE_NAME`, `GOOGLE_PLAY_SERVICE_ACCOUNT` (path to the service-account JSON key, default `storage/google_play/service_account.json` — git-ignored — or the JSON itself). The service account needs "View financial data" + "Manage orders" in the Play Console. Not configured → `501` on verify (the app treats it as "not built yet"), `503` on the webhook (Pub/Sub keeps the message).

**Rows:** one per paid Google order — `provider_payment_id` = the order id (`GPA.…-0`, `…-1` on each renewal), `purchase_token` = the purchase it belongs to. A renewal is a **new row** starting where the previous period of that purchase ended (the contract's audit trail); repeats of the same order update that row. Rows from before `purchase_token` existed (token stored as `provider_payment_id`) are matched too and moved to this layout on their next sync.

#### Verify (the app)

1. `productId` → group + period via `training_category_groups.store_product_ids` (`{"month":"pro_monthly",…}`). What was bought always comes from this map; a request whose `categoryGroupId` / `period` disagree → `422 product_mismatch` (a cheap SKU can't unlock a dearer group).
2. A token (or its `linkedPurchaseToken`, or the order) already stored for another account → `409 purchase_owned`.
3. OAuth token (service-account JWT, cached 50 min) → Android Publisher API: subscriptions `purchases.subscriptionsv2.get`, lifetime `purchases.products.get` → the shared sync (below). Unacknowledged purchases are acknowledged (Google refunds them after 3 days otherwise).
4. Store times are converted to the app timezone before saving (Eloquent writes datetime strings without converting).

#### Real-time Developer Notifications (webhook)

`POST /api/user_training/payments/google_play/rtdn` — Cloud Pub/Sub **push**. A notification only says which purchase changed (and carries no user): the subscription is re-read from the Play API and mapped to the account that verified it (by `purchase_token`, or the `linkedPurchaseToken` of a resubscribe / upgrade). Same sync as verify, so notifications are idempotent and arrive in any order safely.

| Google state (subscriptionsv2) | Effect |
|---|---|
| ACTIVE with a new `latestSuccessfulOrderId` (purchased, renewed, recovered, restarted) | new paid row, `starts_at` = previous period's end, `expires_at` = Google's expiry |
| ACTIVE / IN_GRACE_PERIOD, same order | that row follows Google's expiry (grace period extends access) and auto-renew |
| CANCELED (auto-renew off) | row stays `paid` until expiry, `auto_renew = 0`, `canceled_at` set; turning auto-renew back on clears it |
| ON_HOLD, PAUSED, EXPIRED | expiry follows Google (in the past) → access ends; no new row |
| REVOKED | current row → `refunded`, access ends |
| PENDING | nothing granted |
| `voidedPurchaseNotification` (refund / chargeback) | the order's row (or the token's rows) → `refunded` |
| `oneTimeProductNotification` (lifetime) | purchased → `paid`, cancelled → `refunded` |
| `testNotification`, other package | acknowledged, ignored |

A refunded row is never revived by a later notification. A purchase no account has verified yet → acknowledged as `unknown_purchase` (the app's verify will record it).

Responses: `200 {ok, outcome}` acknowledges (also for permanent problems — undecodable data, unknown purchase, `purchase_owned` — a retry wouldn't help); `503` only when the Play API is unreachable or billing isn't configured, so Pub/Sub retries (up to 7 days); `401` when the push isn't authenticated. Each push is logged (`Google Play RTDN`, message id, outcome).

**Authentication** (`GooglePlayBillingService::authorizePush`) — at least one configured, every configured check must pass:

| `.env` | Check |
|---|---|
| `GOOGLE_PLAY_RTDN_AUDIENCE` (recommended) | the push's OIDC token (`Authorization: Bearer`) — RS256, signed by Google (keys from `googleapis.com/oauth2/v3/certs`, cached 1 h), `iss` accounts.google.com, `aud` = this value |
| `GOOGLE_PLAY_RTDN_SERVICE_ACCOUNT` | with the above: the token's `email` (verified) = this service account |
| `GOOGLE_PLAY_RTDN_TOKEN` | shared secret: the push endpoint URL ends with `?token=<this>` |

**Setup**

1. Google Cloud (the project linked to the Play Console): create a Pub/Sub topic, e.g. `play-rtdn`, and give `google-play-developer-notifications@system.gserviceaccount.com` the **Pub/Sub Publisher** role on it.
2. Create a **push** subscription on the topic: endpoint `https://climbing.ge/api/user_training/payments/google_play/rtdn`, **Enable authentication** with a service account of yours (e.g. `rtdn-push@<project>.iam.gserviceaccount.com`), audience = the endpoint URL. Acknowledgement deadline 30 s; keep the default retry policy.
3. `.env`: `GOOGLE_PLAY_RTDN_AUDIENCE=https://climbing.ge/api/user_training/payments/google_play/rtdn`, `GOOGLE_PLAY_RTDN_SERVICE_ACCOUNT=rtdn-push@<project>.iam.gserviceaccount.com` → `php artisan config:cache`.
4. Play Console → Monetize → Monetization setup → **Real-time developer notifications**: topic `projects/<project>/topics/play-rtdn`, notification content "Subscriptions, voided purchases and all one-time products" → **Send test notification** → the log shows `Google Play RTDN … outcome: test`.

The app should still call `verify` after every purchase (that's what links a purchase to the account); RTDN keeps it current afterwards.

---

## Data

Migration `2026_11_15_150000_create_training_category_groups_table.php`:

| Table | Notes |
|---|---|
| `training_category_groups` | slug, names / descriptions / features (us / ka), `tier`, `includes_lower_tiers`, colour, icon, currency, `price_month/quarter/year/lifetime` (NULL = not offered), `store_product_ids`, `trial_days`, `sort_order`, `is_published` |
| `training_category_group_training`, `training_category_group_training_plan` | the paid categories of each workout / plan (several allowed); `CASCADE` with the workout / plan, `RESTRICT` on the category |
| `trainings.category_group_id`, `training_plans.category_group_id` | mirror = lowest-tier linked category (older app builds); FK `ON DELETE RESTRICT` |
| `user_training_payments` | one row per purchase / renewal / trial (`purchase_token`: Google Play purchase the row belongs to — migration `2026_11_16_120000`): `period`, `amount` (snapshot), `status` (pending / paid / failed / canceled / refunded), `provider` (tbc / keepz / google_play / app_store / manual / trial), `provider_payment_id` (unique with provider), `starts_at`, `expires_at` (NULL only for lifetime — CHECK), `meta` (return token / URL, gateway status, raw store payload) |

## Admin

`user.climbing.ge` → Training (permissions from `2026_11_16_100000_sync_training_category_payment_permissions_with_admin_role.php`, admin role only — `training_creator` gets none):

| Page | Route | Permission | API (`routes/api/admin/set_training_routes.php`) |
|---|---|---|---|
| **Price categories** list (tier, prices, trial, trainings, active users, published) | `/training_categories` | `training_category:show` | `GET set_training_category/get_all_category_groups` |
| Add / edit a category: slug, tier, includes lower tiers, sort, published, us / ka name · description · features (one per line), currency, 4 period prices (empty = not offered), trial days, store SKUs per period, badge colour, icon | `/training_category/add`, `/training_category/edit/:id` (`TrainingCategoryGroupFormComponent.vue`) | `add` / `edit` | `POST create_category_group`, `update_category_group/{id}`, `GET get_category_group/{id}` |
| **Access table** tab (same page, `?view=access`; `items/TrainingAccessMatrix.vue`): one table — Plans / Workouts toggle (one list at a time), 25 rows a page with a pager, compact rows (name, #id, details on one cell); columns = **Free** + each paid category (tier, unpublished marked, how many plans / workouts it holds). A checkbox at each crossing: a category column adds / removes just that category (a row can tick Pro AND Gold); ticking **Free** drops them all. Saved at once (optimistic, reverted with a message if the save fails). Multi-selection (needs `edit`): a checkbox per row, a header checkbox for the page, "Select all N" for every row matching the search / filter; a sticky bar then, in one request, adds them to a category (+), removes them from one (−) or makes them free (selection clears when switching Plans ↔ Workouts). Search by name / #id; filters All / Free / Paid; sticky header. Never touches payments | `/training_categories`, 2nd tab | `training_category:show`, radios need `edit` | `GET get_plans_access`, `GET get_trainings_access`, `POST set_plans_access` / `set_trainings_access` `{ids: [..], mode: set\|add\|remove, category_group_ids: [..]}` → `{count, groups: {id: [category ids]}}` (`set` + `[]` = free; old body `{ids, category_group_id: id\|null}` still means set) |
| Plan form (add / edit) and the workout form's Planner tab: a checkbox per paid category (none = free), sent as `category_group_ids` (FormData: `''` = free); a form that doesn't send it leaves the categories alone | `/training_plan/add`, `/training_plan/edit/:id` | `training_plan:add/edit` | `create_plan` / `update_plan` / `create_training` / `update_training` accept `category_group_ids` (old `category_group_id` = that one); the edit data has `category_groups` |
| Delete | — | `del` | `DELETE del_category_group/{id}` → `422 trainings_in_use` / `plans_in_use` (move its trainings first) / `payments_exist` (unpublish instead) |
| **Payments**: tabs Active / All / Pending / Trials / Failed-ended (newest 2000), user, category, period, amount, status, provider, active now, dates, note | `/training_payments` | `training_payment:show` | `GET set_training_payment/get_all_payments` |
| Grant manually (user id or e-mail, category, period, optional end date, note) — `provider manual`, amount 0, stacks after current access | button on Payments | `training_payment:add` | `POST set_training_payment/grant` |
| Refund / cancel a row — access ends now (money goes back in the gateway / store dashboard) | row buttons | `training_payment:edit` | `POST set_training_payment/set_status/{id}` `{status: refunded|canceled}` |

The training form's **Planner & access** tab puts a training in a category (`GET set_training/get_category_groups`, `training:show`).

---

## Tests

`tests/Feature/Training/TrainingAdminSubscriptionsTest.php` (category CRUD + delete guards, access table endpoints move plans / workouts free ↔ paid, a workout / plan in Pro AND Gold (add / remove / set, mirror, counts, delete guard, either subscription opens it, plan form keeps / replaces / clears), planner `opens()`, plan form, plans_in_use guard, non-admin 403, manual grant by e-mail / id with stacking and custom end, refund ends access) and `tests/Feature/Training/TrainingPaidCategoriesTest.php`: locking (single, list, nested in plans, paid plan locks all its workouts, planner skips a locked plan), price list, entitlements with tier inclusion / lifetime / expiry / non-inclusive tier, trial once + default tier + no trial + unverified, checkout → callback → paid → stacked renewal, failed payment, unsafe return URL, gateway not configured, return-page token, Google Play subscription / lifetime / repeat / other account / bad token / unknown product / 501.

---

## Known limits

- No App Store yet. A Google Play purchase only syncs after the app has verified it once (notifications carry no user).
- A refund done in a gateway / store dashboard doesn't flip the row automatically — use Payments → Refund.
