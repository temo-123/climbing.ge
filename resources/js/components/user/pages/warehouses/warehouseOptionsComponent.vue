<template>
    <!-- One warehouse's stock (docs/FUNCTIONS_DOCS/shop/warehouse_stock.md): summary tiles,
         search + category / brand / stock filters + sort (kept in the URL), list or
         grouped-by-product view, quantity steppers (saved after a short pause),
         "not in this warehouse yet" rows to add in one click, CSV export, barcode scanner,
         move to another warehouse, combinations. Rows: GET get_warehouse/stock_overview/{id}. -->
    <div class="row wh">
        <div class="col-md-12">
            <div class="wh-head">
                <div>
                    <button class="btn btn-outline-secondary btn-sm mb-2" @click="go_back()"><i class="fa fa-arrow-left" aria-hidden="true"></i> {{ $t('common.back') }}</button>
                    <h1 class="wh-head__title">
                        <i class="fa fa-cubes" aria-hidden="true"></i> {{ warehouse.name || $t('admin.export.loading_ellipsis') }}
                        <span v-if="warehouse.general" class="badge text-bg-primary">{{ $t('admin.warehouses.general_badge') }}</span>
                        <span v-if="warehouse.is_sale_point" class="badge text-bg-info">{{ $t('admin.warehouses.sale_point_col') }}</span>
                    </h1>
                    <p v-if="warehouse.general" class="text-muted small mb-0">{{ $t('admin.warehouses.general_hint') }}</p>
                </div>
                <div class="wh-head__actions">
                    <button class="btn btn-outline-secondary" @click="get_data()" :title="$t('common.refresh')"><i class="fa fa-refresh" :class="{ 'fa-spin': loading }" aria-hidden="true"></i></button>
                    <button class="btn btn-outline-secondary" @click="export_csv()" :disabled="!visible_rows.length"><i class="fa fa-download" aria-hidden="true"></i> {{ $t('admin.warehouses.export_csv_btn') }}</button>
                    <button v-if="can_edit" class="btn btn-warning" @click="toggleScanMode()"><i class="fa fa-barcode" aria-hidden="true"></i> {{ scanMode ? $t('admin.warehouses.close_scanner_btn') : $t('admin.warehouses.scan_barcode_btn') }}</button>
                    <button v-if="can_edit" class="btn btn-primary" @click="set_filter('stock', 'missing')"><i class="fa fa-plus" aria-hidden="true"></i> {{ $t('admin.warehouses.add_product_option_btn') }}</button>
                </div>
            </div>

            <!-- Barcode scan panel: each scan adds the quantity to this warehouse -->
            <div v-if="scanMode" class="card border-warning mb-3">
                <div class="card-body">
                    <div class="d-flex flex-wrap align-items-center" style="gap: 10px;">
                        <i class="fa fa-barcode fa-2x text-warning" aria-hidden="true"></i>
                        <input ref="barcodeInput" type="text" v-model="scanBarcode" @keydown.enter.prevent="submitScan()" class="form-control" :placeholder="$t('admin.warehouses.scan_barcode_placeholder')" autocomplete="off" style="max-width: 360px;" />
                        <input type="number" v-model="scanQuantity" class="form-control" min="1" style="width: 90px;" :aria-label="$t('admin.warehouses.qty_placeholder')" :placeholder="$t('admin.warehouses.qty_placeholder')" />
                        <button class="btn btn-primary" @click="submitScan()" :disabled="scanLoading || !scanBarcode.trim()">
                            <span v-if="scanLoading" class="spinner-border spinner-border-sm" role="status"></span>
                            {{ $t('admin.warehouses.add_btn') }}
                        </button>
                    </div>
                    <div v-if="scanResult" class="mt-2 mb-0 alert py-2" :class="scanResult.success ? 'alert-success' : 'alert-danger'">{{ scanResult.message }}</div>
                </div>
            </div>

            <!-- summary: what is shown under the current filters -->
            <div class="wh-tiles">
                <div class="wh-tile">
                    <span class="wh-tile__num">{{ summary.options }}</span>
                    <span class="wh-tile__label">{{ $t('admin.warehouses.tile_options') }}</span>
                </div>
                <div class="wh-tile">
                    <span class="wh-tile__num">{{ summary.units }}</span>
                    <span class="wh-tile__label">{{ $t('admin.warehouses.tile_units') }}</span>
                </div>
                <div class="wh-tile">
                    <span class="wh-tile__num">{{ money(summary.value) }}</span>
                    <span class="wh-tile__label">{{ $t('admin.warehouses.tile_value') }}</span>
                </div>
                <button type="button" class="wh-tile is-warn" :class="{ active: filters.stock === 'low' }" @click="set_filter('stock', filters.stock === 'low' ? '' : 'low')">
                    <span class="wh-tile__num">{{ counts.low }}</span>
                    <span class="wh-tile__label">{{ $t('admin.warehouses.tile_low') }}</span>
                </button>
                <button type="button" class="wh-tile is-danger" :class="{ active: filters.stock === 'empty' }" @click="set_filter('stock', filters.stock === 'empty' ? '' : 'empty')">
                    <span class="wh-tile__num">{{ counts.empty }}</span>
                    <span class="wh-tile__label">{{ $t('admin.warehouses.tile_empty') }}</span>
                </button>
            </div>

            <!-- filters -->
            <div class="wh-filters">
                <div class="wh-filters__search">
                    <i class="fa fa-search" aria-hidden="true"></i>
                    <input ref="search" type="search" class="form-control" v-model="filters.q" @input="sync_url()" :placeholder="$t('admin.warehouses.search_placeholder')" :aria-label="$t('admin.warehouses.search_placeholder')" />
                </div>
                <select class="form-select" v-model="filters.stock" @change="sync_url()" :aria-label="$t('admin.warehouses.stock_filter_label')">
                    <option value="">{{ $t('admin.warehouses.stock_all') }}</option>
                    <option value="in">{{ $t('admin.warehouses.stock_in') }}</option>
                    <option value="low">{{ $t('admin.warehouses.stock_low') }}</option>
                    <option value="empty">{{ $t('admin.warehouses.stock_empty') }}</option>
                    <option v-if="can_edit" value="missing">{{ $t('admin.warehouses.stock_missing') }}</option>
                </select>
                <select class="form-select" v-model="filters.cat" @change="sync_url()" :aria-label="$t('admin.export.all_categories_option')">
                    <option value="">{{ $t('admin.export.all_categories_option') }}</option>
                    <option v-for="c in availableCategories" :key="c.id" :value="String(c.id)">{{ c.name }} ({{ c.n }})</option>
                </select>
                <select class="form-select" v-model="filters.brand" @change="sync_url()" :aria-label="$t('admin.warehouses.all_brands_option')">
                    <option value="">{{ $t('admin.warehouses.all_brands_option') }}</option>
                    <option v-for="b in availableBrands" :key="b.id" :value="String(b.id)">{{ b.name }} ({{ b.n }})</option>
                </select>
                <select class="form-select" v-model="filters.sort" @change="sync_url()" :aria-label="$t('admin.warehouses.sort_label')">
                    <option value="">{{ $t('admin.warehouses.sort_name') }}</option>
                    <option value="qty_asc">{{ $t('admin.warehouses.sort_qty_asc') }}</option>
                    <option value="qty_desc">{{ $t('admin.warehouses.sort_qty_desc') }}</option>
                    <option value="value_desc">{{ $t('admin.warehouses.sort_value_desc') }}</option>
                    <option value="recent">{{ $t('admin.warehouses.sort_recent') }}</option>
                </select>
                <div class="btn-group" role="group">
                    <button class="btn" :class="viewMode === 'flat' ? 'btn-primary' : 'btn-outline-secondary'" @click="set_view('flat')" :title="$t('admin.warehouses.flat_view_btn')"><i class="fa fa-list" aria-hidden="true"></i></button>
                    <button class="btn" :class="viewMode === 'grouped' ? 'btn-primary' : 'btn-outline-secondary'" @click="set_view('grouped')" :title="$t('admin.warehouses.grouped_by_product_btn')"><i class="fa fa-th-large" aria-hidden="true"></i></button>
                </div>
                <button v-if="has_filters" class="btn btn-link btn-sm" @click="clear_filters()">{{ $t('admin.warehouses.clear_filters_btn') }}</button>
            </div>

            <div v-if="filters.stock === 'missing'" class="alert alert-info py-2">
                <i class="fa fa-info-circle" aria-hidden="true"></i> {{ $t('admin.warehouses.missing_hint') }}
            </div>
        </div>

        <div class="col-md-12">
            <div v-if="loading && !rows.length" class="text-center py-5">
                <div class="spinner-border" role="status"><span class="visually-hidden">{{ $t('admin.export.loading_ellipsis') }}</span></div>
            </div>

            <!-- empty states -->
            <div v-else-if="!visible_rows.length" class="wh-empty">
                <i class="fa fa-inbox fa-3x" aria-hidden="true"></i>
                <p v-if="has_filters">{{ $t('admin.warehouses.no_products_match_filters') }}</p>
                <p v-else>{{ $t('admin.warehouses.no_product_options_found') }}</p>
                <button v-if="has_filters" class="btn btn-outline-secondary" @click="clear_filters()">{{ $t('admin.warehouses.clear_filters_btn') }}</button>
                <button v-else-if="can_edit" class="btn btn-primary" @click="set_filter('stock', 'missing')">{{ $t('admin.warehouses.add_first_product_option_btn') }}</button>
            </div>

            <template v-else>
                <div v-for="group in shown_groups" :key="group.key" class="card mb-3 wh-card">
                    <div v-if="viewMode === 'grouped'" class="card-header wh-group">
                        <div class="wh-group__title">
                            <strong>{{ group.title }}</strong>
                            <span v-if="group.product && !group.product.published" class="badge text-bg-secondary">{{ $t('admin.warehouses.draft_badge') }}</span>
                            <small class="text-muted">{{ [group.product && group.product.brand, group.product && group.product.category].filter(Boolean).join(' · ') }}</small>
                        </div>
                        <div class="wh-group__meta">
                            <span>{{ $t('admin.warehouses.group_units', { n: group.units }) }}</span>
                            <span>{{ money(group.value) }}</span>
                            <router-link v-if="can_options && group.product" :to="{ name: 'productOptionsControl', params: { id: group.product.id } }" class="btn btn-sm btn-outline-secondary">
                                <i class="fa fa-sliders" aria-hidden="true"></i> {{ $t('admin.warehouses.product_options_link') }}
                            </router-link>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 wh-table">
                            <thead>
                                <tr>
                                    <th style="width: 64px;"></th>
                                    <th>{{ viewMode === 'grouped' ? $t('admin.warehouses.col_option_name') : $t('admin.warehouses.col_product_option') }}</th>
                                    <th>{{ $t('common.price') }}</th>
                                    <th class="text-center">{{ filters.stock === 'missing' ? $t('admin.warehouses.col_add_qty') : $t('admin.warehouses.col_quantity') }}</th>
                                    <th class="text-end">{{ $t('admin.warehouses.col_value') }}</th>
                                    <th v-if="can_edit" class="text-end"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in group.rows" :key="row.id" :class="{ 'is-low': row.is_low, 'is-empty': row.in_warehouse && row.quantity === 0 }">
                                    <td>
                                        <img v-if="row.image" loading="lazy" decoding="async" :src="'/images/product_option_img/' + row.image" :alt="row.name" class="wh-thumb" />
                                        <span v-else class="wh-thumb wh-thumb--none"><i class="fa fa-picture-o" aria-hidden="true"></i></span>
                                    </td>
                                    <td>
                                        <div v-if="viewMode !== 'grouped'" class="fw-bold">
                                            {{ row.product.title }}
                                            <span v-if="!row.product.published" class="badge text-bg-secondary">{{ $t('admin.warehouses.draft_badge') }}</span>
                                        </div>
                                        <div :class="viewMode === 'grouped' ? 'fw-bold' : ''">{{ row.name }}</div>
                                        <div class="wh-sub">
                                            <span v-if="row.barcode"><i class="fa fa-barcode" aria-hidden="true"></i> {{ row.barcode }}</span>
                                            <span>#{{ row.id }}</span>
                                            <span v-if="row.is_low" class="text-warning fw-bold"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> {{ $t('admin.warehouses.low_badge', { min: row.min }) }}</span>
                                            <span v-if="row.elsewhere.length" :title="row.elsewhere.map(e => e.name + ': ' + e.quantity).join(', ')">
                                                <i class="fa fa-building-o" aria-hidden="true"></i> {{ $t('admin.warehouses.elsewhere', { n: row.elsewhere.reduce((s, e) => s + e.quantity, 0) }) }}
                                            </span>
                                        </div>
                                        <div v-for="c in option_combinations(row)" :key="c.id" class="wh-sub" :class="{ 'text-danger': c.sets === 0 }">
                                            = {{ $t('admin.warehouses.combo_hint', { sets: c.sets, name: c.name, per: c.per_set }) }}
                                        </div>
                                    </td>
                                    <td class="text-nowrap">
                                        {{ money(row.price, row.currency) }}
                                        <div v-if="row.sale_price < row.price" class="wh-sub text-success">{{ money(row.sale_price, row.currency) }}</div>
                                    </td>
                                    <td class="text-center">
                                        <!-- not in this warehouse yet: how many to add -->
                                        <div v-if="!row.in_warehouse" class="wh-qty">
                                            <input type="number" min="1" class="form-control form-control-sm" v-model.number="row.add_qty" @keydown.enter.prevent="add_missing(row)" :aria-label="$t('admin.warehouses.col_add_qty')" />
                                            <button class="btn btn-sm btn-success" :disabled="row.saving || !(row.add_qty > 0)" @click="add_missing(row)">
                                                <i class="fa" :class="row.saving ? 'fa-spinner fa-spin' : 'fa-plus'" aria-hidden="true"></i> {{ $t('admin.warehouses.add_btn') }}
                                            </button>
                                        </div>
                                        <div v-else-if="can_edit" class="wh-qty">
                                            <button type="button" class="btn btn-sm btn-outline-secondary" @click="step(row, -1)" :disabled="row.quantity <= 0" :aria-label="$t('admin.warehouses.decrease_quantity_tooltip')">−</button>
                                            <input type="number" min="0" class="form-control form-control-sm" v-model.number="row.quantity" @change="queue_save(row, 0)" :aria-label="$t('admin.warehouses.col_quantity')" />
                                            <button type="button" class="btn btn-sm btn-outline-secondary" @click="step(row, 1)" :aria-label="$t('admin.warehouses.increase_quantity_tooltip')">+</button>
                                            <i class="fa wh-qty__state" :class="row.saving ? 'fa-spinner fa-spin text-muted' : (row.saved ? 'fa-check text-success' : '')" aria-hidden="true"></i>
                                        </div>
                                        <strong v-else>{{ row.quantity }}</strong>
                                    </td>
                                    <td class="text-end text-nowrap">{{ row.in_warehouse ? money(row.price * row.quantity, row.currency) : '—' }}</td>
                                    <td v-if="can_edit" class="text-end text-nowrap">
                                        <template v-if="row.in_warehouse">
                                            <button class="btn btn-sm btn-outline-warning" @click="openMigrateModal(row)" :disabled="row.quantity <= 0" :title="$t('admin.warehouses.move_title')"><i class="fa fa-exchange" aria-hidden="true"></i></button>
                                            <router-link v-if="can_options && viewMode !== 'grouped'" :to="{ name: 'productOptionsControl', params: { id: row.product.id } }" class="btn btn-sm btn-outline-secondary" :title="$t('admin.warehouses.product_options_link')"><i class="fa fa-sliders" aria-hidden="true"></i></router-link>
                                            <button class="btn btn-sm btn-outline-danger" @click="deleteOption(row)" :title="$t('admin.warehouses.remove_title')"><i class="fa fa-trash" aria-hidden="true"></i></button>
                                        </template>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div v-if="hidden_count > 0" class="text-center mb-4">
                    <button class="btn btn-outline-secondary" @click="limit += 50">{{ $t('admin.warehouses.show_more', { n: hidden_count }) }}</button>
                </div>
            </template>
        </div>

        <!-- Option combinations: whole sets this warehouse can make (docs/FUNCTIONS_DOCS/shop/option_combinations.md) -->
        <div v-if="combinations.length > 0 && filters.stock !== 'missing'" class="col-md-12 mt-3">
            <h3 class="h5">{{ $t('admin.warehouses.combinations_title') }}</h3>
            <p class="text-muted small">{{ $t('admin.warehouses.combinations_hint') }}</p>
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>{{ $t('common.id') }}</th>
                            <th>{{ $t('admin.warehouses.col_combination') }}</th>
                            <th>{{ $t('admin.warehouses.col_combination_parts') }}</th>
                            <th>{{ $t('admin.warehouses.col_sets') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="combo in combinations" :key="combo.id">
                            <td>c{{ combo.id }}</td>
                            <td>
                                <div class="fw-bold">{{ combo.name }}</div>
                                <small class="text-muted">{{ product_title(combo.product_id, combo.product_name) }}</small>
                            </td>
                            <td>
                                <div v-for="part in combo.parts" :key="part.option_id" :class="{ 'text-danger': part_stock(part) < part.per_set }">
                                    {{ part.option_name }}:
                                    {{ $t('admin.warehouses.combo_part_line', { stock: part_stock(part), per: part.per_set, sets: Math.floor(part_stock(part) / part.per_set) }) }}
                                </div>
                            </td>
                            <td>
                                <span class="badge fs-6" :class="combo_sets(combo) > 0 ? 'text-bg-success' : 'text-bg-danger'">
                                    {{ combo_sets(combo) > 0 ? combo_sets(combo) : $t('admin.shop.out_of_stock') }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <migrateOptionModal ref="migrateOptionModalRef" @update="get_data()" />
    </div>
</template>

<script>
    import migrateOptionModal from './modals/migratePtroductOptionModalComponent.vue'

    const SORTS = ['', 'qty_asc', 'qty_desc', 'value_desc', 'recent']
    const STOCKS = ['', 'in', 'low', 'empty', 'missing']

    export default {
        components: { migrateOptionModal },
        data() {
            return {
                rows: [],
                combinations: [],
                warehouse: {},
                loading: false,
                loaded_missing: false,
                viewMode: localStorage.getItem('wh_view') === 'flat' ? 'flat' : 'grouped',
                filters: { q: '', cat: '', brand: '', stock: '', sort: '' },
                limit: 50,
                scanMode: false,
                scanBarcode: '',
                scanQuantity: 1,
                scanLoading: false,
                scanResult: null,
                timers: {},
            }
        },
        computed: {
            can_edit() { return this.$can('edit', 'warehouse') },
            can_options() { return this.$can('show', 'product_option') },

            // rows of this warehouse (the "missing" ones only while that filter is on)
            base_rows() {
                return this.filters.stock === 'missing' ? this.rows.filter(r => !r.in_warehouse) : this.rows.filter(r => r.in_warehouse)
            },
            counts() {
                const here = this.rows.filter(r => r.in_warehouse)
                return {
                    low: here.filter(r => r.is_low).length,
                    empty: here.filter(r => r.quantity === 0).length,
                }
            },
            availableCategories() { return this.facet(r => r.product.category_id, r => r.product.category) },
            availableBrands() { return this.facet(r => r.product.brand_id, r => r.product.brand) },

            visible_rows() {
                const f = this.filters
                const words = f.q.trim().toLowerCase().split(/\s+/).filter(Boolean)
                let list = this.base_rows.filter(r => {
                    if (f.cat && String(r.product.category_id) !== f.cat) return false
                    if (f.brand && String(r.product.brand_id) !== f.brand) return false
                    if (f.stock === 'in' && !(r.quantity > 0)) return false
                    if (f.stock === 'low' && !r.is_low) return false
                    if (f.stock === 'empty' && r.quantity !== 0) return false
                    if (words.length) {
                        const hay = [r.product.title, r.product.title_ka, r.product.url_title, r.name, r.barcode, '#' + r.id, r.product.brand, r.product.category, r.product.subcategory].join(' ').toLowerCase()
                        if (!words.every(w => hay.includes(w))) return false
                    }
                    return true
                })
                const by = {
                    qty_asc: (a, b) => a.quantity - b.quantity,
                    qty_desc: (a, b) => b.quantity - a.quantity,
                    value_desc: (a, b) => b.price * b.quantity - a.price * a.quantity,
                    recent: (a, b) => String(b.stock_updated_at || '').localeCompare(String(a.stock_updated_at || '')),
                }[f.sort]
                const name = (a, b) => a.product.title.localeCompare(b.product.title) || a.name.localeCompare(b.name)
                return list.slice().sort((a, b) => (by ? by(a, b) : 0) || name(a, b))
            },
            // flat view = one group without a header; grouped = per product, in the sorted order
            groups() {
                if (this.viewMode !== 'grouped') return [{ key: 'all', rows: this.visible_rows }]
                const map = new Map()
                this.visible_rows.forEach(r => {
                    if (!map.has(r.product.id)) map.set(r.product.id, { key: r.product.id, title: r.product.title, product: r.product, rows: [], units: 0, value: 0 })
                    const g = map.get(r.product.id)
                    g.rows.push(r); g.units += r.quantity; g.value += r.price * r.quantity
                })
                return [...map.values()]
            },
            shown_groups() {
                if (this.viewMode !== 'grouped') return [{ key: 'all', rows: this.visible_rows.slice(0, this.limit * 4) }]
                return this.groups.slice(0, this.limit)
            },
            // flat: rows not drawn yet, grouped: products not drawn yet
            hidden_count() {
                if (this.viewMode !== 'grouped') return Math.max(0, this.visible_rows.length - this.limit * 4)
                return Math.max(0, this.groups.length - this.limit)
            },
            summary() {
                const rows = this.visible_rows.filter(r => r.in_warehouse)
                return {
                    options: this.visible_rows.length,
                    units: rows.reduce((s, r) => s + r.quantity, 0),
                    value: rows.reduce((s, r) => s + r.price * r.quantity, 0),
                }
            },
            has_filters() { return !!(this.filters.q || this.filters.cat || this.filters.brand || this.filters.stock) },
        },
        watch: {
            'filters.stock'(v) {
                this.limit = 50
                if (v === 'missing' && !this.loaded_missing) this.get_rows()
            },
        },
        mounted() {
            const q = this.$route.query
            this.filters = {
                q: typeof q.q === 'string' ? q.q : '',
                cat: typeof q.cat === 'string' ? q.cat : '',
                brand: typeof q.brand === 'string' ? q.brand : '',
                stock: STOCKS.includes(q.stock) ? q.stock : '',
                sort: SORTS.includes(q.sort) ? q.sort : '',
            }
            this.get_data()
            document.querySelector('body').style.marginLeft = '0'
            const nav = document.querySelector('.admin_page_header_navbar')
            if (nav) nav.style.marginLeft = '0'
        },
        beforeUnmount() {
            Object.values(this.timers).forEach(clearTimeout)
        },
        methods: {
            go_back() { this.$router.go(-1) },

            money(v, currency = '₾') {
                const n = Number(v) || 0
                return n.toLocaleString(this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB', { minimumFractionDigits: 0, maximumFractionDigits: 2 }) + ' ' + currency
            },
            facet(id_of, name_of) {
                const map = {}
                this.base_rows.forEach(r => {
                    const id = id_of(r)
                    if (!id) return
                    map[id] = map[id] || { id, name: name_of(r) || '#' + id, n: 0 }
                    map[id].n++
                })
                return Object.values(map).sort((a, b) => a.name.localeCompare(b.name))
            },
            product_title(id, fallback) {
                const r = this.rows.find(x => x.product.id === id)
                return r ? r.product.title : fallback
            },

            // ── filters in the URL, so a filtered view can be bookmarked / shared ──
            sync_url() {
                const query = {}
                Object.entries(this.filters).forEach(([k, v]) => { if (v) query[k] = v })
                this.$router.replace({ query }).catch(() => {})
            },
            set_filter(key, value) {
                this.filters[key] = value
                this.sync_url()
                if (key === 'stock' && value === 'missing') this.$nextTick(() => this.$refs.search && this.$refs.search.focus())
            },
            clear_filters() {
                this.filters = { q: '', cat: '', brand: '', stock: '', sort: this.filters.sort }
                this.sync_url()
            },
            set_view(mode) {
                this.viewMode = mode
                this.limit = 50
                localStorage.setItem('wh_view', mode)
            },

            // ── data ──
            get_data() {
                this.get_rows()
                axios.get(`/get_warehouse/get_warehouse_combinations/${this.$route.params.id}`)
                    .then(r => { this.combinations = r.data.combinations || [] })
                    .catch(e => console.error(e))
            },
            get_rows() {
                this.loading = true
                const missing = this.filters.stock === 'missing' || this.loaded_missing
                return axios.get(`/get_warehouse/stock_overview/${this.$route.params.id}`, { params: missing ? { missing: 1 } : {} })
                    .then(r => {
                        this.warehouse = r.data.warehouse || {}
                        this.rows = (r.data.rows || []).map(row => ({ ...row, stock: row.quantity, add_qty: 1, saving: false, saved: false }))
                        this.loaded_missing = missing
                    })
                    .catch(e => { console.error(e); alert(this.$t('admin.warehouses.load_failed')) })
                    .finally(() => { this.loading = false })
            },

            // ── quantity: steppers / typing, saved after a short pause ──
            step(row, d) {
                row.quantity = Math.max(0, (parseInt(row.quantity) || 0) + d)
                this.queue_save(row, 700)
            },
            queue_save(row, delay) {
                clearTimeout(this.timers[row.id])
                row.saved = false
                this.timers[row.id] = setTimeout(() => this.save_quantity(row), delay)
            },
            save_quantity(row) {
                if (row.saving) return this.queue_save(row, 300)   // the running save sets row.stock first
                const qty = Math.max(0, parseInt(row.quantity) || 0)
                row.quantity = qty
                if (qty === 0) {
                    // 0 removes the option from this warehouse: ask first, otherwise put the stock back
                    if (!confirm(this.$t('admin.warehouses.confirm_zero', { name: row.product.title + ' — ' + row.name }))) {
                        this.get_rows()
                        return
                    }
                }
                row.saving = true
                axios.post(`/set_warehouse/edit_product_option_quantity/${this.$route.params.id}/${row.id}`, { quantity: qty, was: row.stock })
                    .then(() => {
                        row.stock = qty   // what the server has now
                        row.saved = true
                        row.value = row.price * qty
                        row.is_low = row.min > 0 && qty <= row.min
                        row.stock_updated_at = new Date().toISOString()
                        if (qty === 0) { row.in_warehouse = false; row.add_qty = 1 }
                        setTimeout(() => { row.saved = false }, 1500)
                    })
                    .catch(e => {
                        // 409: an order changed the stock meanwhile
                        alert(e.response?.status === 409 ? this.$t('admin.warehouses.stock_conflict') : (e.response?.data?.error || this.$t('admin.warehouses.save_failed')))
                        this.get_rows()
                    })
                    .finally(() => { row.saving = false })
            },
            add_missing(row) {
                const qty = parseInt(row.add_qty) || 0
                if (qty < 1) return
                row.saving = true
                axios.post('/set_warehouse/add_product_option_to_warehouse/' + this.$route.params.id, { product_option_id: row.id, quantity: qty })
                    .then(() => {
                        row.in_warehouse = true
                        row.quantity = qty
                        row.stock = qty
                        row.is_low = row.min > 0 && qty <= row.min
                        row.stock_updated_at = new Date().toISOString()
                    })
                    .catch(e => alert(e.response?.data?.error || this.$t('admin.warehouses.error_adding_option')))
                    .finally(() => { row.saving = false })
            },
            deleteOption(row) {
                if (!confirm(this.$t('admin.warehouses.confirm_delete_option', { name: row.product.title + ' — ' + row.name }))) return
                axios.delete(`/set_warehouse/delete_product_option_from_warehouse/${this.$route.params.id}/${row.id}`)
                    .then(() => { row.in_warehouse = false; row.quantity = 0; row.stock = 0; row.is_low = false; row.add_qty = 1 })
                    .catch(e => alert(e.response?.data?.error || this.$t('admin.warehouses.save_failed')))
            },
            openMigrateModal(row) {
                this.$refs.migrateOptionModalRef.show_modal(row, row.quantity)
            },

            // ── barcode scanner ──
            toggleScanMode() {
                this.scanMode = !this.scanMode
                this.scanBarcode = ''
                this.scanResult = null
                this.scanQuantity = 1
                if (this.scanMode) this.$nextTick(() => this.$refs.barcodeInput && this.$refs.barcodeInput.focus())
            },
            submitScan() {
                const barcode = this.scanBarcode.trim()
                if (!barcode) return
                this.scanLoading = true
                this.scanResult = null
                axios.post(`/set_warehouse/scan_barcode/${this.$route.params.id}`, { barcode, quantity: this.scanQuantity || 1 })
                    .then(response => {
                        const opt = response.data.product_option
                        const known = opt && this.rows.find(r => r.id === opt.id)
                        const name = opt ? `${known ? known.product.title : (opt.product?.url_title || '')} — ${opt.name}` : ''
                        this.scanResult = { success: true, message: `${this.$t('admin.warehouses.added_prefix')} ${name} (+${this.scanQuantity || 1})` }
                        this.get_rows()
                    })
                    .catch(error => {
                        this.scanResult = { success: false, message: error.response?.data?.error || this.$t('admin.warehouses.scan_failed') }
                    })
                    .finally(() => {
                        this.scanLoading = false
                        this.scanBarcode = ''
                        this.$nextTick(() => this.$refs.barcodeInput && this.$refs.barcodeInput.focus())
                    })
            },

            // ── CSV of what is shown (Excel opens it: BOM + ; separator) ──
            export_csv() {
                const head = ['ID', this.$t('admin.warehouses.col_product_name'), this.$t('admin.warehouses.col_option_name'), this.$t('admin.shop.barcode_label'), this.$t('common.price'), this.$t('admin.warehouses.col_quantity'), this.$t('admin.warehouses.col_value'), this.$t('admin.shop.category_label'), this.$t('admin.shop.brand_label')]
                const cell = v => '"' + String(v ?? '').replace(/"/g, '""') + '"'
                const lines = [head.map(cell).join(';')].concat(this.visible_rows.map(r => [
                    r.id, r.product.title, r.name, r.barcode, r.price, r.in_warehouse ? r.quantity : 0, (r.price * (r.in_warehouse ? r.quantity : 0)).toFixed(2), r.product.category, r.product.brand,
                ].map(cell).join(';')))
                const blob = new Blob(['﻿' + lines.join('\n')], { type: 'text/csv;charset=utf-8' })
                const a = document.createElement('a')
                a.href = URL.createObjectURL(blob)
                a.download = 'stock-' + (this.warehouse.name || this.$route.params.id).toString().replace(/[^\w-]+/g, '_') + '-' + new Date().toISOString().slice(0, 10) + '.csv'
                a.click()
                setTimeout(() => URL.revokeObjectURL(a.href), 1000)
            },

            // ── combinations: follow the quantities on the page ──
            part_stock(part) {
                const r = this.rows.find(x => x.id === part.option_id && x.in_warehouse)
                return r ? Math.max(0, parseInt(r.quantity) || 0) : (part.stock || 0)
            },
            combo_sets(combo) {
                if (!combo.parts.length) return 0
                return Math.min(...combo.parts.map(p => Math.floor(this.part_stock(p) / p.per_set)))
            },
            option_combinations(row) {
                if (!row.in_warehouse) return []
                const qty = Math.max(0, parseInt(row.quantity) || 0)
                const out = []
                this.combinations.forEach(combo => {
                    const part = combo.parts.find(p => p.option_id === row.id)
                    if (part) out.push({ id: combo.id, name: combo.name, per_set: part.per_set, sets: Math.floor(qty / part.per_set) })
                })
                return out
            },
        },
    }
</script>

<style scoped>
.wh-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 1rem; margin-bottom: 1rem; }
.wh-head__title { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin: 0; font-size: 1.6rem; }
.wh-head__title .badge { font-size: .75rem; }
.wh-head__actions { display: flex; flex-wrap: wrap; gap: .5rem; }

.wh-tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: .6rem; margin-bottom: 1rem; }
.wh-tile { display: flex; flex-direction: column; align-items: flex-start; gap: .1rem; padding: .7rem .9rem; border: 1px solid var(--cg-line, #e3ded4); border-radius: var(--cg-r, .5rem); background: #fff; text-align: left; }
.wh-tile__num { font-size: 1.35rem; font-weight: 800; line-height: 1.1; color: var(--cg-ink, #15212b); }
.wh-tile__label { font-size: .78rem; color: var(--cg-muted, #87939b); font-weight: 600; }
button.wh-tile { cursor: pointer; transition: border-color .15s, box-shadow .15s; }
button.wh-tile:hover { border-color: var(--cg-accent); }
.wh-tile.is-warn .wh-tile__num { color: #b7791f; }
.wh-tile.is-danger .wh-tile__num { color: #c0392b; }
.wh-tile.active { border-color: var(--cg-accent); box-shadow: 0 0 0 3px rgba(var(--cg-accent-rgb), .18); }

.wh-filters { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-bottom: 1rem; }
.wh-filters .form-select { width: auto; min-width: 150px; max-width: 230px; }
.wh-filters__search { position: relative; flex: 1 1 260px; }
.wh-filters__search .fa { position: absolute; left: .75rem; top: 50%; transform: translateY(-50%); color: var(--cg-muted, #87939b); }
.wh-filters__search .form-control { padding-left: 2.1rem; }

.wh-card { overflow: hidden; }
.wh-group { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .5rem; background: var(--cg-chalk, #f5f3ee); }
.wh-group__title { display: flex; flex-wrap: wrap; align-items: baseline; gap: .5rem; }
.wh-group__meta { display: flex; align-items: center; gap: .9rem; font-size: .85rem; font-weight: 700; color: var(--cg-stone, #56646e); }

.wh-table th { font-size: .75rem; text-transform: uppercase; letter-spacing: .03em; color: var(--cg-muted, #87939b); font-weight: 700; white-space: nowrap; }
.wh-table tr.is-low td:first-child { box-shadow: inset 3px 0 0 #e0a100; }
.wh-table tr.is-empty td:first-child { box-shadow: inset 3px 0 0 #c0392b; }
.wh-thumb { width: 52px; height: 52px; object-fit: cover; border-radius: .4rem; border: 1px solid var(--cg-line, #e3ded4); display: block; }
.wh-thumb--none { display: flex; align-items: center; justify-content: center; background: var(--cg-chalk, #f5f3ee); color: var(--cg-muted, #87939b); }
.wh-sub { display: flex; flex-wrap: wrap; gap: .2rem .7rem; font-size: .75rem; color: var(--cg-muted, #87939b); margin-top: .15rem; }
.wh-qty { display: inline-flex; align-items: center; gap: .25rem; }
.wh-qty .form-control { width: 72px; text-align: center; }
.wh-qty__state { width: 1rem; }

.wh-empty { text-align: center; padding: 3rem 1rem; color: var(--cg-muted, #87939b); }
.wh-empty p { margin: 1rem 0; }
</style>
