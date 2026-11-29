<template>
    <!-- All summits on one OpenStreetMap map (Leaflet): a summit pin (mapPins.js) per summit
         with coordinates, popup = the summit card. The view fits every marker.
         Used by the summit home page (bottom) and the /summits/map page. -->
    <div class="cg-summits-map">
        <p v-if="show_count" class="text-muted mb-2 small">
            {{ geo_summits.length }} {{ $t('summit.map.summits_on_map') }}
        </p>

        <!-- gestures, full screen, my location, show all: MapFrameComponent -->
        <map-frame ref="frame" height="min(560px, 70vh)" :fit="geo_summits.length > 1 ? fit : null">
            <l-map
                ref="map"
                :zoom="7"
                :center="GEORGIA_CENTER"
                :use-global-leaflet="false"
                :options="{ scrollWheelZoom: false }"
                @ready="on_ready"
            >
                <map-base-layers />

                <l-marker
                    v-for="summit in geo_summits"
                    :key="summit.id"
                    :lat-lng="[Number(summit.latitude), Number(summit.longitude)]"
                    :icon="summit_pin"
                    @ready="m => m.setIcon(summit_pin)"
                >
                    <l-tooltip>{{ summit_title(summit) }}<template v-if="summit.height"> · {{ summit.height }} m</template></l-tooltip>
                    <l-popup :options="{ maxWidth: 260, minWidth: 250 }">
                        <map-summit-card :summit="summit" />
                    </l-popup>
                </l-marker>
            </l-map>
        </map-frame>
    </div>
</template>

<script>
    import MapSummitCard from '../../global_components/maps/MapSummitCardComponent.vue'
    import MapFrame from '../../global_components/maps/MapFrameComponent.vue'
    import MapBaseLayers from '../../global_components/maps/MapBaseLayersComponent.vue'
    import { LMap, LMarker, LPopup, LTooltip } from '@vue-leaflet/vue-leaflet'
    import 'leaflet/dist/leaflet.css'
    import { summit_icon } from '../../global_components/maps/mapPins'

    const GEORGIA_CENTER = [42.3154, 43.3569]

    export default {
        name: 'SummitsMap',
        components: { MapSummitCard, MapBaseLayers, MapFrame, LMap, LMarker, LPopup, LTooltip },
        props: {
            summits: { type: Array, default: () => [] },
            show_count: { type: Boolean, default: true },
        },
        data() {
            return { GEORGIA_CENTER, ready: false };
        },
        computed: {
            summit_pin() { return summit_icon() },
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
            on_ready(map) {
                this.$refs.frame && this.$refs.frame.attach(map);
                this.fit();
            },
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
    .cg-summits-map :deep(.cg-mapframe) {
        min-height: 300px;
        border: 1px solid var(--cg-line);
    }
</style>
