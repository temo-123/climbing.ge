# Language on links (Georgian stays Georgian)

## Problem it solves

The language lives only in the URL: `/ka/...` is Georgian, every other path English (the locale guard in `resources/js/boot/core.js`, the server's `SeoService`). Visitors switched to Georgian and were back in English after the next click, because many links didn't carry the locale:

| Link kind | Count found (Dec 2026) | Why it lost `/ka` |
|---|---|---|
| Named routes without `params.locale` (`{ name: 'events' }`) | 177 | vue-router 4 doesn't carry an **optional** param (`/:locale?`) over to the next route |
| String paths (`to="/outdoor"`, `$router.push('/cart')`) | 40 | no prefix |
| Relative paths (`'../tour/' + slug`) | 14 | from `/ka/...` they climb out of the `/ka` segment |
| Links / `window.open` to another subdomain | 40+ files | land on English, and each subdomain's saved language is separate (localStorage is per host) |
| Guard redirects (`next({ name: 'login' })`), the catch-all 404 | — | redirects inside guards don't go through `push` |

## Design

One central fix, `resources/js/services/localeLinks.js`, so no link has to be edited and new links can't break it again. While the page is Georgian (`i18n.global.locale === 'ka'`):

- **`localize_router(router)`** wraps `router.resolve`, `push` and `replace`. Named routes get `params.locale = 'ka'` when the route has a `:locale` param and the caller gave none. String and `{ path }` targets get the `/ka` prefix, and relative paths are resolved first. `<router-link>` computes its `href` with `router.resolve` and navigates with `push` / `replace`, so rendered hrefs (new tab, copy link, crawlers) and clicks are both right.
- **`install_locale_links(i18n)`** handles plain `<a href>`: links to our other subdomains (the `MIX_*_URL` hosts) and links in `v-html` texts. The href is rewritten when the link is used (`pointerdown`, `focusin`, `click`, `auxclick`, `contextmenu`, capture phase), so "open in new tab" gets the Georgian URL too. It also patches `window.open`.
- **Never prefixed:** `/api`, `/storage`, `/images`, `/public`, `/assets`, `/broadcasting`, `/banned`, `/403`, `/404`, `/500`, `/llms.txt`, files (`*.xml`, `*.pdf`…), paths that already start with `/ka`, `/en` or `/ru`, `mailto:` / `tel:` / `#…`, and foreign hosts.
- **Safety net** in the locale guard: an in-app navigation from a Georgian page to a path without `/ka`, while the saved language is still `ka`, is redirected to `/ka` + path. It doesn't run on a page load (the URL decides) or after a switch to English.
- **User panel guard** redirects (login, home, banned, no permission) keep the locale (`keep_locale(to)`). The catch-all sends Georgian visitors to `/ka/404`, which the server answers with **404** (`SeoService::unknownRoute`), like `/404`.

## Switching language

`LocaleChangeComponent` (the EN / KA menu in every navbar) is the only switcher:

1. It saves the choice (`localStorage.lang` = `us` / `ka`).
2. It loads the strings (`await load_locale()`; Georgian is a lazy chunk) and sets the i18n locale, so nothing gets prefixed when switching to English.
3. It navigates to the same page with or without `/ka`, then reloads.

The account's saved language (`users.lang`) is applied once per change by `services/preferences.js`.

## Rules for new code

- Writing `params: { locale: $locale_param() }` is still good style, but no longer required.
- Don't build Georgian URLs by hand for router links: the wrapper adds `/ka`. A hand-built `'/ka' + path` still works, because paths that already have a locale are left alone.
- A new server-only path (not a SPA page) that a link can point to must be added to `SKIP` in `localeLinks.js`.

## Verified

Headless browser (local, December 2026), on `/ka` pages:

- clicking a card link, `push({ name })`, `push('/x')`, `push({ path })`, `resolve({ name }).href` and the shop's `'../tour/x'` all stay `/ka`;
- a link to `user.climbing.loc` becomes `/ka/...` when used, and `window.open` to the shop opens `/ka/products`;
- `/api` links are left alone;
- after switching to English with the real switcher, navigation stays English;
- a logged-out visit to `/ka/options` redirects to `/ka/login` (Georgian title).

In the rendered DOM, every internal link on the `/ka` guidebook, shop, summit and blog pages carries `/ka`, apart from cross-subdomain links, which are rewritten when used.
