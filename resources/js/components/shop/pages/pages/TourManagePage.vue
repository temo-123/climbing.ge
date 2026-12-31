<template>
    <!-- /my_reservation/:reservation_id/:token — the guest's reservation page (link in every
         guest mail). Status, trip, meeting point, guide; ask to change dates / cancel / write.
         docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md#guest-manage-page -->
    <div class="container tm-page">
        <section class="cg-page-head cg-page-head--list cg-art-carabiners">
            <span class="cg-page-head__icon"><i class="fa fa-calendar-check-o" aria-hidden="true"></i></span>
            <div class="cg-page-head__text">
                <h1>{{ $t('shop.tour.manage.title') }}</h1>
                <div v-if="d" class="cg-page-head__lead">{{ d.tour }} · #{{ d.id }}</div>
            </div>
        </section>

        <div v-if="state === 'loading'" class="text-center py-5"><span class="spinner-border text-primary" role="status"></span></div>

        <div v-else-if="state === 'invalid'" class="cg-panel tm-msg">
            <i class="fa fa-chain-broken" aria-hidden="true"></i>
            <h2>{{ $t('shop.tour.verification.invalid_title') }}</h2>
            <p class="mb-0">{{ $t('shop.tour.verification.invalid_text') }}</p>
        </div>

        <div v-else class="tm-grid">
            <div>
                <div class="cg-panel mb-3">
                    <div class="tm-status" :class="'is-' + status_key">
                        <i class="fa" :class="status_icon" aria-hidden="true"></i>
                        <div>
                            <strong>{{ $t('shop.tour.manage.status_' + status_key) }}</strong>
                            <small v-if="d.status_reason" class="d-block">{{ d.status_reason }}</small>
                        </div>
                        <a v-if="d.confirm_url && !d.status" :href="d.confirm_url" class="btn btn-sm btn-primary ms-auto">{{ $t('shop.tour.verification.confirm_btn') }}</a>
                    </div>

                    <dl class="tm-facts">
                        <dt>{{ $t('shop.tour.verification.tour') }}</dt>
                        <dd><a v-if="d.tour_url" :href="d.tour_url">{{ d.tour }}</a><span v-else>{{ d.tour }}</span></dd>
                        <dt>{{ $t('shop.tour.message.check_in') }}</dt>
                        <dd>{{ fmt(d.check_in) }}<template v-if="d.days > 1"> → {{ fmt(d.end_date) }}</template></dd>
                        <dt>{{ $t('shop.tour.message.persons') }}</dt>
                        <dd>{{ d.persons }}</dd>
                        <template v-if="d.price && d.price.total">
                            <dt>{{ $t('shop.tour.calc.total') }}</dt>
                            <dd>{{ d.price.total }}<small v-if="d.price.transfer" class="d-block">{{ $t('shop.tour.calc.incl_transfer', { price: d.price.transfer }) }}</small></dd>
                        </template>
                        <template v-if="d.climbing_experience">
                            <dt>{{ $t('shop.tour.trip.experience') }}</dt>
                            <dd>{{ $t('shop.tour.trip.exp_' + d.climbing_experience) }}</dd>
                        </template>
                        <template v-if="d.gear_choice">
                            <dt>{{ $t('shop.tour.trip.gear') }}</dt>
                            <dd>
                                {{ $t('shop.tour.trip.gear_' + d.gear_choice) }}
                                <small v-if="d.gear_choice !== 'own' && (d.gear_rent || []).length" class="d-block text-muted">
                                    {{ $t('shop.tour.trip.you_need') }}: {{ d.gear_rent.map(g => ($i18n.locale === 'ka' && g.ka_name) || g.us_name).join(', ') }}
                                </small>
                            </dd>
                        </template>
                        <template v-if="d.transfer">
                            <dt>{{ $t('shop.tour.trip.transfer') }}</dt>
                            <dd>{{ $t('shop.tour.trip.transfer_' + d.transfer) }}</dd>
                        </template>
                    </dl>
                </div>

                <div v-if="d.meeting || d.guide" class="cg-panel mb-3">
                    <h2 class="tm-h">{{ $t('shop.tour.manage.meeting') }}</h2>
                    <p v-if="d.meeting && d.meeting.point" class="mb-1"><i class="fa fa-map-marker me-1" aria-hidden="true"></i>{{ d.meeting.point }}<template v-if="d.meeting.time"> · {{ d.meeting.time }}</template></p>
                    <a v-if="d.meeting && d.meeting.map_url" :href="d.meeting.map_url" target="_blank" rel="noopener">{{ $t('shop.tour.manage.open_map') }} →</a>
                    <p v-if="d.guide" class="mt-2 mb-0">
                        <i class="fa fa-user me-1" aria-hidden="true"></i>{{ $t('shop.tour.manage.guide') }}: <strong>{{ d.guide.name }}</strong>
                        <a v-if="d.guide.phone" :href="'tel:' + d.guide.phone" class="ms-2">{{ d.guide.phone }}</a>
                    </p>
                </div>

                <a v-if="d.review_url" :href="d.review_url" class="btn btn-success mb-3"><i class="fa fa-star me-1" aria-hidden="true"></i>{{ $t('shop.tour.manage.rate') }}</a>
            </div>

            <div>
                <div v-if="d.can_request" class="cg-panel mb-3">
                    <h2 class="tm-h">{{ $t('shop.tour.manage.ask') }}</h2>
                    <div class="btn-group w-100 mb-3" role="group">
                        <button v-for="t in ['change', 'cancel', 'message']" :key="t" type="button" class="btn btn-outline-primary btn-sm" :class="{ active: form.type === t }" @click="form.type = t">
                            {{ $t('shop.tour.manage.type_' + t) }}
                        </button>
                    </div>
                    <template v-if="form.type === 'change'">
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label small" for="tm_date">{{ $t('shop.tour.manage.new_date') }}</label>
                                <input id="tm_date" v-model="form.new_check_in" type="date" :min="today" class="form-control form-control-sm" :class="{ 'is-invalid': errors.new_check_in }">
                            </div>
                            <div class="col-3">
                                <label class="form-label small" for="tm_days">{{ $t('shop.tour.manage.days') }}</label>
                                <input id="tm_days" v-model.number="form.new_days" type="number" min="1" max="60" class="form-control form-control-sm">
                            </div>
                            <div class="col-3">
                                <label class="form-label small" for="tm_persons">{{ $t('shop.tour.message.persons') }}</label>
                                <input id="tm_persons" v-model.number="form.new_persons" type="number" min="1" max="100" class="form-control form-control-sm">
                            </div>
                        </div>
                    </template>
                    <p v-if="form.type === 'cancel'" class="small text-muted">{{ $t('shop.tour.manage.cancel_hint') }}</p>
                    <textarea v-model="form.message" rows="3" maxlength="2000" class="form-control" :class="{ 'is-invalid': errors.message }" :placeholder="$t('shop.tour.manage.message_ph')"></textarea>
                    <div v-if="first_error" class="text-danger small mt-1">{{ first_error }}</div>
                    <button type="button" class="btn btn-primary mt-2" :disabled="sending" @click="send">
                        <span v-if="sending" class="spinner-border spinner-border-sm me-1"></span>{{ $t('shop.tour.manage.send') }}
                    </button>
                    <div v-if="sent" class="alert alert-success mt-2 mb-0 py-2">{{ $t('shop.tour.manage.sent') }}</div>
                </div>

                <div v-if="(d.requests || []).length" class="cg-panel">
                    <h2 class="tm-h">{{ $t('shop.tour.manage.my_requests') }}</h2>
                    <div v-for="q in d.requests" :key="q.id" class="tm-req">
                        <div class="d-flex justify-content-between">
                            <strong>{{ $t('shop.tour.manage.type_' + q.type) }}</strong>
                            <span class="badge" :class="q.state === 'done' ? 'text-bg-success' : (q.state === 'declined' ? 'text-bg-secondary' : 'text-bg-warning')">{{ $t('shop.tour.manage.state_' + q.state) }}</span>
                        </div>
                        <small v-if="q.new_check_in" class="d-block">{{ fmt(q.new_check_in) }}<template v-if="q.new_days"> · {{ q.new_days }} {{ $t('shop.tour.manage.days') }}</template><template v-if="q.new_persons"> · {{ q.new_persons }} 👤</template></small>
                        <p v-if="q.message" class="mb-1 small">{{ q.message }}</p>
                        <p v-if="q.answer" class="tm-answer small mb-0"><i class="fa fa-reply me-1" aria-hidden="true"></i>{{ q.answer }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
export default {
    name: 'TourManagePage',
    data() {
        return { state: 'loading', d: null, form: this.empty(), errors: {}, sending: false, sent: false }
    },
    computed: {
        id() { return this.$route.params.reservation_id },
        token() { return this.$route.params.token },
        today() { return new Date().toISOString().slice(0, 10) },
        status_key() {
            if (!this.d) return 'waiting'
            if (this.d.status) return this.d.status
            if (this.d.completed || this.d.past) return 'done'
            return this.d.verified ? 'confirmed' : 'waiting'
        },
        status_icon() {
            return { waiting: 'fa-envelope-o', confirmed: 'fa-check-circle', done: 'fa-flag-checkered', cancelled: 'fa-times-circle', no_show: 'fa-user-times', expired: 'fa-clock-o' }[this.status_key]
        },
        first_error() { const k = Object.keys(this.errors); return k.length ? this.errors[k[0]] : '' },
    },
    mounted() { this.load() },
    methods: {
        empty() { return { type: 'change', new_check_in: '', new_days: null, new_persons: null, message: '' } },
        load() {
            axios.get('/tour_guest/manage/' + this.id, { params: { token: this.token } })
                .then(r => { this.d = r.data; this.state = 'ready' })
                .catch(() => { this.state = 'invalid' })
        },
        send() {
            if (this.sending) return
            this.sending = true; this.errors = {}; this.sent = false
            axios.post('/tour_guest/request/' + this.id, { token: this.token, ...this.form })
                .then(r => { this.d = r.data; this.form = this.empty(); this.sent = true })
                .catch(e => {
                    const data = (e.response && e.response.data) || {}
                    const out = {}
                    if (data.errors) Object.keys(data.errors).forEach(k => { out[k] = data.errors[k][0] })
                    else out.message = data.message || this.$t('shop.tour.verification.failed')
                    this.errors = out
                })
                .finally(() => { this.sending = false })
        },
        fmt(v) {
            if (!v) return ''
            const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(v))
            if (!m) return v
            return new Date(+m[1], +m[2] - 1, +m[3]).toLocaleDateString(this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' })
        },
    },
}
</script>

<style scoped>
    .tm-page { padding-bottom: 3rem; }
    .tm-grid { display: grid; grid-template-columns: 1fr; gap: 1rem; max-width: 980px; margin: 0 auto; }
    @media (min-width: 900px) { .tm-grid { grid-template-columns: 1.2fr 1fr; } }
    .tm-msg { max-width: 560px; margin: 1rem auto; text-align: center; }
    .tm-msg > .fa { font-size: 2.6rem; color: var(--cg-muted); margin-bottom: .5rem; }
    .tm-h { font-size: 1.05rem; font-weight: 700; margin-bottom: .75rem; }
    .tm-status { display: flex; align-items: center; gap: .75rem; padding: .75rem .9rem; border-radius: var(--cg-r-md, .5rem); background: var(--cg-chalk); margin-bottom: 1rem; }
    .tm-status > .fa { font-size: 1.6rem; }
    .tm-status.is-confirmed > .fa, .tm-status.is-done > .fa { color: var(--cg-accent); }
    .tm-status.is-waiting > .fa { color: #b26a00; }
    .tm-status.is-cancelled > .fa, .tm-status.is-no_show > .fa, .tm-status.is-expired > .fa { color: #a33; }
    .tm-facts { display: grid; grid-template-columns: max-content 1fr; gap: .35rem 1rem; margin: 0; }
    .tm-facts dt { color: var(--cg-muted); font-weight: 500; }
    .tm-facts dd { margin: 0; }
    .tm-req { border-top: 1px solid var(--cg-line); padding: .6rem 0; }
    .tm-req:first-of-type { border-top: 0; padding-top: 0; }
    .tm-answer { background: var(--cg-accent-soft); padding: .4rem .6rem; border-radius: .4rem; }
</style>
