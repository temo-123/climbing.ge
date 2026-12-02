<template>
    <div class="paid-dash">
        <div class="paid-dash__head">
            <div>
                <h5 class="mb-0">{{ $t('admin.dashboards.paid_title') }}</h5>
                <div class="small text-muted">{{ $t('admin.dashboards.paid_subtitle') }}</div>
            </div>
            <span v-if="loading" class="spinner-border spinner-border-sm text-primary" role="status"></span>
        </div>

        <div v-if="error" class="alert alert-danger py-2">
            {{ $t('admin.dashboards.stats_load_failed') }}
            <button class="btn btn-sm btn-outline-danger ms-2" @click="fetch">{{ $t('common.retry') }}</button>
        </div>

        <template v-else-if="data">
            <!-- Headline: money per currency (never added across currencies) + paid items -->
            <div class="paid-dash__tiles" :class="{ 'is-loading': loading }">
                <div v-for="(v, cur) in data.totals" :key="cur" class="paid-dash__tile">
                    <div class="paid-dash__tile-label">{{ $t('admin.dashboards.paid_total_in', { currency: cur }) }}</div>
                    <div class="paid-dash__tile-value">{{ money(v, cur) }}</div>
                </div>
                <div v-if="!Object.keys(data.totals).length" class="paid-dash__tile">
                    <div class="paid-dash__tile-label">{{ $t('admin.dashboards.paid_total') }}</div>
                    <div class="paid-dash__tile-value">0</div>
                </div>
                <div class="paid-dash__tile">
                    <div class="paid-dash__tile-label">{{ $t('admin.dashboards.paid_items') }}</div>
                    <div class="paid-dash__tile-value">{{ data.count }}</div>
                </div>
            </div>

            <!-- Per source: the table is the exact view (and the colour key) -->
            <div class="table-responsive paid-dash__table" :class="{ 'is-loading': loading }">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>{{ $t('admin.dashboards.paid_col_source') }}</th>
                            <th class="text-end">{{ $t('admin.dashboards.paid_col_paid') }}</th>
                            <th class="text-end">{{ $t('admin.dashboards.paid_col_money') }}</th>
                            <th class="text-end">{{ $t('admin.dashboards.paid_col_vs_previous') }}</th>
                            <th class="text-end">{{ $t('admin.dashboards.paid_col_pending') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="s in data.sources" :key="s.source">
                            <td>
                                <span class="paid-dash__swatch" :style="{ background: color_of(s.source) }" aria-hidden="true"></span>
                                <span class="fw-semibold">{{ $t('admin.dashboards.paid_source_' + s.source) }}</span>
                                <div class="small text-muted">{{ $t('admin.dashboards.paid_rule_' + s.source) }}</div>
                            </td>
                            <td class="text-end fw-semibold">{{ s.count }}</td>
                            <td class="text-end">
                                <div v-for="(v, cur) in s.money" :key="cur">{{ money(v, cur) }}</div>
                                <span v-if="!Object.keys(s.money).length" class="text-muted">—</span>
                                <div v-for="(v, cur) in nonzero(s.extra.commission)" :key="'c' + cur" class="small text-muted">
                                    {{ $t('admin.dashboards.paid_commission', { amount: money(v, cur) }) }}
                                </div>
                            </td>
                            <td class="text-end">
                                <template v-if="s.previous">
                                    <span v-for="(c, cur) in changes(s)" :key="cur" class="paid-dash__change d-block" :class="c > 0 ? 'is-up' : (c < 0 ? 'is-down' : '')">
                                        <i :class="'fa ' + (c > 0 ? 'fa-arrow-up' : (c < 0 ? 'fa-arrow-down' : 'fa-minus'))" aria-hidden="true"></i>
                                        {{ c === Infinity ? $t('admin.dashboards.change_new') : Math.abs(c) + '%' }}
                                        <span class="text-muted fw-normal" v-if="Object.keys(changes(s)).length > 1">{{ cur }}</span>
                                    </span>
                                    <span v-if="!Object.keys(changes(s)).length" class="text-muted">—</span>
                                </template>
                                <span v-else class="text-muted">—</span>
                            </td>
                            <td class="text-end">
                                <span v-if="s.pending" class="badge text-bg-warning">{{ s.pending }}</span>
                                <span v-else class="text-muted">0</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="data.count" class="paid-dash__card mt-3" :class="{ 'is-loading': loading }">
                <div class="paid-dash__card-head">
                    <h6 class="mb-0">{{ $t('admin.dashboards.paid_chart_title') }}</h6>
                    <span class="small text-muted">{{ $t('admin.dashboards.per_' + (data.granularity || 'day')) }}</span>
                </div>
                <GChart type="ColumnChart" :data="chart" :options="options" class="paid-dash__chart" />
            </div>
            <div v-else class="paid-dash__empty mt-3">
                <i class="fa fa-bar-chart" aria-hidden="true"></i>
                {{ $t('admin.dashboards.paid_none') }}
            </div>
        </template>
    </div>
</template>

<script>
    import { GChart } from 'vue-google-charts'

    // Fixed slot per source — a colour follows its source, so hiding one (no permission)
    // never repaints the others. Validated categorical slots 1–5 (light + dark).
    const SLOT = { shop: 0, tours: 1, donations: 2, training: 3, rentals: 4 }
    const PALETTE = {
        light: ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac'],
        dark:  ['#338ced', '#e76624', '#00a888', '#d28e05', '#e24d8b'],
    }
    const SYMBOL = { GEL: '₾', EUR: '€', USD: '$' }

    // Shop dashboard → "All paid": orders, tours, donations, training subscriptions,
    // gear rentals. GET get_order/get_paid_dashboard/{period} (PaidRevenueService).
    export default {
        components: { GChart },
        props: {
            period: { type: String, default: '7days' },
        },
        data() {
            return { data: null, loading: false, error: false, seq: 0 }
        },
        computed: {
            dark() {
                const t = document.documentElement.getAttribute('data-bs-theme') || document.body.getAttribute('data-bs-theme')
                return t === 'dark'
            },
            locale() { return this.$i18n?.locale === 'ka' ? 'ka-GE' : 'en-GB' },
            text_color() { return getComputedStyle(document.body).getPropertyValue('--bs-secondary-color').trim() || '#666666' },
            grid_color() { return getComputedStyle(document.body).getPropertyValue('--bs-border-color').trim() || '#e7e7e7' },
            sources() { return (this.data?.sources || []).map(s => s.source) },
            chart() {
                const head = [this.$t('admin.dashboards.chart_period_axis'), ...this.sources.map(s => this.$t('admin.dashboards.paid_source_' + s))]
                const rows = (this.data?.buckets || []).map(b => [this.bucket_label(b), ...this.sources.map(s => b[s] || 0)])
                return [head, ...rows]
            },
            options() {
                const text = { color: this.text_color, fontSize: 11 }
                const n = this.data?.buckets?.length || 1
                return {
                    backgroundColor: 'transparent',
                    isStacked: true,
                    colors: this.sources.map(s => this.color_of(s)),
                    chartArea: { left: 40, right: 12, top: 32, bottom: 40, width: '100%', height: '100%' },
                    bar: { groupWidth: '72%' },
                    focusTarget: 'category',
                    tooltip: { textStyle: { fontSize: 12 } },
                    legend: { position: 'top', alignment: 'end', maxLines: 2, textStyle: { color: this.text_color, fontSize: 12 } },
                    hAxis: { textStyle: text, slantedText: false, maxAlternation: 1, showTextEvery: Math.max(1, Math.ceil(n / 8)) },
                    vAxis: {
                        textStyle: text, format: '#', minValue: 0, viewWindow: { min: 0 },
                        gridlines: { color: this.grid_color, count: 4 }, minorGridlines: { count: 0 }, baselineColor: this.grid_color,
                    },
                    animation: { duration: 250, easing: 'out', startup: true },
                }
            },
        },
        watch: {
            period() { this.fetch() },
        },
        mounted() {
            this.fetch()
        },
        methods: {
            fetch() {
                const seq = ++this.seq
                this.loading = true
                this.error = false
                axios.get('get_order/get_paid_dashboard/' + this.period)
                    .then(r => { if (seq === this.seq) this.data = r.data })
                    .catch(e => {
                        // no permission for any source → hide quietly
                        if (seq !== this.seq) return
                        if (e.response && e.response.status === 403) { this.data = null; return }
                        this.error = true
                    })
                    .finally(() => { if (seq === this.seq) this.loading = false })
            },
            color_of(source) { return PALETTE[this.dark ? 'dark' : 'light'][SLOT[source] ?? 0] },
            money(v, cur) {
                const n = Number(v) || 0
                return n.toLocaleString(this.locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + (SYMBOL[cur] || cur)
            },
            nonzero(m) {
                const out = {}
                Object.entries(m || {}).forEach(([k, v]) => { if (Number(v)) out[k] = v })
                return out
            },
            // % change of money per currency vs the previous period; count when there's no money
            changes(s) {
                const prev = s.previous || {}
                const pct = (now, before) => !before ? (now ? Infinity : 0) : Math.round((now - before) / before * 100)
                const curs = [...new Set([...Object.keys(s.money || {}), ...Object.keys(prev.money || {})])]
                if (!curs.length) return (s.count || prev.count) ? { '': pct(s.count, prev.count) } : {}
                const out = {}
                curs.forEach(c => { out[c] = pct((s.money || {})[c] || 0, (prev.money || {})[c] || 0) })
                return out
            },
            bucket_label(b) {
                const g = this.data?.granularity
                if (g === 'hour') return new Intl.DateTimeFormat(this.locale, { hour: '2-digit', minute: '2-digit', hour12: false }).format(new Date(b.from))
                const d = new Date(b.from + 'T00:00:00')
                if (g === 'month') return new Intl.DateTimeFormat(this.locale, { month: 'short', year: 'numeric' }).format(d)
                const day = new Intl.DateTimeFormat(this.locale, { day: 'numeric', month: 'short' }).format(d)
                return g === 'week' ? this.$t('admin.dashboards.week_of', { date: day }) : day
            },
        },
    }
</script>

<style scoped>
.paid-dash { width: 100%; }
.paid-dash__head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: .5rem;
    margin-bottom: .75rem;
}
.paid-dash__tiles {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    gap: .75rem;
    margin-bottom: .75rem;
}
.paid-dash__tile {
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-lg);
    background: var(--bs-body-bg);
    padding: .85rem 1rem;
}
.paid-dash__tile-label {
    font-size: .78rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: .03em;
    color: var(--bs-secondary-color);
}
.paid-dash__tile-value {
    font-size: 1.6rem;
    font-weight: 700;
    line-height: 1.2;
    color: var(--bs-emphasis-color);
    margin-top: .2rem;
}
.paid-dash__table {
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius);
}
.paid-dash__table th {
    font-size: .75rem;
    text-transform: uppercase;
    color: var(--bs-secondary-color);
    white-space: nowrap;
}
.paid-dash__swatch {
    display: inline-block;
    width: 10px;
    height: 10px;
    border-radius: 3px;
    margin-right: .4rem;
}
.paid-dash__change { font-weight: 600; white-space: nowrap; }
.paid-dash__change.is-up { color: var(--bs-success-text-emphasis); }
.paid-dash__change.is-down { color: var(--bs-danger-text-emphasis); }
.paid-dash__card {
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-lg);
    background: var(--bs-body-bg);
    padding: .85rem 1rem .5rem;
}
.paid-dash__card-head {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    gap: .5rem;
}
.paid-dash__chart { width: 100%; height: 280px; }
.paid-dash__empty {
    border: 1px dashed var(--bs-border-color);
    border-radius: var(--bs-border-radius-lg);
    padding: 2rem 1rem;
    text-align: center;
    color: var(--bs-secondary-color);
}
.is-loading { opacity: .55; transition: opacity .15s; }
</style>
