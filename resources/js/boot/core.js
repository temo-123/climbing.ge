// Shared start-up of every subdomain app (docs/FRONTEND/FRONTEND.md#bundle--boot).
// Each subdomain has its own entry (resources/js/entries/<service>.js) that imports only its
// own root component + routes and calls start(): the guidebook no longer downloads the shop,
// the admin panel and the other apps' shells (Core Web Vitals: smaller first script → LCP).
// Top-level code here runs once, before start(), exactly as it did at the top of app.js.
import { createApp, defineAsyncComponent, h, reactive, watch } from "vue";
import "../bootstrap";

// Climbing touches: chalk-dust puff on main buttons, climbing placeholder for missing images
import { installChalkBurst } from "../services/fun/chalkBurst.js";
import { install_motion } from "../services/motion.js";
import { installImageFallback } from "../services/fun/imageFallback.js";
import { installImageAttrs } from "../services/fun/imageAttrs.js";
import { install_watermark } from "../services/fun/watermark.js";
import { install_seasonal } from "../services/fun/seasonal.js";
install_motion();
install_seasonal();   // before the router reads the URL (strips ?cg_season=)
installChalkBurst();
installImageFallback();
installImageAttrs();
install_watermark();
import { createHead } from "@unhead/vue/client";

// The root renders the subdomain's main component directly (set below), so
// the blade's in-DOM <x-component /> tag never needs compiling and the
// runtime-only Vue build is enough (no template compiler in the bundle).
let rootComponent = null;
// + one image viewer for editor images in texts (GlobalImageViewerComponent)
import GlobalImageViewer from "../components/global_components/GlobalImageViewerComponent.vue";
// + the "verify your e-mail" bar / modal for logged-in unverified users (docs/AUTH.md#email-verification)
import EmailVerifyNotice from "../components/global_components/EmailVerifyNoticeComponent.vue";
import ProfileCompleteNotice from "../components/global_components/ProfileCompleteNoticeComponent.vue";
import AgeRestrictionNotice from "../components/global_components/AgeRestrictionNoticeComponent.vue";
// + holiday animations (New Year / Halloween / Easter) by date, with a testing mode (docs/FUNCTIONS_DOCS/global/seasonal_animations.md)
import SeasonalAnimation from "../components/global_components/SeasonalAnimationComponent.vue";
const app = createApp({ render: () => (rootComponent ? [h(rootComponent), h(GlobalImageViewer), h(EmailVerifyNotice), h(AgeRestrictionNotice), h(ProfileCompleteNotice), h(SeasonalAnimation)] : null) });
const head = createHead();
app.use(head);

import { createPinia } from "pinia";
app.use(createPinia());

import i18n, { load_locale } from "../services/localization/i18n";
app.use(i18n);
window.$cgT = (key) => i18n.global.t(key);
// Georgian pages keep /ka on every link: named routes, string paths, other subdomains
// (services/localeLinks.js, docs/FUNCTIONS_DOCS/global/locale_links.md)
import { install_locale_links, localize_router } from "../services/localeLinks.js";
install_locale_links(i18n);   // plain-JS services (watermark menu)

// Heavy, rarely-shown globals (Quill editors, canvas topo viewer, Leaflet map
// modal) are loaded on first use, in their own chunks.
app.component("big_editor", defineAsyncComponent(() => import('../components/user/items/form/parts/editor/BigEditorComponent.vue')));
app.component("small_editor", defineAsyncComponent(() => import('../components/user/items/form/parts/editor/SmallEditorComponent.vue')));
app.component("mini_editor", defineAsyncComponent(() => import('../components/user/items/form/parts/editor/MiniEditorComponent.vue')));

import { abilityDefaults, updateAbility } from "../services/ability/ability.js"
import { abilitiesPlugin } from '@casl/vue'
app.use(abilitiesPlugin, abilityDefaults, { useGlobalProperties: true })

import { useAuthStore } from "../store/auth.js"
import { get_auth_user } from "../services/authUser.js"

import { going } from '../mixins/easy_navigation_mixin.js';
app.config.globalProperties.$going = going;
app.config.globalProperties.$bus = {
    callbacks: {},
    $emit(event, payload) {
        (this.callbacks[event] || []).forEach(callback => callback(payload));
    },
    $on(event, callback) {
        (this.callbacks[event] = this.callbacks[event] || []).push(callback);
        // Return unsubscribe
        return () => this.$off(event, callback);
    },
    $off(event, callback) {
        const callbacks = this.callbacks[event];
        if (callbacks) {
        const index = callbacks.indexOf(callback);
        if (index > -1) callbacks.splice(index, 1);
        }
    }
};
window.$bus = app.config.globalProperties.$bus;

import StackModal from "../components/global_components/modals/StackModal.vue"
app.component('StackModal', StackModal)

import SkeletonLoader from "../components/global_components/SkeletonLoaderComponent.vue"
app.component('skeleton-loader', SkeletonLoader)

import ToastNotification from "../components/global_components/ToastNotificationComponent.vue"
app.component('toast-notification', ToastNotification)

import goToAdminPage from "../components/global_components/GoToComponrnt.vue";
app.component("goToAdminPage", goToAdminPage);

import NavBadges from "../components/global_components/NavBadgesComponent.vue";
app.component("nav-badges", NavBadges);

import NavbarSearch from "../components/global_components/NavbarSearchComponent.vue";
app.component("navbar-search", NavbarSearch);
import SceneImage from "../components/global_components/SceneImageComponent.vue";
import BoltHangerIcon from "../components/global_components/icons/BoltHangerIcon.vue";
import MotionToggle from "../components/global_components/MotionToggleComponent.vue";
app.component("cg-scene", SceneImage);
// bolt-hanger sign of donation products (components/donation.scss)
app.component("cg-bolt-icon", BoltHangerIcon);
app.component("motion-toggle", MotionToggle);

app.component("canvas-json-show", defineAsyncComponent(() => import("../components/global_components/CanvasJsonDataShowComponent.vue")));
app.component("mount-summits-map-modal", defineAsyncComponent(() => import("../components/global_components/modals/MountSummitsMapModalComponent.vue")));

import ShareButton from "../components/global_components/ShareButtonComponent.vue";
app.component("share-button", ShareButton);

import CardSlider from "../components/global_components/CardSliderComponent.vue";
app.component("card-slider", CardSlider);

import CgBrand from "../components/global_components/CgBrandComponent.vue";
app.component("cg-brand", CgBrand);

import ServicesSwitcher from "../components/global_components/ServicesSwitcherComponent.vue";
app.component("services-switcher", ServicesSwitcher);


import { createRouter, createWebHistory } from 'vue-router';
import { isRouteLoading } from '../store/routeLoader.js';
import { getCurrentLocale } from '../services/routerUtils.js';
import { pageview } from 'vue-gtag';
import { createGtag } from "vue-gtag";

let serviceRoutes = [];

// The GA tag ID is read from a server-rendered <meta> tag (set from config('services.analytics.*'),
// itself backed by MIX_*_ANALITICS_ID in .env) rather than process.env.MIX_*_ANALITICS_ID directly.
// Those MIX_ vars get baked into this bundle at `npm run build` time, so updating .env on the server
// without rebuilding assets would otherwise never take effect — reading it from the DOM at runtime
// means changing .env and reloading the page is enough, no rebuild/redeploy required.
const analytic_id = document.querySelector('meta[name="ga-tag-id"]')?.content;


app.config.productionTip = false;
app.config.globalProperties.$siteData = reactive({ data: [], loaded: false });
app.config.globalProperties.$globalSiteData = reactive({ data: [], loaded: false });

app.mixin({
    methods: {
        $get_site_data() {
            return this.get_site_data;
        },
        $formatDate(dateStr) {
            if (!dateStr) {
                return '';
            }

            const date = new Date(dateStr);
            if (isNaN(date)) {
                return dateStr;
            }

            const locale = this.$i18n?.locale === 'ka' ? 'ka-GE' : 'en-US';
            return date.toLocaleDateString(locale, {
                year: 'numeric',
                month: 'long',
                day: 'numeric'
            });
        },
        // "3 days ago" / "3 დღის წინ"; falls back to the full date after ~a month
        $timeAgo(dateStr) {
            if (!dateStr) return '';
            const date = new Date(String(dateStr).replace(' ', 'T'));
            if (isNaN(date)) return dateStr;
            const sec = Math.round((date - Date.now()) / 1000);
            const abs = Math.abs(sec);
            if (abs > 35 * 86400) return this.$formatDate(date);
            const locale = this.$i18n?.locale === 'ka' ? 'ka-GE' : 'en';
            const rtf = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });
            if (abs < 60) return rtf.format(0, 'second');
            if (abs < 3600) return rtf.format(Math.round(sec / 60), 'minute');
            if (abs < 86400) return rtf.format(Math.round(sec / 3600), 'hour');
            return rtf.format(Math.round(sec / 86400), 'day');
        },
        get_site_data(force = false) {
            if (!force && this.$siteData.loaded && this.$globalSiteData.loaded) {
                console.log('Site data already loaded, skipping fetch.');
                return;
            }
            
            const lang = localStorage.getItem('lang') || 'us';
            axios
                .get("get_site_data/get_site_locale_data_for_site/" + lang + "?map_features=0")
                .then((response) => {
                    this.$siteData.data = response.data.locale_data;
                    this.$siteData.loaded = true;
                    this.$globalSiteData.data = response.data.global_data;
                    this.$globalSiteData.loaded = true;
                })
                .catch((error) => {
                    console.error('Failed to load site data:', error);
                });
        }
    },
    data() {
        return {
            $siteData: app.config.globalProperties.$siteData,
            $globalSiteData: app.config.globalProperties.$globalSiteData
        }
    }
});

if(
    window.location.hostname == 'climbing.ge' ||
    window.location.hostname == 'shop.climbing.ge' ||
    window.location.hostname == 'user.climbing.ge' ||
    window.location.hostname == 'films.climbing.ge' ||
    window.location.hostname == 'summit.climbing.ge' ||
    window.location.hostname == 'blog.climbing.ge'
){
    app.config.devtools = false
    app.config.debug = false
}
else{
    app.config.devtools = true
    app.config.debug = true
}


/**
 * Mount the app for one subdomain.
 * @param {object}  opts
 * @param {object}  opts.root        root component (null = mount nothing, the unknown-host case)
 * @param {Array|object} opts.routes the subdomain's routes (array, or a router — its routes are used)
 * @param {object}  opts.components  global components to register: { tag: component }
 * @param {boolean} opts.userPanel   user.climbing.ge: auth / permission guard + per-page meta
 * @param {boolean} opts.api         set axios' baseURL to this host's /api (every real subdomain)
 */
export function start({ root = null, routes = [], components = {}, userPanel = false, api = true } = {}) {
    for (const [tag, component] of Object.entries(components)) {
        app.component(tag, component);
    }
    serviceRoutes = routes && routes.options ? routes.options.routes : routes;
    if (api) axios.defaults.baseURL = window.location.origin + '/api';
    rootComponent = root;


    const router = createRouter({
        history: createWebHistory(),
        routes: serviceRoutes,
        scrollBehavior(to, from, savedPosition) {
            return { top: 0 };
        }
    });
    window.router = router;
    localize_router(router);   // router-links / push / replace keep /ka on Georgian pages

    // Installed after the router exists so our manual pageview tracking below
    // can hook into it — without this, gtag only ever sees the initial hard
    // page load and none of the in-SPA route changes register in Analytics.
    //
    // We do NOT use vue-gtag's built-in `pageTracker` option here: it reports
    // page_title as the raw Vue Router route `name` (e.g. "outdoor", "index",
    // "mountaineerings") rather than the real page title, because it fires
    // synchronously in router.afterEach — before the destination page's async
    // data has loaded and useHead()/MetaDataComponent has updated
    // document.title. That was polluting ~35% of climbing.ge's and ~23% of
    // shop.climbing.ge's 2026 pageviews with meaningless route-name titles
    // instead of the real, correct titles that are actually rendered on the
    // page. See trackPageview() below for the fix.
    if (analytic_id) {
        app.use(createGtag({ tagId: analytic_id }));
    }


    // Reports a pageview using the real document.title instead of the route's
    // internal name. Delayed so async page data (and the useHead()-driven title
    // update that follows it) has time to resolve first; if the user has
    // already navigated away by the time the delay elapses, the stale pageview
    // is dropped rather than sent with a mismatched title/path pair.
    function trackPageview(route) {
        if (!analytic_id) return;
        setTimeout(() => {
            if (router.currentRoute.value.fullPath !== route.fullPath) return;
            pageview({
                page_title: document.title,
                page_path: route.fullPath,
                page_location: window.location.href,
            });
        }, 1000);
    }

    let isFirstNavigation = true;

    router.beforeEach(async (to, from, next) => {
        if (window.__imageOpen) {
            window.__imageOpen = false;
            window.dispatchEvent(new CustomEvent('imageclose'));
            return next(false);
        }

        if (isFirstNavigation) {
            isFirstNavigation = false;
        } else {
            isRouteLoading.value = true;
        }
        window.scrollTo(0, 0);

        // /en/... and /ru/... (the route locale pattern still accepts them) are old English
        // URLs — English has no prefix, so drop it instead of serving a duplicate page.
        if (to.params && (to.params.locale === 'en' || to.params.locale === 'ru')) {
            const rest = to.path.replace(/^\/(en|ru)(?=\/|$)/, '') || '/';
            return next({ path: rest, query: to.query, hash: to.hash, replace: true });
        }

        // only 'us' / 'ka' are stored (API calls send this value); '/' keeps the saved choice
        const saved = localStorage.getItem('lang') === 'ka' ? 'ka' : 'us';
        let locale;
        if (to.path === '/ka' || to.path.startsWith('/ka/')) {
            locale = 'ka';
        } else if (to.path === '/') {
            locale = saved;
        } else {
            locale = 'us';
        }

        // Safety net for in-app navigations that still lost /ka (a guard's redirect such as
        // next({ name: 'login' }), a route record redirect): a Georgian page stays Georgian.
        // Not on a page load (the URL decides) and not when the user switched to English
        // (LocaleChangeComponent saves 'us' before navigating).
        if (locale === 'us' && saved === 'ka' && from.matched.length && i18n.global.locale.value === 'ka') {
            return next({ path: '/ka' + to.path, query: to.query, hash: to.hash });
        }

        localStorage.setItem('lang', locale);

        const i18nLocale = locale === 'us' ? 'en' : locale;
        // Georgian strings are a lazy chunk: wait for them on every navigation, the first one
        // included (vue-router starts it when installed, before mount), so guards / afterEach
        // hooks (user panel titles) never translate against missing messages
        await load_locale(i18nLocale);
        if (i18n.global.locale.value !== i18nLocale) {
            i18n.global.locale.value = i18nLocale;
        }

        if (locale === 'ka' && !to.path.startsWith('/ka') && to.path !== '/') {
            return next('/ka' + to.path);
        }

        if (to.name === 'banned') {
            const token = localStorage.getItem('auth_token') || localStorage.getItem('x_xsrf_token');
            if (token) return next({ name: 'home' });
            if (sessionStorage.getItem('banned_redirect')) {
                sessionStorage.removeItem('banned_redirect');
                return next();
            }
            return next({ name: 'login' });
        }

        next();
    });

    router.afterEach((to, from) => {
        setTimeout(() => {
            isRouteLoading.value = false;
        }, 300);

        if (to.path !== from.path) {
            trackPageview(to);
        }
    });

    // The very first pageview (hard load, not an in-SPA navigation) still needs
    // reporting — vue-gtag's own automatic tracker used to cover this via its
    // `pageTracker` option, which we no longer use.
    router.isReady().then(() => trackPageview(router.currentRoute.value));

    // ── User subdomain: auth + permission guard ───────────────────────────────────
    // The UserRoutes.js beforeEach guards never execute because app.js extracts
    // only the routes array and creates a new router. All real guard logic lives here.
    if (userPanel) {
        // a guard's redirect keeps the page language (/ka/orders → /ka/login, not /login)
        const keep_locale = (to) => ((to.params && to.params.locale === 'ka') || /^\/ka(\/|$)/.test(to.path) ? { locale: 'ka' } : {});
        const userPublicRoutes = [
            'login', 'register', 'forget_pass', 'reset_pass',
            'callback', 'verify', 'create_pass', 'delete_account',
            'user_terms', 'user_privacy', 'user_donation_terms',
        ];
        // Accessible whether logged in or not — must NOT bounce an authenticated
        // user away, since the verification link is normally opened by a user
        // who is already logged in (registration auto-logs them in).
        // forget_pass: the delete-account page links here for users who never set a password
        const authNeutralRoutes = ['verify', 'delete_account', 'user_terms', 'user_privacy', 'user_donation_terms', 'forget_pass'];

        let authVerified = false;

        // Logged in with an unverified e-mail → only these routes; everything else
        // goes to the "verify your e-mail" page (docs/FUNCTIONS_DOCS/global/email_verification.md)
        let emailVerified = true;
        const unverifiedAllowedRoutes = [
            'verify_required', 'verify', 'options', 'delete_account', 'forget_pass',
            'user_terms', 'user_privacy', 'user_donation_terms',
            'not-found', 'forbidden', 'server-error',
        ];

        // Logged in but younger than 13 → only the age page (+ leaving / legal pages)
        // docs/FUNCTIONS_DOCS/global/age_restriction.md
        let underage = false;
        const underageAllowedRoutes = [
            'age_restricted', 'delete_account', 'forget_pass',
            'user_terms', 'user_privacy', 'user_donation_terms',
            'not-found', 'forbidden', 'server-error',
        ];

        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) authVerified = false;
        });
        // verified on this device (Verify.vue / the verify page) → re-read the user on the next navigation
        window.$bus.$on('email-verified', () => { authVerified = false; emailVerified = true; });
        window.$bus.$on('logged-out', () => { authVerified = false; emailVerified = true; underage = false; });
        // fresh login, or the e-mail was just changed in Options (UserOptionsComponent emits it)
        window.$bus.$on('logged-in', () => { authVerified = false; });

        router.beforeEach(async (to, from, next) => {
            // Banned page access is fully handled by the locale guard above
            if (to.name === 'banned') return next();

            let token = localStorage.getItem('auth_token') || localStorage.getItem('x_xsrf_token');

            // No local token — try to recover auth via the shared Sanctum session cookie.
            // This handles the case where the user logged in on another subdomain
            // (climbing.ge, shop.climbing.ge, etc.) whose localStorage we can't access.
            // _tokenRecovery flag tells the 401 interceptor not to handle this error.
            if (!token && !userPublicRoutes.includes(to.name)) {
                authVerified = false;
                try {
                    const raw = await axios.get('token', { _tokenRecovery: true });
                    const newToken = String(raw.data).trim();
                    if (newToken) {
                        localStorage.setItem('auth_token', newToken);
                        token = newToken;
                    }
                } catch {
                    // No valid session cookie either — fall through to login redirect
                }
            }

            if (!token) {
                authVerified = false;
                if (userPublicRoutes.includes(to.name)) return next();
                return next({ name: 'login', params: keep_locale(to), query: { redirect: to.fullPath } });
            }

            // Logged in — bounce away from public/auth pages (except routes that
            // must work regardless of auth state, e.g. email verification)
            if (userPublicRoutes.includes(to.name) && !authNeutralRoutes.includes(to.name)) {
                return next({ name: 'home', params: keep_locale(to) });
            }

            // First protected navigation: verify token + load CASL rules
            if (!authVerified) {
                try {
                    const response = await get_auth_user();
                    updateAbility(response.data.casl_permissions || []);
                    emailVerified = !!response.data.email_verified_at;
                    underage = !!response.data.is_underage;
                    authVerified = true;
                } catch (e) {
                    if (e.response?.data?.is_banned === true) {
                        sessionStorage.setItem('banned_redirect', '1');
                        return next({ name: 'banned', params: keep_locale(to) });
                    }
                    localStorage.removeItem('auth_token');
                    localStorage.removeItem('x_xsrf_token');
                    localStorage.removeItem('user_permissions');
                    authVerified = false;
                    return next({ name: 'login', params: keep_locale(to), query: { redirect: to.fullPath } });
                }
            }

            // Under 13: no user-panel functions at all, only the age alert
            if (underage && !underageAllowedRoutes.includes(to.name)) {
                return next({ name: 'age_restricted', params: to.params.locale ? { locale: to.params.locale } : {} });
            }
            if (!underage && to.name === 'age_restricted') {
                return next({ name: 'home', params: to.params.locale ? { locale: to.params.locale } : {} });
            }
            if (underage) return next();

            // Unverified e-mail: every user-panel function is closed until it's confirmed
            if (!emailVerified && !unverifiedAllowedRoutes.includes(to.name)) {
                return next({ name: 'verify_required', params: to.params.locale ? { locale: to.params.locale } : {} });
            }
            if (emailVerified && to.name === 'verify_required') {
                return next({ name: 'home', params: to.params.locale ? { locale: to.params.locale } : {} });
            }

            // Block routes the user lacks permission for
            const requiredPermissions = to.meta.permissions;
            if (requiredPermissions?.length) {
                const hasPermission = requiredPermissions.some(([action, subject]) =>
                    abilityDefaults.can(action, subject)
                );
                if (!hasPermission) return next({ name: 'home', params: keep_locale(to) });
            }

            next();
        });

        // ── Per-page <title>/meta tags ──────────────────────────────────────────
        // Same titles as the server-rendered ones (SeoService::forUser): translated from
        // user.meta.titles.<route name>, falling back to the route's English meta.title.
        // Each navigation replaces the previous head entry (instead of pushing a new one every
        // time) so stale tags don't pile up; a page can still override its title/description
        // with the user MetaDataComponent (e.g. for record-specific titles), which wins because
        // it's pushed later.
        let metaHeadEntry = null;
        const applyUserMeta = (to) => {
            if (metaHeadEntry) metaHeadEntry.dispose();

            const t = i18n.global.t;
            const te = i18n.global.te;
            const siteName = t('user.meta.site_name');
            const titleKey = to.name ? 'user.meta.titles.' + String(to.name) : null;
            const pageTitle = titleKey && te(titleKey) ? t(titleKey) : to.meta?.title;
            const title = pageTitle ? `${pageTitle} | ${siteName}` : t('user.meta.default_title');
            const description = t('user.meta.default_description');
            const url = window.location.href;

            metaHeadEntry = head.push({
                title,
                meta: [
                    { name: 'description', content: description },
                    { name: 'robots', content: 'noindex, nofollow' },
                    { property: 'og:title', content: title },
                    { property: 'og:description', content: description },
                    { property: 'og:url', content: url },
                    { property: 'og:type', content: 'website' },
                    { property: 'og:site_name', content: siteName },
                    { name: 'twitter:card', content: 'summary_large_image' },
                    { name: 'twitter:title', content: title },
                    { name: 'twitter:description', content: description },
                ],
                link: [{ rel: 'canonical', href: url }],
            });
        };
        router.afterEach((to) => applyUserMeta(to));
        // Language switch without navigating — retitle the current page.
        watch(() => i18n.global.locale.value, () => applyUserMeta(router.currentRoute.value));
    }
    // ─────────────────────────────────────────────────────────────────────────────

    // CSRF/auth-token attachment and global error-toast handling (401/419/422/403,
    // plus 500/429/etc.) now live in bootstrap.js's axios interceptors, which reach
    // this app instance via window.$bus / window.router (see assignments above).

    // Router params for links: 'ka' on Georgian pages, nothing on English ones.
    // Use `params: { locale: $locale_param() }`, never `$i18n.locale` — that is 'en',
    // and 'en' builds /en/... URLs (duplicates of every English page).
    app.config.globalProperties.$locale_param = () => (i18n.global.locale.value === 'ka' ? 'ka' : undefined);

    app.use(router);

    // <html lang> follows the site language (screen readers, hyphenation, :lang() typography)
    watch(() => i18n.global.locale.value, (value) => {
        document.documentElement.lang = value === 'ka' ? 'ka' : 'en';
    }, { immediate: true });

    // a Georgian first page waits for its strings (lazy chunk), so it never flashes English
    load_locale(i18n.global.locale.value).finally(() => app.mount("#app"));

    // Auto load site data immediately after app mount
    {
        const lang = localStorage.getItem('lang') || 'us';
        if (!app.config.globalProperties.$siteData.loaded) {
            axios
                .get("get_site_data/get_site_locale_data_for_site/" + lang + "?map_features=0")
                .then((response) => {
                    app.config.globalProperties.$siteData.data = response.data.locale_data;
                    app.config.globalProperties.$siteData.loaded = true;
                    app.config.globalProperties.$globalSiteData.data = response.data.global_data;
                    app.config.globalProperties.$globalSiteData.loaded = true;
                })
                .catch((error) => {
                    console.error('Failed to load site data:', error);
                });
        }
    }

    // (Bootstrap's JS is not required here: only its dropdown plugin is used,
    // and that is imported in ./bootstrap.js.)
}
