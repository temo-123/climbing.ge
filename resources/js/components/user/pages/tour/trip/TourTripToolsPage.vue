<template>
    <!-- Trip tools (/tour_trip_tools — guides and reservation staff):
         trip sheet for a date (print), guest requests waiting for an answer, my days off,
         fee statement per month, guest reviews (staff: hide / delete).
         Guides see only the reservations in their charge (TourTripController).
         docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md -->
    <div class="row">
        <left-menu />
        <div class="col-sm-12">
            <div class="row"><div class="col-md-12"><breadcrumb /></div></div>
            <div class="tt">
                <header class="tt__head">
                    <h1>{{ $t('admin.tour_trip_tools.title') }}</h1>
                    <p>{{ $t('admin.tour_trip_tools.subtitle') }}</p>
                </header>

                <ul class="nav nav-tabs mb-3">
                    <li v-for="t in tabs" :key="t" class="nav-item">
                        <button type="button" class="nav-link" :class="{ active: tab === t }" @click="go(t)">
                            {{ $t('admin.tour_trip_tools.tab_' + t) }}
                            <span v-if="t === 'requests' && requests.length" class="badge text-bg-warning ms-1">{{ requests.length }}</span>
                        </button>
                    </li>
                </ul>

                <!-- trip sheet -->
                <section v-if="tab === 'sheet'">
                    <div class="tt__bar">
                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="shift_day(-1)"><i class="fa fa-chevron-left" aria-hidden="true"></i></button>
                        <input v-model="date" type="date" class="form-control form-control-sm tt__date" @change="load_sheet">
                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="shift_day(1)"><i class="fa fa-chevron-right" aria-hidden="true"></i></button>
                        <button type="button" class="btn btn-sm btn-link" @click="date = today_s; load_sheet()">{{ $t('admin.tour_trip_tools.today') }}</button>
                        <button type="button" class="btn btn-sm btn-primary ms-auto" :disabled="!sheet" @click="print"><i class="fa fa-print me-1" aria-hidden="true"></i>{{ $t('admin.tour_trip_tools.print') }}</button>
                    </div>
                    <div v-if="loading" class="text-center py-4"><span class="spinner-border text-primary"></span></div>
                    <template v-else-if="sheet">
                        <p v-if="!sheet.groups.length" class="text-muted">{{ $t('admin.tour_trip_tools.no_trips') }}</p>
                        <div v-for="g in sheet.groups" :key="g.tour_id || 0" class="tt__group">
                            <h2>{{ g.tour }} <small class="text-muted">· {{ g.persons }} 👤<template v-if="g.transfer_seats"> · 🚐 {{ $t('admin.tour_trip_tools.seats', { n: g.transfer_seats }) }}</template></small></h2>
                            <p v-if="g.meeting && g.meeting.point" class="small mb-2"><i class="fa fa-map-marker" aria-hidden="true"></i> {{ g.meeting.point }}<template v-if="g.meeting.time"> · {{ g.meeting.time }}</template></p>
                            <p v-if="g.gear_to_prepare" class="small text-warning mb-2"><i class="fa fa-shopping-bag" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.gear_open', { n: g.gear_to_prepare }) }}</p>
                            <div class="table-responsive">
                                <table class="table table-sm align-top">
                                    <thead><tr>
                                        <th>{{ $t('admin.tour_trip_tools.guest') }}</th><th>👤</th><th>{{ $t('admin.tour_trip_tools.day') }}</th>
                                        <th>{{ $t('admin.tour_trip_tools.emergency') }}</th><th>{{ $t('admin.tour_trip_tools.health') }}</th><th>{{ $t('admin.tour_trip_tools.guide') }}</th>
                                    </tr></thead>
                                    <tbody>
                                        <tr v-for="r in g.reservations" :key="r.id" :class="{ 'table-danger': !r.verified }">
                                            <td>
                                                <button type="button" class="btn btn-link p-0 fw-bold" @click="open(r.id)">{{ r.name }}</button> <small class="text-muted">#{{ r.id }}</small>
                                                <small class="d-block"><a :href="'tel:' + r.phone">{{ r.phone }}</a></small>
                                                <small v-if="!r.verified" class="d-block text-danger">{{ $t('admin.tour_trip_tools.not_confirmed') }}</small>
                                            </td>
                                            <td>{{ r.persons }}</td>
                                            <td>{{ $t('admin.tour_trip_tools.day_n', { n: r.day_n, of: r.days }) }}</td>
                                            <td>{{ r.emergency_name }}<small v-if="r.emergency_phone" class="d-block"><a :href="'tel:' + r.emergency_phone">{{ r.emergency_phone }}</a></small></td>
                                            <td class="tt__pre">{{ r.health_notes }}</td>
                                            <td>{{ r.guide ? r.guide.name : '' }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </template>
                </section>

                <!-- guest requests -->
                <section v-if="tab === 'requests'">
                    <p v-if="!requests.length" class="text-muted">{{ $t('admin.tour_trip_tools.no_requests') }}</p>
                    <div v-for="q in requests" :key="q.id" class="tt__req">
                        <div class="d-flex justify-content-between flex-wrap gap-2">
                            <strong>{{ $t('shop.tour.manage.type_' + q.type) }} — {{ q.name }} <small class="text-muted">#{{ q.reservation_id }} · {{ q.tour_title }} · {{ q.check_in }} · {{ q.persons }} 👤</small></strong>
                            <button type="button" class="btn btn-sm btn-outline-primary" @click="open(q.reservation_id)">{{ $t('admin.tour_trip_tools.open_reservation') }}</button>
                        </div>
                        <small v-if="q.new_check_in" class="d-block">→ {{ q.new_check_in }}<template v-if="q.new_days"> · {{ q.new_days }} {{ $t('admin.tour_trip_tools.days') }}</template><template v-if="q.new_persons"> · {{ q.new_persons }} 👤</template></small>
                        <p v-if="q.message" class="mb-0 small tt__pre">{{ q.message }}</p>
                    </div>
                </section>

                <!-- days off -->
                <section v-if="tab === 'off'">
                    <p class="text-muted small">{{ $t('admin.tour_trip_tools.off_help') }}</p>
                    <div class="tt__bar">
                        <input v-model="off.date_from" type="date" :min="today_s" class="form-control form-control-sm tt__date" :aria-label="$t('admin.tour_trip_tools.from')">
                        <span>→</span>
                        <input v-model="off.date_to" type="date" :min="off.date_from || today_s" class="form-control form-control-sm tt__date" :aria-label="$t('admin.tour_trip_tools.to')">
                        <input v-model="off.note" type="text" maxlength="255" class="form-control form-control-sm" :placeholder="$t('admin.tour_trip_tools.note')">
                        <button type="button" class="btn btn-sm btn-primary" :disabled="!off.date_from || !off.date_to || busy" @click="add_off">{{ $t('admin.tour_trip_tools.add') }}</button>
                    </div>
                    <div v-if="clashes.length" class="alert alert-warning small">
                        {{ $t('admin.tour_trip_tools.clashes') }}
                        <ul class="mb-0"><li v-for="c in clashes" :key="c.id"><button type="button" class="btn btn-link btn-sm p-0" @click="open(c.id)">#{{ c.id }} {{ c.name }}</button> · {{ c.tour }} · {{ c.check_in }}</li></ul>
                    </div>
                    <p v-if="!days_off.length" class="text-muted">{{ $t('admin.tour_trip_tools.no_off') }}</p>
                    <ul class="list-group">
                        <li v-for="d in days_off" :key="d.id" class="list-group-item d-flex align-items-center gap-2">
                            <strong>{{ d.date_from }} → {{ d.date_to }}</strong>
                            <span class="text-muted small">{{ d.note }}</span>
                            <button type="button" class="btn btn-sm btn-outline-danger ms-auto" :disabled="busy" @click="del_off(d.id)"><i class="fa fa-trash" aria-hidden="true"></i></button>
                        </li>
                    </ul>
                </section>

                <!-- fee statement -->
                <section v-if="tab === 'fees'">
                    <div class="tt__bar">
                        <input v-model="month" type="month" class="form-control form-control-sm tt__date" @change="load_fees">
                        <select v-if="$can('show', 'tour_reservation') && guide_options.length" v-model="fee_guide" class="form-select form-select-sm tt__date" @change="load_fees">
                            <option value="">{{ $t('admin.tour_trip_tools.me') }}</option>
                            <option v-for="g in guide_options" :key="g.guide_id" :value="g.guide_id">{{ g.name }}</option>
                        </select>
                        <button type="button" class="btn btn-sm btn-primary ms-auto" :disabled="!fees" @click="print_fees"><i class="fa fa-print me-1" aria-hidden="true"></i>{{ $t('admin.tour_trip_tools.print') }}</button>
                    </div>
                    <div v-if="fees" ref="fees">
                        <h2 class="h5">{{ $t('admin.tour_trip_tools.fees_for', { name: fees.guide ? fees.guide.name : '', month: fees.month }) }}</h2>
                        <p class="small text-muted">{{ $t('admin.tour_fee.rule') }}</p>
                        <table class="table table-sm">
                            <thead><tr><th>#</th><th>{{ $t('admin.tour_trip_tools.trip') }}</th><th>{{ $t('admin.tour_trip_tools.guest') }}</th><th>{{ $t('admin.tour_trip_tools.completed') }}</th><th class="text-end">{{ $t('admin.tour_trip_tools.price') }}</th><th class="text-end">{{ $t('admin.tour_fee.fee') }}</th><th></th></tr></thead>
                            <tbody>
                                <tr v-for="l in fees.lines" :key="l.id">
                                    <td><button type="button" class="btn btn-link btn-sm p-0" @click="open(l.id)">{{ l.id }}</button></td>
                                    <td>{{ l.tour }}<small class="d-block text-muted">{{ l.check_in }}</small></td>
                                    <td>{{ l.name }} · {{ l.persons }} 👤</td>
                                    <td>{{ l.completed_at }}</td>
                                    <td class="text-end">{{ money(l.price, l.currency) }}</td>
                                    <td class="text-end">{{ money(l.amount, l.currency) }} <small class="text-muted">({{ Number(l.percent) }}%)</small></td>
                                    <td><span class="badge" :class="l.paid ? 'text-bg-success' : 'text-bg-warning'">{{ l.paid ? $t('admin.tour_fee.paid') : $t('admin.tour_fee.unpaid') }}</span></td>
                                </tr>
                                <tr v-if="!fees.lines.length"><td colspan="7" class="text-muted">{{ $t('admin.tour_trip_tools.no_fees') }}</td></tr>
                            </tbody>
                        </table>
                        <dl class="tt__sum">
                            <dt>{{ $t('admin.tour_trip_tools.month_total') }}</dt><dd>{{ sums(fees.total) }}</dd>
                            <dt>{{ $t('admin.tour_fee.paid') }}</dt><dd>{{ sums(fees.paid) }}</dd>
                            <dt>{{ $t('admin.tour_fee.unpaid') }}</dt><dd>{{ sums(fees.unpaid) }}</dd>
                            <dt>{{ $t('admin.tour_trip_tools.unpaid_all') }}</dt><dd><strong>{{ sums(fees.unpaid_all) }}</strong> <small class="text-muted">({{ fees.unpaid_all_count }})</small></dd>
                        </dl>
                    </div>
                </section>

                <!-- reviews (staff) -->
                <section v-if="tab === 'reviews'">
                    <p v-if="!reviews.length" class="text-muted">{{ $t('admin.tour_trip_tools.no_reviews') }}</p>
                    <div v-for="v in reviews" :key="v.id" class="tt__req" :class="{ 'is-hidden': !v.published }">
                        <div class="d-flex justify-content-between flex-wrap gap-2">
                            <span><strong>{{ v.name }}</strong> · <span class="tt__stars">{{ '★'.repeat(v.rating) }}{{ '☆'.repeat(5 - v.rating) }}</span>
                                <small v-if="v.guide_rating" class="text-muted"> · {{ $t('admin.tour_trip_tools.guide_stars', { n: v.guide_rating }) }}</small>
                                <small class="text-muted"> · {{ v.tour_title }} · {{ (v.created_at || '').slice(0, 10) }}</small></span>
                            <span class="d-flex gap-1">
                                <button v-if="v.reservation_id" type="button" class="btn btn-sm btn-outline-primary" @click="open(v.reservation_id)">#{{ v.reservation_id }}</button>
                                <button v-if="$can('edit', 'tour_reservation')" type="button" class="btn btn-sm btn-outline-secondary" @click="toggle_review(v)">{{ v.published ? $t('admin.tour_trip_tools.hide') : $t('admin.tour_trip_tools.show') }}</button>
                                <button v-if="$can('del', 'tour_reservation')" type="button" class="btn btn-sm btn-outline-danger" @click="del_review(v)"><i class="fa fa-trash" aria-hidden="true"></i></button>
                            </span>
                        </div>
                        <p v-if="v.text" class="mb-0 small tt__pre">{{ v.text }}</p>
                    </div>
                </section>
            </div>
        </div>

        <tourReservationDetailsModal ref="details" :guide="!$can('show', 'tour_reservation')" @verified="refresh" />
    </div>
</template>

<script>
import breadcrumb from '../../../items/BreadcrumbComponent.vue'
import tourReservationDetailsModal from '../modal/TourReservationDetailsModal.vue'
import { money } from '../../../../../services/shop/tourPrice.js'
import { print_trip_sheet } from './tripSheetPrint.js'

const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0')

export default {
    name: 'TourTripToolsPage',
    components: { breadcrumb, tourReservationDetailsModal },
    data() {
        const now = new Date()
        return {
            tab: 'sheet',
            today_s: ymd(now),
            date: ymd(now),
            sheet: null, loading: false, busy: false,
            requests: [],
            days_off: [], clashes: [], off: { date_from: '', date_to: '', note: '' },
            month: ymd(now).slice(0, 7), fees: null, fee_guide: '', guide_options: [],
            reviews: [],
        }
    },
    computed: {
        tabs() { return ['sheet', 'requests', 'off', 'fees', ...(this.$can('show', 'tour_reservation') ? ['reviews'] : [])] },
    },
    mounted() {
        const t = this.$route.query.tab
        if (t && this.tabs.includes(t)) this.tab = t
        this.load_sheet()
        this.load_requests()
        this.load_tab()
    },
    methods: {
        go(t) {
            this.tab = t
            this.$router.replace({ query: { ...this.$route.query, tab: t } }).catch(() => {})
            this.load_tab()
        },
        load_tab() {
            if (this.tab === 'off') this.load_off()
            if (this.tab === 'fees') { this.load_fees(); this.load_guides() }
            if (this.tab === 'reviews') this.load_reviews()
            if (this.tab === 'requests') this.load_requests()
        },
        refresh() { this.load_sheet(); this.load_requests(); if (this.tab === 'fees') this.load_fees() },
        fail(e) { this.$bus.$emit('toast', { type: 'danger', message: (e.response && e.response.data && e.response.data.message) || this.$t('admin.tour_guides.failed') }) },
        open(id) { this.$refs.details.open_by_id(id) },
        shift_day(n) { const d = new Date(this.date + 'T00:00:00'); d.setDate(d.getDate() + n); this.date = ymd(d); this.load_sheet() },
        load_sheet() {
            this.loading = true
            axios.get('/set_tour/trip/trip_sheet', { params: { date: this.date } })
                .then(r => { this.sheet = r.data }).catch(this.fail).finally(() => { this.loading = false })
        },
        print() { if (!print_trip_sheet(this.sheet, (k, p) => this.$t(k, p))) this.fail({}) },
        load_requests() { axios.get('/set_tour/trip/open_requests').then(r => { this.requests = r.data }).catch(() => {}) },
        load_off() { axios.get('/set_tour/trip/days_off').then(r => { this.days_off = r.data.days_off }).catch(this.fail) },
        add_off() {
            this.busy = true
            axios.post('/set_tour/trip/days_off', this.off)
                .then(r => { this.days_off = r.data.days_off; this.clashes = r.data.clashes || []; this.off = { date_from: '', date_to: '', note: '' } })
                .catch(this.fail).finally(() => { this.busy = false })
        },
        del_off(id) {
            this.busy = true
            axios.delete('/set_tour/trip/days_off/' + id).then(r => { this.days_off = r.data.days_off }).catch(this.fail).finally(() => { this.busy = false })
        },
        load_fees() {
            axios.get('/set_tour/trip/fee_statement', { params: { month: this.month, guide_id: this.fee_guide || undefined } })
                .then(r => { this.fees = r.data }).catch(this.fail)
        },
        load_guides() {
            if (!this.$can('show', 'tour_reservation') || this.guide_options.length) return
            axios.get('/set_tour/get_reservation/get_reservation_stats')
                .then(r => { this.guide_options = (r.data.by_guide || []).filter(g => g.guide_id) }).catch(() => {})
        },
        print_fees() {
            const w = window.open('', '_blank', 'width=900,height=800')
            if (!w) return
            w.document.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + this.$t('admin.tour_trip_tools.tab_fees') + '</title><style>body{font-family:system-ui,sans-serif;font-size:12px;margin:20px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #ccc;padding:4px;text-align:left}.text-end{text-align:right}button{border:0;background:none;padding:0;font:inherit}dl{display:grid;grid-template-columns:max-content 1fr;gap:4px 16px}dd{margin:0}</style></head><body>' + this.$refs.fees.innerHTML + '<script>window.onload=function(){window.print()}<\/script></body></html>')
            w.document.close()
        },
        load_reviews() { axios.get('/set_tour/trip/reviews').then(r => { this.reviews = r.data }).catch(this.fail) },
        toggle_review(v) {
            axios.post('/set_tour/trip/reviews/' + v.id, { published: !v.published }).then(() => { v.published = !v.published }).catch(this.fail)
        },
        del_review(v) {
            if (!window.confirm(this.$t('admin.tour_trip_tools.confirm_del_review'))) return
            axios.delete('/set_tour/trip/reviews/' + v.id).then(() => { this.reviews = this.reviews.filter(x => x.id !== v.id) }).catch(this.fail)
        },
        money(v, c) { return v === null || v === undefined ? '—' : money(v, c) },
        sums(obj) { const k = Object.keys(obj || {}); return k.length ? k.map(c => money(obj[c], c)).join(' + ') : '0' },
    },
}
</script>

<style scoped>
    .tt { padding-bottom: 2rem; }
    .tt__head h1 { font-size: 1.5rem; font-weight: 700; margin: 0; }
    .tt__head p { color: var(--cg-muted); }
    .tt__bar { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-bottom: 1rem; }
    .tt__date { width: auto; }
    .tt__group { margin-bottom: 1.5rem; }
    .tt__group h2 { font-size: 1.1rem; font-weight: 700; margin-bottom: .25rem; }
    .tt__pre { white-space: pre-line; }
    .tt__req { border: 1px solid var(--cg-line); border-radius: .5rem; padding: .65rem .8rem; margin-bottom: .6rem; }
    .tt__req.is-hidden { opacity: .55; }
    .tt__stars { color: #e0a100; }
    .tt__sum { display: grid; grid-template-columns: max-content 1fr; gap: .3rem 1.5rem; max-width: 520px; }
    .tt__sum dd { margin: 0; }
</style>
