<template>
    <StackModal
        v-model="is_open"
        :title="$t('admin.mail_queue_test.modal_title')"
        @close="is_open = false"
        @save="run"
        size="xl"
        :saveButton="{ visible: !loading, title: $t('admin.mail_queue_test.run_again_btn'), btnClass: { 'btn btn-primary': true } }"
        :cancelButton="{ visible: true, title: $t('common.close'), btnClass: { 'btn btn-secondary': true } }"
    >
        <div v-if="loading" class="text-center py-4">
            <i class="fa fa-spinner fa-spin fa-2x"></i>
            <p class="text-muted mt-2 mb-0">{{ $t('admin.mail_queue_test.running') }}</p>
        </div>

        <div v-else-if="error" class="alert alert-danger mb-0">
            <i class="fa fa-exclamation-triangle"></i> {{ error }}
        </div>

        <div v-else-if="report" class="mqt">
            <!-- verdict -->
            <div class="mqt-verdict" :class="'mqt-verdict--' + report.status">
                <i class="fa" :class="icon(report.status)"></i>
                <div>
                    <strong>{{ $t('admin.mail_queue_test.verdict_' + report.status) }}</strong>
                    <div class="small">{{ $t('admin.mail_queue_test.checked_at') }} {{ report.checked_at }} · {{ $t('admin.mail_queue_test.nothing_sent') }}</div>
                </div>
            </div>

            <!-- checks -->
            <h6 class="mqt-h">{{ $t('admin.mail_queue_test.checks_title') }}</h6>
            <div v-for="(c, i) in report.checks" :key="i" class="mqt-row" :class="'mqt-row--' + c.status">
                <i class="fa" :class="icon(c.status)"></i>
                <div>
                    <div>{{ c.text }}</div>
                    <div v-if="c.hint" class="small mqt-code">{{ c.hint }}</div>
                </div>
            </div>

            <!-- automatic notification services -->
            <h6 class="mqt-h">{{ $t('admin.mail_queue_test.services_title') }} <span class="small text-muted">({{ $t('admin.mail_queue_test.muted_users', { n: report.services.muted_users }) }})</span></h6>
            <div class="table-responsive">
                <table class="table table-sm mqt-table">
                    <thead>
                        <tr>
                            <th></th>
                            <th>{{ $t('admin.mail_queue_test.col_service') }}</th>
                            <th>{{ $t('admin.mail_queue_test.col_trigger') }}</th>
                            <th>{{ $t('admin.mail_queue_test.col_next') }}</th>
                            <th class="text-end">{{ $t('admin.mail_queue_test.col_would_send') }}</th>
                            <th class="text-end">{{ $t('admin.mail_queue_test.col_sent_7d') }}</th>
                            <th>{{ $t('admin.mail_queue_test.col_last_sent') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="s in report.services.rows" :key="s.key" :class="'mqt-tr--' + s.status">
                            <td><i class="fa" :class="icon(s.status)"></i></td>
                            <td>
                                <strong>{{ s.name }}</strong>
                                <div class="small text-muted">{{ s.what }}</div>
                                <div v-for="(n, i) in s.notes" :key="i" class="small">{{ n }}</div>
                                <div v-if="s.subscribers !== undefined" class="small">{{ $t('admin.mail_queue_test.subscribers', { n: s.subscribers }) }}</div>
                            </td>
                            <td class="small">{{ s.trigger }}</td>
                            <td class="small">{{ s.next || '—' }}</td>
                            <td class="text-end">{{ s.would_send === null ? '—' : s.would_send }}</td>
                            <td class="text-end">{{ s.sent_7d === null ? '—' : s.sent_7d }}</td>
                            <td class="small">{{ s.last_sent || $t('admin.mail_queue_test.never') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="small text-muted">{{ $t('admin.mail_queue_test.would_send_help') }}</div>

            <!-- scheduler -->
            <h6 class="mqt-h">{{ $t('admin.mail_queue_test.scheduler_title') }}</h6>
            <div class="small mb-1">
                {{ $t('admin.mail_queue_test.cron_daemon') }}: <strong>{{ report.scheduler.cron_running ? $t('admin.mail_queue_test.running_yes') : $t('admin.mail_queue_test.running_no') }}</strong>
                · {{ $t('admin.mail_queue_test.heartbeat') }}: <strong>{{ report.scheduler.heartbeat_age ? report.scheduler.heartbeat_age + ' ' + $t('admin.mail_queue_test.ago') : '—' }}</strong>
            </div>
            <table v-if="report.scheduler.events.length" class="table table-sm mqt-table">
                <thead><tr><th>{{ $t('admin.mail_queue_test.col_command') }}</th><th>Cron</th><th>{{ $t('admin.mail_queue_test.col_next') }}</th></tr></thead>
                <tbody>
                    <tr v-for="e in report.scheduler.events" :key="e.command">
                        <td class="mqt-code small">{{ e.command }}</td><td class="mqt-code small">{{ e.cron }}</td><td class="small">{{ e.next || '—' }}</td>
                    </tr>
                </tbody>
            </table>

            <!-- mail classes -->
            <h6 class="mqt-h">{{ $t('admin.mail_queue_test.classes_title') }}</h6>
            <div class="table-responsive">
                <table class="table table-sm mqt-table">
                    <thead>
                        <tr>
                            <th></th>
                            <th>{{ $t('admin.mail_queue_test.col_class') }}</th>
                            <th>{{ $t('admin.mail_queue_test.col_queue') }}</th>
                            <th class="text-end">DONE</th>
                            <th class="text-end">FAIL</th>
                            <th>{{ $t('admin.mail_queue_test.col_last_run') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in report.classes" :key="c.class" :class="'mqt-tr--' + c.status">
                            <td><i class="fa" :class="icon(c.status)"></i></td>
                            <td class="small">
                                <span class="mqt-code">{{ c.class }}</span>
                                <div v-if="c.note" class="text-muted">{{ c.note }}</div>
                            </td>
                            <td class="small">{{ c.queued ? c.queue : $t('admin.mail_queue_test.not_queued') }}</td>
                            <td class="text-end">{{ c.done }}</td>
                            <td class="text-end" :class="{ 'text-danger': c.fail }">{{ c.fail }}</td>
                            <td class="small">{{ c.last || '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="small text-muted">{{ $t('admin.mail_queue_test.classes_help') }}</div>

            <!-- processes -->
            <h6 class="mqt-h">{{ $t('admin.mail_queue_test.processes_title') }}</h6>
            <div v-if="!report.processes.length" class="small text-muted">{{ $t('admin.mail_queue_test.none') }}</div>
            <table v-else class="table table-sm mqt-table">
                <thead><tr><th>{{ $t('admin.mail_queue_test.col_type') }}</th><th>PID</th><th>{{ $t('admin.mail_queue_test.col_user') }}</th><th>{{ $t('admin.mail_queue_test.col_uptime') }}</th><th>{{ $t('admin.mail_queue_test.col_queues') }}</th></tr></thead>
                <tbody>
                    <tr v-for="p in report.processes" :key="p.pid" :title="p.command">
                        <td>{{ p.type }}</td><td>{{ p.pid }}</td><td>{{ p.user }}</td><td>{{ p.uptime }}</td><td>{{ p.queues.join(', ') || '—' }}</td>
                    </tr>
                </tbody>
            </table>

            <!-- queue -->
            <h6 class="mqt-h">{{ $t('admin.mail_queue_test.queue_title') }} <span class="small text-muted">({{ report.queue.driver }})</span></h6>
            <div v-if="!report.queue.queues.length" class="small text-muted">{{ $t('admin.mail_queue_test.queue_empty') }}</div>
            <table v-else class="table table-sm mqt-table">
                <thead><tr><th>{{ $t('admin.mail_queue_test.col_queue') }}</th><th>{{ $t('admin.mail_queue_test.col_total') }}</th><th>{{ $t('admin.mail_queue_test.col_running') }}</th><th>{{ $t('admin.mail_queue_test.col_retrying') }}</th><th>{{ $t('admin.mail_queue_test.col_oldest') }}</th></tr></thead>
                <tbody>
                    <tr v-for="q in report.queue.queues" :key="q.queue">
                        <td>{{ q.queue }}</td><td>{{ q.total }}</td><td>{{ q.running }}</td><td>{{ q.retrying }}</td><td>{{ q.oldest_waiting || '—' }}</td>
                    </tr>
                </tbody>
            </table>

            <!-- failed jobs -->
            <h6 class="mqt-h">{{ $t('admin.mail_queue_test.failed_title') }} <span class="small text-muted">({{ report.failed.last_24h }} / 24h · {{ report.failed.total }} {{ $t('admin.mail_queue_test.total') }})</span></h6>
            <div v-if="!report.failed.recent.length" class="small text-muted">{{ $t('admin.mail_queue_test.none') }}</div>
            <div v-for="f in report.failed.recent" :key="f.id" class="mqt-failed">
                <div class="small"><strong>{{ f.job }}</strong> · {{ f.queue }} · {{ f.failed_at }}</div>
                <div class="small mqt-code">{{ f.error }}</div>
            </div>

            <!-- mail settings -->
            <h6 class="mqt-h">{{ $t('admin.mail_queue_test.mail_title') }}</h6>
            <div class="small">
                {{ report.mail.transport }}<span v-if="report.mail.host"> · {{ report.mail.host }}:{{ report.mail.port }}</span><span v-if="report.mail.encryption"> · {{ report.mail.encryption }}</span>
                · {{ $t('admin.mail_queue_test.from') }} {{ report.mail.from }}
            </div>

            <!-- worker log -->
            <h6 class="mqt-h">{{ $t('admin.mail_queue_test.log_title') }}</h6>
            <div class="small text-muted mb-1">
                {{ report.log.path }}
                <span v-if="report.log.exists"> · {{ report.log.size_kb }} KB · {{ $t('admin.mail_queue_test.updated') }} {{ report.log.updated }}</span>
                <span v-else> · {{ $t('admin.mail_queue_test.log_missing') }}</span>
            </div>
            <pre v-if="report.log.tail.length" class="mqt-log">{{ report.log.tail.join('\n') }}</pre>
        </div>
    </StackModal>
</template>

<script>
// Mail page → "Supervisor test": read-only report, sends no email.
// Docs: docs/FUNCTIONS_DOCS/user/mail_queue_test.md
export default {
    data() {
        return {
            is_open: false,
            loading: false,
            error: '',
            report: null,
        }
    },
    methods: {
        show_modal() {
            this.is_open = true
            this.run()
        },
        run() {
            this.loading = true
            this.error = ''
            this.report = null
            axios.post('set_mail_queue_test/run')
                .then(r => { this.report = r.data })
                .catch(e => {
                    const status = e.response && e.response.status
                    this.error = status === 429
                        ? this.$t('admin.mail_queue_test.too_many')
                        : ((e.response && e.response.data && e.response.data.error) || this.$t('admin.mail_queue_test.request_failed'))
                })
                .finally(() => { this.loading = false })
        },
        icon(level) {
            return {
                ok: 'fa-check-circle',
                warning: 'fa-exclamation-triangle',
                error: 'fa-times-circle',
                off: 'fa-pause-circle',
            }[level] || 'fa-info-circle'
        },
    },
}
</script>

<style scoped>
.mqt { font-size: 14px; }
.mqt-verdict {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    border-radius: 8px;
    margin-bottom: 8px;
}
.mqt-verdict .fa { font-size: 28px; }
.mqt-verdict--ok { background: rgba(25, 135, 84, .1); color: var(--bs-success); }
.mqt-verdict--warning { background: rgba(255, 193, 7, .15); color: #8a6100; }
.mqt-verdict--error { background: rgba(220, 53, 69, .1); color: var(--bs-danger); }
.mqt-h {
    margin: 18px 0 8px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--cg-muted);
}
.mqt-row {
    display: flex;
    gap: 10px;
    align-items: flex-start;
    padding: 6px 0;
    border-bottom: 1px solid var(--cg-line, #eee);
}
.mqt-row > .fa { margin-top: 3px; width: 16px; text-align: center; }
.mqt-row--ok > .fa, .mqt-tr--ok .fa { color: var(--bs-success); }
.mqt-row--warning > .fa, .mqt-tr--warning .fa { color: var(--bs-warning); }
.mqt-row--error > .fa, .mqt-tr--error .fa { color: var(--bs-danger); }
.mqt-tr--off { opacity: .6; }
.mqt-tr--off .fa { color: var(--cg-muted); }
.mqt-code {
    font-family: SFMono-Regular, Menlo, Consolas, monospace;
    color: var(--cg-ink-2);
    word-break: break-word;
}
.mqt-table { font-size: 13px; margin-bottom: 4px; }
.mqt-table td { vertical-align: top; }
.mqt-table tr[title] { cursor: help; }
.mqt-failed { padding: 4px 0; border-bottom: 1px solid var(--cg-line, #eee); }
.mqt-log {
    max-height: 220px;
    overflow: auto;
    font-size: 12px;
    background: #15212b;
    color: #e3ded4;
    padding: 10px;
    border-radius: 6px;
    white-space: pre;
    margin: 0;
}
</style>
