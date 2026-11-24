// Holiday animations (New Year, Halloween, Easter) that switch on by date.
// docs/FUNCTIONS_DOCS/global/seasonal_animations.md
//
// Auto mode: the season is picked from today's date (visitor's clock). Two parts:
// a lasting decoration (New Year garland, every page load all season long,
// composited opacity twinkle only — see decor_season) and a one-off scene. The
// scene plays once per browser session (sessionStorage cg_season_seen) for
// ~20 s (the snow thins out slowly, it doesn't stop at once), then unmounts. It
// follows the navbar animation switch (services/motion.js), skips the user /
// admin panel, and can be killed with MIX_SEASONAL_ANIMATIONS=off.
//
// Testing mode (no login needed, purely cosmetic):
//   ?cg_season=new_year | halloween | easter   force that scene
//   ?cg_season=2026-10-31                      pretend today is that date
//   ?cg_season=auto (or off)                   leave testing mode
// The value is kept in localStorage (cg_season_test) so it holds across page
// changes and reloads; while it's on, a small panel (bottom-left) lets you
// switch scenes, replay or exit, and the scene replays on every page load
// ignoring the session / animation-switch / panel rules. From the console:
// cgSeason('halloween'), cgSeason('2027-04-30'), cgSeason(null).
import { reactive } from 'vue';
import { motion } from '../motion.js';

export const SEASONS = ['new_year', 'halloween', 'easter'];

const TEST_KEY = 'cg_season_test';
const SEEN_KEY = 'cg_season_seen';
const DATE_RE = /^\d{4}-\d{2}-\d{2}$/;

// Orthodox Easter (Georgia), Gregorian date. Meeus' Julian algorithm + 13
// days (valid 1900-2099). 2026 → Apr 12, 2027 → May 2.
export function orthodox_easter(year) {
    const a = year % 4, b = year % 7, c = year % 19;
    const d = (19 * c + 15) % 30;
    const e = (2 * a + 4 * b - d + 34) % 7;
    const month = Math.floor((d + e + 114) / 31);      // Julian month (3 = March)
    const day = ((d + e + 114) % 31) + 1;
    return new Date(year, month - 1, day + 13);
}

function day_only(date) {
    return new Date(date.getFullYear(), date.getMonth(), date.getDate());
}

// Which scene a date belongs to, or null.
//   new_year:  Dec 15 – Jan 16 (Christmas, New Year, Orthodox Christmas Jan 7, "Old New Year" Jan 14)
//   halloween: Oct 15 – Nov 1
//   easter:    Orthodox Easter −7 days … +7 days (Holy week + Bright week)
export function detect_season(date = new Date()) {
    const d = day_only(date);
    const m = d.getMonth() + 1, day = d.getDate();
    if ((m === 12 && day >= 15) || (m === 1 && day <= 16)) return 'new_year';
    if ((m === 10 && day >= 15) || (m === 11 && day <= 1)) return 'halloween';
    const easter = orthodox_easter(d.getFullYear());
    const diff = Math.round((d - easter) / 86400000);
    if (diff >= -7 && diff <= 7) return 'easter';
    return null;
}

function parse_test(v) {
    if (!v) return null;
    v = String(v).trim().toLowerCase();
    if (SEASONS.includes(v)) return v;
    if (DATE_RE.test(v)) {
        const [y, mo, da] = v.split('-').map(Number);
        const dt = new Date(y, mo - 1, da);
        if (!isNaN(dt) && dt.getMonth() === mo - 1) return v;
    }
    return null;
}

function read_test() {
    try { return parse_test(localStorage.getItem(TEST_KEY)); } catch (e) { return null; }
}

function is_admin_host() {
    return window.location.hostname == process.env.MIX_USER_PAGE_URL;
}

// test: null | season name | 'YYYY-MM-DD'. run: bumped to (re)play the scene.
export const seasonal = reactive({ test: null, run: 0, playing: false });

// The season the test value points at (a forced scene or the scene on that date).
export function test_season() {
    const t = seasonal.test;
    if (!t) return null;
    if (SEASONS.includes(t)) return t;
    const [y, m, d] = t.split('-').map(Number);
    return detect_season(new Date(y, m - 1, d));
}

// What should play right now (null = nothing).
export function season_to_play() {
    if (seasonal.test) return test_season();
    if (process.env.MIX_SEASONAL_ANIMATIONS === 'off') return null;
    if (is_admin_host() || !motion.enabled) return null;
    const s = detect_season();
    if (!s) return null;
    try { if (sessionStorage.getItem(SEEN_KEY) === s) return null; } catch (e) {}
    return s;
}

// The season whose lasting decoration (New Year garland) should hang right now.
// Unlike the scene it isn't limited to once per session: it stays on every
// page load for the whole season. With the animation switch off it still
// hangs, just without twinkling (SeasonalDecorComponent reads motion.enabled).
export function decor_season() {
    if (seasonal.test) return test_season();
    if (process.env.MIX_SEASONAL_ANIMATIONS === 'off') return null;
    if (is_admin_host()) return null;
    return detect_season();
}

export function mark_seen(season) {
    if (seasonal.test) return;
    try { sessionStorage.setItem(SEEN_KEY, season); } catch (e) {}
}

export function set_season_test(v) {
    const t = parse_test(v);
    seasonal.test = t;
    try {
        if (t) localStorage.setItem(TEST_KEY, t);
        else localStorage.removeItem(TEST_KEY);
    } catch (e) {}
    seasonal.run++;
    return t;
}

export function replay_season() {
    seasonal.run++;
}

export function install_seasonal() {
    if (window.__cgSeasonal) return;
    window.__cgSeasonal = true;
    seasonal.test = read_test();
    try {
        const params = new URLSearchParams(window.location.search);
        if (params.has('cg_season')) {
            set_season_test(params.get('cg_season'));
            // drop the param so it doesn't end up in shared links / canonical URLs
            params.delete('cg_season');
            const qs = params.toString();
            window.history.replaceState(window.history.state, '', window.location.pathname + (qs ? '?' + qs : '') + window.location.hash);
        }
    } catch (e) {}
    window.cgSeason = (v) => set_season_test(v);
}
