<template>
    <!-- Stock alerts (/stock_alerts, product › show): options at or below their minimum
         (general warehouse) and options buyers asked to be told about ("notify me").
         Minimum editable inline (product_option › edit). docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md#low-stock -->
    <div class="row">
        <left-menu />
        <div class="col-sm-12">
            <div class="row"><div class="col-md-12"><breadcrumb /></div></div>
            <div class="sa">
                <header class="sa__head">
                    <h1>{{ $t('admin.stock_alerts.title') }}</h1>
                    <p>{{ $t('admin.stock_alerts.subtitle', { n: default_min }) }}</p>
                </header>
                <div class="btn-group mb-3" role="group">
                    <button v-for="f in ['', 'low', 'wanted']" :key="f" type="button" class="btn btn-sm btn-outline-primary" :class="{ active: filter === f }" @click="set_filter(f)">
                        {{ $t('admin.stock_alerts.filter_' + (f || 'all')) }}
                    </button>
                </div>
                <div v-if="loading" class="text-center py-4"><span class="spinner-border text-primary"></span></div>
                <p v-else-if="!rows.length" class="text-muted">{{ $t('admin.stock_alerts.none') }}</p>
                <div v-else class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead><tr>
                            <th>{{ $t('admin.stock_alerts.product') }}</th><th>{{ $t('admin.stock_alerts.barcode') }}</th>
                            <th class="text-end">{{ $t('admin.stock_alerts.stock') }}</th><th>{{ $t('admin.stock_alerts.min') }}</th>
                            <th class="text-end">{{ $t('admin.stock_alerts.waiting') }}</th><th class="text-end">{{ $t('admin.stock_alerts.suggest') }}</th><th></th>
                        </tr></thead>
                        <tbody>
                            <tr v-for="r in rows" :key="r.id" :class="{ 'table-danger': Number(r.quantity) <= 0, 'table-warning': r.is_low && Number(r.quantity) > 0 }">
                                <td><strong>{{ r.product_title || r.url_title }}</strong><small class="d-block text-muted">{{ r.name }}</small></td>
                                <td><code v-if="r.barcode">{{ r.barcode }}</code></td>
                                <td class="text-end fw-bold">{{ r.quantity }}</td>
                                <td class="sa__min">
                                    <input v-if="$can('edit', 'product_option')" v-model="mins[r.id]" type="number" min="0" class="form-control form-control-sm" :placeholder="String(default_min)" @change="save_min(r)">
                                    <span v-else>{{ r.min_used }}</span>
                                </td>
                                <td class="text-end"><span v-if="Number(r.waiting)" class="badge text-bg-info"><i class="fa fa-bell-o" aria-hidden="true"></i> {{ r.waiting }}</span></td>
                                <td class="text-end">{{ r.suggest || '' }}</td>
                                <td class="text-end"><router-link :to="{ name: 'productOptionsControl', params: { id: r.product_id } }" class="btn btn-sm btn-outline-primary">{{ $t('admin.stock_alerts.open') }}</router-link></td>
                            </tr>
                        </tbody>
                    </table>
                    <p class="small text-muted">{{ $t('admin.stock_alerts.suggest_help') }}</p>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import breadcrumb from '../../../items/BreadcrumbComponent.vue'

export default {
    name: 'StockAlertsPage',
    components: { breadcrumb },
    data() { return { rows: [], mins: {}, default_min: 0, filter: '', loading: true } },
    mounted() {
        const f = this.$route.query.filter
        if (['low', 'wanted'].includes(f)) this.filter = f
        this.load()
    },
    methods: {
        set_filter(f) { this.filter = f; this.$router.replace({ query: f ? { filter: f } : {} }).catch(() => {}); this.load() },
        load() {
            this.loading = true
            axios.get('/shop_tools/stock_alerts', { params: { filter: this.filter || undefined } })
                .then(r => {
                    this.rows = r.data.rows; this.default_min = r.data.default_min
                    const m = {}; this.rows.forEach(x => { m[x.id] = x.min_quantity === null ? '' : x.min_quantity }); this.mins = m
                })
                .catch(() => {}).finally(() => { this.loading = false })
        },
        save_min(r) {
            const v = this.mins[r.id]
            axios.post('/shop_tools/set_min/' + r.id, { min_quantity: v === '' ? null : Number(v) })
                .then(() => { this.$bus.$emit('toast', { type: 'success', message: this.$t('admin.stock_alerts.saved') }); this.$bus.$emit('menu-badges-refresh') })
                .catch(e => this.$bus.$emit('toast', { type: 'danger', message: (e.response && e.response.data && e.response.data.message) || this.$t('admin.tour_guides.failed') }))
        },
    },
}
</script>

<style scoped>
    .sa__head h1 { font-size: 1.5rem; font-weight: 700; margin: 0; }
    .sa__head p { color: var(--cg-muted); }
    .sa__min { width: 7rem; }
</style>
