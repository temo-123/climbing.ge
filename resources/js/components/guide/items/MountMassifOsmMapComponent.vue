<template>
    <!-- OpenStreetMap view of the massif: one summit pin (mapPins.js) per summit with coordinates.
         Loaded only when the card's Map tab shows it (Leaflet is big). -->
    <!-- LMap forces an inline height: 100% on itself, so the fixed height
         lives on this wrapper (a class on l-map is overridden → 0 px map) -->
    <map-frame ref="frame" class="cg-massif-osm" height="380px" :fit="bounds.length > 1 ? refit : null">
    <l-map
        :zoom="zoom"
        :center="center"
        :use-global-leaflet="false"
        :options="{ scrollWheelZoom: false }"
        @ready="fit"
    >
        <map-base-layers />
        <!-- the massif's camps / approaches (map_geometry.md) -->
        <map-features-layer :features="features" />
        <l-marker
            v-for="summit in summits"
            :key="summit.id"
            :lat-lng="[summit.latitude, summit.longitude]"
            :icon="summit_pin"
            @ready="m => m.setIcon(summit_pin)"
        >
            <l-tooltip :options="{ direction: 'top' }">{{ summit.title }}<template v-if="summit.height"> · {{ summit.height }} m</template></l-tooltip>
            <l-popup :options="{ maxWidth: 260, minWidth: 250 }">
                <map-summit-card :summit="summit" />
            </l-popup>
        </l-marker>
    </l-map>
    </map-frame>
</template>

<script>
    import { LMap, LMarker, LPopup, LTooltip } from '@vue-leaflet/vue-leaflet'
    import MapSummitCard from '../../global_components/maps/MapSummitCardComponent.vue'
    import MapFrame from '../../global_components/maps/MapFrameComponent.vue'
    import 'leaflet/dist/leaflet.css'
    import MapBaseLayers from '../../global_components/maps/MapBaseLayersComponent.vue'
    import MapFeaturesLayer from '../../global_components/maps/MapFeaturesLayerComponent.vue'
    import { all_coords } from '../../../services/guide/mapLinks'
    import { summit_icon } from '../../global_components/maps/mapPins'

    export default {
        name: 'MountMassifOsmMapComponent',
        components: { LMap, LMarker, LPopup, LTooltip, MapBaseLayers, MapFeaturesLayer, MapSummitCard, MapFrame },
        props: {
            // summits that have latitude + longitude
            summits: { type: Array, default: () => [] },
            // summit page url builder from the card
            // (kept for callers; the popup card builds the summit-site links itself)
            url: { type: Function, default: null },
            // massif map_features (API shape)
            features: { type: Array, default: () => [] },
        },
        computed: {
            summit_pin() { return summit_icon() },
            bounds() {
                return all_coords(this.features, this.summits.map(s => [s.latitude, s.longitude]));
            },
            center() {
                if (!this.summits.length) return this.bounds[0] || [42.3154, 43.3569];
                const lats = this.summits.map(s => s.latitude);
                const lngs = this.summits.map(s => s.longitude);
                return [(Math.min(...lats) + Math.max(...lats)) / 2, (Math.min(...lngs) + Math.max(...lngs)) / 2];
            },
            zoom() { return this.summits.length > 1 ? 10 : 12; },
        },
        methods: {
            // several summits: zoom so all of them fit
            fit(map) {
                this.leaflet = map;
                this.$refs.frame && this.$refs.frame.attach(map);
                this.refit(false);
            },
            refit(animate = true) {
                if (this.leaflet && this.bounds.length > 1) {
                    this.leaflet.fitBounds(this.bounds, { padding: [30, 30], maxZoom: 13, animate });
                }
            },
        },
    };
</script>

<style scoped>
.cg-massif-osm { border-radius: var(--cg-r-sm); }
@media (max-width: 575.98px) {
    .cg-massif-osm:not(.is-full) { height: 300px !important; }
}
</style>
