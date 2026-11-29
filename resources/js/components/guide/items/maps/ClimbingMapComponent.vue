<template>
    <!-- Guidebook home "Climbing map of Georgia" (region = null) or one region's map
         (region "Show map" modal). OpenStreetMap first, Google tab = the same Google map.
         Home: the site's general map (sites.map = $globalSiteData.data.map), GET /api/map/site:
         outdoor / ice / indoor spots (article cards) + summits from the summits table (summit cards).
         Region: that region's map, GET /api/map/regions.
         The OSM map shows that map's imported geometry plus every article pin; each article's
         card (photo, title, Open) opens in its pin's popup, on the map itself.
         docs/FUNCTIONS_DOCS/guide/climbing_map.md, map_geometry.md -->
    <map-tabs v-if="loaded && (features.length || has_embed)" class="cg-cmap" :embed="embed" :has_osm="features.length > 0" first="osm">
        <template #osm>
            <osm-features-map :features="features" :height="height" :max_zoom="13">
                <!-- legend: the pin signs on this map (same as the app's) -->
                <ul v-if="legend.length > 1" class="cg-cmap__legend">
                    <li v-for="c in legend" :key="c"><span class="cg-cmap__sign" :style="{ background: signs[c].color }" v-html="sign_html(c)"></span>{{ $t('global.map.signs.' + c) }}</li>
                </ul>
            </osm-features-map>
        </template>
    </map-tabs>
</template>

<script>
    import MapTabs from '../../../global_components/maps/MapTabsComponent.vue'
    import OsmFeaturesMap from '../../../global_components/maps/OsmFeaturesMapComponent.vue'
    import { SIGNS, map_sign, sign_html, distance_m } from '../../../../services/guide/mapLinks'

    // an article pin this close to an unlinked Google pin is that pin (same crag)
    const SAME_SPOT_M = 300
    // …if it's a climbing pin: a camp / parking / shop next to the crag stays itself
    const SAME_SPOT_TYPES = ['crag', 'sector', 'other', null]

    export default {
        name: 'ClimbingMapComponent',
        components: { MapTabs, OsmFeaturesMap },
        props: {
            // region id: only that region (modal); null = the site's general map (home)
            region: { type: Number, default: null },
            // CSS height of the map
            height: { type: String, default: 'min(560px, 72vh)' },
        },
        emits: ['loaded'],
        data() {
            return {
                loaded: false,
                // API feature shape (map_geometry.md); article pins are added as point features with a link
                features: [],
                embed: '',
                signs: SIGNS,
            }
        },
        computed: {
            has_embed() { return /<(iframe|img)\b/i.test(String(this.embed || '')) },
            legend() {
                const used = new Set(this.features.filter(f => f.kind === 'point').map(map_sign))
                return Object.keys(SIGNS).filter(c => used.has(c))
            },
        },
        mounted() {
            this.load()
        },
        methods: {
            sign_html,
            load() {
                const lang = localStorage.getItem('lang') || 'en'
                const req = this.region === null ? axios.get('/map/site/' + lang) : axios.get('/map/regions/' + lang)
                req.then(response => {
                    const d = response.data || {}
                    if (this.region === null) {
                        this.embed = d.map || ''
                        this.features = this.add_summits(this.merge(d.map_features || [], d.articles || []), d.summits || [])
                    } else {
                        const r = (d.regions || []).find(x => x.id === this.region) || {}
                        this.embed = r.map || ''
                        this.features = this.merge(r.map_features || [], (d.articles || []).filter(a => a.region_id === this.region))
                    }
                })
                .catch(() => {})
                .finally(() => {
                    this.loaded = true
                    this.$emit('loaded', this.features.length + (this.has_embed ? 1 : 0))
                })
            },
            /**
             * The map's own features + one pin per article. An article already linked by a
             * pin isn't added twice; an unlinked climbing pin within SAME_SPOT_M of an article
             * becomes that article's pin (gets its card).
             */
            /**
             * Summits (home map) only from the summits table, as point features with `summit`
             * (summit card + summit pin). The API already leaves out the Google map's summit pins.
             */
            add_summits(features, summits) {
                const here = s => [s.latitude, s.longitude]
                const out = features.filter(f => f.type !== 'summit' && !(f.link && f.link.category === 'mount_route'))
                summits.forEach(s => out.push({
                    id: 's' + s.id, kind: 'point', type: 'summit', title: s.ka_title || s.title,
                    note: '', coords: [here(s)], color: null, link: null, summit: s,
                }))
                return out
            },
            merge(features, articles) {
                const out = features.map(f => ({ ...f }))
                const key = a => a.category + '/' + a.url_title
                const linked = new Set(out.filter(f => f.link).map(f => key(f.link)))

                articles.forEach(a => {
                    if (linked.has(key(a))) return
                    const here = [a.latitude, a.longitude]
                    const card = { category: a.category, url_title: a.url_title, title: a.title, image: a.image, image_url: a.image_url, updated_at: a.updated_at }
                    const near = out.find(f => f.kind === 'point' && !f.link && SAME_SPOT_TYPES.includes(f.type || null) && distance_m(f.coords[0], here) <= SAME_SPOT_M)
                    if (near) {
                        near.link = card
                    } else {
                        out.push({ id: 'a' + a.id, kind: 'point', type: 'crag', title: a.title, note: '', coords: [here], color: null, link: card })
                    }
                    linked.add(key(a))
                })
                return out
            },
        },
    }
</script>

<style scoped>
.cg-cmap__legend {
    position: absolute;
    left: 10px;
    bottom: 22px;
    z-index: 500;
    margin: 0;
    padding: 6px 10px;
    list-style: none;
    background: rgba(255, 255, 255, .94);
    border-radius: var(--cg-r-sm);
    box-shadow: var(--cg-shadow-sm);
    font-size: .78rem;
    color: var(--cg-ink);
}
.cg-cmap__legend li { display: flex; align-items: center; gap: 6px; line-height: 1.7; }
.cg-cmap__sign {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    color: #fff;
    font-size: 10px;
    line-height: 1;
    flex-shrink: 0;
}
/* the sign's glyph (v-html, so :deep) */
.cg-cmap__sign :deep(svg) { width: 12px; height: 12px; }
.cg-cmap__sign :deep(b) { font-weight: 800; font-size: 11px; }
</style>
