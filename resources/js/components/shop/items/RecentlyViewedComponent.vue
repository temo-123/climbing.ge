<template>
    <!-- Products this browser viewed recently (services/shop/recentlyViewed.js), minus the
         current one; published only (get_products_by_ids). Hidden when empty. -->
    <div v-if="products.length" class="rv-section">
        <div class="rv-head">
            <h2>{{ $t('shop.recently_viewed.title') }}</h2>
            <button type="button" class="btn btn-link btn-sm" @click="clear">{{ $t('shop.recently_viewed.clear') }}</button>
        </div>
        <div class="rv-grid">
            <analogProduct v-for="p in products" :key="p.global_product.id" :product="p" />
        </div>
    </div>
</template>

<script>
import analogProduct from './cards/AnalogProductCardComponent.vue'
import { recently_viewed, forget_viewed } from '../../../services/shop/recentlyViewed.js'

export default {
    name: 'RecentlyViewedComponent',
    components: { analogProduct },
    props: { exclude_id: { type: [Number, String], default: null } },
    data() { return { products: [] } },
    watch: { exclude_id() { this.load() } },
    mounted() { this.load() },
    methods: {
        load() {
            const ids = recently_viewed().filter(id => String(id) !== String(this.exclude_id)).slice(0, 8)
            if (!ids.length) { this.products = []; return }
            axios.get('/get_product/get_products_by_ids', { params: { ids: ids.join(','), lang: localStorage.getItem('lang') || 'en' } })
                .then(r => {
                    const list = Array.isArray(r.data) ? r.data : []
                    // keep the "newest first" order of the ids
                    this.products = ids.map(id => list.find(p => p.global_product && Number(p.global_product.id) === id)).filter(Boolean)
                })
                .catch(() => { this.products = [] })
        },
        clear() { forget_viewed(); this.products = [] },
    },
}
</script>

<style scoped>
    .rv-section { padding: 24px 0 8px; }
    .rv-head { display: flex; align-items: baseline; justify-content: space-between; margin-bottom: 16px; }
    .rv-head h2 { font-size: 1.3em; font-weight: 700; color: var(--cg-ink-2); margin: 0; }
    .rv-grid { display: grid; gap: 16px; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); }
</style>
