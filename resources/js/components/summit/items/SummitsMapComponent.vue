<template>
    <!-- All summits on one OpenStreetMap map (Leaflet): a marker per summit
         with coordinates, popup = the summit card. The view fits every marker.
         Used by the summit home page (bottom) and the /summits/map page. -->
    <div class="cg-summits-map">
        <p v-if="show_count" class="text-muted mb-2 small">
            {{ geo_summits.length }} {{ $t('summit.map.summits_on_map') }}
        </p>

        <l-map
            ref="map"
            class="cg-summits-map__map"
            :zoom="7"
            :center="GEORGIA_CENTER"
            :use-global-leaflet="false"
            :options="{ scrollWheelZoom: false }"
            @ready="fit"
        >
            <l-tile-layer
                url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
                attribution="&copy; <a href='https://www.openstreetmap.org/copyright'>OpenStreetMap</a> contributors"
            />

            <l-marker
                v-for="summit in geo_summits"
                :key="summit.id"
                :lat-lng="[Number(summit.latitude), Number(summit.longitude)]"
            >
                <l-tooltip>{{ summit_title(summit) }}<template v-if="summit.height"> · {{ summit.height }} m</template></l-tooltip>
                <l-popup :options="{ maxWidth: 260, minWidth: 240 }">
                    <summit-card :summit="summit" />
                </l-popup>
            </l-marker>
        </l-map>
    </div>
</template>

<script>
    import SummitCard from './cards/SummitCardComponent.vue'
    import { LMap, LTileLayer, LMarker, LPopup, LTooltip } from '@vue-leaflet/vue-leaflet'
    import 'leaflet/dist/leaflet.css'

    const GEORGIA_CENTER = [42.3154, 43.3569]

    export default {
        name: 'SummitsMap',
        components: { SummitCard, LMap, LTileLayer, LMarker, LPopup, LTooltip },
        props: {
            summits: { type: Array, default: () => [] },
            show_count: { type: Boolean, default: true },
        },
        data() {
            return { GEORGIA_CENTER, ready: false };
        },
        computed: {
            geo_summits() {
                // skip missing / empty ("" would become 0) / out-of-range coordinates
                const filled = v => v != null && String(v).trim() !== '';
                return this.summits.filter(s => {
                    const lat = Number(s.latitude), lng = Number(s.longitude);
                    return filled(s.latitude) && filled(s.longitude)
                        && Number.isFinite(lat) && Number.isFinite(lng)
                        && Math.abs(lat) <= 90 && Math.abs(lng) <= 180;
                });
            },
        },
        watch: {
            // summits arrive after the map is ready
            geo_summits() { this.$nextTick(this.fit); },
        },
        methods: {
            summit_title(s) {
                return (this.$i18n.locale === 'ka' && s.ka_title) ? s.ka_title : s.title;
            },
            // zoom to show every summit (one summit → a fixed close zoom)
            fit() {
                const map = this.$refs.map && this.$refs.map.leafletObject;
                if (!map || !this.geo_summits.length) return;
                const points = this.geo_summits.map(s => [Number(s.latitude), Number(s.longitude)]);
                if (points.length === 1) {
                    map.setView(points[0], 11);
                } else {
                    map.fitBounds(points, { padding: [40, 40], maxZoom: 11 });
                }
            },
        },
    };
</script>

<style scoped>
    .cg-summits-map__map {
        width: 100%;
        height: min(560px, 70vh);
        min-height: 300px;
        border-radius: var(--cg-r-lg, 8px);
        overflow: hidden;
        border: 1px solid var(--cg-line);
        z-index: 0; /* keep Leaflet panes under the navbar / modals */
    }
</style>
