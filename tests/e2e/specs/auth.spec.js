const { test, expect, new_buyer, register, login } = require('../support/test')
const { fixtures } = require('../support/fixtures')
const { USER } = require('../support/env')

test('a new climber signs up, verifies the e-mail and logs in', async ({ page, context }) => {
    const buyer = new_buyer()

    await register(page, buyer)
    await expect(page.locator('.cg-verify-page__email')).toHaveText(buyer.email)

    // the panel stays closed until the address is verified
    await page.goto(USER + '/cart')
    await expect(page).toHaveURL(USER + '/verify_email')

    fixtures('verify', buyer.email)   // stands in for clicking the link in the mail

    // a visitor again: no cookie, no saved token
    await page.evaluate(() => localStorage.clear())
    await context.clearCookies()

    await login(page, { ...buyer, password: 'wrong-password' })
    await expect(page.locator('#login_form .alert-danger')).toHaveText('Email or password is incorrect')

    await login(page, buyer)
    await expect(page.getByRole('heading', { level: 1 })).toContainText(buyer.name)
    await expect(page).toHaveURL(USER + '/')
})
