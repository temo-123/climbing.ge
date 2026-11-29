<template>
    <!-- map_features (API shape) drawn inside any <l-map>: areas, lines (approach dashed),
         points as the app's signs (mapLinks.SIGNS: crag, ice, gym, summit, parking…) with the
         linked page's card in the popup.
         docs/FUNCTIONS_DOCS/guide/map_geometry.md -->
    <l-polygon
        v-for="f in areas"
        :key="'a' + f.id"
        :lat-lngs="f.coords"
        :color="color(f)"
        :weight="2"
        :fill-color="color(f)"
        :fill-opacity="0.15"
    >
        <l-tooltip v-if="f.title" :options="{ sticky: true }">{{ f.title }}</l-tooltip>
    </l-polygon>
    <l-polyline
        v-for="f in lines"
        :key="'l' + f.id"
        :lat-lngs="f.coords"
        :color="color(f)"
        :weight="4"
        :opacity="0.85"
        :dash-array="f.type === 'approach' ? '8 6' : null"
    >
        <l-tooltip v-if="f.title" :options="{ sticky: true }">{{ f.title }}</l-tooltip>
    </l-polyline>
    <!-- No HTML comments inside <l-marker>: vue-leaflet 0.10 doesn't recognise Vue 3.5's comment
         nodes and then swaps the icon for an empty one (invisible pins). A tooltip hidden by v-if
         is a comment node too, so the pin is set again on @ready.
         Points with `summit` (home map) open the summit card, the others the place / article card.
         popup_options.autoPan keeps the whole card clear of the controls / search box. -->
    <l-marker
        v-for="f in points"
        :key="'p' + f.id"
        :ref="el => set_ref(f.id, el)"
        :lat-lng="f.coords[0]"
        :icon="pin(f)"
        @ready="m => m.setIcon(pin(f))"
    >
        <l-tooltip v-if="title(f)" :options="{ direction: 'top' }">{{ tooltip(f) }}</l-tooltip>
        <l-popup :options="popup_options">
            <map-summit-card v-if="f.summit" :summit="f.summit" :subtitle="f.summit.mount || null" />
            <map-popup-card
                v-else
                :title="title(f)"
                :image="image(f)"
                :badge="badge(f)"
                :badge_color="point_color(f)"
                :subtitle="f.subtitle || null"
                :note="f.note || null"
                :lat="f.coords[0][0]"
                :lng="f.coords[0][1]"
                :link="link(f)"
                :icon="f.link ? 'fa-picture-o' : 'fa-map-marker'"
            />
        </l-popup>
    </l-marker>
</template>

<script>
    import { LMarker, LPolyline, LPolygon, LPopup, LTooltip } from '@vue-leaflet/vue-leaflet'
    import MapPopupCard from './MapPopupCardComponent.vue'
    import MapSummitCard from './MapSummitCardComponent.vue'
    import { pin_icon } from './mapPins'
    import { feature_color, sign_color, map_sign, article_path, guide_link } from '../../../services/guide/mapLinks'

    export default {
        name: 'MapFeaturesLayerComponent',
        components: { LMarker, LPolyline, LPolygon, LPopup, LTooltip, MapPopupCard, MapSummitCard },
        props: {
            features: { type: Array, default: () => [] },
            // kinds to draw — the home map draws its own points (cards) and only needs lines / areas
            kinds: { type: Array, default: () => ['point', 'line', 'area'] },
        },
        data() {
            return {
                popup_options: { maxWidth: 260, minWidth: 250, autoPanPaddingTopLeft: [60, 60], autoPanPaddingBottomRight: [20, 30] },
            }
        },
        created() {
            // leaflet markers by feature id — not reactive (set during render)
            this.marker_refs = {}
        },
        computed: {
            valid() { return this.features.filter(f => Array.isArray(f.coords) && f.coords.length && this.kinds.includes(f.kind)) },
            areas() { return this.valid.filter(f => f.kind === 'area' && f.coords.length >= 3) },
            lines() { return this.valid.filter(f => f.kind === 'line' && f.coords.length >= 2) },
            points() { return this.valid.filter(f => f.kind === 'point') },
        },
        methods: {
            set_ref(id, el) {
                if (el) this.marker_refs[id] = el
                else delete this.marker_refs[id]
            },
            /** open a point's card (spot search) */
            open(id) {
                const m = this.marker_refs[id]
                const obj = m && m.leafletObject
                if (obj) obj.openPopup()
            },
            color: feature_color,
            point_color: sign_color,
            // pins with a card (article / summit) are a bit bigger
            pin(f) { return pin_icon(map_sign(f), !!(f.link || f.summit)) },
            title(f) { return (f.link && f.link.title) || f.title || null },
            tooltip(f) {
                const h = f.summit && f.summit.height
                return this.title(f) + (h ? ' · ' + this.$t('global.map.height', { h }) : '')
            },
            link(f) { return f.link ? guide_link(article_path(f.link), this.$locale_param()) : null },
            // relative path (watermark + lazy loading of <site-img>), not the absolute image_url
            image(f) {
                if (!f.link || !f.link.image) return null
                return '/public/images/' + (f.link.category === 'events' ? 'event' : f.link.category) + '_img/' + f.link.image
            },
            badge(f) {
                if (f.link) return this.$t('global.map.categories.' + f.link.category)
                return f.type ? this.$t('global.map.types.' + f.type) : null
            },
        },
    }
</script>

