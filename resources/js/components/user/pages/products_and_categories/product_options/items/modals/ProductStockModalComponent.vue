<template>
    <!-- "Stock in warehouses" for one product (docs/FUNCTIONS_DOCS/shop/warehouse_stock.md):
         options × warehouses. "Set stock" edits the totals, "Add a delivery" adds to them.
         GET get_warehouse/product_stock/{id} → POST set_warehouse/product_stock/{id}. -->
    <stack-modal :show="visible" size="xl" :title="$t('admin.shop.stock_modal_title')" @close="close()">
        <template #default>
            <div v-if="loading" class="text-center py-4"><div class="spinner-border" role="status"></div></div>

            <div v-else-if="!matrix.options.length" class="alert alert-info mb-0">{{ $t('admin.shop.stock_no_options') }}</div>
            <div v-else-if="!matrix.warehouses.length" class="alert alert-warning mb-0">{{ $t('admin.shop.stock_no_warehouses') }}</div>

            <template v-else>
                <div class="ps-top">
                    <div v-if="can_edit" class="btn-group" role="group" :aria-label="$t('admin.shop.stock_mode_label')">
                        <button type="button" class="btn" :class="mode === 'set' ? 'btn-primary' : 'btn-outline-secondary'" @click="set_mode('set')">
                            <i class="fa fa-pencil" aria-hidden="true"></i> {{ $t('admin.shop.stock_mode_set') }}
                        </button>
                        <button type="button" class="btn" :class="mode === 'add' ? 'btn-success' : 'btn-outline-secondary'" @click="set_mode('add')">
                            <i class="fa fa-truck" aria-hidden="true"></i> {{ $t('admin.shop.stock_mode_add') }}
                        </button>
                    </div>
                    <small class="text-muted">{{ mode === 'add' ? $t('admin.shop.stock_hint_add') : $t('admin.shop.stock_hint_set') }}</small>
                </div>

                <div v-if="is_made_to_order" class="alert alert-info py-2 small">
                    <i class="fa fa-info-circle" aria-hidden="true"></i> {{ $t('admin.shop.stock_made_to_order_hint') }}
                </div>

                <div class="table-responsive">
                    <table class="table align-middle ps-table">
                        <thead>
                            <tr>
                                <th>{{ $t('admin.shop.option_name') }}</th>
                                <th v-for="w in matrix.warehouses" :key="w.id" class="text-center">
                                    {{ w.name }}
                                    <div v-if="w.general" class="badge text-bg-primary">{{ $t('admin.shop.stock_general') }}</div>
                                </th>
                                <th class="text-center">{{ $t('admin.shop.stock_total') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="o in matrix.options" :key="o.id" :ref="'row' + o.id" :class="{ 'is-focus': o.id === focus_id }">
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <img v-if="o.image" :src="'/images/product_option_img/' + o.image" :alt="o.name" class="ps-thumb" loading="lazy" decoding="async" />
                                        <span v-else class="ps-thumb ps-thumb--none"><i class="fa fa-picture-o" aria-hidden="true"></i></span>
                                        <div>
                                            <div class="fw-bold">{{ o.name }}</div>
                                            <small v-if="o.barcode" class="text-muted"><i class="fa fa-barcode" aria-hidden="true"></i> {{ o.barcode }}</small>
                                        </div>
                                    </div>
                                </td>
                                <td v-for="w in matrix.warehouses" :key="w.id" class="text-center">
                                    <template v-if="can_edit">
                                        <input
                                            type="number"
                                            :min="mode === 'set' ? 0 : null"
                                            class="form-control form-control-sm ps-input"
                                            :class="{ 'is-changed': is_changed(o.id, w.id) }"
                                            :placeholder="mode === 'add' ? '+0' : '0'"
                                            :value="draft[key(o.id, w.id)]"
                                            @input="e => set_cell(o.id, w.id, e.target.value)"
                                            :aria-label="o.name + ' — ' + w.name"
                                        />
                                        <small class="ps-was">
                                            <template v-if="mode === 'add' && is_changed(o.id, w.id)">{{ current(o, w.id) }} → <strong>{{ result(o, w.id) }}</strong></template>
                                            <template v-else-if="mode === 'set' && is_changed(o.id, w.id)">{{ $t('admin.shop.stock_was', { n: current(o, w.id) }) }}</template>
                                            <template v-else-if="mode === 'add'">{{ $t('admin.shop.stock_now', { n: current(o, w.id) }) }}</template>
                                        </small>
                                    </template>
                                    <strong v-else>{{ current(o, w.id) }}</strong>
                                </td>
                                <td class="text-center fw-bold">{{ row_total(o) }}</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th>{{ $t('admin.shop.stock_total') }}</th>
                                <th v-for="w in matrix.warehouses" :key="w.id" class="text-center">{{ col_total(w.id) }}</th>
                                <th class="text-center">{{ matrix.options.reduce((s, o) => s + row_total(o), 0) }}</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div v-if="error" class="alert alert-danger py-2 mb-0">{{ error }}</div>
                <div v-if="saved_msg" class="alert alert-success py-2 mb-0">{{ saved_msg }}</div>
            </template>
        </template>

        <template #footer>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" @click="close()">{{ $t('common.close') }}</button>
                <button v-if="can_edit && matrix.options.length && matrix.warehouses.length" type="button" class="btn btn-primary" :disabled="!changes.length || saving" @click="save()">
                    <span v-if="saving" class="spinner-border spinner-border-sm" role="status"></span>
                    {{ changes.length ? $t('admin.shop.stock_save_n', { n: changes.length }) : $t('admin.shop.stock_no_changes') }}
                </button>
            </div>
        </template>
    </stack-modal>
</template>

<script>
const MADE_TO_ORDER = ['produced_by_order', 'donation', 'custom_production']

export default {
    emits: ['saved'],
    props: {
        product_id: { type: [Number, String], required: true },
    },
    data() {
        return {
            visible: false,
            loading: false,
            saving: false,
            mode: 'set',
            matrix: { warehouses: [], options: [], sale_type: null },
            draft: {},          // "option:warehouse" => input text
            focus_id: null,
            error: '',
            saved_msg: '',
        }
    },
    computed: {
        can_edit() { return this.$can('edit', 'warehouse') },
        is_made_to_order() { return MADE_TO_ORDER.includes(this.matrix.sale_type) },
        // [{option_id, warehouse_id, quantity, was}] — only cells that change something; `was` = the stock shown here
        changes() {
            const out = []
            this.matrix.options.forEach(o => this.matrix.warehouses.forEach(w => {
                if (this.is_changed(o.id, w.id)) out.push({ option_id: o.id, warehouse_id: w.id, quantity: this.num(this.draft[this.key(o.id, w.id)]), was: this.current(o, w.id) })
            }))
            return out
        },
    },
    methods: {
        // open for the whole product, or with one option highlighted
        show_modal(option_id = null) {
            this.visible = true
            this.focus_id = option_id
            this.mode = 'set'
            this.error = ''
            this.saved_msg = ''
            this.load()
        },
        close() {
            if (this.changes.length && !confirm(this.$t('admin.shop.stock_confirm_discard'))) return
            this.visible = false
        },
        load() {
            this.loading = true
            return axios.get('/get_warehouse/product_stock/' + this.product_id)
                .then(r => { this.matrix = r.data; this.reset_draft() })
                .catch(e => { this.error = e.response?.data?.error || this.$t('admin.shop.stock_load_failed') })
                .finally(() => {
                    this.loading = false
                    if (this.focus_id) this.$nextTick(() => {
                        const el = this.$refs['row' + this.focus_id]
                        const row = Array.isArray(el) ? el[0] : el
                        if (row) { row.scrollIntoView({ block: 'center' }); const i = row.querySelector('input'); if (i) i.focus() }
                    })
                })
        },
        key(o, w) { return o + ':' + w },
        num(v) { const n = parseInt(v, 10); return Number.isFinite(n) ? n : 0 },
        current(o, w) { return Number((o.stock || {})[w] || 0) },
        reset_draft() {
            const d = {}
            this.matrix.options.forEach(o => this.matrix.warehouses.forEach(w => {
                d[this.key(o.id, w.id)] = this.mode === 'set' ? String(this.current(o, w.id)) : ''
            }))
            this.draft = d
        },
        set_mode(mode) {
            if (mode === this.mode) return
            if (this.changes.length && !confirm(this.$t('admin.shop.stock_confirm_discard'))) return
            this.mode = mode
            this.reset_draft()
        },
        set_cell(o, w, value) {
            this.draft = { ...this.draft, [this.key(o, w)]: value }
            this.saved_msg = ''
        },
        is_changed(o_id, w_id) {
            const raw = this.draft[this.key(o_id, w_id)]
            if (this.mode === 'add') return raw !== '' && raw !== undefined && this.num(raw) !== 0
            const o = this.matrix.options.find(x => x.id === o_id)
            return raw !== '' && raw !== undefined && this.num(raw) !== this.current(o, w_id)
        },
        result(o, w) {
            const raw = this.draft[this.key(o.id, w)]
            if (this.mode === 'add') return Math.max(0, this.current(o, w) + this.num(raw))
            return raw === '' ? this.current(o, w) : Math.max(0, this.num(raw))
        },
        row_total(o) { return this.matrix.warehouses.reduce((s, w) => s + this.result(o, w.id), 0) },
        col_total(w) { return this.matrix.options.reduce((s, o) => s + this.result(o, w), 0) },

        save() {
            if (this.mode === 'set' && this.changes.some(c => c.quantity < 0)) {
                this.error = this.$t('admin.warehouses.quantity_cannot_be_negative')
                return
            }
            this.saving = true
            this.error = ''
            axios.post('/set_warehouse/product_stock/' + this.product_id, { mode: this.mode, changes: this.changes })
                .then(r => {
                    this.matrix = r.data
                    this.reset_draft()
                    this.saved_msg = this.$t('admin.shop.stock_saved', { n: r.data.changed })
                    this.$emit('saved', r.data)
                })
                .catch(async e => {
                    // 409: an order changed the stock meanwhile → show the new numbers
                    const conflict = e.response?.status === 409
                    if (conflict) await this.load()
                    this.error = conflict ? this.$t('admin.warehouses.stock_conflict') : (e.response?.data?.error || this.$t('admin.warehouses.save_failed'))
                })
                .finally(() => { this.saving = false })
        },
    },
}
</script>

<style scoped>
.ps-top { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; margin-bottom: .9rem; }
.ps-table th { font-size: .8rem; white-space: nowrap; }
.ps-table tr.is-focus td { background: rgba(var(--cg-accent-rgb), .08); }
.ps-thumb { width: 44px; height: 44px; object-fit: cover; border-radius: .35rem; border: 1px solid var(--cg-line, #e3ded4); flex: 0 0 auto; }
.ps-thumb--none { display: inline-flex; align-items: center; justify-content: center; background: var(--cg-chalk, #f5f3ee); color: var(--cg-muted, #87939b); }
.ps-input { width: 80px; margin: 0 auto; text-align: center; }
.ps-input.is-changed { border-color: var(--bs-success, #1f7a4d); background: rgba(31, 122, 77, .07); font-weight: 700; }
.ps-was { display: block; min-height: 1.1em; font-size: .7rem; color: var(--cg-muted, #87939b); }
</style>
