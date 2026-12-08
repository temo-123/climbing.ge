<template>
    <div>
        <p class="text-muted">{{ $t('admin.seo.indexing.intro') }}</p>

        <div v-if="loading" class="text-muted py-3">{{ $t('admin.seo.loading') }}</div>
        <template v-else-if="data">
            <p v-if="!data.configured" class="seo-hint">{{ $t('admin.seo.indexing.not_configured') }}</p>
            <p v-else-if="!data.total" class="seo-hint">{{ $t('admin.seo.indexing.not_run') }}</p>

            <p v-if="data.last_run" class="small" :class="data.last_run.ok ? 'text-muted' : 'text-danger'">
                <template v-if="data.last_run.ok">{{ $t('admin.seo.indexing.last_run', { when: datetime(data.last_run.at), n: data.last_run.inspected }) }}</template>
                <template v-else>{{ $t('admin.seo.sync_failed') }}: {{ data.last_run.error }}</template>
            </p>

            <!-- totals -->
            <div v-if="data.total" class="seo-tiles">
                <div class="seo-tile">
                    <div class="seo-tile__label">{{ $t('admin.seo.indexing.indexed') }}</div>
                    <div class="seo-tile__value">{{ data.indexed }} <small class="text-muted">/ {{ data.total }}</small></div>
                    <div class="seo-tile__delta is-flat">{{ $t('admin.seo.indexing.in_sitemaps', { n: data.sitemap_urls }) }}</div>
                </div>
                <div class="seo-tile">
                    <div class="seo-tile__label">{{ $t('admin.seo.indexing.not_indexed') }}</div>
                    <div class="seo-tile__value">{{ data.total - data.indexed }}</div>
                </div>
                <div class="seo-tile">
                    <div class="seo-tile__label">{{ $t('admin.seo.indexing.canonical_mismatch') }}</div>
                    <div class="seo-tile__value">{{ mismatches }}</div>
                </div>
            </div>

            <!-- states: click to filter -->
            <div v-if="data.total" class="seo-issue-chips mb-3" role="group" :aria-label="$t('admin.seo.indexing.filter_state')">
                <button type="button" class="btn btn-sm" :class="state === '' ? 'btn-primary' : 'btn-outline-secondary'" @click="state = ''">
                    {{ $t('admin.seo.indexing.all_problems') }} <span class="badge text-bg-light">{{ data.problems.length }}</span>
                </button>
                <button v-for="(count, s) in data.summary" :key="s" type="button" class="btn btn-sm"
                    :class="state === s ? 'btn-primary' : 'btn-outline-secondary'" @click="state = s">
                    {{ s }} <span class="badge text-bg-light">{{ count }}</span>
                </button>
            </div>

            <div v-if="data.hosts && data.hosts.length > 1" class="row g-2 mb-3">
                <div class="col-sm-4">
                    <select v-model="host" class="form-select form-select-sm" :aria-label="$t('admin.seo.service')">
                        <option value="">{{ $t('admin.seo.all_services') }}</option>
                        <option v-for="h in data.hosts" :key="h" :value="h">{{ h }}</option>
                    </select>
                </div>
            </div>

            <p v-if="hint" class="seo-hint"><i class="fa fa-lightbulb-o" aria-hidden="true"></i> {{ hint }}</p>

            <div v-if="data.total && !filtered.length" class="text-muted py-3">{{ $t('admin.seo.indexing.none') }}</div>
            <div v-else-if="filtered.length" class="table-responsive">
                <table class="table table-sm align-middle seo-table">
                    <thead>
                        <tr>
                            <th>{{ $t('admin.seo.indexing.col_url') }}</th>
                            <th>{{ $t('admin.seo.indexing.col_state') }}</th>
                            <th>{{ $t('admin.seo.indexing.col_crawled') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in filtered.slice(0, shown)" :key="r.url_hash">
                            <td class="seo-table__page">
                                <a :href="r.url" target="_blank" rel="noopener" class="seo-table__url">{{ r.url }}</a>
                                <div v-if="r.canonical_mismatch" class="small text-danger">
                                    {{ $t('admin.seo.indexing.google_chose') }} <a :href="r.google_canonical" target="_blank" rel="noopener">{{ r.google_canonical }}</a>
                                </div>
                                <div v-if="r.error" class="small text-danger">{{ r.error }}</div>
                            </td>
                            <td>
                                <span class="badge" :class="r.verdict === 'PASS' ? 'text-bg-success' : r.verdict === 'FAIL' ? 'text-bg-danger' : 'text-bg-secondary'">{{ r.verdict || '—' }}</span>
                                <div class="small">{{ r.coverage_state }}</div>
                                <div v-if="r.page_fetch_state && r.page_fetch_state !== 'SUCCESSFUL'" class="small text-muted">{{ r.page_fetch_state }}</div>
                            </td>
                            <td class="small text-muted">{{ r.last_crawl_time ? date(r.last_crawl_time) : $t('admin.seo.indexing.never') }}</td>
                            <td class="text-end text-nowrap">
                                <a :href="gsc_link(r.url)" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm" :title="$t('admin.seo.indexing.request_hint')">
                                    {{ $t('admin.seo.indexing.request') }}
                                </a>
                                <button v-if="can_edit" type="button" class="btn btn-outline-secondary btn-sm ms-1" :disabled="busy === r.url_hash" @click="reinspect(r)">
                                    <i class="fa fa-refresh" :class="{ 'fa-spin': busy === r.url_hash }" aria-hidden="true"></i>
                                    <span class="visually-hidden">{{ $t('admin.seo.indexing.reinspect') }}</span>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <button v-if="filtered.length > shown" type="button" class="btn btn-link btn-sm" @click="shown += 50">{{ $t('admin.seo.show_more') }}</button>
            </div>

            <!-- sitemaps as Google sees them -->
            <div v-if="data.sitemaps && data.sitemaps.list && data.sitemaps.list.length" class="seo-card mt-3">
                <h2 class="h6">{{ $t('admin.seo.indexing.sitemaps') }}</h2>
                <table class="table table-sm mb-0 seo-num">
                    <thead><tr><th>{{ $t('admin.seo.indexing.col_sitemap') }}</th><th>{{ $t('admin.seo.indexing.col_read') }}</th><th class="text-end">{{ $t('admin.seo.indexing.col_submitted') }}</th><th class="text-end">{{ $t('admin.seo.indexing.col_errors') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="s in data.sitemaps.list" :key="s.path">
                            <td class="small">{{ s.path }} <span v-if="s.error" class="text-danger">— {{ s.error }}</span></td>
                            <td class="small text-muted">{{ s.last_downloaded ? date(s.last_downloaded) : '—' }}</td>
                            <td class="text-end">{{ s.submitted ?? '' }}</td>
                            <td class="text-end" :class="{ 'text-danger': s.errors || s.warnings }">{{ s.errors || 0 }} / {{ s.warnings || 0 }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </div>
</template>

<script>
    // Search Console coverage states → what to do about them
    const HINTS = {
        'Crawled - currently not indexed': 'crawled_not_indexed',
        'Discovered - currently not indexed': 'discovered_not_indexed',
        'Duplicate, Google chose different canonical than user': 'duplicate',
        'Duplicate without user-selected canonical': 'duplicate',
        'Page with redirect': 'redirect',
        'Not found (404)': 'not_found',
        'Soft 404': 'soft_404',
        'Excluded by ‘noindex’ tag': 'noindex',
        'URL is unknown to Google': 'unknown',
        'Server error (5xx)': 'server_error',
        'Blocked by robots.txt': 'robots',
    }

    export default {
        data() {
            return { data: null, loading: true, state: '', host: '', shown: 50, busy: null }
        },
        computed: {
            can_edit() {
                return !!(this.$ability && this.$ability.can('edit', 'seo'))   // CASL (app.js); the API checks again
            },
            mismatches() { return this.data ? this.data.problems.filter((r) => r.canonical_mismatch).length : 0 },
            filtered() {
                if (!this.data) return []
                return this.data.problems.filter((r) => !this.state || (r.error ? 'Inspection failed' : (r.coverage_state || 'Unknown')) === this.state)
            },
            hint() {
                const key = HINTS[this.state]
                return key ? this.$t('admin.seo.indexing.hint.' + key) : ''
            },
        },
        watch: {
            host() { this.load() },
        },
        mounted() { this.load() },
        methods: {
            load() {
                this.loading = true
                axios.get('set_seo/indexing', { params: { host: this.host || undefined } })
                    .then((res) => { this.data = res.data })
                    .catch(() => { this.data = null })
                    .finally(() => { this.loading = false })
            },
            reinspect(r) {
                this.busy = r.url_hash
                axios.post('set_seo/inspect', { url: r.url })
                    .catch(() => {})
                    .finally(() => { this.busy = null; this.load() })
            },
            // Search Console's own "Inspect URL" page — the "Request indexing" button lives there
            // (Google offers no API for it outside job / livestream pages)
            gsc_link(url) {
                const property = (this.data && this.data.properties && this.data.properties[0]) || 'sc-domain:climbing.ge'
                return 'https://search.google.com/search-console/inspect?resource_id=' + encodeURIComponent(property) + '&id=' + encodeURIComponent(url)
            },
            locale() { return this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB' },
            date(d) { return d ? new Intl.DateTimeFormat(this.locale(), { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(d)) : '' },
            datetime(d) { return d ? new Intl.DateTimeFormat(this.locale(), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }).format(new Date(d)) : '' },
        },
    }
</script>

<style scoped>
    .seo-hint { padding: .6rem .9rem; background: var(--cg-accent-soft); border-radius: var(--cg-r); font-size: .9rem; }
    .seo-tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: .75rem; margin-bottom: 1rem; }
    .seo-tile, .seo-card { padding: 1rem; background: var(--cg-surface, #fff); border: 1px solid var(--cg-line); border-radius: var(--cg-r); }
    .seo-tile__label { font-size: .85rem; color: var(--cg-muted); }
    .seo-tile__value { font-size: 1.75rem; font-weight: 600; color: var(--cg-ink); line-height: 1.2; }
    .seo-tile__delta { font-size: .82rem; color: var(--cg-muted); }
    .seo-issue-chips { display: flex; flex-wrap: wrap; gap: .4rem; }
    .seo-table__url { word-break: break-all; font-size: .88rem; }
    .seo-num td, .seo-num th { font-variant-numeric: tabular-nums; }
</style>
