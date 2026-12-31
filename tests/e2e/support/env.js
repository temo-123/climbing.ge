// Settings shared by the test server, the fixtures and the browser.
const fs = require('fs')
const path = require('path')

const E2E = path.resolve(__dirname, '..')
const ROOT = path.resolve(E2E, '../..')
const PORT = Number(process.env.E2E_PORT || 8123)

// only the few non-secret keys we need from the site's .env
const wanted = ['APP_ENV', 'APP_SSH', 'SITE_URL', 'SHOP_URL', 'USER_PAGE_URL']
const site = {}
for (const line of fs.readFileSync(path.join(ROOT, '.env'), 'utf8').split('\n')) {
    const m = line.match(/^([A-Z_]+)=(.*)$/)
    if (m && wanted.includes(m[1])) site[m[1]] = m[2].trim().replace(/^"(.*)"$/, '$1')
}

if (site.APP_ENV !== 'local') throw new Error('E2E tests write to the .env database: they only run with APP_ENV=local.')
if (site.APP_SSH !== 'http://') throw new Error('E2E tests need a local http:// site (APP_SSH=http://).')

// Real environment variables win over .env, so these switch off everything that
// leaves the machine, for the test server only. The site itself is not changed.
const SERVER_ENV = {
    ...process.env,
    PHP_CLI_SERVER_WORKERS: '6',
    MAIL_MAILER: 'array',
    MAIL_HOST: '127.0.0.1',
    QUEUE_CONNECTION: 'null',        // never reaches the real queue worker
    BROADCAST_DRIVER: 'null',
    CACHE_DRIVER: 'array',           // no stale lists, no rate limits
    SESSION_DRIVER: 'cookie',
    LOG_CHANNEL: 'stderr',
    VIEW_COMPILED_PATH: path.join(E2E, '.tmp/views'),
    GOOGLE_CAPTCHA_V3_SECRET_KEY: '',   // a robot can't pass reCAPTCHA
    GOOGLE_CAPTCHA_V3_MOBILE_SECRET_KEY: '',
    TBC_PAY_API_KEY: '', TBC_PAY_BASE_URL: 'http://127.0.0.1:1',
    TBC_PAY_SHOP_API_KEY: '', TBC_PAY_SHOP_CLIENT_ID: '', TBC_PAY_SHOP_CLIENT_SECRET: '',
    TBC_PAY_DONATION_API_KEY: '', TBC_PAY_DONATION_CLIENT_ID: '', TBC_PAY_DONATION_CLIENT_SECRET: '',
    FLITT_MERCHANT_ID: '', FLITT_SECRET_KEY: '',
    INDEXNOW_KEY: '',
    QUICKSHIPPER_CLIENT_ID: '', QUICKSHIPPER_CLIENT_SECRET: '',
}

module.exports = {
    ROOT, E2E, PORT, SERVER_ENV,
    SITE_HOST: site.SITE_URL,
    GUIDE: 'http://' + site.SITE_URL,
    SHOP: 'http://' + site.SHOP_URL,
    USER: 'http://' + site.USER_PAGE_URL,
}
