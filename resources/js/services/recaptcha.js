// reCAPTCHA v3 for public forms: loads Google's script once and gets a token.
//
// Never hangs and never throws: get_recaptcha_token() always resolves with
// { token, reason } within a few seconds.
//   token  - the reCAPTCHA token, or null when none could be made
//   reason - null (ok), 'not_configured' (no site key: the server skips the
//            check too), 'blocked' (script couldn't load: ad blocker, privacy
//            browser, firewall), 'timeout', 'error'
// The server decides what a missing token means (docs/BACKEND/RECAPTCHA.md).
//
// The script is tried from www.google.com first, then from www.recaptcha.net
// (Google's alternative host, reachable where google.com is blocked). After a
// failure the next call tries again, so "try again" really retries.

const HOSTS = ['https://www.google.com', 'https://www.recaptcha.net']
const LOAD_TIMEOUT = 6000      // per host (the form starts loading when it opens)
const EXECUTE_TIMEOUT = 8000

let loading = null             // promise of the current load attempt

function site_key() {
    return process.env.MIX_GOOGLE_CAPTCHA_V3_SITE_KEY || ''
}

function with_timeout(promise, ms, message) {
    let timer
    const timeout = new Promise((_, reject) => { timer = setTimeout(() => reject(new Error(message)), ms) })
    return Promise.race([promise, timeout]).finally(() => clearTimeout(timer))
}

// grecaptcha is usable: execute() exists (ad blockers sometimes leave a stub without it)
function ready_api() {
    return !!(window.grecaptcha && typeof window.grecaptcha.execute === 'function' && typeof window.grecaptcha.ready === 'function')
}

function load_from(host, key) {
    return new Promise((resolve, reject) => {
        const s = document.createElement('script')
        s.src = `${host}/recaptcha/api.js?render=${encodeURIComponent(key)}`
        s.async = true
        s.defer = true
        s.dataset.cgRecaptcha = '1'
        s.onload = () => ready_api() ? resolve() : reject(new Error('reCAPTCHA script loaded without its API'))
        s.onerror = () => { s.remove(); reject(new Error('reCAPTCHA script blocked: ' + host)) }
        document.head.appendChild(s)
    })
}

/** Loads the script (once). Resolves when grecaptcha is usable, rejects when no host worked. */
export function load_recaptcha() {
    const key = site_key()
    if (!key) return Promise.reject(new Error('not_configured'))
    if (ready_api()) return Promise.resolve()
    if (loading) return loading

    loading = (async () => {
        let last
        for (const host of HOSTS) {
            try {
                await with_timeout(load_from(host, key), LOAD_TIMEOUT, 'reCAPTCHA load timed out: ' + host)
                return
            } catch (e) {
                last = e
                if (ready_api()) return   // a slow first host finished after all
            }
        }
        throw last || new Error('reCAPTCHA unavailable')
    })()
    // a failed load may be retried by the next call
    loading.catch(() => { loading = null })
    return loading
}

/** @returns {Promise<{token: string|null, reason: string|null}>} */
export async function get_recaptcha_token(action = 'submit') {
    const key = site_key()
    if (!key) return { token: null, reason: 'not_configured' }

    try {
        await load_recaptcha()
    } catch (e) {
        return { token: null, reason: 'blocked' }
    }

    try {
        // ready + execute share one time limit
        const token = await with_timeout(
            new Promise(resolve => window.grecaptcha.ready(resolve)).then(() => window.grecaptcha.execute(key, { action })),
            EXECUTE_TIMEOUT, 'execute timed out')
        return token ? { token, reason: null } : { token: null, reason: 'error' }
    } catch (e) {
        return { token: null, reason: /timed out/.test(String(e && e.message)) ? 'timeout' : 'error' }
    }
}
