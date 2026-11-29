<template>
    <!-- card inside a map pin popup: photo with a category badge, title, short note,
         a big "Open" button and Directions. Used by every OpenStreetMap (map_geometry.md). -->
    <div class="cg-mpop" :class="{ 'has-img': !!image }">
        <component :is="link_tag" v-bind="link_props" class="cg-mpop__img" :class="{ 'cg-wm': image }" :tabindex="link ? null : -1">
            <site-img v-if="image" :src="image" :alt="title || ''" />
            <span v-else class="cg-mpop__placeholder" :style="{ background: badge_color || null }">
                <i class="fa" :class="icon" aria-hidden="true"></i>
            </span>
            <span v-if="badge" class="cg-mpop__badge">
                <span class="cg-mpop__dot" :style="{ background: badge_color || null }"></span>{{ badge }}
            </span>
        </component>

        <div class="cg-mpop__body">
            <strong v-if="title" class="cg-mpop__title">{{ title }}</strong>
            <span v-if="subtitle" class="cg-mpop__sub">{{ subtitle }}</span>
            <p v-if="note" class="cg-mpop__note">{{ note }}</p>

            <div class="cg-mpop__actions">
                <component v-if="link" :is="link_tag" v-bind="link_props" class="cg-mpop__open">
                    {{ open_label || $t('global.map.open') }} <i class="fa fa-arrow-right" aria-hidden="true"></i>
                </component>
                <a v-if="lat != null" class="cg-mpop__dir" :class="{ 'is-wide': !link }" :href="directions" target="_blank" rel="noopener" :title="$t('global.map.directions')">
                    <i class="fa fa-location-arrow" aria-hidden="true"></i><span v-if="!link"> {{ $t('global.map.directions') }}</span>
                </a>
            </div>
            <slot></slot>
        </div>
    </div>
</template>

<script>
    import { directions_url } from '../../../services/guide/mapLinks'

    export default {
        name: 'MapPopupCardComponent',
        props: {
            title: { type: String, default: null },
            image: { type: String, default: null },
            // small label on the photo (category / type) + its colour
            badge: { type: String, default: null },
            badge_color: { type: String, default: null },
            subtitle: { type: String, default: null },
            note: { type: String, default: null },
            lat: { type: Number, default: null },
            lng: { type: Number, default: null },
            // { to } or { href } — see mapLinks.guide_link()
            link: { type: Object, default: null },
            open_label: { type: String, default: null },
            // icon on the photo-less placeholder
            icon: { type: String, default: 'fa-map-marker' },
        },
        computed: {
            directions() { return directions_url(this.lat, this.lng) },
            link_tag() { return this.link ? (this.link.to ? 'router-link' : 'a') : 'div' },
            link_props() {
                if (!this.link) return {}
                return this.link.to ? { to: this.link.to } : { href: this.link.href }
            },
        },
    }
</script>

<style scoped>
.cg-mpop { width: 250px; margin: -14px -20px -14px -20px; overflow: hidden; border-radius: 12px; background: var(--cg-surface); }
.cg-mpop__img { position: relative; display: block; aspect-ratio: 16 / 9; background: var(--cg-chalk); overflow: hidden; }
.cg-mpop__img :deep(img) { width: 100%; height: 100%; object-fit: cover; transition: transform .35s var(--cg-ease); }
a.cg-mpop__img:hover :deep(img) { transform: scale(1.05); }
.cg-mpop__placeholder { display: flex; align-items: center; justify-content: center; width: 100%; height: 100%; background: var(--cg-accent); color: rgba(255, 255, 255, .9); font-size: 2.2rem; }
.cg-mpop__badge {
    position: absolute; left: 8px; top: 8px;
    display: inline-flex; align-items: center; gap: 5px;
    padding: 2px 8px; border-radius: 2rem;
    background: rgba(255, 255, 255, .94); color: var(--cg-ink);
    font-size: .7rem; font-weight: 700; letter-spacing: .02em;
    box-shadow: 0 2px 6px rgba(0, 0, 0, .18);
}
.cg-mpop__dot { width: 8px; height: 8px; border-radius: 50%; background: var(--cg-accent); }
.cg-mpop__body { display: flex; flex-direction: column; gap: 3px; padding: 10px 12px 12px; }
.cg-mpop__title { font-family: var(--cg-font-display); font-size: 1rem; line-height: 1.25; color: var(--cg-ink); }
.cg-mpop__sub { font-size: .8rem; color: var(--cg-stone); }
.cg-mpop__note { margin: 2px 0 0; font-size: .8rem; color: var(--cg-stone); white-space: pre-line; max-height: 5.4em; overflow: auto; }
.cg-mpop__actions { display: flex; gap: 6px; margin-top: 8px; }
.cg-mpop__open {
    flex: 1; display: inline-flex; align-items: center; justify-content: center; gap: 6px;
    padding: .45rem .8rem; border-radius: 2rem;
    background: var(--cg-accent); color: var(--cg-accent-contrast) !important;
    font-size: .82rem; font-weight: 800; text-decoration: none;
    transition: background .2s var(--cg-ease);
}
.cg-mpop__open:hover { background: var(--cg-accent-dark); }
.cg-mpop__dir {
    display: inline-flex; align-items: center; justify-content: center; gap: 6px;
    min-width: 36px; padding: .45rem .7rem; border-radius: 2rem;
    border: 1px solid var(--cg-line); color: var(--cg-ink) !important;
    font-size: .82rem; font-weight: 700; text-decoration: none;
}
.cg-mpop__dir.is-wide { flex: 1; }
.cg-mpop__dir:hover { border-color: var(--cg-accent); color: var(--cg-accent) !important; }
</style>

<style>
/* Leaflet popup chrome around the card: rounder, no inner padding (the card has its own) */
.leaflet-popup-content-wrapper:has(.cg-mpop) { padding: 0; border-radius: 12px; overflow: hidden; box-shadow: 0 12px 30px -8px rgba(21, 33, 43, .45); }
.leaflet-popup-content:has(.cg-mpop) { margin: 14px 20px; }
.leaflet-popup:has(.cg-mpop.has-img) .leaflet-popup-close-button { z-index: 2; color: #fff; text-shadow: 0 1px 4px rgba(0, 0, 0, .7); font-size: 22px; }
</style>
