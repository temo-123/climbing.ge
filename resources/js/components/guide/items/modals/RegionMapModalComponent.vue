<template>
    <div class="region-map-modal-wrapper">
        <button class="btn btn-sm btn-map-open" @click="show = true">
            <i class="fa fa-map-marker"></i> {{ $t('guide.region.show_map') || 'Show Map' }}
        </button>

        <StackModal
            v-model="show"
            :title="region.name + ' — Map'"
            :size="'xxxl'"
            :save-button="false"
            @close="show = false"
        >
            <!-- OpenStreetMap first + spot cards of this region, Google tab = its embed (map_geometry.md);
                 the plain embed only when the map has nothing at all -->
            <climbingMap
                v-if="region.id && osm_count !== 0"
                :region="Number(region.id)"
                height="60vh"
                @loaded="osm_count = $event"
            />
            <div v-else class="region-map-content">
                <span v-html="region.map"></span>
            </div>
        </StackModal>
    </div>
</template>

<script>
    import { defineAsyncComponent } from 'vue'

    // Leaflet is big — loaded when the modal opens
    const climbingMap = defineAsyncComponent(() => import('../maps/ClimbingMapComponent.vue'))

    export default {
        name: 'RegionMapModalComponent',
        components: { climbingMap },
        props: {
            region: {
                type: Object,
                required: true
            }
        },
        data() {
            return {
                show: false,
                // pins of this region: null = loading, 0 = none (Google embed shown)
                osm_count: null,
            }
        },
        watch: {
            // a card opens the spot page — close the modal behind it
            '$route'() { this.show = false },
        }
    }
</script>

<style scoped>
    .region-map-modal-wrapper {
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

    .region-map-content {
        width: 100%;
    }

    /* fills the modal on any screen: 70% of the viewport height (not a fixed 600px) */
    .region-map-content :deep(iframe) {
        display: block;
        width: 100% !important;
        height: 70vh !important;
        min-height: 320px;
        aspect-ratio: auto;
        border: none;
    }
    .region-map-content :deep(img) {
        width: 100%;
        height: auto;
    }
</style>
