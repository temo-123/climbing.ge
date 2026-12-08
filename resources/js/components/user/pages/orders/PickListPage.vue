<template>
    <!-- Pick list (/pick_list, order › show): confirmed, open orders not packed yet.
         "All items" sums every variant to take from the shelf; per order, scan (or type) a
         barcode to tick a line — a wrong code or too many beeps red. "Packed" (order › edit)
         takes the order off the list. docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md#pick-list -->
    <div class="row">
        <left-menu />
        <div class="col-sm-12">
            <div class="row"><div class="col-md-12"><breadcrumb /></div></div>
            <div class="pl">
                <header class="pl__head">
                    <div>
                        <h1>{{ $t('admin.pick_list.title') }}</h1>
                        <p>{{ $t('admin.pick_list.subtitle', { n: data ? data.count : 0 }) }}</p>
                    </div>
                    <div class="d-flex gap-2 align-items-center">
                        <label class="form-check-label small"><input v-model="with_packed" type="checkbox" class="form-check-input me-1" @change="load">{{ $t('admin.pick_list.with_packed') }}</label>
                        <button type="button" class="btn btn-sm btn-outline-primary" @click="print"><i class="fa fa-print me-1" aria-hidden="true"></i>{{ $t('admin.tour_trip_tools.print') }}</button>
                    </div>
                </header>

                <div v-if="loading" class="text-center py-4"><span class="spinner-border text-primary"></span></div>
                <template v-else-if="data">
                    <p v-if="!data.orders.length" class="text-muted">{{ $t('admin.pick_list.none') }}</p>
                    <div v-else ref="printable">
                        <section class="pl__block">
                            <h2>{{ $t('admin.pick_list.all_items') }}</h2>
                            <table class="table table-sm">
                                <thead><tr><th>{{ $t('admin.stock_alerts.product') }}</th><th>{{ $t('admin.stock_alerts.barcode') }}</th><th class="text-end">{{ $t('admin.pick_list.take') }}</th><th class="text-end">{{ $t('admin.stock_alerts.stock') }}</th><th class="text-end">{{ $t('admin.pick_list.orders') }}</th></tr></thead>
                                <tbody>
                                    <tr v-for="t in data.totals" :key="t.key" :class="{ 'table-danger': t.stock !== null && t.stock < t.quantity }">
                                        <td>{{ t.title }} <small class="text-muted">{{ t.variant }}</small></td>
                                        <td><code v-if="t.barcode">{{ t.barcode }}</code></td>
                                        <td class="text-end fw-bold">{{ t.quantity }}</td>
                                        <td class="text-end">{{ t.stock === null ? '—' : t.stock }}</td>
                                        <td class="text-end">{{ t.orders }}</td>
                                    </tr>
                                </tbody>
                            </table>
                            <p class="small text-muted mb-0">{{ $t('admin.pick_list.stock_note') }}</p>
                        </section>

                        <section v-for="o in data.orders" :key="o.id" class="pl__block pl__order" :class="{ 'is-done': all_ticked(o), 'is-packed': o.packed_at }">
                            <div class="d-flex flex-wrap justify-content-between gap-2">
                                <h2 class="mb-0">#{{ o.id }} · {{ o.buyer || '—' }} <small class="text-muted">{{ o.phone }}</small></h2>
                                <span class="small text-muted">{{ fmt(o.created_at) }} · {{ $t('admin.pick_list.method_' + (o.method || 'other')) }}<template v-if="o.city"> · {{ o.city }}</template><template v-if="o.pickup_from"> · {{ o.pickup_from }}</template></span>
                            </div>
                            <div class="pl__scan no-print">
                                <input v-model="scan[o.id]" type="text" inputmode="numeric" autocomplete="off" class="form-control form-control-sm" :placeholder="$t('admin.pick_list.scan_ph')" @keyup.enter="do_scan(o)">
                                <span v-if="msg[o.id]" class="small" :class="msg[o.id].ok ? 'text-success' : 'text-danger'">{{ msg[o.id].text }}</span>
                            </div>
                            <table class="table table-sm mb-2">
                                <tbody>
                                    <tr v-for="l in o.lines" :key="l.id" :class="{ 'table-success': got(o, l) >= l.quantity }">
                                        <td class="pl__tick no-print">
                                            <button type="button" class="btn btn-sm" :class="got(o, l) >= l.quantity ? 'btn-success' : 'btn-outline-secondary'" @click="tick(o, l)">{{ got(o, l) }}/{{ l.quantity }}</button>
                                        </td>
                                        <td>{{ l.title }} <small class="text-muted">{{ l.variant }}</small></td>
                                        <td><code v-if="l.barcode">{{ l.barcode }}</code></td>
                                        <td class="text-end fw-bold">× {{ l.quantity }}</td>
                                    </tr>
                                </tbody>
                            </table>
                            <div class="d-flex gap-2 no-print">
                                <router-link :to="{ name: 'allOrders', query: { order: o.id } }" class="btn btn-sm btn-outline-primary">{{ $t('admin.pick_list.open_order') }}</router-link>
                                <button v-if="$can('edit', 'order')" type="button" class="btn btn-sm ms-auto" :class="o.packed_at ? 'btn-outline-secondary' : 'btn-success'" :disabled="busy" @click="set_packed(o, !o.packed_at)">
                                    <i class="fa" :class="o.packed_at ? 'fa-undo' : 'fa-check'" aria-hidden="true"></i> {{ o.packed_at ? $t('admin.pick_list.unpack') : $t('admin.pick_list.packed') }}
                                </button>
                            </div>
                            <small v-if="!all_ticked(o) && $can('edit', 'order') && !o.packed_at" class="text-muted no-print">{{ $t('admin.pick_list.tick_hint') }}</small>
                        </section>
                    </div>
                </template>
            </div>
        </div>
    </div>
</template>

<script>
import breadcrumb from '../../items/BreadcrumbComponent.vue'

export default {
    name: 'PickListPage',
    components: { breadcrumb },
    data() { return { data: null, loading: true, busy: false, with_packed: false, scan: {}, msg: {}, picked: {} } },
    mounted() { this.load() },
    methods: {
        load() {
            this.loading = true
            axios.get('/shop_tools/pick_list', { params: { with_packed: this.with_packed ? 1 : 0 } })
                .then(r => { this.data = r.data }).catch(() => {}).finally(() => { this.loading = false })
        },
        got(o, l) { return (this.picked[o.id] || {})[l.id] || 0 },
        all_ticked(o) { return o.lines.every(l => this.got(o, l) >= l.quantity) },
        add(o, l) {
            this.picked = { ...this.picked, [o.id]: { ...(this.picked[o.id] || {}), [l.id]: this.got(o, l) + 1 } }
        },
        tick(o, l) {
            // a click fills / clears the line (no scanner at hand)
            const full = this.got(o, l) >= l.quantity
            this.picked = { ...this.picked, [o.id]: { ...(this.picked[o.id] || {}), [l.id]: full ? 0 : l.quantity } }
        },
        do_scan(o) {
            const code = String(this.scan[o.id] || '').trim()
            this.scan = { ...this.scan, [o.id]: '' }
            if (!code) return
            const line = o.lines.find(l => l.barcode && String(l.barcode) === code && this.got(o, l) < l.quantity)
            const known = o.lines.find(l => l.barcode && String(l.barcode) === code)
            let m
            if (line) { this.add(o, line); m = { ok: true, text: '✓ ' + line.title + (line.variant ? ' · ' + line.variant : '') + ' (' + this.got(o, line) + '/' + line.quantity + ')' } }
            else if (known) m = { ok: false, text: this.$t('admin.pick_list.too_many') }
            else m = { ok: false, text: this.$t('admin.pick_list.not_in_order', { code }) }
            this.msg = { ...this.msg, [o.id]: m }
            if (!m.ok && navigator.vibrate) navigator.vibrate(200)
        },
        set_packed(o, packed) {
            if (packed && !this.all_ticked(o) && !window.confirm(this.$t('admin.pick_list.confirm_untick'))) return
            this.busy = true
            axios.post('/shop_tools/set_packed/' + o.id, { packed })
                .then(r => {
                    o.packed_at = r.data.packed_at
                    if (packed && !this.with_packed) this.data.orders = this.data.orders.filter(x => x.id !== o.id)
                    this.$bus.$emit('menu-badges-refresh')
                    this.$bus.$emit('toast', { type: 'success', message: this.$t(packed ? 'admin.pick_list.packed_ok' : 'admin.pick_list.unpacked_ok', { id: o.id }) })
                })
                .catch(e => this.$bus.$emit('toast', { type: 'danger', message: (e.response && e.response.data && e.response.data.message) || this.$t('admin.tour_guides.failed') }))
                .finally(() => { this.busy = false })
        },
        print() {
            const w = window.open('', '_blank', 'width=900,height=900')
            if (!w || !this.$refs.printable) return
            w.document.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + this.$t('admin.pick_list.title') + '</title><style>body{font-family:system-ui,sans-serif;font-size:12px;margin:16px}table{width:100%;border-collapse:collapse;margin-bottom:8px}td,th{border:1px solid #ccc;padding:4px;text-align:left}.text-end{text-align:right}.no-print{display:none!important}h2{font-size:14px;margin:14px 0 4px}section{page-break-inside:avoid}</style></head><body>' + this.$refs.printable.innerHTML + '<script>window.onload=function(){window.print()}<\/script></body></html>')
            w.document.close()
        },
        fmt(v) { const d = new Date(String(v).replace(' ', 'T')); return isNaN(d.getTime()) ? '' : d.toLocaleString(this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) },
    },
}
</script>

<style scoped>
    .pl__head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 1rem; margin-bottom: 1rem; }
    .pl__head h1 { font-size: 1.5rem; font-weight: 700; margin: 0; }
    .pl__head p { color: var(--cg-muted); margin: 0; }
    .pl__block { border: 1px solid var(--cg-line); border-radius: .6rem; padding: .8rem 1rem; margin-bottom: 1rem; background: var(--cg-surface, #fff); }
    .pl__block h2 { font-size: 1.05rem; font-weight: 700; }
    .pl__order.is-done { border-color: #1f7a4d; }
    .pl__order.is-packed { opacity: .6; }
    .pl__scan { display: flex; align-items: center; gap: .6rem; margin: .5rem 0; }
    .pl__scan input { max-width: 260px; }
    .pl__tick { width: 4.5rem; }
</style>
