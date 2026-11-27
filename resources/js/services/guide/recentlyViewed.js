// "Recently viewed" guidebook pages, per browser (localStorage only — it's a
// convenience, nothing breaks when storage is blocked). Article pages call
// remember_viewed(); RecentlyViewedComponent reads the list.
const KEY = 'cg_recently_viewed';
export const MAX = 8;

// category → [router path prefix, public image folder]
export const CATEGORY_PATHS = {
    outdoor:  ['/outdoor/', '/public/images/outdoor_img/'],
    ice:      ['/ice/', '/public/images/ice_img/'],
    indoor:   ['/indoor/', '/public/images/indoor_img/'],
    mount_route: ['/mountaineering/', '/public/images/mount_route_img/'],
};

export function read_viewed() {
    try {
        const list = JSON.parse(localStorage.getItem(KEY) || '[]');
        return Array.isArray(list) ? list : [];
    } catch (e) {
        return [];
    }
}

export function remember_viewed({ category, url_title, title, image }) {
    if (!CATEGORY_PATHS[category] || !url_title || !title) return;
    const list = read_viewed().filter(i => !(i.category === category && i.url_title === url_title));
    list.unshift({ category, url_title, title, image: image || null, at: Date.now() });
    try { localStorage.setItem(KEY, JSON.stringify(list.slice(0, MAX))); } catch (e) {}
}

// patch one stored entry (e.g. fill in an image that older versions didn't save)
export function update_viewed(category, url_title, patch) {
    const list = read_viewed().map(i => (i.category === category && i.url_title === url_title) ? { ...i, ...patch } : i);
    try { localStorage.setItem(KEY, JSON.stringify(list)); } catch (e) {}
    return list;
}

// drop one entry (the article was removed / unpublished)
export function drop_viewed(category, url_title) {
    const list = read_viewed().filter(i => !(i.category === category && i.url_title === url_title));
    try { localStorage.setItem(KEY, JSON.stringify(list)); } catch (e) {}
    return list;
}

export function forget_viewed() {
    try { localStorage.removeItem(KEY); } catch (e) {}
}
