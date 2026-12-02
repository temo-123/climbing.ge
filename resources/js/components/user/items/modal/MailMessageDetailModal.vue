<template>
    <StackModal
        v-model="is_open"
        :title="$t('admin.dashboards.mail_detail_title')"
        @close="is_open = false"
        :saveButton="{ visible: false }"
        :cancelButton="{ visible: true, title: $t('common.close'), btnClass: { 'btn btn-secondary': true } }"
    >
        <div v-if="loading" class="text-center py-4">
            <i class="fa fa-spinner fa-spin fa-2x"></i>
        </div>
        <div v-else-if="message" class="mail-detail">
            <div class="detail-row">
                <span class="detail-label">{{ $t('admin.dashboards.col_subject') }}</span>
                <span class="detail-value fw-bold">{{ message.subject || '—' }}</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">{{ $t('admin.dashboards.col_from') }}</span>
                <span class="detail-value">{{ message.from }}</span>
            </div>
            <div class="detail-row" v-if="message.to">
                <span class="detail-label">{{ $t('common.email') }}</span>
                <span class="detail-value">{{ message.to }}</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">{{ $t('admin.dashboards.col_date') }}</span>
                <span class="detail-value">{{ message.date }}</span>
            </div>
            <!-- Incoming mail is untrusted HTML: it renders in a sandboxed frame (no scripts,
                 no access to this page / its localStorage token). Links open in a new tab. -->
            <iframe class="mail-detail-body" :srcdoc="safe_body" sandbox="allow-popups allow-popups-to-escape-sandbox"
                    referrerpolicy="no-referrer" :title="message.subject || 'mail'"></iframe>
        </div>
    </StackModal>
</template>

<script>
export default {
    data() {
        return {
            is_open: false,
            loading: false,
            message: null,
        }
    },
    computed: {
        safe_body() {
            const body = (this.message && this.message.body) || ''
            // CSP inside the frame: no scripts, no forms; <base> sends links to a new tab
            return '<!DOCTYPE html><html><head><meta charset="utf-8">'
                + '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src https: data: cid:; style-src \'unsafe-inline\' https:; font-src https: data:">'
                + '<base target="_blank"><style>body{font:14px/1.5 system-ui,sans-serif;margin:0;word-wrap:break-word}img{max-width:100%;height:auto}</style>'
                + '</head><body>' + body + '</body></html>'
        },
    },
    methods: {
        show_modal(account, folder, uid) {
            this.is_open = true
            this.loading = true
            this.message = null
            axios.get('mail/message/' + uid, { params: { account, folder } })
                .then(r => { this.message = r.data })
                .catch(() => {})
                .finally(() => { this.loading = false })
        },
    },
}
</script>

<style scoped>
.mail-detail {
    font-size: 14px;
}
.detail-row {
    display: flex;
    align-items: baseline;
    margin-bottom: 5px;
    gap: 8px;
}
.detail-label {
    color: var(--cg-muted);
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    min-width: 70px;
    flex-shrink: 0;
}
.detail-value {
    color: var(--cg-ink-2);
}
.mail-detail-body {
    display: block;
    width: 100%;
    height: 50vh;
    margin-top: 12px;
    padding-top: 12px;
    border: 0;
    border-top: 1px solid var(--cg-chalk);
}
</style>
