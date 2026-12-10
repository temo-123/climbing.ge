<template>
    <!-- Shop dashboard → Gear rental (gear_rental › show). Rentals, gear list with
         stock / rented / available, rental warehouses. docs/FUNCTIONS_DOCS/shop/gear_rental.md -->
    <div class="row">
        <left-menu />
        <div class="col-sm-12">
            <breadcrumb />

            <div class="cg-admin-toolbar">
                <h1 class="h3">{{ $t('admin.gear_rental.title') }}</h1>
                <div class="d-flex flex-wrap gap-2">
                    <button v-if="$can('add', 'gear_rental')" type="button" class="btn btn-primary" :disabled="!warehouses.length" @click="new_rental()">
                        <i class="fa fa-plus" aria-hidden="true"></i> {{ $t('admin.gear_rental.new_rental') }}
                    </button>
                    <button type="button" class="btn btn-outline-secondary" :disabled="loading" @click="refresh()" :title="$t('common.refresh')">
                        <i class="fa fa-refresh" :class="{ 'fa-spin': loading }" aria-hidden="true"></i>
                    </button>
                </div>
            </div>

            <div v-if="loaded && !warehouses.length" class="alert alert-info">
                <i class="fa fa-info-circle" aria-hidden="true"></i> {{ $t('admin.gear_rental.start_hint') }}
            </div>

            <!-- numbers: the same "at a glance" card as the shop dashboard / admin home;
                 a tile switches to its section -->
            <admin_attention ref="glance" :blocks="['rentals']" :title="$t('admin.overview.rentals_title')" self_click @tile="on_tile" />

            <!-- sections -->
            <ul class="nav nav-tabs mb-3 gr-sections" role="tablist">
                <li v-for="s in sections" :key="s.key" class="nav-item" role="presentation">
                    <button type="button" class="nav-link" :class="{ active: section === s.key }" role="tab" :aria-selected="section === s.key" @click="go(s.key)">
                        <i class="fa" :class="s.icon" aria-hidden="true"></i> {{ $t('admin.gear_rental.section_' + s.key) }}
                        <span v-if="s.count !== null" class="badge rounded-pill text-bg-secondary">{{ s.count }}</span>
                    </button>
                </li>
            </ul>

            <tabsComponent
                v-if="section === 'rentals'"
                :key="'rentals-' + rentals_key"
                :table_data="rentals_tabs"
                @update="load_rentals"
                @show_rental="show_rental"
                @edit_rental="edit_rental"
                @return_rental="return_rental"
                @del_rental="del_rental"
                @add_rental="new_rental"
                @delete_selected="bulk_delete_rentals"
            />
            <tabsComponent
                v-if="section === 'gear'"
                :table_data="gear_tabs"
                :selection_functions="false"
                @update="load_gear"
                @edit_gear="edit_gear"
                @add_gear="new_gear"
                @del_gear="del_gear"
            />
            <!-- calendar: every rental from pick-up to due / return (the shared booking calendar) -->
            <section v-if="section === 'calendar'" class="gr-cal">
                <BookingCalendar
                    mode="view"
                    day_list
                    :events="rental_cal_events"
                    :legend="rental_cal_legend"
                    count_icon="fa-cube"
                    :hint="$t('admin.calendar.rental_hint')"
                    @open="show_rental"
                >
                    <template #title><h3><i class="fa fa-calendar" aria-hidden="true"></i> {{ $t('admin.calendar.rentals_title') }}</h3></template>
                </BookingCalendar>
            </section>

            <!-- earnings & use per gear -->
            <div v-if="section === 'stats'">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <span class="fw-semibold">{{ $t('admin.gear_rental.stats_period') }}</span>
                    <div class="btn-group btn-group-sm" role="group" :aria-label="$t('admin.gear_rental.stats_period')">
                        <button v-for="d in [30, 90, 365]" :key="d" type="button" class="btn" :class="stats_days === d ? 'btn-primary' : 'btn-outline-secondary'" @click="load_stats(d)">
                            {{ $t('admin.gear_rental.last_days', { n: d }) }}
                        </button>
                    </div>
                    <span v-if="stats" class="text-muted small ms-auto">
                        {{ $t('admin.gear_rental.stats_totals', { revenue: money(stats.totals.revenue), n: stats.totals.rentals }) }}
                    </span>
                </div>
                <p class="small text-muted">{{ $t('admin.gear_rental.stats_hint') }}</p>
                <tabsComponent v-if="stats" :key="'stats-' + stats_days" :table_data="stats_tabs" :selection_functions="false" @update="load_stats(stats_days)" @edit_gear="edit_gear" />
            </div>

            <tabsComponent
                v-if="section === 'warehouses'"
                :table_data="warehouse_tabs"
                :selection_functions="false"
                @update="load_warehouses"
                @edit_warehouse="edit_warehouse"
                @add_warehouse="new_warehouse"
                @del_warehouse="del_warehouse"
            />
        </div>

        <rentalFormModal ref="rental_form" :warehouses="warehouses" :gear="gear" @saved="on_rental_saved" />
        <rentalDetailsModal ref="rental_details" :gear="gear" @edit="edit_rental" @changed="refresh_rentals" @rent-again="rent_again" />
        <gearFormModal ref="gear_form" :warehouses="warehouses" :categories="categories" @saved="on_gear_saved" />
        <warehouseModal ref="warehouse_form" @saved="on_warehouse_saved" />
    </div>
</template>

<script>
    import admin_attention from '../../items/dashboards/AdminAttentionComponent.vue'
    import tabsComponent from '../../items/data_table/TabsComponent.vue'
    import BookingCalendar from '../../items/calendar/BookingCalendarComponent.vue'
    import { rental_events, rental_legend } from '../../../../services/calendarEvents.js'
    import breadcrumb from '../../items/BreadcrumbComponent.vue'
    import rentalFormModal from './RentalFormModal.vue'
    import rentalDetailsModal from './RentalDetailsModal.vue'
    import gearFormModal from './GearFormModal.vue'
    import warehouseModal from './RentalWarehouseModal.vue'
    import { rental_money, period_label } from './rentalFormat.js'

    export default {
        components: { admin_attention, tabsComponent, BookingCalendar, breadcrumb, rentalFormModal, rentalDetailsModal, gearFormModal, warehouseModal },
        data() {
            return {
                section: 'rentals',
                active_rentals: [],
                history_rentals: [],
                gear: [],
                warehouses: [],
                loading: false,
                loaded: false,
                rentals_key: 0,
                stats: null,
                stats_days: 90,
            }
        },
        computed: {
            sections() {
                return [
                    { key: 'rentals', icon: 'fa-handshake-o', count: this.active_rentals.length },
                    { key: 'calendar', icon: 'fa-calendar', count: null },
                    { key: 'gear', icon: 'fa-cubes', count: this.gear.length },
                    { key: 'warehouses', icon: 'fa-building-o', count: this.warehouses.length },
                    { key: 'stats', icon: 'fa-bar-chart', count: null },
                ]
            },
            rental_cal_events() { return rental_events([...this.active_rentals, ...this.history_rentals], this.$t) },
            rental_cal_legend() { return rental_legend(this.$t) },
            categories() {
                return [...new Set(this.gear.map(g => g.category).filter(Boolean))].sort()
            },
            rentals_tabs() {
                const head = [
                    this.$t('common.id'), this.$t('admin.gear_rental.renter_col'), this.$t('admin.gear_rental.phone_col'),
                    this.$t('admin.gear_rental.gear_col'), this.$t('admin.gear_rental.period_col'), this.$t('admin.gear_rental.due_col'),
                    this.$t('admin.gear_rental.total_col'), this.$t('admin.gear_rental.paid_col'), this.$t('admin.gear_rental.registered_col'),
                    this.$t('admin.gear_rental.id_card_col'), this.$t('admin.gear_rental.status_col'),
                    this.$t('admin.gear_rental.details_col'), this.$t('admin.gear_rental.return_col'), this.$t('common.edit'), this.$t('common.delete'),
                ]
                const body = [
                    ['data', ['id']],
                    ['data_action_id', ['renter'], 'show_rental'],
                    ['data', ['phone']],
                    ['data', ['gear_summary']],
                    ['data', ['period_label']],
                    ['data', ['due_label']],
                    ['data', ['total_label']],
                    ['data', ['is_paid'], 'bool'],
                    ['data', ['is_registered'], 'bool'],
                    ['data', ['has_id_card'], 'bool'],
                    ['data', ['status_label']],
                    ['action_fun_id', 'show_rental', 'btn btn-info', '<i aria-hidden="true" class="fa fa-eye"></i>'],
                    ['action_fun_id', 'return_rental', 'btn btn-success', '<i aria-hidden="true" class="fa fa-undo"></i>'],
                    ['action_fun_id', 'edit_rental', 'btn btn-primary', '<i aria-hidden="true" class="fa fa-pencil"></i>'],
                    ['action_fun_id', 'del_rental', 'btn btn-danger', '<i aria-hidden="true" class="fa fa-trash"></i>'],
                ]
                const perm = [['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['gear_rental', 'edit'], ['gear_rental', 'edit'], ['gear_rental', 'del']]
                // red = overdue, yellow = due today, grey = returned / cancelled
                const row_marks = [
                    { field: ['is_overdue'], when: 'true', class: 'table-danger', label: this.$t('admin.gear_rental.row_overdue') },
                    { when: r => r.status === 'active' && !r.is_overdue && this.is_today(r.due_at), class: 'table-warning', label: this.$t('admin.gear_rental.row_due_today') },
                    { when: r => r.status === 'active' && !r.has_started, class: 'table-info', label: this.$t('admin.gear_rental.row_booked') },
                    { when: r => r.status !== 'active', class: 'cg-row-muted', label: this.$t('admin.gear_rental.row_closed') },
                ]
                const add = this.$can('add', 'gear_rental') && this.warehouses.length
                    ? { action: 'fun', link: 'add_rental', class: 'btn btn-primary', btn_title: this.$t('admin.gear_rental.new_rental') } : undefined
                return [
                    { id: 1, table_name: this.$t('admin.gear_rental.tab_active'), add_action: add,
                      tab_data: { data: this.active_rentals, tab: { row_marks, head, body, perm } } },
                    { id: 2, table_name: this.$t('admin.gear_rental.tab_history'),
                      tab_data: { data: this.history_rentals, tab: { row_marks, head, body, perm } } },
                ]
            },
            gear_tabs() {
                const rows = this.gear.map(g => ({
                    ...g,
                    description_label: (this.$i18n.locale === 'ka' && g.ka_description) ? g.ka_description : (g.us_description || ''),
                    prices_label: (g.prices || []).map(p => period_label(this.$t, p.days) + ' ' + this.money(p.price)).join(' · '),
                    stock_label: (g.warehouses || []).filter(w => w.quantity > 0).map(w => w.name + ': ' + w.available + '/' + w.quantity).join(' · '),
                    renters_label: (g.renters || []).map(r => r.name + ' ×' + r.quantity).join(', '),
                    none_left: g.total_quantity > 0 && g.available === 0,
                    life_label: [
                        g.retire_at ? (g.retire_due ? '⚠ ' : '') + this.$t('admin.gear_rental.retire_by', { date: this.date(g.retire_at) }) : '',
                        g.inspection_due_at ? (g.inspection_due ? '⚠ ' : '') + this.$t('admin.gear_rental.next_check', { date: this.date(g.inspection_due_at) }) : '',
                    ].filter(Boolean).join(' · '),
                    needs_attention: !!(g.retire_due || g.inspection_due),
                }))
                return [{
                    id: 1,
                    table_name: this.$t('admin.gear_rental.gear_table'),
                    add_action: this.$can('add', 'gear_rental') ? { action: 'fun', link: 'add_gear', class: 'btn btn-primary', btn_title: this.$t('admin.gear_rental.add_gear') } : undefined,
                    tab_data: {
                        data: rows,
                        tab: {
                            row_marks: [
                                { field: ['needs_attention'], when: 'true', class: 'table-danger', label: this.$t('admin.gear_rental.row_attention') },
                                { field: ['none_left'], when: 'true', class: 'table-warning', label: this.$t('admin.gear_rental.row_none_left') },
                                { field: ['is_rented'], when: 'true', class: 'cg-row-accent', label: this.$t('admin.gear_rental.row_rented') },
                            ],
                            head: [
                                this.$t('common.id'), this.$t('common.name'), this.$t('admin.gear_rental.description_col'), this.$t('admin.gear_rental.category_col'), this.$t('admin.gear_rental.prices_col'),
                                this.$t('admin.gear_rental.total_qty_col'), this.$t('admin.gear_rental.rented_col'), this.$t('admin.gear_rental.available_col'),
                                this.$t('admin.gear_rental.booked_ahead_col'),
                                this.$t('admin.gear_rental.stock_col'), this.$t('admin.gear_rental.renters_col'), this.$t('admin.gear_rental.life_col'),
                                this.$t('admin.gear_rental.is_rented_col'), this.$t('admin.gear_rental.in_shop_col'),
                                this.$t('common.edit'), this.$t('common.delete'),
                            ],
                            body: [
                                ['data', ['id']],
                                ['data_action_id', ['us_name'], 'edit_gear'],
                                ['data', ['description_label']],
                                ['data', ['category']],
                                ['data', ['prices_label']],
                                ['data', ['total_quantity']],
                                ['data', ['rented']],
                                ['data', ['available']],
                                ['data', ['booked_ahead']],
                                ['data', ['stock_label']],
                                ['data', ['renters_label']],
                                ['data', ['life_label']],
                                ['data', ['is_rented'], 'bool'],
                                ['data', ['show_in_shop'], 'bool'],
                                ['action_fun_id', 'edit_gear', 'btn btn-primary', '<i aria-hidden="true" class="fa fa-pencil"></i>'],
                                ['action_fun_id', 'del_gear', 'btn btn-danger', '<i aria-hidden="true" class="fa fa-trash"></i>'],
                            ],
                            perm: [['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['gear_rental', 'edit'], ['gear_rental', 'del']],
                        },
                    },
                }]
            },
            stats_tabs() {
                const rows = (this.stats ? this.stats.gear : []).map(g => ({
                    ...g, id: g.gear_id,
                    revenue_label: this.money(g.revenue),
                    per_piece_label: g.revenue_per_piece === null ? '—' : this.money(g.revenue_per_piece),
                    use_label: g.utilization === null ? '—' : g.utilization + ' %',
                    idle: g.owned > 0 && g.rentals === 0,
                    busy: g.utilization !== null && g.utilization >= 60,
                }))
                return [{
                    id: 1,
                    table_name: this.$t('admin.gear_rental.stats_table'),
                    tab_data: {
                        data: rows,
                        tab: {
                            row_marks: [
                                { field: ['busy'], when: 'true', class: 'table-success', label: this.$t('admin.gear_rental.row_busy') },
                                { field: ['idle'], when: 'true', class: 'cg-row-muted', label: this.$t('admin.gear_rental.row_idle') },
                            ],
                            head: [
                                this.$t('common.name'), this.$t('admin.gear_rental.category_col'), this.$t('admin.gear_rental.owned_col'),
                                this.$t('admin.gear_rental.rentals_col'), this.$t('admin.gear_rental.pieces_rented_col'), this.$t('admin.gear_rental.piece_days_col'),
                                this.$t('admin.gear_rental.use_col'), this.$t('admin.gear_rental.revenue_col'), this.$t('admin.gear_rental.per_piece_col'),
                            ],
                            body: [
                                ['data_action_id', ['name'], 'edit_gear'],
                                ['data', ['category']],
                                ['data', ['owned']],
                                ['data', ['rentals']],
                                ['data', ['pieces']],
                                ['data', ['piece_days']],
                                ['data', ['use_label']],
                                ['data', ['revenue_label']],
                                ['data', ['per_piece_label']],
                            ],
                            perm: [['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no']],
                        },
                    },
                }]
            },
            warehouse_tabs() {
                return [{
                    id: 1,
                    table_name: this.$t('admin.gear_rental.warehouses_table'),
                    add_action: this.$can('add', 'gear_rental') ? { action: 'fun', link: 'add_warehouse', class: 'btn btn-primary', btn_title: this.$t('admin.gear_rental.add_warehouse') } : undefined,
                    tab_data: {
                        data: this.warehouses,
                        tab: {
                            head: [
                                this.$t('common.id'), this.$t('common.name'), this.$t('admin.gear_rental.general'), this.$t('admin.gear_rental.address_col'),
                                this.$t('admin.gear_rental.kinds_col'), this.$t('admin.gear_rental.pieces_col'), this.$t('admin.gear_rental.active_rentals_col'),
                                this.$t('common.edit'), this.$t('common.delete'),
                            ],
                            body: [
                                ['data', ['id']],
                                ['data_action_id', ['name'], 'edit_warehouse'],
                                ['data', ['general'], 'bool'],
                                ['data', ['address']],
                                ['data', ['kinds']],
                                ['data', ['pieces']],
                                ['data', ['active_rentals']],
                                ['action_fun_id', 'edit_warehouse', 'btn btn-primary', '<i aria-hidden="true" class="fa fa-pencil"></i>'],
                                ['action_fun_id', 'del_warehouse', 'btn btn-danger', '<i aria-hidden="true" class="fa fa-trash"></i>'],
                            ],
                            perm: [['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['gear_rental', 'edit'], ['gear_rental', 'del']],
                        },
                    },
                }]
            },
        },
        mounted() {
            const s = this.$route.query.section
            if (['rentals', 'calendar', 'gear', 'warehouses', 'stats'].includes(s)) this.section = s
            this.refresh()
            if (this.section === 'stats') this.load_stats(this.stats_days)
            // ?rental=ID (Today page) opens that rental's details
            const rid = parseInt(this.$route.query.rental, 10)
            if (rid) this.$nextTick(() => this.show_rental(rid))
        },
        methods: {
            money(v) { return rental_money(v) },
            refresh() {
                this.loading = true
                return Promise.all([this.load_summary(), this.load_rentals(), this.load_gear(), this.load_warehouses()])
                    .finally(() => { this.loading = false; this.loaded = true })
            },
            refresh_rentals() {
                return Promise.all([this.load_summary(), this.load_rentals(), this.load_gear()])
            },
            go(section) {
                this.section = section
                if (section === 'stats' && !this.stats) this.load_stats(this.stats_days)
                const query = { ...this.$route.query, section }
                this.$router.replace({ query }).catch(() => {})
            },
            // refresh the "at a glance" card after a change
            load_summary() {
                if (this.$refs.glance) this.$refs.glance.load()
                return Promise.resolve()
            },
            on_tile(key) {
                this.go(['rental_pieces_out', 'rental_gear_attention'].includes(key) ? 'gear' : 'rentals', 0)
            },
            load_rentals() {
                return Promise.all([
                    axios.get('/set_gear_rental/rentals', { params: { scope: 'active' } }),
                    axios.get('/set_gear_rental/rentals', { params: { scope: 'history' } }),
                ]).then(([a, h]) => {
                    this.active_rentals = (a.data || []).map(this.prepare_rental)
                    this.history_rentals = (h.data || []).map(this.prepare_rental)
                    this.rentals_key++
                }).catch(() => {})
            },
            load_gear() {
                return axios.get('/set_gear_rental/gear').then(r => { this.gear = r.data || [] }).catch(() => {})
            },
            load_stats(days) {
                this.stats_days = days
                return axios.get('/set_gear_rental/gear_stats', { params: { days } }).then(r => { this.stats = r.data }).catch(() => {})
            },
            load_warehouses() {
                return axios.get('/set_gear_rental/warehouses').then(r => { this.warehouses = r.data || [] }).catch(() => {})
            },
            prepare_rental(r) {
                return {
                    ...r,
                    period_label: this.date(r.start_at) + ' · ' + period_label(this.$t, r.days),
                    due_label: this.date(r.due_at, true),
                    total_label: this.money(r.total) + (r.deposit ? ' (+' + this.money(r.deposit) + ' ' + this.$t('admin.gear_rental.deposit_short') + ')' : ''),
                    status_label: r.is_overdue ? this.$t('admin.gear_rental.status_overdue')
                        : (r.status === 'active' && !r.has_started ? this.$t('admin.gear_rental.status_booked')
                        : (r.is_partly_back ? this.$t('admin.gear_rental.partly_back', { n: r.pieces_out }) : this.$t('admin.gear_rental.status_' + r.status))),
                }
            },
            date(v, with_time = false) {
                if (!v) return ''
                const d = new Date(String(v).replace(' ', 'T'))
                if (isNaN(d.getTime())) return v
                const opt = { day: 'numeric', month: 'short', year: 'numeric' }
                if (with_time) Object.assign(opt, { hour: '2-digit', minute: '2-digit' })
                return d.toLocaleString(this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB', opt)
            },
            is_today(v) {
                if (!v) return false
                const d = new Date(String(v).replace(' ', 'T'))
                return d.toDateString() === new Date().toDateString()
            },
            find_rental(id) {
                return [...this.active_rentals, ...this.history_rentals].find(r => String(r.id) === String(id))
            },

            // rentals
            new_rental() { this.$refs.rental_form.open() },
            edit_rental(id) { this.$refs.rental_form.open(id) },
            show_rental(id) { this.$refs.rental_details.open(id) },
            return_rental(id) { this.$refs.rental_details.open_return(id) },
            rent_again(prefill) { this.$refs.rental_form.open(null, prefill) },
            on_rental_saved(rental) {
                this.refresh_rentals()
                if (rental && rental.id) this.$refs.rental_details.open(rental.id)
            },
            del_rental(id) {
                if (!confirm(this.$t('admin.gear_rental.confirm_delete_rental'))) return
                axios.delete('/set_gear_rental/del_rental/' + id).then(() => this.refresh_rentals()).catch(() => {})
            },
            bulk_delete_rentals(ids) {
                if (!confirm(this.$t('admin.gear_rental.confirm_delete_rental'))) return
                axios.post('/set_gear_rental/bulk_delete', { ids }).then(() => this.refresh_rentals()).catch(() => {})
            },

            // gear
            new_gear() { this.$refs.gear_form.open() },
            edit_gear(id) { this.$refs.gear_form.open(this.gear.find(g => String(g.id) === String(id))) },
            on_gear_saved() { this.load_gear(); this.load_summary(); this.load_warehouses() },
            del_gear(id) {
                if (!confirm(this.$t('admin.common.confirm_delete'))) return
                axios.delete('/set_gear_rental/del_gear/' + id)
                    .then(() => { this.load_gear(); this.load_summary() })
                    .catch(e => this.server_message(e))
            },

            // warehouses
            new_warehouse() { this.$refs.warehouse_form.open() },
            edit_warehouse(id) { this.$refs.warehouse_form.open(this.warehouses.find(w => String(w.id) === String(id))) },
            on_warehouse_saved() { this.load_warehouses(); this.load_gear() },
            del_warehouse(id) {
                if (!confirm(this.$t('admin.gear_rental.confirm_delete_warehouse'))) return
                axios.delete('/set_gear_rental/del_warehouse/' + id)
                    .then(() => { this.load_warehouses(); this.load_gear(); this.load_summary() })
                    .catch(e => this.server_message(e))
            },
            server_message(e) {
                const msg = e.response && e.response.status === 422 && e.response.data && e.response.data.message
                if (msg) this.$bus.$emit('toast', { type: 'warning', message: msg })
            },
        },
    }
</script>

<style scoped>
.gr-cal { margin-bottom: 1rem; padding: 1rem 1.1rem; border: 1px solid var(--cg-line); border-radius: var(--cg-r); background: #fff; }
.gr-sections .nav-link { display: inline-flex; align-items: center; gap: .4rem; }
.gr-sections .nav-link.active { border-bottom-color: var(--cg-accent); }
</style>
