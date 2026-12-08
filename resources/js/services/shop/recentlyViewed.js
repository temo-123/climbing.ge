// "Recently viewed" products — ids in localStorage (newest first, max 12), per browser.
// The product page adds its id; RecentlyViewedComponent shows the others.
// docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md#recently-viewed
const KEY = 'cg_recently_viewed'
const MAX = 12

export function recently_viewed() {
    try {
        const list = JSON.parse(localStorage.getItem(KEY) || '[]')
        return Array.isArray(list) ? list.map(Number).filter(n => n > 0) : []
    } catch (e) { return [] }
}

export function remember_viewed(id) {
    id = Number(id)
    if (!id) return
    const list = [id, ...recently_viewed().filter(x => x !== id)].slice(0, MAX)
    try { localStorage.setItem(KEY, JSON.stringify(list)) } catch (e) { /* private mode / full */ }
}

export function forget_viewed() {
    try { localStorage.removeItem(KEY) } catch (e) { /* ignore */ }
}
