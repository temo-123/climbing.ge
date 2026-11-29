// Teardrop map pins with the sign's glyph (mapLinks.SIGNS), shared by every OpenStreetMap:
// features layer (spots, parking, camps…), home / region maps, and the summit maps.
// docs/FUNCTIONS_DOCS/guide/map_geometry.md#pin-signs
//
// Use with <l-marker :icon="…" @ready="m => m.setIcon(…)">, and never put an HTML comment
// inside the <l-marker>: vue-leaflet 0.10 then swaps the icon for an empty one.
import L from 'leaflet'
import { SIGNS, sign_html } from '../../../services/guide/mapLinks'
import './mapPins.css'

const SHAPE = '<svg class="cg-pin__shape" viewBox="0 0 30 40" aria-hidden="true">'
    + '<path d="M15 1.5C7.5 1.5 1.5 7.4 1.5 14.8 1.5 24.6 15 38.5 15 38.5S28.5 24.6 28.5 14.8C28.5 7.4 22.5 1.5 15 1.5Z"/></svg>'

// one icon per sign + size, shared by every map on the page
const ICONS = {}

/**
 * pin for a sign key (crag, ice, gym, summit, parking…).
 * big = a pin with a card (article / summit) — a bit larger than plain places.
 */
export function pin_icon(key, big = false) {
    const sign = SIGNS[key] ? key : 'other'
    const id = sign + (big ? '+' : '')
    if (!ICONS[id]) {
        const [w, h] = big ? [34, 45] : [28, 37]
        ICONS[id] = L.divIcon({
            className: 'cg-pin cg-pin--' + sign + (big ? ' cg-pin--big' : ''),
            html: '<span class="cg-pin__in" style="--pin:' + SIGNS[sign].color + '">' + SHAPE
                + '<span class="cg-pin__g">' + sign_html(sign) + '</span></span>',
            iconSize: [w, h],
            iconAnchor: [w / 2, h],
            popupAnchor: [0, -h + 4],
            tooltipAnchor: [0, -h + 6],
        })
    }
    return ICONS[id]
}

/** a summit (summit pages, massif maps, home map) */
export function summit_icon() {
    return pin_icon('summit', true)
}
