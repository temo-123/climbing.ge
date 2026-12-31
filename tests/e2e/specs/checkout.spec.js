const { test, expect, new_buyer, register } = require('../support/test')
const { fixtures, load_data } = require('../support/fixtures')
const { SHOP, USER } = require('../support/env')

test('a buyer adds a product to the cart and places a cash-on-delivery order', async ({ page }) => {
    const { product, region } = load_data()
    const buyer = new_buyer()
    await register(page, buyer)
    fixtures('verify', buyer.email)

    // shop: another subdomain, so this also checks that the login carries over
    await page.goto(SHOP + '/product/' + product.slug)
    await expect(page.locator('h1.product-page-title')).toHaveText(product.title)
    await page.getByRole('radio', { name: product.option }).click()
    const added = page.waitForResponse(r => r.url().includes('/api/cart/') && r.request().method() === 'PUT')
    await page.locator('.add-to-cart-btn-full').click()
    expect((await added).ok()).toBe(true)

    // cart: no address yet, so checkout is closed until one is added
    await page.goto(USER + '/cart')
    await expect(page.locator('.cart-item')).toHaveCount(1)
    await expect(page.locator('.cart-option-name')).toContainText(product.option)
    await expect(page.getByRole('button', { name: 'Checkout' })).toBeDisabled()

    // delivery & payment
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
    await page.getByRole('button', { name: 'Continue to review' }).click()

    // review
    await expect(page.locator('.co-items li')).toHaveCount(1)
    await expect(page.locator('.co-items')).toContainText(product.title)
    await expect(page.locator('.co-addr__street')).toHaveText('Rustaveli 12')
    await page.getByRole('button', { name: 'Place order' }).click()

    // placed
    await expect(page.locator('.placed__title')).toContainText(buyer.name)
    const order_id = new URL(page.url()).searchParams.get('order')
    await expect(page.locator('.placed__lead')).toContainText('#' + order_id)

    expect(fixtures('order', order_id)).toEqual({
        payment: 'deliverd payment', status: 'pending', confirm: 0, option_id: product.option_id, quantity: 1, stock_left: 9,
    })
    await page.goto(USER + '/cart')
    await expect(page.getByText('Your cart is empty')).toBeVisible()
})
