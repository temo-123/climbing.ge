<template>
    <div class="region-list-header">
        <div class="region-header-top">
            <h2>{{ title }}</h2>
            <!-- region with a map → the shared "Show map" button + modal (outdoor and indoor lists) -->
            <slot name="map-button">
                <RegionMapModal v-if="has_map" :region="region" />
            </slot>
        </div>
        <p v-if="description" class="region-header-desc" v-html="description"></p>
    </div>
</template>

<script>
    import RegionMapModal from './modals/RegionMapModalComponent.vue'

    export default {
        name: 'RegionListHeaderComponent',
        components: { RegionMapModal },
        props: {
            // { name, map } — shows the map button when it has an embed
            region: {
                type: Object,
                default: null
            },
            title: {
                type: String,
                required: true
            },
            description: {
                type: String,
                default: ''
            }
        },
        computed: {
            // embeds are tag-only (<iframe>) — don't use a "has text" check here
            has_map() {
                return !!(this.region && this.region.map && /<(iframe|img)\b/i.test(this.region.map))
            }
        }
    }
</script>

<style scoped>
.region-list-header {
    background: #efeff0;
    border-left: 3px solid var(--cg-accent);
    border-top: 2px solid var(--cg-accent);
    margin-bottom: 1.2rem;
    margin-top: 1.5rem;
    padding: .875rem 1rem;
    border-radius: 20px 0 0 0;
}

.region-header-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
}

.region-list-header h2 {
  margin: 0;
  text-align: left;
}
</style>
