<template>
    <!-- Staff "Today" (/today): orders to pack, rentals starting / due / overdue, trips today
         and in the next 3 days, low stock — each block only with its permission.
         Data: shop_tools/today (TodayService). docs/FUNCTIONS_DOCS/shop/today_page.md -->
    <div class="row">
        <left-menu />
        <div class="col-sm-12">
            <div class="row"><div class="col-md-12"><breadcrumb /></div></div>
            <div class="td">
                <header class="td__head">
                    <h1>{{ $t('admin.today.title') }}</h1>
                    <p>{{ today_label }}</p>
                    <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="loading" @click="load"><i class="fa fa-refresh" aria-hidden="true"></i></button>
                </header>
                <div v-if="loading && !data" class="text-center py-4"><span class="spinner-border text-primary"></span></div>

                <div v-else-if="data" class="td__grid">
                    <!-- orders -->
                    <section v-if="b.orders" class="td__card">
                        <h2><i class="fa fa-archive" aria-hidden="true"></i> {{ $t('admin.today.orders') }}
                            <router-link :to="{ name: 'allOrders', query: { section: 'pick' } }" class="btn btn-sm btn-primary ms-auto">{{ $t('admin.today.open_pick_list') }}</router-link>
                        </h2>
                        <div class="td__nums">
                            <span :class="{ 'is-hot': b.orders.to_pack_count }"><strong>{{ b.orders.to_pack_count }}</strong>{{ $t('admin.today.to_pack') }}</span>
                            <span><strong>{{ b.orders.packed_today }}</strong>{{ $t('admin.today.packed_today') }}</span>
                            <span><strong>{{ b.orders.awaiting_confirmation }}</strong>{{ $t('admin.today.awaiting') }}</span>
                        </div>
                        <ul class="td__list">
                            <li v-for="o in b.orders.to_pack" :key="o.id">
                                <router-link :to="{ name: 'allOrders', query: { order: o.id } }">#{{ o.id }} {{ o.buyer }}</router-link>
                                <small>{{ o.pieces }} {{ $t('admin.today.pcs') }} · {{ $t('admin.pick_list.method_' + (o.method || 'other')) }}<template v-if="o.city"> · {{ o.city }}</template></small>
                                <span v-if="o.waiting_days >= 2" class="badge text-bg-danger ms-auto">{{ $t('admin.today.days_waiting', { n: o.waiting_days }) }}</span>
                            </li>
                        </ul>
                    </section>

                    <!-- rentals -->
                    <section v-if="b.rentals" class="td__card">
                        <h2><i class="fa fa-handshake-o" aria-hidden="true"></i> {{ $t('admin.today.rentals') }}
                            <router-link :to="{ name: 'gearRental' }" class="btn btn-sm btn-outline-primary ms-auto">{{ $t('admin.today.open') }}</router-link>
                        </h2>
                        <div class="td__nums">
                            <span><strong>{{ b.rentals.starting.length }}</strong>{{ $t('admin.today.starting') }}</span>
                            <span><strong>{{ b.rentals.due.length }}</strong>{{ $t('admin.today.due') }}</span>
                            <span :class="{ 'is-hot': b.rentals.overdue.length }"><strong>{{ b.rentals.overdue.length }}</strong>{{ $t('admin.today.overdue') }}</span>
                            <span v-if="b.rentals.gear_attention" class="is-warn"><strong>{{ b.rentals.gear_attention }}</strong>{{ $t('admin.overview.items.rental_gear_attention') }}</span>
                        </div>
                        <template v-for="k in ['overdue', 'due', 'starting']" :key="k">
                            <h3 v-if="b.rentals[k].length">{{ $t('admin.today.' + k) }}</h3>
                            <ul class="td__list">
                                <li v-for="r in b.rentals[k]" :key="r.id">
                                    <router-link :to="{ name: 'gearRental', query: { rental: r.id } }">#{{ r.id }} {{ r.renter }}</router-link>
                                    <small>{{ r.pieces }} {{ $t('admin.today.pcs') }} · {{ time(k === 'starting' ? r.start_at : r.due_at, k === 'overdue') }}</small>
                                    <a v-if="r.phone" :href="'tel:' + r.phone" class="ms-auto small">{{ r.phone }}</a>
                                </li>
                            </ul>
                        </template>
                    </section>

                    <!-- tours -->
                    <section v-if="b.tours" class="td__card">
                        <h2><i class="fa fa-compass" aria-hidden="true"></i> {{ $t('admin.today.tours') }}
                            <router-link :to="{ name: 'tourTripTools' }" class="btn btn-sm btn-outline-primary ms-auto">{{ $t('admin.today.open_sheet') }}</router-link>
                        </h2>
                        <div class="td__nums">
                            <span><strong>{{ b.tours.persons_today }}</strong>{{ $t('admin.today.on_trips') }}</span>
                            <span><strong>{{ b.tours.starting_soon }}</strong>{{ $t('admin.today.trips_soon') }}</span>
                            <span :class="{ 'is-hot': b.tours.unconfirmed_soon }"><strong>{{ b.tours.unconfirmed_soon }}</strong>{{ $t('admin.today.unconfirmed_soon') }}</span>
                            <span :class="{ 'is-warn': b.tours.gear_to_prepare }"><strong>{{ b.tours.gear_to_prepare }}</strong>{{ $t('admin.today.gear_soon') }}</span>
                            <span :class="{ 'is-hot': b.tours.requests_open }"><strong>{{ b.tours.requests_open }}</strong>{{ $t('admin.overview.items.tour_requests_open') }}</span>
                        </div>
                        <p v-if="!b.tours.today.length" class="text-muted small mb-0">{{ $t('admin.tour_trip_tools.no_trips') }}</p>
                        <ul class="td__list">
                            <li v-for="t in b.tours.today" :key="t.tour">
                                <strong>{{ t.tour }}</strong>
                                <small>{{ t.persons }} 👤 · {{ $t('admin.today.groups', { n: t.groups, s: t.starting }) }}<template v-if="t.meeting && t.meeting.time"> · {{ t.meeting.time }}</template></small>
                                <span v-if="t.unconfirmed" class="badge text-bg-danger ms-auto">{{ $t('admin.today.n_unconfirmed', { n: t.unconfirmed }) }}</span>
                            </li>
                        </ul>
                    </section>

                    <!-- what's on: tours + rentals on the shared booking calendar (full width) -->
                    <section v-if="data.calendar" class="td__card td__wide">
                        <BookingCalendar
                            mode="view"
                            day_list
                            :events="cal_events"
                            :legend="cal_legend"
                            :hint="$t('admin.calendar.today_hint')"
                            @open="open_event"
                        >
                            <template #title><h3><i class="fa fa-calendar" aria-hidden="true"></i> {{ $t('admin.calendar.today_title') }}</h3></template>
                            <template v-if="cal_kinds.length > 1" #tools>
                                <button v-for="k in ['all', ...cal_kinds]" :key="k" type="button" class="td__chip" :class="{ 'is-on': cal_kind === k }" @click="cal_kind = k">
                                    {{ k === 'all' ? $t('admin.calendar.all') : $t('admin.calendar.kind_' + k) }}
                                </button>
                            </template>
                        </BookingCalendar>
                    </section>

                    <!-- stock -->
                    <section v-if="b.stock" class="td__card">
                        <h2><i class="fa fa-battery-quarter" aria-hidden="true"></i> {{ $t('admin.today.stock') }}
                            <router-link :to="{ name: 'warehousesList', query: { section: 'stock' } }" class="btn btn-sm btn-outline-primary ms-auto">{{ $t('admin.today.open') }}</router-link>
                        </h2>
                        <div class="td__nums">
                            <span :class="{ 'is-hot': b.stock.low_count }"><strong>{{ b.stock.low_count }}</strong>{{ $t('admin.today.low') }}</span>
                            <span><strong>{{ b.stock.wanted }}</strong>{{ $t('admin.today.wanted') }}</span>
                        </div>
                        <ul class="td__list">
                            <li v-for="s in b.stock.top" :key="s.id">
                                <span>{{ s.title }} <small>{{ s.variant }}</small></span>
                                <small class="ms-auto">{{ s.quantity }} / {{ s.min }}<template v-if="s.waiting"> · 🔔 {{ s.waiting }}</template></small>
                            </li>
                        </ul>
                    </section>
                </div>
            </div>
        </div>
        <!-- a tour on the calendar opens its reservation (read-only for guides) -->
        <tourReservationDetailsModal v-if="data && data.calendar && data.calendar.tours" ref="details" :guide="!$can('show', 'tour_reservation')" @verified="load" />
    </div>
</template>

<script>
import breadcrumb from '../../items/BreadcrumbComponent.vue'
import BookingCalendar from '../../items/calendar/BookingCalendarComponent.vue'
import tourReservationDetailsModal from '../tour/modal/TourReservationDetailsModal.vue'
import { rental_events, tour_events } from '../../../../services/calendarEvents.js'

export default {
    name: 'TodayPage',
    components: { breadcrumb, BookingCalendar, tourReservationDetailsModal },
    data() { return { data: null, loading: false, timer: null, cal_kind: 'all' } },
    computed: {
        b() { return (this.data && this.data.blocks) || {} },
        // which kinds this user's calendar has (tours / rentals, by permission)
        cal_kinds() { const c = (this.data && this.data.calendar) || {}; return ['tours', 'rentals'].filter(k => c[k]) },
        cal_events() {
            const c = (this.data && this.data.calendar) || {}
            const on = k => this.cal_kind === 'all' || this.cal_kind === k
            const tours = on('tours') ? tour_events(c.tours, this.$t) : []
            // rentals: blue (green is a confirmed tour), red overdue, grey returned; the day's
            // count stays guests on trips — pieces are in the tooltip
            const rentals = on('rentals') ? rental_events(c.rentals, this.$t).map(e => ({ ...e, count: 0, name: '🎒 ' + e.name, tone: e.tone === 'ok' ? 'info' : e.tone })) : []
            return [...tours, ...rentals]
        },
        cal_legend() {
            const l = []
            if (this.cal_kinds.includes('tours') && this.cal_kind !== 'rentals') l.push({ tone: 'ok', label: this.$t('admin.calendar.tour_ok') }, { tone: 'warn', label: this.$t('admin.calendar.tour_warn') })
            if (this.cal_kinds.includes('rentals') && this.cal_kind !== 'tours') l.push(
                { tone: 'info', label: '🎒 ' + this.$t('admin.calendar.kind_rentals') },
                { tone: 'danger', label: this.$t('admin.calendar.rental_danger') },
                { tone: 'muted', label: this.$t('admin.calendar.rental_muted') },
            )
            return l
        },
        today_label() { return new Date().toLocaleDateString(this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB', { weekday: 'long', day: 'numeric', month: 'long' }) },
    },
    mounted() {
        this.load()
        this.timer = setInterval(() => { if (!document.hidden) this.load() }, 5 * 60 * 1000)
    },
    beforeUnmount() { clearInterval(this.timer) },
    methods: {
        load() {
            this.loading = true
            axios.get('/shop_tools/today').then(r => { this.data = r.data }).catch(() => {}).finally(() => { this.loading = false })
        },
        open_event(id, ev) {
            if (ev && ev.kind === 'rental') this.$router.push({ name: 'gearRental', query: { rental: id } })
            else if (this.$refs.details) this.$refs.details.open_by_id(id)
        },
        time(v, with_date) {
            const d = new Date(String(v).replace(' ', 'T'))
            if (isNaN(d.getTime())) return ''
            return d.toLocaleString(this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB', with_date ? { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' } : { hour: '2-digit', minute: '2-digit' })
        },
    },
}
</script>

<style scoped>
    .td__head { display: flex; align-items: baseline; gap: 1rem; flex-wrap: wrap; margin-bottom: 1rem; }
    .td__head h1 { font-size: 1.5rem; font-weight: 700; margin: 0; }
    .td__head p { color: var(--cg-muted); margin: 0; text-transform: capitalize; }
    .td__grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); }
    .td__card { border: 1px solid var(--cg-line); border-radius: .75rem; padding: 1rem; background: var(--cg-surface, #fff); }
    .td__wide { grid-column: 1 / -1; }
    .td__chip { padding: .25rem .7rem; border: 1px solid var(--cg-line); border-radius: 999px; background: #fff; font-size: .82rem; font-weight: 700; color: var(--cg-ink); cursor: pointer; }
    .td__chip.is-on { background: var(--cg-accent); border-color: var(--cg-accent); color: #fff; }
    .td__card h2 { display: flex; align-items: center; gap: .5rem; font-size: 1.1rem; font-weight: 700; margin-bottom: .75rem; }
    .td__card h3 { font-size: .8rem; text-transform: uppercase; color: var(--cg-muted); font-weight: 700; margin: .75rem 0 .25rem; }
    .td__nums { display: flex; flex-wrap: wrap; gap: .5rem; margin-bottom: .5rem; }
    .td__nums span { display: flex; flex-direction: column; min-width: 5.5rem; padding: .4rem .6rem; border-radius: .5rem; background: var(--cg-chalk); font-size: .75rem; color: var(--cg-muted); }
    .td__nums strong { font-size: 1.3rem; color: var(--cg-ink); }
    .td__nums .is-hot { background: #fbe4e4; }
    .td__nums .is-hot strong { color: #a33; }
    .td__nums .is-warn { background: #fff3cd; }
    .td__list { list-style: none; padding: 0; margin: 0; }
    .td__list li { display: flex; align-items: center; flex-wrap: wrap; gap: .25rem .5rem; padding: .35rem 0; border-bottom: 1px solid var(--cg-line); }
    .td__list li:last-child { border-bottom: 0; }
    .td__list small { color: var(--cg-muted); }
</style>
