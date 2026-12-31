const { test, expect } = require('../support/test')
const { load_data } = require('../support/fixtures')
const { GUIDE } = require('../support/env')

test('a crag page opens in English and Georgian and the switch keeps the page', async ({ page }) => {
    const { crag } = load_data()
    const title = page.locator('h1.blog-title')

    await page.goto(`${GUIDE}/outdoor/${crag.slug}`)
    await expect(title).toContainText(crag.title_us.trim())
    await expect(page.locator('html')).toHaveAttribute('lang', 'en')

    // English → Georgian with the language menu
    await page.locator('.cg-locale__btn:visible').first().click()
    await page.locator('.cg-locale .dropdown-item:visible', { hasText: 'ქართული' }).click()
    await expect(page).toHaveURL(`${GUIDE}/ka/outdoor/${crag.slug}`)
    await expect(title).toContainText(crag.title_ka.trim())
    await expect(page.locator('html')).toHaveAttribute('lang', 'ka')

    // the Georgian address opened directly
    await page.evaluate(() => localStorage.clear())
    await page.goto(`${GUIDE}/ka/outdoor/${crag.slug}`)
    await expect(title).toContainText(crag.title_ka.trim())
})
