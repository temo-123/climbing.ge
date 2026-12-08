<template>
    <!-- Guest reviews on the tour page (published, from the review mail — TourTripService::public_reviews).
         Hidden while the tour has none. docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md#reviews -->
    <section v-if="data && data.count" class="tr-reviews" id="reviews">
        <h2 class="section-title">{{ $t('shop.tour.review.on_page_title') }}</h2>
        <div class="tr-sum">
            <div class="tr-avg">
                <strong>{{ data.average }}</strong>
                <span class="tr-stars" :aria-label="data.average + ' / 5'"><i v-for="n in 5" :key="n" class="fa" :class="n <= Math.round(data.average) ? 'fa-star' : 'fa-star-o'" aria-hidden="true"></i></span>
                <small>{{ $t('shop.tour.review.count', { n: data.count }) }}</small>
            </div>
            <div class="tr-bars">
                <div v-for="s in [5, 4, 3, 2, 1]" :key="s" class="tr-bar">
                    <span>{{ s }}★</span>
                    <div class="tr-bar__track"><div class="tr-bar__fill" :style="{ width: pct(s) + '%' }"></div></div>
                    <span>{{ data.stars[s] || 0 }}</span>
                </div>
            </div>
        </div>
        <div class="tr-list">
            <article v-for="r in shown" :key="r.id" class="tr-item">
                <div class="d-flex justify-content-between align-items-baseline">
                    <strong>{{ r.name }}</strong>
                    <small class="text-muted">{{ fmt(r.created_at) }}</small>
                </div>
                <span class="tr-stars tr-stars--sm"><i v-for="n in 5" :key="n" class="fa" :class="n <= r.rating ? 'fa-star' : 'fa-star-o'" aria-hidden="true"></i></span>
                <small v-if="r.guide_rating" class="text-muted ms-2">{{ $t('shop.tour.review.guide_short') }}: {{ r.guide_rating }}/5</small>
                <p v-if="r.text" class="mb-0 mt-1">{{ r.text }}</p>
            </article>
        </div>
        <button v-if="data.reviews.length > shown.length" type="button" class="btn btn-outline-primary btn-sm" @click="limit += 6">{{ $t('shop.tour.review.more') }}</button>
    </section>
</template>

<script>
export default {
    name: 'TourReviewsComponent',
    props: { tour_id: { type: [Number, String], required: true } },
    data() { return { data: null, limit: 6 } },
    computed: { shown() { return this.data ? this.data.reviews.slice(0, this.limit) : [] } },
    watch: { tour_id() { this.load() } },
    mounted() { this.load() },
    methods: {
        load() {
            this.data = null; this.limit = 6
            axios.get('/tour_guest/tour_reviews/' + this.tour_id).then(r => { this.data = r.data }).catch(() => {})
        },
        pct(s) { return this.data.count ? Math.round((this.data.stars[s] || 0) / this.data.count * 100) : 0 },
        fmt(v) {
            const d = new Date(String(v).replace(' ', 'T'))
            return isNaN(d.getTime()) ? '' : d.toLocaleDateString(this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB', { month: 'short', year: 'numeric' })
        },
    },
}
</script>

<style scoped>
    .tr-reviews { margin: 2rem 0; }
    .tr-sum { display: flex; flex-wrap: wrap; gap: 2rem; align-items: center; margin-bottom: 1.25rem; }
    .tr-avg { display: flex; flex-direction: column; align-items: center; min-width: 120px; }
    .tr-avg strong { font-size: 2.4rem; line-height: 1; }
    .tr-stars { color: #e0a100; letter-spacing: 2px; }
    .tr-stars--sm { font-size: .85rem; }
    .tr-bars { flex: 1; min-width: 220px; max-width: 380px; }
    .tr-bar { display: grid; grid-template-columns: 2.2rem 1fr 2rem; gap: .5rem; align-items: center; font-size: .85rem; }
    .tr-bar__track { height: .5rem; background: var(--cg-chalk-2); border-radius: 1rem; overflow: hidden; }
    .tr-bar__fill { height: 100%; background: #e0a100; }
    .tr-list { display: grid; gap: .75rem; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); margin-bottom: 1rem; }
    .tr-item { border: 1px solid var(--cg-line); border-radius: var(--cg-r-md, .5rem); padding: .8rem 1rem; background: var(--cg-surface, #fff); }
</style>
