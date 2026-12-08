<template>
    <!-- /tour_review/:reservation_id/:token — from the "how was your trip?" mail. One review
         per reservation (trip + guide stars, text), editable; shown on the tour page.
         docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md#reviews -->
    <div class="container trv-page">
        <section class="cg-page-head cg-page-head--list cg-art-carabiners">
            <span class="cg-page-head__icon"><i class="fa fa-star" aria-hidden="true"></i></span>
            <div class="cg-page-head__text">
                <h1>{{ $t('shop.tour.review.title') }}</h1>
                <div v-if="d" class="cg-page-head__lead">{{ d.tour }}</div>
            </div>
        </section>

        <div v-if="state === 'loading'" class="text-center py-5"><span class="spinner-border text-primary" role="status"></span></div>

        <div v-else-if="state === 'invalid'" class="cg-panel trv-msg">
            <i class="fa fa-chain-broken" aria-hidden="true"></i>
            <h2>{{ $t('shop.tour.verification.invalid_title') }}</h2>
            <p class="mb-0">{{ $t('shop.tour.verification.invalid_text') }}</p>
        </div>

        <div v-else-if="!d.can_review" class="cg-panel trv-msg">
            <i class="fa fa-calendar" aria-hidden="true"></i>
            <h2>{{ $t('shop.tour.review.not_yet_title') }}</h2>
            <p class="mb-0">{{ $t('shop.tour.review.not_yet_text') }}</p>
        </div>

        <div v-else class="cg-panel trv-form">
            <div v-if="saved" class="alert alert-success"><i class="fa fa-check me-1" aria-hidden="true"></i>{{ $t('shop.tour.review.thanks') }}</div>
            <p class="trv-hi">{{ $t('shop.tour.review.hi', { name: d.name || '' }) }}</p>

            <star-input v-model="form.rating" :label="$t('shop.tour.review.trip')" :invalid="!!errors.rating" />
            <div v-if="d.guide" class="mt-3">
                <star-input v-model="form.guide_rating" size="sm" :label="$t('shop.tour.review.guide', { name: d.guide })" />
            </div>

            <label class="form-label mt-3" for="trv_text">{{ $t('shop.tour.review.text') }}</label>
            <textarea id="trv_text" v-model="form.text" rows="5" maxlength="3000" class="form-control" :placeholder="$t('shop.tour.review.text_ph')"></textarea>

            <label class="form-label mt-3" for="trv_name">{{ $t('shop.tour.review.name') }}</label>
            <input id="trv_name" v-model="form.name" type="text" maxlength="120" class="form-control">
            <div class="form-text">{{ $t('shop.tour.review.name_hint') }}</div>

            <div v-if="error" class="alert alert-danger mt-3 mb-0">{{ error }}</div>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <button type="button" class="btn btn-primary" :disabled="sending" @click="save">
                    <span v-if="sending" class="spinner-border spinner-border-sm me-1"></span>{{ d.review ? $t('shop.tour.review.update') : $t('shop.tour.review.send') }}
                </button>
                <a v-if="d.tour_url" :href="d.tour_url" class="btn btn-outline-primary">{{ $t('shop.tour.review.back_to_tour') }}</a>
            </div>
        </div>
    </div>
</template>

<script>
import StarInput from '../../items/StarInputComponent.vue'

export default {
    name: 'TourReviewPage',
    components: { 'star-input': StarInput },
    data() {
        return { state: 'loading', d: null, form: { rating: 0, guide_rating: 0, text: '', name: '' }, errors: {}, error: '', sending: false, saved: false }
    },
    computed: {
        id() { return this.$route.params.reservation_id },
        token() { return this.$route.params.token },
    },
    mounted() {
        axios.get('/tour_guest/review/' + this.id, { params: { token: this.token } })
            .then(r => {
                this.d = r.data
                const v = r.data.review
                this.form = v
                    ? { rating: Number(v.rating) || 0, guide_rating: Number(v.guide_rating) || 0, text: v.text || '', name: v.name || '' }
                    : { rating: 0, guide_rating: 0, text: '', name: r.data.name || '' }
                this.state = 'ready'
            })
            .catch(() => { this.state = 'invalid' })
    },
    methods: {
        save() {
            this.errors = {}; this.error = ''
            if (!this.form.rating) { this.errors = { rating: true }; this.error = this.$t('shop.tour.review.pick_stars'); return }
            this.sending = true
            axios.post('/tour_guest/review/' + this.id, { token: this.token, ...this.form, guide_rating: this.form.guide_rating || null })
                .then(r => { this.d.review = r.data.review; this.saved = true; window.scrollTo({ top: 0, behavior: 'smooth' }) })
                .catch(e => { this.error = (e.response && e.response.data && e.response.data.message) || this.$t('shop.tour.verification.failed') })
                .finally(() => { this.sending = false })
        },
    },
}
</script>

<style scoped>
    .trv-page { padding-bottom: 3rem; }
    .trv-form { max-width: 640px; margin: 0 auto; }
    .trv-hi { font-size: 1.05rem; color: var(--cg-ink-2); }
    .trv-msg { max-width: 560px; margin: 1rem auto; text-align: center; }
    .trv-msg > .fa { font-size: 2.6rem; color: var(--cg-muted); margin-bottom: .5rem; }
</style>
