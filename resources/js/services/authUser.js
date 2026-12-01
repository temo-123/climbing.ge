// One /auth_user request shared by everything that needs the current user at
// the same time (route guard, navbar, nav badges, home page widgets…): calls
// made while a request is in flight get that request, and its answer is
// reused for a few seconds. The cache belongs to the token, so logging in or
// out always fetches again; { force: true } skips the cache.
//
// Resolves / rejects like axios.get('auth_user') — callers read response.data
// (each gets its own shallow copy, so one component editing it can't change
// another's).
const REUSE_MS = 3000;

let pending = null;
let cached = null;   // { token, at, response }

const token_now = () => localStorage.getItem('auth_token') || '';
const copy = r => ({ ...r, data: r.data && typeof r.data === 'object' ? { ...r.data } : r.data });

export function get_auth_user({ force = false } = {}) {
    const token = token_now();
    if (!force && cached && cached.token === token && Date.now() - cached.at < REUSE_MS) {
        return Promise.resolve(copy(cached.response));
    }
    if (!force && pending && pending.token === token) return pending.promise.then(copy);

    const promise = axios.get('auth_user')
        .then(response => { cached = { token, at: Date.now(), response }; return response; })
        .finally(() => { if (pending && pending.promise === promise) pending = null; });
    pending = { token, promise };
    return promise.then(copy);
}

// after the user's own data changed (profile, photo…)
export function forget_auth_user() {
    cached = null;
}

// ── cross-subdomain login (docs/AUTH.md "Stale tokens on other subdomains") ──
// localStorage is per subdomain, so a site with no token of its own asks the shared
// session cookie for one (GET /api/token). Used by the public site roots (guide, shop,
// blog, summit, films) on load and whenever their tab becomes visible again — so logging
// in on user.climbing.ge in another tab shows up here without a reload.
let recovering = null;

export function recover_shared_token() {
    if (localStorage.getItem('auth_token') || localStorage.getItem('x_xsrf_token')) {
        return Promise.resolve(localStorage.getItem('auth_token') || localStorage.getItem('x_xsrf_token'));
    }
    if (recovering) return recovering;
    recovering = axios.get('token', { _tokenRecovery: true })
        .then(raw => {
            const fresh = String(raw.data || '').trim();
            // a guest gets 401; an HTML page (redirect, error page) is not a token either
            if (!fresh || fresh.length < 20 || fresh.startsWith('<')) return null;
            localStorage.setItem('auth_token', fresh);
            cached = null;
            // the header (NavBadges) may already have asked as a guest — let it re-read
            window.$bus?.$emit('logged-in');
            return fresh;
        })
        .catch(() => null)
        .finally(() => { recovering = null; });
    return recovering;
}

let watching = false;
export function watch_shared_login(onLogin) {
    if (watching) return;
    watching = true;
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) return;
        if (localStorage.getItem('auth_token') || localStorage.getItem('x_xsrf_token')) return;
        recover_shared_token().then(token => { if (token && onLogin) onLogin(token); });
    });
}
