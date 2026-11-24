<template>
    <div class="row">
        <left-menu />
        <div class="col-sm-12">
            <div class="row">
                <div class="col-md-12">
                    <breadcrumb />
                </div>
            </div>

            <div class="row">
                <div class="col-md-12">
                    <h1 class="cr-title">{{ $t('admin.content_reports.title') }}</h1>
                    <p class="text-muted small mb-3">{{ $t('admin.content_reports.intro') }}</p>

                    <ul class="nav nav-tabs mb-3">
                        <li class="nav-item" v-for="s in statuses" :key="s">
                            <a href="#" class="nav-link" :class="{ active: status === s }" @click.prevent="set_status(s)">
                                {{ $t('admin.content_reports.status_' + s) }}
                                <span v-if="s !== 'all' && counts[s]" class="badge rounded-pill ms-1" :class="s === 'open' ? 'text-bg-danger' : 'text-bg-secondary'">{{ counts[s] }}</span>
                            </a>
                        </li>
                    </ul>

                    <div v-if="loading" class="text-center py-4">
                        <i class="fa fa-spinner fa-spin fa-3x"></i>
                    </div>

                    <div v-else-if="!reports.length" class="text-center text-muted py-5">
                        {{ $t('admin.content_reports.empty') }}
                    </div>

                    <div v-else class="table-responsive">
                        <table class="table table-hover align-middle cr-table">
                            <thead>
                                <tr>
                                    <th>{{ $t('common.id') }}</th>
                                    <th>{{ $t('admin.content_reports.col_date') }}</th>
                                    <th>{{ $t('admin.content_reports.col_type') }}</th>
                                    <th>{{ $t('admin.content_reports.col_content') }}</th>
                                    <th>{{ $t('admin.content_reports.col_reason') }}</th>
                                    <th>{{ $t('admin.content_reports.col_author') }}</th>
                                    <th>{{ $t('admin.content_reports.col_reporter') }}</th>
                                    <th>{{ $t('admin.content_reports.col_actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="r in reports" :key="r.id" :class="row_class(r)">
                                    <td>{{ r.id }}</td>
                                    <td class="text-nowrap small">{{ format_date(r.created_at) }}</td>
                                    <td class="text-nowrap">
                                        {{ $t('admin.content_reports.types.' + r.type) }}
                                        <div class="small text-muted">#{{ r.content_id }}</div>
                                    </td>
                                    <td class="cr-content">
                                        <span v-if="!r.content_exists" class="badge text-bg-secondary">{{ $t('admin.content_reports.content_gone') }}</span>
                                        <template v-else>
                                            <span v-if="r.content_hidden" class="badge text-bg-warning me-1">{{ $t('admin.content_reports.content_hidden') }}</span>
                                            <span class="cr-excerpt">{{ r.excerpt }}</span>
                                            <a v-if="r.content_url" :href="r.content_url" target="_blank" rel="noopener" class="ms-1 small">
                                                {{ $t('admin.content_reports.open_content') }} <i class="fa fa-external-link" aria-hidden="true"></i>
                                            </a>
                                        </template>
                                        <div v-if="r.reports_on_content > 1" class="small text-danger">
                                            {{ $t('admin.content_reports.times_reported', { count: r.reports_on_content }) }}
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge text-bg-light border">{{ $t('admin.content_reports.reasons.' + r.reason) }}</span>
                                        <div v-if="r.details" class="small mt-1 cr-details">{{ r.details }}</div>
                                    </td>
                                    <td class="small">
                                        <template v-if="r.content_user">
                                            {{ r.content_user.name }} {{ r.content_user.surname }}
                                            <div class="text-muted">{{ r.content_user.email }}</div>
                                            <span v-if="r.author_banned" class="badge text-bg-dark">{{ $t('admin.content_reports.author_banned') }}</span>
                                        </template>
                                        <span v-else class="text-muted">{{ $t('admin.content_reports.no_author') }}</span>
                                    </td>
                                    <td class="small">
                                        <template v-if="r.reporter">
                                            {{ r.reporter.name }} {{ r.reporter.surname }}
                                            <div class="text-muted">{{ r.reporter.email }}</div>
                                        </template>
                                        <template v-else>
                                            {{ $t('admin.content_reports.guest') }}
                                            <div v-if="r.reporter_email" class="text-muted">{{ r.reporter_email }}</div>
                                        </template>
                                    </td>
                                    <td class="text-nowrap">
                                        <template v-if="r.status === 'open' && $can('edit', 'content_report')">
                                            <div class="d-flex flex-column gap-1">
                                                <button v-if="r.type !== 'user' && r.content_exists" class="btn btn-warning btn-sm" :disabled="busy === r.id" @click="act(r, 'hide')">
                                                    <i class="fa fa-eye-slash" aria-hidden="true"></i> {{ $t('admin.content_reports.btn_hide') }}
                                                </button>
                                                <button v-if="r.content_user && !r.author_banned && $can('create_ban', 'user')" class="btn btn-danger btn-sm" :disabled="busy === r.id" @click="act(r, 'ban')">
                                                    <i class="fa fa-ban" aria-hidden="true"></i> {{ $t('admin.content_reports.btn_ban') }}
                                                </button>
                                                <button class="btn btn-outline-secondary btn-sm" :disabled="busy === r.id" @click="act(r, 'dismiss')">
                                                    {{ $t('admin.content_reports.btn_dismiss') }}
                                                </button>
                                            </div>
                                        </template>
                                        <div v-else-if="r.status !== 'open'" class="small text-muted">
                                            {{ $t('admin.content_reports.handled_by', {
                                                action: r.action ? $t('admin.content_reports.actions.' + r.action) : $t('admin.content_reports.status_' + r.status),
                                                name: r.handler ? (r.handler.name + ' ' + (r.handler.surname || '')).trim() : '—',
                                            }) }}
                                            <div>{{ format_date(r.handled_at) }}</div>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-if="error" class="alert alert-danger py-2">{{ error }}</div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import breadcrumb from '../../items/BreadcrumbComponent.vue'

// Admin panel → Content reports (App Store 1.2) — docs/FUNCTIONS_DOCS/user/content_reports.md
export default {
    components: { breadcrumb },
    data() {
        return {
            statuses: ['open', 'resolved', 'dismissed', 'all'],
            status: 'open',
            reports: [],
            counts: {},
            loading: false,
            busy: null,
            error: '',
        }
    },
    mounted() {
        if (this.statuses.includes(this.$route.query.status)) this.status = this.$route.query.status
        this.load()
    },
    methods: {
        set_status(s) {
            if (s === this.status) return
            this.status = s
            this.$router.replace({ query: { ...this.$route.query, status: s } })
            this.load()
        },
        load() {
            this.loading = true
            this.error = ''
            axios.get('/set_content_report/list', { params: { status: this.status } })
                .then(response => {
                    this.reports = response.data.reports || []
                    this.counts = response.data.counts || {}
                })
                .catch(e => { this.error = (e.response && e.response.data && e.response.data.message) || e.message })
                .finally(() => { this.loading = false })
        },
        act(report, action) {
            if (!confirm(this.$t('admin.content_reports.confirm_' + action))) return
            this.busy = report.id
            this.error = ''
            axios.post('/set_content_report/handle/' + report.id, { action })
                .then(() => this.load())
                .catch(e => { this.error = (e.response && e.response.data && e.response.data.message) || e.message })
                .finally(() => { this.busy = null })
        },
        row_class(r) {
            if (r.status === 'open') return r.reports_on_content > 1 ? 'table-danger' : ''
            return 'cr-handled'
        },
        format_date(value) {
            if (!value) return ''
            const d = new Date(value)
            return isNaN(d) ? value : d.toLocaleString(this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB', { dateStyle: 'medium', timeStyle: 'short' })
        },
    },
}
</script>

<style scoped>
.cr-title {
    font-size: 1.6rem;
    margin: .5rem 0 .25rem;
}
.cr-table th {
    white-space: nowrap;
    font-size: .85rem;
}
.cr-content {
    max-width: 360px;
}
.cr-excerpt,
.cr-details {
    white-space: pre-line;
    word-break: break-word;
}
.cr-handled {
    opacity: .75;
}
.nav-tabs .nav-link.active {
    border-bottom-color: var(--cg-accent);
}
</style>
