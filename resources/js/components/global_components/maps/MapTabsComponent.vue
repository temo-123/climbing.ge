<template>
    <!-- Google Map / OpenStreetMap switch (same rule as the app):
         `first` = the tab that opens first; with only one of the two, no switch.
         The OSM content is the #osm slot, rendered only while its tab is open.
         docs/FUNCTIONS_DOCS/guide/map_geometry.md -->
    <div class="cg-maptabs">
        <div v-if="has_google && has_osm" class="cg-maptabs__switch" role="group" :aria-label="$t('global.map.osm')">
            <button type="button" class="cg-maptabs__btn" :class="{ 'is-active': shown === 'osm' }" :aria-pressed="shown === 'osm' ? 'true' : 'false'" @click="tab = 'osm'">
                <i class="fa fa-map-o" aria-hidden="true"></i> {{ $t('global.map.osm') }}
            </button>
            <button type="button" class="cg-maptabs__btn" :class="{ 'is-active': shown === 'google' }" :aria-pressed="shown === 'google' ? 'true' : 'false'" @click="tab = 'google'">
                <i class="fa fa-map" aria-hidden="true"></i> {{ $t('global.map.google') }}
            </button>
        </div>

        <slot v-if="shown === 'osm'" name="osm"></slot>
        <slot v-else-if="shown === 'google'" name="google">
            <div class="cg-maptabs__embed" v-html="embed"></div>
        </slot>
    </div>
</template>

<script>
    export default {
        name: 'MapTabsComponent',
        props: {
            // the Google <iframe> embed (the record's `map`)
            embed: { type: String, default: '' },
            // there is our own geometry to show on OpenStreetMap
            has_osm: { type: Boolean, default: false },
            first: { type: String, default: 'osm' },
            // a #google slot replaces the embed (home map: region chips)
            google_slot: { type: Boolean, default: false },
        },
        data() {
            return { tab: null }
        },
        computed: {
            has_google() { return this.google_slot || /<(iframe|img)\b/i.test(String(this.embed || '')) },
            shown() {
                const want = this.tab || this.first
                if (want === 'osm' && this.has_osm) return 'osm'
                if (want === 'google' && this.has_google) return 'google'
                return this.has_osm ? 'osm' : (this.has_google ? 'google' : null)
            },
        },
    }
</script>

<style scoped>
.cg-maptabs__switch {
    display: inline-flex;
    gap: 4px;
    padding: 4px;
    margin-bottom: 10px;
    border-radius: 2rem;
    background: var(--cg-chalk);
}
.cg-maptabs__btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: .35rem .9rem;
    border: 0;
    border-radius: 2rem;
    background: transparent;
    color: var(--cg-stone);
    font-size: .85rem;
    font-weight: 700;
}
.cg-maptabs__btn:hover { color: var(--cg-ink); }
.cg-maptabs__btn.is-active { background: var(--cg-surface); color: var(--cg-accent); box-shadow: var(--cg-shadow-sm); }
.cg-maptabs__embed :deep(iframe) { display: block; width: 100% !important; border: 0; border-radius: var(--cg-r-lg); }
</style>
