<template>
    <div class="shop-data">
        <ul class="nav nav-tabs mb-3" role="tablist">
            <li v-for="t in tabs" :key="t.key" class="nav-item" role="presentation">
                <button type="button" class="nav-link" :class="{ active: tab === t.key }" role="tab" :aria-selected="tab === t.key" @click="open(t.key)">
                    <i :class="'fa ' + t.icon" aria-hidden="true"></i> {{ t.label }}
                </button>
            </li>
        </ul>

        <!-- All data: current state of every area -->
        <div v-show="tab === 'overview'">
            <div v-if="overview_error" class="alert alert-danger py-2">
                {{ $t('admin.dashboards.stats_load_failed') }}
                <button class="btn btn-sm btn-outline-danger ms-2" @click="load_overview">{{ $t('common.retry') }}</button>
            </div>
            <div v-else-if="!overview" class="text-center text-muted py-4">
                <span class="spinner-border spinner-border-sm text-primary" role="status"></span>
            </div>
            <div v-else class="row g-3">
                <div v-for="card in cards" :key="card.key" class="col-md-6 col-xl-3">
                    <div class="shop-data__card">
                        <div class="shop-data__card-head">
                            <h6 class="mb-0"><i :class="'fa ' + card.icon" aria-hidden="true"></i> {{ card.title }}</h6>
                            <button type="button" class="btn btn-link btn-sm p-0" @click="open(card.key)">{{ $t('admin.dashboards.data_show_table') }}</button>
                        </div>
                        <div class="shop-data__big">
                            <div class="shop-data__big-value">{{ card.big.value }}</div>
                            <div class="shop-data__big-label">{{ card.big.label }}</div>
                        </div>
                        <ul class="shop-data__list">
                            <li v-for="row in card.rows" :key="row.label" :class="{ 'is-alert': row.alert && row.value }">
                                <span>
                                    <i v-if="row.alert && row.value" class="fa fa-exclamation-circle" aria-hidden="true"></i>
                                    {{ row.label }}
                                </span>
                                <span class="fw-semibold">{{ row.value }}</span>
                            </li>
                        </ul>
                        <router-link v-if="card.page && can_open(card.page)" :to="{ name: card.page }" class="small">
                            {{ $t('admin.dashboards.data_open_page') }} <i class="fa fa-angle-right" aria-hidden="true"></i>
                        </router-link>
                    </div>
                </div>
            </div>
        </div>

        <!-- Orders: the existing list (status edit, details, custom order) -->
        <div v-if="loaded.orders" v-show="tab === 'orders'">
            <orders_list />
        </div>

        <div v-for="key in ['tours', 'rentals', 'workouts']" :key="key" v-show="tab === key">
            <tabsComponent
                v-if="loaded[key]"
                :table_data="tables[key]"
                :loading="table_loading[key]"
                :selection_functions="false"
                @update="load_table(key)"
            />
        </div>
    </div>
</template>

<script>
    import { reservation_amount } from '../../../../../../services/shop/tourPrice.js'
    import orders_list from './OrdersListComponent.vue'
    import tabsComponent from '../../../../items/data_table/TabsComponent.vue'
    import { can_open_route } from '../../../../../../services/ability/canOpen.js'

    const SYMBOL = { GEL: '₾', EUR: '€', USD: '$' }

    // Shop dashboard, bottom: "All data" (GET get_order/get_shop_overview) + one table per area.
    // Each tab only for staff who may see that area. docs/FUNCTIONS_DOCS/shop/order_statistics.md#all-data
    export default {
        components: { orders_list, tabsComponent },
        data() {
            return {
                tab: 'overview',
                overview: null,
                overview_error: false,
                loaded: { orders: false, tours: false, rentals: false, workouts: false },
                tables: { tours: [], rentals: [], workouts: [] },
                table_loading: { tours: false, rentals: false, workouts: false },
            }
        },
        computed: {
            tabs() {
                const all = [
                    { key: 'overview', icon: 'fa-th-large', label: this.$t('admin.dashboards.data_tab_overview'), perm: null },
                    { key: 'orders', icon: 'fa-shopping-cart', label: this.$t('admin.dashboards.data_tab_orders'), perm: ['show', 'order'] },
                    { key: 'tours', icon: 'fa-map-signs', label: this.$t('admin.dashboards.data_tab_tours'), perm: ['show', 'tour_reservation'] },
                    { key: 'rentals', icon: 'fa-suitcase', label: this.$t('admin.dashboards.data_tab_rentals'), perm: ['show', 'gear_rental'] },
                    { key: 'workouts', icon: 'fa-heartbeat', label: this.$t('admin.dashboards.data_tab_workouts'), perm: ['show', 'training_payment'] },
                ]
                return all.filter(t => !t.perm || this.$can(t.perm[0], t.perm[1]))
            },
            cards() {
                const o = this.overview || {}, t = this.$t.bind(this), out = []
                if (o.orders) out.push({
                    key: 'orders', icon: 'fa-shopping-cart', title: t('admin.dashboards.data_tab_orders'), page: 'allOrders',
                    big: { value: o.orders.open, label: t('admin.dashboards.data_orders_open') },
                    rows: [
                        { label: t('admin.dashboards.data_orders_awaiting'), value: o.orders.awaiting, alert: true },
                        { label: t('admin.dashboards.data_orders_done'), value: o.orders.done },
                        { label: t('admin.dashboards.data_orders_failed'), value: o.orders.failed },
                        { label: t('admin.dashboards.data_this_month'), value: o.orders.this_month },
                        { label: t('admin.dashboards.data_all'), value: o.orders.all },
                        { label: t('admin.dashboards.data_revenue_all_time'), value: this.money_map(o.orders.revenue) },
                    ],
                })
                if (o.tours) out.push({
                    key: 'tours', icon: 'fa-map-signs', title: t('admin.dashboards.data_tab_tours'), page: 'allToursReservations',
                    big: { value: o.tours.upcoming, label: t('admin.dashboards.data_tours_upcoming', { persons: o.tours.persons_upcoming }) },
                    rows: [
                        { label: t('admin.dashboards.data_tours_waiting'), value: o.tours.waiting, alert: true },
                        { label: t('admin.dashboards.data_tours_to_complete'), value: o.tours.to_complete, alert: true },
                        { label: t('admin.dashboards.data_tours_completed'), value: o.tours.completed },
                        { label: t('admin.dashboards.data_tours_fees_unpaid', { count: o.tours.fees_unpaid_count }), value: this.money_map(o.tours.fees_unpaid) },
                        { label: t('admin.dashboards.data_all'), value: o.tours.all },
                    ],
                })
                if (o.rentals) out.push({
                    key: 'rentals', icon: 'fa-suitcase', title: t('admin.dashboards.data_tab_rentals'), page: 'gearRental',
                    big: { value: o.rentals.out, label: t('admin.dashboards.data_rentals_out', { pieces: o.rentals.pieces }) },
                    rows: [
                        { label: t('admin.dashboards.data_rentals_overdue'), value: o.rentals.overdue, alert: true },
                        { label: t('admin.dashboards.data_rentals_unpaid'), value: o.rentals.unpaid, alert: true },
                        { label: t('admin.dashboards.data_rentals_returned'), value: o.rentals.returned },
                        { label: t('admin.dashboards.data_rentals_cancelled'), value: o.rentals.cancelled },
                        { label: t('admin.dashboards.data_all'), value: o.rentals.all },
                    ],
                })
                if (o.workouts) out.push({
                    key: 'workouts', icon: 'fa-heartbeat', title: t('admin.dashboards.data_tab_workouts'), page: 'trainingPaymentsList',
                    big: { value: o.workouts.subscribers, label: t('admin.dashboards.data_workouts_subscribers') },
                    rows: [
                        { label: t('admin.dashboards.data_workouts_trials'), value: o.workouts.trials },
                        { label: t('admin.dashboards.data_workouts_expiring'), value: o.workouts.expiring_7d, alert: true },
                        { label: t('admin.dashboards.data_workouts_auto_renew'), value: o.workouts.auto_renew },
                        { label: t('admin.dashboards.data_workouts_pending'), value: o.workouts.pending },
                        { label: t('admin.dashboards.data_workouts_paid', { count: o.workouts.paid_count }), value: this.money_map(o.workouts.revenue) },
                        { label: t('admin.dashboards.data_workouts_library'), value: t('admin.dashboards.data_free_paid', { free: o.workouts.workouts_free, paid: o.workouts.workouts_paid }) },
                        { label: t('admin.dashboards.data_workouts_plans'), value: t('admin.dashboards.data_free_paid', { free: o.workouts.plans_free, paid: o.workouts.plans_paid }) },
                    ],
                })
                return out
            },
        },
        mounted() {
            this.load_overview()
        },
        methods: {
            open(key) {
                this.tab = key
                if (key === 'overview' || this.loaded[key]) return
                this.loaded[key] = true
                if (key !== 'orders') this.load_table(key)
            },
            can_open(name) { return can_open_route(this.$router, this.$ability, { name }) },
            load_overview() {
                this.overview_error = false
                axios.get('get_order/get_shop_overview')
                    .then(r => { this.overview = r.data })
                    .catch(e => {
                        if (e.response && e.response.status === 403) { this.overview = {}; return }
                        this.overview_error = true
                    })
            },
            money(v, cur) {
                const n = Number(v) || 0
                const loc = this.$i18n?.locale === 'ka' ? 'ka-GE' : 'en-GB'
                return n.toLocaleString(loc, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + (SYMBOL[cur] || cur)
            },
            money_map(m) {
                const parts = Object.entries(m || {}).map(([cur, v]) => this.money(v, cur))
                return parts.length ? parts.join(' + ') : '0'
            },
            full_page(name) {
                return this.can_open(name) ? this.$router.resolve({ name }).href : null
            },
            load_table(key) {
                this.table_loading[key] = true
                const url = {
                    tours: 'set_tour/get_reservation/get_all_reservations',
                    rentals: 'set_gear_rental/rentals?scope=all',
                    workouts: 'set_training_payment/get_all_payments',
                }[key]
                axios.get(url)
                    .then(r => { this.tables[key] = [this[key + '_table'](r.data || [])] })
                    .catch(e => console.error(e))
                    .finally(() => { this.table_loading[key] = false })
            },
            tours_table(rows) {
                const t = this.$t.bind(this)
                return {
                    id: 1,
                    table_name: t('admin.dashboards.data_tab_tours'),
                    list_page: this.full_page('allToursReservations'),
                    tab_data: {
                        data: rows.map(r => ({
                            ...r,
                            tour_label: r.tour_title || '—',
                            price_label: reservation_amount(r) ? this.money(reservation_amount(r), r.price_currency || 'EUR') : '—',
                            is_completed: !!r.completed_at,
                            created_label: (r.created_at || '').substring(0, 10),
                        })),
                        tab: {
                            head: [t('common.id'), t('admin.dashboards.data_col_tour'), t('admin.dashboards.data_col_client'), t('admin.dashboards.data_col_check_in'),
                                t('admin.dashboards.data_col_persons'), t('admin.dashboards.data_col_price'), t('admin.dashboards.data_col_confirmed'),
                                t('admin.dashboards.data_col_completed'), t('admin.dashboards.data_col_guide'), t('common.date')],
                            body: [['data', ['id']], ['data', ['tour_label']], ['data', ['name']], ['data', ['check_in']], ['data', ['persons']], ['data', ['price_label']],
                                ['data', ['verificate'], 'bool'], ['data', ['is_completed'], 'bool'], ['data', ['guide_name']], ['data', ['created_label']]],
                            perm: [['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no']],
                        },
                    },
                }
            },
            rentals_table(rows) {
                const t = this.$t.bind(this)
                return {
                    id: 2,
                    table_name: t('admin.dashboards.data_tab_rentals'),
                    list_page: this.full_page('gearRental'),
                    tab_data: {
                        data: rows.map(r => ({
                            ...r,
                            status_label: t('admin.dashboards.data_rental_status_' + r.status),
                            total_label: this.money(r.total, r.currency || 'GEL'),
                            start_label: (r.start_at || '').substring(0, 10),
                            due_label: (r.due_at || '').substring(0, 10),
                        })),
                        tab: {
                            head: [t('common.id'), t('admin.dashboards.data_col_client'), t('admin.dashboards.data_col_gear'), t('admin.dashboards.data_col_from'),
                                t('admin.dashboards.data_col_due'), t('admin.dashboards.data_col_status'), t('admin.dashboards.data_col_total'),
                                t('admin.dashboards.data_col_paid'), t('admin.dashboards.data_col_warehouse')],
                            body: [['data', ['id']], ['data', ['renter']], ['data', ['gear_summary']], ['data', ['start_label']], ['data', ['due_label']],
                                ['data', ['status_label']], ['data', ['total_label']], ['data', ['is_paid'], 'bool'], ['data', ['warehouse_name']]],
                            perm: [['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no']],
                        },
                    },
                }
            },
            workouts_table(rows) {
                const t = this.$t.bind(this)
                return {
                    id: 3,
                    table_name: t('admin.dashboards.data_tab_workouts'),
                    list_page: this.full_page('trainingPaymentsList'),
                    tab_data: {
                        data: rows,
                        tab: {
                            head: [t('common.id'), t('admin.dashboards.data_col_client'), t('admin.dashboards.data_col_program'), t('admin.dashboards.data_col_period'),
                                t('admin.dashboards.data_col_total'), t('admin.dashboards.data_col_status'), t('admin.dashboards.data_col_provider'),
                                t('admin.dashboards.data_col_active'), t('admin.dashboards.data_col_until'), t('common.date')],
                            body: [['data', ['id']], ['data', ['user_label']], ['data', ['group_name']], ['data', ['period']], ['data', ['amount_label']],
                                ['data', ['status']], ['data', ['provider']], ['data', ['is_active'], 'bool'], ['data', ['expires_at']], ['data', ['created_at']]],
                            perm: [['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no']],
                        },
                    },
                }
            },
        },
    }
</script>

<style scoped>
.shop-data { width: 100%; }
.shop-data__card {
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-lg);
    background: var(--bs-body-bg);
    padding: .85rem 1rem;
    height: 100%;
    display: flex;
    flex-direction: column;
}
.shop-data__card-head {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    gap: .5rem;
    margin-bottom: .5rem;
}
.shop-data__card-head .fa { color: var(--cg-accent); }
.shop-data__big { margin-bottom: .5rem; }
.shop-data__big-value {
    font-size: 1.8rem;
    font-weight: 700;
    line-height: 1.1;
    color: var(--bs-emphasis-color);
}
.shop-data__big-label {
    font-size: .8rem;
    color: var(--bs-secondary-color);
}
.shop-data__list {
    list-style: none;
    padding: 0;
    margin: 0 0 .5rem;
    flex: 1;
}
.shop-data__list li {
    display: flex;
    justify-content: space-between;
    gap: .75rem;
    padding: .3rem 0;
    border-top: 1px solid var(--bs-border-color-translucent);
    font-size: .875rem;
}
.shop-data__list li > span:last-child { text-align: right; }
.shop-data__list li.is-alert { color: var(--bs-warning-text-emphasis); }
</style>
