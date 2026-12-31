# Browser (E2E) tests

Playwright drives a real Chromium through the compiled site: Vue, API and database together. PHP tests (`php artisan test`) can't notice a broken button; these do.

## Run

```bash
npm --prefix tests/e2e install                          # once
npm --prefix tests/e2e run browser                      # once: download Chromium
cd tests/e2e && sudo npx playwright install-deps chromium   # once: system libraries (Linux)

npm run test:e2e                                        # all tests
npm run test:e2e -- specs/checkout.spec.js              # one file
npm --prefix tests/e2e run report                       # last report: screenshots + traces of failures
E2E_SERVER_LOG=1 npm run test:e2e                       # also print the PHP server's log
```

They test the assets in `public/assets/`, so `npm run watch` must have compiled your change first.

## What is covered

| File (`tests/e2e/specs/`) | Flow |
|---|---|
| `auth.spec.js` | sign up → panel closed until the e-mail is verified → wrong password → log in |
| `checkout.spec.js` | sign up → product page → cart → new address → review → cash-on-delivery order → stock and order checked in the database |
| `guidebook.spec.js` | crag page in English, language switch, Georgian address opened directly |
| `sale_code.spec.js` | one-time code applied → used by someone else during the review → order refused, notice shown, nothing saved → "Continue without the code" → one order at the normal price |

An uncaught JavaScript error on any page fails the test (except a guest's 401).

Not covered: online (TBC) payment, mail delivery, reCAPTCHA, social login.

## How it works

- **Own server:** Playwright starts `php -S` on port 8123 (`E2E_PORT`), and Chromium sends `*.climbing.loc` there instead of to Apache. Environment variables in `support/env.js` switch off mail, queue, broadcasting, reCAPTCHA, TBC, IndexNow and the shared cache **for that server only**. A new service that contacts the outside world needs a line there.
- **Nothing leaves the browser either:** requests to other hosts (analytics, ads, fonts, maps) are blocked.
- **Database:** the `.env` database, so it runs only with `APP_ENV=local`. A browser test can't be rolled back; `support/fixtures.php` creates tagged rows (`e2e-…@example.test`, product `e2e-…`, region `E2E …`) and deletes them before and after every run. While it runs, the test product is visible in the local shop.
- **One run at a time:** runs share the test rows, so a second one stops with "Another E2E run is active" (`.tmp/run.lock`). Don't run the cleanup command during a run either.
- `support/sale_code.php` creates the one-time codes (`E2E-…`); the test deletes its own code afterwards.
- After an interrupted run: `php tests/e2e/support/fixtures.php cleanup` (the next run also does it).
- **Own `package.json`:** the site's dependencies and production installs are untouched.

Keep this suite small: only flows whose failure costs a user or an order. Rules and calculations belong in PHP tests.
