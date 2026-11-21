# Holiday animations (New Year, Halloween, Easter)

A short decorative scene that switches on **by itself** on holiday dates, on every public subdomain (guide, shop, blog, summit, films). No admin setup, no API, no data — all frontend. A **testing mode** shows any scene on any day.

## Design concept

Same "climbing jokes, low volume" rule as the other touches (`docs/FRONTEND/FRONTEND.md#climbing-touches`): one small, recognisable moment that never blocks content.

| Season | Dates (visitor's clock) | Scene |
|---|---|---|
| `new_year` | Dec 20 – Jan 14 (covers Orthodox Christmas Jan 7 and "Old New Year" Jan 14) | Snowflakes and snow dots fall; a **climbing-rope garland** clipped with carabiners drops in under the navbar, its bulbs (red / yellow / green / blue) twinkle |
| `halloween` | Oct 25 – Nov 1 | Autumn leaves spin down; 3–5 bats cross the screen (some right-to-left), flapping and bobbing; a **spider in a yellow helmet rappels** down its thread from the top right, bounces on it like a dynamic rope, then climbs back up |
| `easter` | Orthodox Easter −7 … +7 days (Holy week + Bright week; 2026 Apr 12, 2027 May 2, 2028 Apr 16) | Pink / cream petals fall; ~¼ of the particles are **Easter eggs** — mostly Georgian red, some teal / yellow / purple with a zigzag band — tumbling down |

Easter uses the **Orthodox** date (`orthodox_easter(year)`: Meeus' Julian algorithm + 13 days, valid 1900–2099).

## States & rules (auto mode)

1. `install_seasonal()` runs at boot (`app.js`, before the router).
2. `SeasonalAnimationComponent` is rendered next to the root component. It waits for `when_idle()` (after `load`), and if the tab is hidden, until it's visible.
3. `season_to_play()` returns nothing when:
   - `MIX_SEASONAL_ANIMATIONS=off` (kill switch, baked in at build time),
   - it's the user / admin panel (`MIX_USER_PAGE_URL` host),
   - the navbar animation switch is off (`motion.enabled`, `services/motion.js` — which defaults to the OS reduced-motion setting),
   - the scene was already shown this browser session (`sessionStorage.cg_season_seen = <season>`),
   - today isn't in any season window.
4. Otherwise the lazy chunk `seasonal-scene` (`SeasonalSceneComponent.vue`) loads and plays: fade in 0.6 s, **16 s** total, fade out over the last 1.4 s, then `done` → unmounted. After that the page is idle again (0 % CPU).

Rendering: a `position: fixed; inset: 0` layer, `z-index: 1040` (over the fixed navbar 1030, under Bootstrap modals / toasts), `pointer-events: none`, `aria-hidden`, `contain: strict`. All motion is CSS keyframes on `transform` / `opacity`; shapes are an inline SVG `<symbol>` sprite reused with `<use>`. Particle count scales with the screen (`innerWidth / 50`, 12–28; Halloween ×0.6). Under OS reduced motion (only reachable in testing mode) the scene is a still frame.

## Testing mode

Anyone can turn it on (it's cosmetic, no login): add a query param to any page URL.

| URL | Effect |
|---|---|
| `?cg_season=new_year` / `halloween` / `easter` | force that scene |
| `?cg_season=2027-04-30` | pretend today is that date (checks the date windows; the panel shows which season it resolves to, or "no holiday") |
| `?cg_season=auto` (or `off`, any other value) | leave testing mode |

The param is removed from the address bar right away (`history.replaceState`) and the value is kept in `localStorage.cg_season_test`, so it survives page changes and reloads **on that subdomain** (each subdomain has its own storage). While on:

- the scene plays on **every** page load, ignoring the session rule, the animation switch, the user-panel rule and the kill switch;
- a dark panel sits bottom-left: **Holiday animation test** · scene picker · ▶ replay (`fa-repeat`) · ✕ exit.

Console: `cgSeason('halloween')`, `cgSeason('2026-12-31')`, `cgSeason(null)` (exit).

## Files

| File | Role |
|---|---|
| `resources/js/services/fun/seasonal.js` | date windows (`detect_season`), `orthodox_easter`, auto rules (`season_to_play`), testing mode (`install_seasonal`, `set_season_test`, `replay_season`, `window.cgSeason`) |
| `resources/js/components/global_components/SeasonalAnimationComponent.vue` | host (rendered by `app.js`) + testing panel |
| `resources/js/components/global_components/SeasonalSceneComponent.vue` | the three scenes (lazy chunk `seasonal-scene`) |
| `resources/lang/i18n/{en,ka}.json` → `global.seasonal.*` | panel labels / season names |

## Adding a season

Add the name to `SEASONS`, its window to `detect_season()`, a `created()` branch (particles via `this.particle(kind, size, color, fallSeconds, 'sway'|'spin'|'tumble'|'none')`) and any `<symbol>` / extra markup in the scene, and `global.seasonal.<name>` in both locale files. Keep it under ~16 s, transform/opacity only, `pointer-events: none`.
