import { createI18n } from 'vue-i18n';

// ?public: without the admin panel strings (webpack.i18n-loader.js); the user panel
// merges them in (entries/user.js), so public pages don't download ~550 KB of admin text.
// English is in the first script (default language + fallback for every missing key);
// Georgian is its own chunk, loaded by load_locale() before a Georgian page first renders
// (boot/core.js: before mount and in the router guard).
import en from "../../../lang/i18n/en.json?public";

// The URL decides the language (/ka/... = Georgian, everything else English; app.js
// beforeEach keeps localStorage 'lang' in sync). Read it here too, so the first render
// is already right. Old / foreign values ('en', 'ru', '') used to become a locale with
// no messages, and every string then fell back to Georgian.
const path = window.location.pathname
const locale = (path === '/ka' || path.startsWith('/ka/')) ? 'ka'
    : (path === '/' && localStorage.getItem('lang') === 'ka') ? 'ka'
    : 'en'
const currency = localStorage.getItem("currency") || "USD";

const numberFormats = {
    en: {
        currency: {
            style: "currency",
            currency: 'USD',
        },
        decimal: {
            style: "decimal",
            minimumSignificantDigits: 3,
            maximumSignificantDigits: 5,
        },
        percent: {
            style: "percent",
            useGrouping: false,
        },
    },
    ka: {
        currency: {
            style: "currency",
            currency: 'GEL',
        },
        decimal: {
            style: "decimal",
            minimumSignificantDigits: 3,
            maximumSignificantDigits: 5,
        },
        percent: {
            style: "percent",
            useGrouping: false,
        },
    },
};

const i18n = createI18n({
    legacy: false,
    allowComposition: true,
    locale: locale,
    // English is the default site language — a key missing in one language shows English
    fallbackLocale: "en",
    numberFormats,
    messages: {
        en,
    },
});

const loaded = { en: Promise.resolve() };
// Loads a language's strings (once). Await it before switching i18n's locale to it.
export function load_locale(lang) {
    if (lang !== 'ka') return loaded.en;
    if (!loaded.ka) {
        loaded.ka = import(/* webpackChunkName: "i18n-ka" */ "../../../lang/i18n/ka.json?public")
            .then((m) => i18n.global.mergeLocaleMessage('ka', m.default || m))
            .catch((e) => { delete loaded.ka; console.error('Failed to load Georgian strings:', e); });
    }
    return loaded.ka;
}

export default i18n;

