// Keeps the Georgian language on every link (docs/FUNCTIONS_DOCS/global/locale_links.md).
//
// The language lives only in the URL: /ka/... is Georgian, everything else English
// (boot/core.js locale guard). Links that were built without the locale lost it:
//  - named routes without `params.locale` — vue-router 4 doesn't carry an optional
//    param (`/:locale?`) over to the next route, so { name: 'x' } resolved to /x;
//  - string paths ('/outdoor', `$router.push('/cart')`) and relative ones ('../tour/x');
//  - links to another subdomain (https://shop.climbing.ge/...), whose own saved
//    language is separate (localStorage is per subdomain).
// While the page is Georgian, these helpers add /ka to all of them, so hrefs (new tab,
// copy link, crawlers) and in-app navigation both stay Georgian. Switching language
// (LocaleChangeComponent) sets the i18n locale first, so nothing is added then.

// Server paths and files that are not SPA pages: never prefixed
const SKIP = /^\/(api|storage|images|public|assets|broadcasting|banned|403|404|500|llms\.txt)(\/|$)/i;
const HAS_LOCALE = /^\/(ka|en|ru)(\/|$)/i;
const FILE = /\.[a-z0-9]{2,5}$/i;

let is_ka = () => false;

// '/outdoor?x=1' → '/ka/outdoor?x=1' (only for a Georgian page; only root-relative paths)
export function ka_path(path) {
    if (!is_ka() || typeof path !== 'string' || path[0] !== '/' || path[1] === '/') return path;
    const pathname = path.split(/[?#]/)[0];
    if (HAS_LOCALE.test(pathname) || SKIP.test(pathname) || FILE.test(pathname)) return path;
    return '/ka' + (pathname === '/' ? path.slice(1) : path);
}

// Our own hosts (every climbing.ge subdomain of this build)
const HOSTS = [
    process.env.MIX_SITE_URL, process.env.MIX_SHOP_URL, process.env.MIX_BLOG_URL,
    process.env.MIX_SUMMIT_URL, process.env.MIX_FILMS_URL, process.env.MIX_USER_PAGE_URL,
].filter(Boolean).map((h) => String(h).toLowerCase());

// Absolute or relative URL → the same URL with /ka when it is one of our pages
export function ka_url(href) {
    if (!is_ka() || typeof href !== 'string' || !href || /^(mailto|tel|javascript|data|blob):/i.test(href) || href[0] === '#') return href;
    let url;
    try { url = new URL(href, window.location.href); } catch (e) { return href; }
    if (!/^https?:$/.test(url.protocol) || !HOSTS.includes(url.hostname.toLowerCase())) return href;
    const path = ka_path(url.pathname);
    if (path === url.pathname) return href;
    url.pathname = path;
    return url.toString();
}

// router.resolve / push / replace: add the locale to named routes and string paths.
// RouterLink computes its href with router.resolve and navigates with push/replace,
// so every <router-link> and $router.push in the app goes through this.
export function localize_router(router) {
    const with_locale = new Set();
    router.getRoutes().forEach((r) => { if (r.name && r.path.includes(':locale')) with_locale.add(r.name); });

    const resolve = router.resolve.bind(router);
    const push = router.push.bind(router);
    const replace = router.replace.bind(router);

    // '../tour/x' from /ka resolves to /tour/x (it climbs out of the /ka segment):
    // resolve relative paths first, then add the locale
    const absolute = (path) => (path && path[0] !== '/' && !/^[a-z][a-z0-9+.-]*:/i.test(path) ? resolve(path).fullPath : path);

    const localize = (to) => {
        if (!is_ka()) return to;
        if (typeof to === 'string') return ka_path(absolute(to));
        if (!to || typeof to !== 'object') return to;
        if (to.name !== undefined && to.name !== null) {
            const params = to.params || {};
            if ((params.locale === undefined || params.locale === null || params.locale === '') && with_locale.has(to.name)) {
                return { ...to, params: { ...params, locale: 'ka' } };
            }
            return to;
        }
        if (typeof to.path === 'string') {
            const path = ka_path(absolute(to.path).split(/[?#]/)[0]);
            return path === to.path ? to : { ...to, path };
        }
        return to;   // relative ({ query }, { hash }): stays on the current (already /ka) path
    };

    router.resolve = (to, current) => resolve(localize(to), current);
    router.push = (to) => push(localize(to));
    router.replace = (to) => replace(localize(to));
}

// Plain <a href> (links to other subdomains, v-html texts) and window.open(): rewritten
// at the moment they're used — click, middle click, focus, touch — so "open in new tab"
// gets the Georgian URL too.
export function install_locale_links(i18n) {
    is_ka = () => i18n.global.locale.value === 'ka';

    const fix = (e) => {
        const a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
        if (!a) return;
        const href = a.getAttribute('href');
        const next = ka_url(href);
        if (next !== href) a.setAttribute('href', next);
    };
    ['pointerdown', 'focusin', 'click', 'auxclick', 'contextmenu'].forEach((type) => document.addEventListener(type, fix, true));

    const open = window.open;
    window.open = function (url, ...rest) {
        return open.call(window, typeof url === 'string' ? ka_url(url) : url, ...rest);
    };
}
