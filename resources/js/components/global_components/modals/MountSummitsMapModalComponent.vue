<template>
    <div class="mount-map-modal-wrapper">
        <button class="btn btn-sm btn-map-open" @click="openModal">
            <i class="fa fa-map-marker"></i> {{ $t('guide.region.show_map') || 'Show Map' }}
        </button>

        <StackModal
            v-model="show"
            :title="title + ' — Map'"
            :size="'xxxl'"
            :save-button="false"
            @close="show = false"
        >
            <div class="mount-map-tabs" v-if="map && hasOsmData">
                <div class="btn-group" role="group" :aria-label="$t('global.ui.map_source')">
                    <button
                        type="button"
                        class="btn btn-sm"
                        :class="{'btn-success': activeTab === 'google', 'btn-secondary': activeTab !== 'google'}"
                        @click="activeTab = 'google'"
                    >
                        <i class="fa fa-map"></i> {{ $t('global.ui.google_map') }}
                    </button>
                    <button
                        type="button"
                        class="btn btn-sm"
                        :class="{'btn-success': activeTab === 'osm', 'btn-secondary': activeTab !== 'osm'}"
                        @click="activeTab = 'osm'"
                    >
                        <i class="fa fa-map-o"></i> OpenStreetMap
                    </button>
                </div>
            </div>

            <div class="mount-map-content" v-if="map && (!hasOsmData || activeTab === 'google')">
                <span v-html="map"></span>
            </div>

            <div class="mount-map-osm" v-if="hasOsmData && (!map || activeTab === 'osm')">
                <map-frame ref="frame" height="min(500px, 65vh)" :fit="bounds.length > 1 ? refit : null">
                <l-map
                    style="width: 100%; height: 100%;"
                    :zoom="mapZoom"
                    :center="mapCenter"
                    :use-global-leaflet="false"
                    @ready="fit"
                >
                    <map-base-layers />
                    <!-- the massif's own features: camps, approaches… (map_geometry.md) -->
                    <map-features-layer :features="features" />
                    <l-marker
                        v-for="summit in geoSummits"
                        :key="summit.id"
                        :lat-lng="[summit.latitude, summit.longitude]"
                        :icon="summit_pin"
                        @ready="m => m.setIcon(summit_pin)"
                    >
                        <l-tooltip :options="{ direction: 'top' }">{{ summit.title }}<template v-if="summit.height"> · {{ summit.height }} m</template></l-tooltip>
                        <l-popup :options="{ maxWidth: 260, minWidth: 250 }">
                            <map-summit-card :summit="summit" :subtitle="title || null" />
                        </l-popup>
                    </l-marker>
                </l-map>
                </map-frame>
            </div>

            <div class="mount-map-summits">
                <h4>{{ $t('summit.title.summit_list') }}</h4>

                <div v-if="loading" class="text-center py-3">
                    <i class="fa fa-spinner fa-spin"></i>
                </div>

                <ul v-else-if="summits.length > 0" class="mount-map-summits-list">
                    <li v-for="summit in summits" :key="summit.id">
                        <router-link v-if="on_summit_site" :to="'/summit/' + summit.url_title">{{ summit.title }}</router-link>
                        <a v-else :href="summit_href(summit)" target="_blank" rel="noopener">{{ summit.title }}</a>
                        <span v-if="summit.height" class="mount-map-summit-height"> — {{ summit.height }}m</span>
                    </li>
                </ul>

                <p v-else class="text-muted">{{ $t('summit.no_summits') }}</p>
            </div>
        </StackModal>
    </div>
</template>

<script>
    import { LMap, LMarker, LPopup, LTooltip } from '@vue-leaflet/vue-leaflet'
    import 'leaflet/dist/leaflet.css'
    import MapBaseLayers from '../maps/MapBaseLayersComponent.vue'
    import MapFeaturesLayer from '../maps/MapFeaturesLayerComponent.vue'
    import { all_coords } from '../../../services/guide/mapLinks'
    import MapSummitCard from '../maps/MapSummitCardComponent.vue'
    import MapFrame from '../maps/MapFrameComponent.vue'
    import { summit_icon } from '../maps/mapPins'

    const GEORGIA_CENTER = [42.3154, 43.3569]
    const SUMMIT_BASE = (process.env.MIX_APP_SSH || 'http://') + (process.env.MIX_SUMMIT_URL || '')

    export default {
        name: 'MountSummitsMapModalComponent',
        components: { LMap, LMarker, LPopup, LTooltip, MapSummitCard, MapBaseLayers, MapFeaturesLayer, MapFrame },
        props: {
            mountId: {
                type: [String, Number],
                required: true
            },
            title: {
                type: String,
                default: ''
            },
            map: {
                type: String,
                default: ''
            }
        },
        data() {
            return {
                show: false,
                loading: false,
                loaded: false,
                summits: [],
                // massif map_features (GET /api/map/record/mount/{id}/{lang})
                features: [],
                // overview of several summits → OpenStreetMap first (same rule as the app)
                activeTab: 'osm'
            }
        },
        computed: {
            summit_pin() { return summit_icon() },
            geoSummits() {
                return this.summits.filter(s => s.latitude != null && s.longitude != null)
            },
            hasOsmData() {
                return this.geoSummits.length > 0 || this.features.length > 0
            },
            bounds() {
                return all_coords(this.features, this.geoSummits.map(s => [s.latitude, s.longitude]))
            },
            mapCenter() {
                if (this.geoSummits.length === 0) return GEORGIA_CENTER
                const lats = this.geoSummits.map(s => s.latitude)
                const lngs = this.geoSummits.map(s => s.longitude)
                return [
                    (Math.min(...lats) + Math.max(...lats)) / 2,
                    (Math.min(...lngs) + Math.max(...lngs)) / 2,
                ]
            },
            // the summit pages live on the summit subdomain; elsewhere (guide
            // massif card, mountaineering list) a router-link would 404
            on_summit_site() {
                return window.location.hostname == process.env.MIX_SUMMIT_URL
            },
            mapZoom() {
                return this.geoSummits.length > 0 ? 10 : 7
            }
        },
        methods: {
            summit_href(summit) {
                return SUMMIT_BASE + '/summit/' + summit.url_title
            },
            openModal() {
                this.show = true
                if (!this.loaded) {
                    this.get_summits()
                }
            },
            fit(map) {
                this.leaflet = map
                this.$refs.frame && this.$refs.frame.attach(map)
                setTimeout(() => { map.invalidateSize(); this.refit(false) }, 300)
            },
            refit(animate = true) {
                const map = this.leaflet
                if (!map) return
                if (this.bounds.length > 1) map.fitBounds(this.bounds, { padding: [30, 30], maxZoom: 13, animate })
                else if (this.bounds.length === 1) map.setView(this.bounds[0], 12, { animate })
            },
            get_summits() {
                axios.get('map/record/mount/' + this.mountId + '/' + (localStorage.getItem('lang') || 'en'))
                    .then(response => { this.features = response.data.map_features || [] })
                    .catch(() => {})
                this.loading = true
                axios.get('summit/list_filtered/' + this.mountId)
                    .then(response => { this.summits = response.data })
                    .catch(() => {})
                    .finally(() => {
                        this.loading = false
                        this.loaded = true
                    })
            }
        }
    }
</script>

<style scoped>
    .mount-map-modal-wrapper {
        display: inline-block;
    }

    .btn-map-open {
        background-color: var(--cg-accent);
        color: #fff;
        border: none;
        border-radius: 4px;
        padding: 4px 10px;
        font-size: 0.8rem;
        cursor: pointer;
        white-space: nowrap;
        transition: background 0.2s ease;
    }

    .btn-map-open:hover {
        background-color: var(--cg-accent);
        color: #fff;
    }

    .btn-map-open .fa {
        margin-right: 4px;
    }

    .mount-map-tabs {
        margin-bottom: 1rem;
    }

    .mount-map-tabs .btn-group {
        display: flex;
    }

    .mount-map-tabs .btn-success {
        background-color: #28a745;
        border-color: #28a745;
        color: #fff;
    }

    .mount-map-tabs .btn-secondary {
        background-color: var(--cg-stone);
        border-color: var(--cg-stone);
        color: #fff;
    }

    .mount-map-content {
        width: 100%;
    }

    /* fills the modal on any screen: 70% of the viewport height (not a fixed 600px) */
    .mount-map-content :deep(iframe) {
        display: block;
        width: 100% !important;
        height: 70vh !important;
        min-height: 320px;
        aspect-ratio: auto;
        border: none;
    }
    .mount-map-content :deep(img) {
        width: 100%;
        height: auto;
    }

    .mount-map-summits {
        margin-top: 1.5rem;
    }

    .mount-map-summits-list {
        list-style: none;
        padding: 0;
        margin: 0;
    }

    .mount-map-summits-list li {
        padding: 8px 0;
        border-bottom: 1px solid var(--cg-line);
    }

    .mount-map-summit-height {
        color: var(--cg-muted);
        font-size: 0.85rem;
    }
</style>
