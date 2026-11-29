<template>
    <!-- summit in a map popup: photo (or a mountain placeholder) with the height badge,
         title, Summit page + Directions, Log ascent. Summit links are router links on the
         summit subdomain and absolute links elsewhere (guidebook massif maps). -->
    <map-popup-card
        :title="title"
        :image="summit.image ? '/public/images/summit_img/' + summit.image : null"
        :badge="summit.height ? '▲ ' + $t('global.map.height', { h: summit.height }) : null"
        badge_color="#15212b"
        :subtitle="subtitle"
        :lat="lat"
        :lng="lng"
        :link="page"
        :open_label="$t('global.map.summit_open')"
        icon="fa-area-chart"
    >
        <component v-if="ascent" :is="ascent.to ? 'router-link' : 'a'" v-bind="ascent.to ? { to: ascent.to } : { href: ascent.href }" class="cg-msum__ascent">
            <i class="fa fa-flag-checkered" aria-hidden="true"></i> {{ $t('global.map.summit_ascent') }}
        </component>
    </map-popup-card>
</template>

<script>
    import MapPopupCard from './MapPopupCardComponent.vue'
    import { summit_link } from '../../../services/guide/mapLinks'

    export default {
        name: 'MapSummitCardComponent',
        components: { MapPopupCard },
        props: {
            // { id, title, ka_title?, url_title, height, latitude, longitude, image? }
            summit: { type: Object, required: true },
            // e.g. the massif name
            subtitle: { type: String, default: null },
        },
        computed: {
            title() {
                return (this.$locale_param() === 'ka' && this.summit.ka_title) ? this.summit.ka_title : this.summit.title
            },
            lat() { return this.summit.latitude != null ? Number(this.summit.latitude) : null },
            lng() { return this.summit.longitude != null ? Number(this.summit.longitude) : null },
            page() { return this.summit.url_title ? summit_link('/summit/' + this.summit.url_title) : null },
            ascent() { return this.summit.id ? summit_link('/make_ascent/' + this.summit.id) : null },
        },
    }
</script>

<style scoped>
.cg-msum__ascent {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    margin-top: 6px;
    padding: .35rem .8rem;
    border-radius: 2rem;
    background: var(--cg-chalk);
    color: var(--cg-ink) !important;
    font-size: .8rem;
    font-weight: 700;
    text-decoration: none;
}
.cg-msum__ascent:hover { background: var(--cg-accent-soft); color: var(--cg-accent-dark) !important; }
</style>
