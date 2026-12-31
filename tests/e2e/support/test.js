const base = require('@playwright/test')
const { SITE_HOST, USER } = require('./env')

const is_ours = host => host === SITE_HOST || host.endsWith('.' + SITE_HOST)

/** Playwright's test + our rules: nothing leaves the machine, and a Vue / JS crash fails the test. */
const test = base.test.extend({
    context: async ({ context }, use) => {
        // analytics, ads, reCAPTCHA, fonts, map tiles
        await context.route(url => /^https?:$/.test(url.protocol) && !is_ours(url.hostname), route => route.abort())
        await use(context)
    },
    page: async ({ page }, use) => {
        const crashes = []
        page.on('pageerror', e => {
            // a guest's "who am I" call: some components don't catch the 401. Harmless, any other error is not.
            if (/^Request failed with status code 401$/.test(e.message)) return
            crashes.push(e.stack || String(e))
        })
        await use(page)
        base.expect(crashes, 'uncaught JavaScript errors on the page').toEqual([])
    },
})

const new_buyer = () => ({
    name: 'Etoe', surname: 'Tester', country: 'Georgia', city: 'Tbilisi', phone_number: '+995599000000', birthday: '1990-01-01',
    email: `e2e-${Date.now()}-${Math.random().toString(36).slice(2, 7)}@example.test`,
    password: 'E2e-secret-123',
})

/** Sign up through the real form; ends on the "verify your e-mail" page. */
async function register(page, buyer) {
    await page.goto(USER + '/register')
    for (const field of ['name', 'surname', 'email', 'country', 'city', 'phone_number', 'birthday', 'password']) {
        await page.locator('#register_form #' + field).fill(buyer[field])
    }
    await page.locator('#password_confirmation').fill(buyer.password)
    await page.locator('#terms_of_use').check()
    await page.locator('#privacy_policy').check()
    await page.locator('button[form="register_form"]').click()
    await page.waitForURL(USER + '/verify_email')
}

async function login(page, buyer) {
    await page.goto(USER + '/login')
    await page.locator('#login_form #email').fill(buyer.email)
    await page.locator('#login_form #password').fill(buyer.password)
    await page.locator('#login_form').getByRole('button', { name: 'Log in' }).click()
}

module.exports = { test, expect: base.expect, new_buyer, register, login }
