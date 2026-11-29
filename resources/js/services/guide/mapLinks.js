// Links + colours shared by the OpenStreetMap components (global_components/maps/*).
// docs/FUNCTIONS_DOCS/guide/map_geometry.md

// articles.category => URL segment (same as Article::slugSegments())
const SEGMENTS = {
    outdoor: 'outdoor', ice: 'ice', indoor: 'indoor', mount_route: 'mountaineering',
    other: 'other', spot_projects: 'spot_project',
}

// marker colours by feature type, when the feature has no colour of its own.
// Leaflet paints SVG attributes, so these are real colours, not var().
export const TYPE_COLORS = {
    crag: '#1f93b0', sector: '#1f93b0', parking: '#0288d1', bus_stop: '#5e35b1',
    approach: '#ff6a3d', camp: '#2e7d32', water: '#039be5', hut: '#8d6e63',
    viewpoint: '#f9a825', danger: '#d32f2f', summit: '#15212b', shop: '#8e24aa', food: '#ef6c00',
    other: '#56646e',
}

/**
 * Pin signs: the same legend as the mobile app (utils/mapCategories.js). One sign per
 * point, from its type, else its linked article's category, else its name.
 * Glyph: `svg` = a 24×24 path (evenodd: holes show the pin colour), `icon` = Font Awesome 4.7,
 * `text` = a letter. Drawn as teardrop pins by global_components/maps/mapPins.js.
 * Label: global.map.signs.<key>.
 */
export const SIGNS = {
    // carabiner with an open gate
    crag:      { color: '#1f93b0', svg: 'M9 2.5h6a5 5 0 0 1 5 5v9a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5v-9a5 5 0 0 1 5-5ZM9.5 5.5A2.5 2.5 0 0 0 7 8v8a2.5 2.5 0 0 0 2.5 2.5h5A2.5 2.5 0 0 0 17 16V8a2.5 2.5 0 0 0-2.5-2.5ZM17 8.6h3v4.6h-3Z' },
    // icicles
    ice:       { color: '#3aa7d9', svg: 'M3 3h18l-2.2 3.2-1.3 6.3-1.3-6-1.6 4.2-1.3 9.3-1.3-9.3-1.6 5.2-1.3-7.4-1.3 3.4L6.6 5.4 5 7.6Z' },
    // climbing wall with holds
    gym:       { color: '#ff6a3d', svg: 'M4 3h16v18H4ZM6.9 7.1a1.7 1.7 0 1 0 3.4 0a1.7 1.7 0 1 0 -3.4 0ZM13.1 10.5a2.1 2.1 0 1 0 4.2 0a2.1 2.1 0 1 0 -4.2 0ZM7.7 15.3a1.9 1.9 0 1 0 3.8 0a1.9 1.9 0 1 0 -3.8 0ZM14.3 18.1a1.5 1.5 0 1 0 3 0a1.5 1.5 0 1 0 -3 0Z' },
    // peaks with a snow line
    summit:    { color: '#15212b', svg: 'M1.5 20.5 8.6 7l3.7 6.6L15.2 9l7.3 11.5ZM8.6 7l-2 3.7 1.3-.7.9 1 1.1-1 1.3.7Z' },
    parking:   { color: '#0288d1', text: 'P' },
    // bus front: windows + wheels as holes
    transport: { color: '#5e35b1', svg: 'M6 3h12a3 3 0 0 1 3 3v11h-1.6v2.5h-3V17H7.6v2.5h-3V17H3V6a3 3 0 0 1 3-3Zm-.6 3.4v5h13.2v-5ZM5.7 14.7a1.3 1.3 0 1 0 2.6 0a1.3 1.3 0 1 0 -2.6 0ZM15.7 14.7a1.3 1.3 0 1 0 2.6 0a1.3 1.3 0 1 0 -2.6 0Z' },
    // tent with a door
    camp:      { color: '#2e7d32', svg: 'M12 3 1.5 21h21ZM12 11.5 8.4 21h7.2Z' },
    food:      { color: '#ef6c00', icon: 'fa-cutlery' },
    shop:      { color: '#8e24aa', icon: 'fa-shopping-bag' },
    // drop
    water:     { color: '#039be5', svg: 'M12 2.5C9 7 5.5 10.6 5.5 14.6a6.5 6.5 0 0 0 13 0C18.5 10.6 15 7 12 2.5Z' },
    other:     { color: '#56646e', svg: 'M7 12a5 5 0 1 0 10 0a5 5 0 1 0 -10 0Z' },
}

const TYPE_SIGNS = {
    summit: 'summit', parking: 'parking', bus_stop: 'transport', camp: 'camp', hut: 'camp',
    food: 'food', shop: 'shop', water: 'water',
    viewpoint: 'other', danger: 'other', approach: 'other', other: 'other',
}
const LINK_SIGNS = { outdoor: 'crag', ice: 'ice', indoor: 'gym', mount_route: 'summit' }

// name rules, in order: for pins without a type, and to tell ice / gyms among crags
const ICE = /(^|[^a-z])ice([^a-z]|$)|icefall|dry.?tool|ყინულ/i
const GYM = /(^|[^a-z])gym([^a-z]|$)|bouldering club|დარბაზ/i
const NAME_SIGNS = [
    ['parking', /parking|პარკინგ|ავტოსადგომ/i],
    ['transport', /(^|[^a-z])bus([^a-z]|$)|cable ?car|cableway|station|ავტობუს|გაჩერებ|ბაგირ|სადგურ/i],
    ['ice', ICE],
    ['gym', GYM],
    ['crag', /sector|climbing|boulder|via ferrata|crag|ცოცვ|სექტორ/i],
    ['summit', /(^|[^a-z])(mount|mt)([^a-z]|$)|massif|masiv|peak|summit|მწვერვალ/i],
    ['camp', /camp|hut|guest ?house|hotel|hostel|ქოხ|ბანაკ|სასტუმრ/i],
    ['food', /(^|[^a-z])bar([^a-z]|$)|cafe|café|restaurant|კაფე|რესტორ/i],
    ['shop', /shop|store|market|მაღაზი/i],
    ['water', /water|source|spring|წყარო/i],
]

/** the sign key (see SIGNS) of a point feature */
export function map_sign(f) {
    const t = f.type
    const name = String(f.title || (f.link && f.link.title) || '')
    // transport stays transport even when it links a crag
    if (t === 'parking' || t === 'bus_stop') return TYPE_SIGNS[t]
    const by_link = f.link && LINK_SIGNS[f.link.category]
    if (by_link) return by_link
    if (t === 'crag' || t === 'sector') return ICE.test(name) ? 'ice' : (GYM.test(name) ? 'gym' : 'crag')
    if (t && TYPE_SIGNS[t]) return TYPE_SIGNS[t]
    const hit = NAME_SIGNS.find(([, re]) => re.test(name))
    return hit ? hit[0] : 'other'
}

/** a point's colour = its sign's colour */
export function sign_color(f) {
    return SIGNS[map_sign(f)].color
}

/** inner HTML of a sign (icon or glyph), for divIcons and legends */
export function sign_html(key) {
    const s = SIGNS[key] || SIGNS.other
    if (s.svg) return '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-rule="evenodd" d="' + s.svg + '"/></svg>'
    if (s.icon) return '<i class="fa ' + s.icon + '" aria-hidden="true"></i>'
    return '<b>' + s.text + '</b>'
}

// pin colour by article category (home / region maps + legend)
export const CATEGORY_COLORS = {
    outdoor: '#1f93b0', ice: '#4fb3e0', indoor: '#ff6a3d', mount_route: '#15212b',
    other: '#f2a900', spot_projects: '#f2a900', place: '#56646e',
}

/** a pin linked to an article takes the article's category colour */
export function feature_color(f) {
    if (f.link && CATEGORY_COLORS[f.link.category]) return CATEGORY_COLORS[f.link.category]
    return f.color || TYPE_COLORS[f.type] || TYPE_COLORS.other
}

/** '/outdoor/<url_title>' for an article card ({ category, url_title }) */
export function article_path(card) {
    if (!card || !card.url_title) return null
    const seg = SEGMENTS[card.category]
    return seg ? '/' + seg + '/' + card.url_title : null
}

/**
 * Link props for a guidebook page: a router link on the guidebook itself,
 * an absolute link from the other subdomains (summit, shop…).
 */
export function guide_link(path, locale) {
    if (!path) return null
    const prefix = locale === 'ka' ? '/ka' : ''
    if (window.location.hostname == process.env.MIX_SITE_URL) return { to: prefix + path }
    return { href: (process.env.MIX_APP_SSH || 'https://') + process.env.MIX_SITE_URL + prefix + path }
}

export function directions_url(lat, lng) {
    return 'https://www.google.com/maps/dir/?api=1&destination=' + lat + ',' + lng
}

/** every [lat, lng] of these features (+ extra pins) — for fitBounds */
export function all_coords(features, extra = []) {
    return features.flatMap(f => f.coords || []).concat(extra).filter(c => c && c[0] != null && c[1] != null)
}

/** metres between two [lat, lng] (equirectangular — fine for "same spot" checks) */
export function distance_m(a, b) {
    const rad = Math.PI / 180
    const x = (b[1] - a[1]) * rad * Math.cos((a[0] + b[0]) / 2 * rad)
    const y = (b[0] - a[0]) * rad
    return Math.sqrt(x * x + y * y) * 6371000
}

/** the summit subdomain: router link there, absolute link elsewhere */
export function summit_link(path) {
    if (window.location.hostname == process.env.MIX_SUMMIT_URL) return { to: path }
    return { href: (process.env.MIX_APP_SSH || 'https://') + process.env.MIX_SUMMIT_URL + path }
}
