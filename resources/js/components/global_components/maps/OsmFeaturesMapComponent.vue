<template>
    <!-- OpenStreetMap of map_features (+ the page's own pin): article / event pages, home and
         region maps. Navigation (gestures, full screen, my location, show all, spot search)
         comes from MapFrameComponent. Leaflet loads with this chunk only.
         docs/FUNCTIONS_DOCS/guide/map_geometry.md -->
    <map-frame ref="frame" :height="height" :fit="bounds.length > 1 ? fit : null">
        <l-map
            :zoom="13"
            :center="center"
            :use-global-leaflet="false"
            :options="{ scrollWheelZoom: false, zoomSnap: 0.5, wheelPxPerZoomLevel: 90 }"
            @ready="on_ready"
        >
            <map-base-layers />
            <map-features-layer ref="layer" :features="features" />
            <l-marker v-if="has_main" :lat-lng="[main.lat, main.lng]">
                <l-popup :options="{ maxWidth: 260, minWidth: 250, autoPanPaddingTopLeft: [60, 60] }">
                    <map-popup-card
                        :title="main.title || $t('global.map.main_pin')"
                        :image="main.image || null"
                        :lat="main.lat"
                        :lng="main.lng"
                    />
                </l-popup>
            </l-marker>
        </l-map>

        <template v-if="search_items.length >= 6" #search>
            <map-search :items="search_items" @select="go_to" />
        </template>

        <!-- overlays (legend…) -->
        <slot></slot>
    </map-frame>
</template>

<script>
    import { LMap, LMarker, LPopup } from '@vue-leaflet/vue-leaflet'
    import 'leaflet/dist/leaflet.css'
    import MapFrame from './MapFrameComponent.vue'
    import MapBaseLayers from './MapBaseLayersComponent.vue'
    import MapFeaturesLayer from './MapFeaturesLayerComponent.vue'
    import MapPopupCard from './MapPopupCardComponent.vue'
    import MapSearch from './MapSearchComponent.vue'
    import { all_coords, sign_color } from '../../../services/guide/mapLinks'

    // Leaflet's default marker images are resolved by URL, which webpack breaks — point at the CDN copies
    import L from 'leaflet'
    delete L.Icon.Default.prototype._getIconUrl
    L.Icon.Default.mergeOptions({
        iconRetinaUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-icon-2x.png',
        iconUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-icon.png',
        shadowUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-shadow.png',
    })

    export default {
        name: 'OsmFeaturesMapComponent',
        components: { LMap, LMarker, LPopup, MapFrame, MapBaseLayers, MapFeaturesLayer, MapPopupCard, MapSearch },
        props: {
            features: { type: Array, default: () => [] },
            // { lat, lng, title, image } — the page's own pin
            main: { type: Object, default: null },
            height: { type: String, default: null },
            // closest zoom when fitting everything
            max_zoom: { type: Number, default: 15 },
        },
        created() {
            // the Leaflet map — not reactive (Vue proxies break Leaflet internals)
            this.map = null
        },
        computed: {
            has_main() { return !!this.main && this.main.lat != null && this.main.lng != null },
            bounds() { return all_coords(this.features, this.has_main ? [[this.main.lat, this.main.lng]] : []) },
            center() { return this.bounds[0] || [42.2, 43.6] },
            // named points for "Find a spot"
            search_items() {
                return this.features
                    .filter(f => f.kind === 'point' && f.coords && f.coords.length && ((f.link && f.link.title) || f.title))
                    .map(f => ({
                        id: f.id,
                        title: (f.link && f.link.title) || f.title,
                        sub: f.link ? this.$t('global.map.categories.' + f.link.category) : (f.type ? this.$t('global.map.types.' + f.type) : ''),
                        color: sign_color(f),
                    }))
            },
        },
        methods: {
            on_ready(map) {
                this.map = map
                this.$refs.frame && this.$refs.frame.attach(map)
                this.fit(false)
                setTimeout(() => { if (this.map) { this.map.invalidateSize(); this.fit(false) } }, 350)
            },
            fit(animate = true) {
                if (!this.map || !this.bounds.length) return
                if (this.bounds.length === 1) this.map.setView(this.bounds[0], 14, { animate })
                else this.map.fitBounds(this.bounds, { padding: [40, 40], maxZoom: this.max_zoom, animate })
            },
            // spot search: fly there, then open its card
            go_to(id) {
                const f = this.features.find(x => x.id === id)
                if (!f || !this.map) return
                this.map.flyTo(f.coords[0], Math.max(this.map.getZoom(), 14), { duration: .7 })
                this.map.once('moveend', () => this.$refs.layer && this.$refs.layer.open(id))
            },
        },
    }
</script>
