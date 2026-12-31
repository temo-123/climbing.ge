const path = require('path')
const { execFileSync } = require('child_process')
const { test, expect, new_buyer, register } = require('../support/test')
const { fixtures, load_data } = require('../support/fixtures')
const { ROOT, SERVER_ENV, SHOP, USER } = require('../support/env')

const sale_code = (...args) => JSON.parse(execFileSync('php', [path.join(__dirname, '../support/sale_code.php'), ...args],
    { cwd: ROOT, env: SERVER_ENV, encoding: 'utf8' }).trim().split('\n').pop())

let code
test.beforeEach(() => { code = sale_code('create').code })
test.afterEach(() => { sale_code('cleanup', code) })

test('a discount code used by someone else stops the order until the buyer decides', async ({ page }) => {
    const { product, region } = load_data()
    const buyer = new_buyer()
    await register(page, buyer)
    fixtures('verify', buyer.email)

    await page.goto(SHOP + '/product/' + product.slug)
    await page.getByRole('radio', { name: product.option }).click()
    const added = page.waitForResponse(r => r.url().includes('/api/cart/') && r.request().method() === 'PUT')
    await page.locator('.add-to-cart-btn-full').click()
    expect((await added).ok()).toBe(true)

    // delivery & payment, with a code that is still good: 100 − 20% + 10 delivery
    await page.goto(USER + '/order/decloration/order_payment')
    if (!await page.locator('#co_a_name').isVisible()) await page.locator('.co-option--add').click()
    await page.locator('#co_a_name').fill('Home')
    await page.locator('#co_a_region').selectOption({ label: region })
    await page.locator('#co_a_city').fill('Tbilisi')
    await page.locator('#co_a_street').fill('Rustaveli')
    await page.locator('#co_a_number').fill('12')
    await page.locator('#co_a_floor').fill('3')
    await page.getByRole('button', { name: 'Save and use this address' }).click()
    await expect(page.locator('input[name="co_pay"][value="deliverd payment"]')).toBeChecked()
    await page.locator('.co-code input').fill(code)
    await page.locator('.co-code button[type="submit"]').click()
    await expect(page.getByText('Code applied: −20% on products.')).toBeVisible()
    await page.getByRole('button', { name: 'Continue to review' }).click()

    const place = page.getByRole('button', { name: 'Place order' })
    const notice = page.getByRole('alert').filter({ hasText: 'This discount code is no longer valid: ' + code })
    await expect(page.getByText('90.00').first()).toBeVisible()
    await expect(place).toBeEnabled()
    await expect(notice).toHaveCount(0)

    // the code is gone while the buyer is still reading the review
    expect(sale_code('use', code).used).toBe(1)
    const refused = page.waitForResponse(r => r.url().includes('/api/set_order/create_order'))
    await place.click()
    expect((await refused).status()).toBe(400)
    await expect(notice).toBeVisible()
    await expect(place).toBeDisabled()
    expect(sale_code('orders', buyer.email)).toEqual([])

    // the other way out leads back to the payment step
    await expect(notice.getByRole('link', { name: 'Use another code' })).toHaveAttribute('href', /order_payment$/)

    // the buyer accepts the normal price
    await notice.getByRole('button', { name: 'Continue without the code' }).click()
    await expect(notice).toHaveCount(0)
    await expect(page.getByText('110.00').first()).toBeVisible()
    expect(page.url()).not.toContain('code=')
    await place.click()
    await expect(page.locator('.placed__title')).toContainText(buyer.name)

    const orders = sale_code('orders', buyer.email)
    expect(orders).toHaveLength(1)
    expect(orders[0]).toMatchObject({ discount: 0, has_code: false })
})
