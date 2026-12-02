<template>
    <div class="row">
        <left-menu />
        <div class="col-sm-12">
            <div class="row">
                <div class="col-md-12">
                    <breadcrumb />
                </div>
            </div>

            <admin_attention :blocks="['training']" :title="$t('admin.overview.training_title')" />

            <div class="card mb-3" v-if="grant_open">
                <div class="card-body">
                    <h6>{{ $t('admin.training_payment.grant_title') }}</h6>
                    <p class="text-muted small">{{ $t('admin.training_payment.grant_hint') }}</p>
                    <div class="alert alert-danger" v-if="Object.keys(errors).length">
                        <ul class="mb-0"><li v-for="(msgs, field) in errors" :key="field">{{ msgs[0] }}</li></ul>
                    </div>
                    <div class="row">
                        <div class="form-group col-md-3">
                            <label>{{ $t('admin.training_payment.user') }} *</label>
                            <input class="form-control" v-model.trim="grant.user" :placeholder="$t('admin.training_payment.user_placeholder')">
                        </div>
                        <div class="form-group col-md-3">
                            <label>{{ $t('admin.training_payment.category') }} *</label>
                            <select class="form-control" v-model="grant.category_group_id">
                                <option :value="null" disabled>—</option>
                                <option v-for="g in groups" :key="g.id" :value="g.id">{{ g.us_name }}</option>
                            </select>
                        </div>
                        <div class="form-group col-md-2">
                            <label>{{ $t('admin.training_payment.period') }} *</label>
                            <select class="form-control" v-model="grant.period">
                                <option v-for="p in ['month', 'quarter', 'year', 'lifetime']" :key="p" :value="p">{{ $t('admin.training_category.period_' + p) }}</option>
                            </select>
                        </div>
                        <div class="form-group col-md-2" v-if="grant.period !== 'lifetime'">
                            <label>{{ $t('admin.training_payment.expires_at') }}</label>
                            <input type="date" class="form-control" v-model="grant.expires_at">
                        </div>
                        <div class="form-group col-md-2">
                            <label>{{ $t('admin.training_payment.note') }}</label>
                            <input class="form-control" v-model="grant.note" maxlength="500">
                        </div>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-primary" :disabled="saving" @click="send_grant()">{{ $t('admin.training_payment.grant_btn') }}</button>
                        <button type="button" class="btn btn-outline-secondary" @click="grant_open = false">{{ $t('common.cancel') }}</button>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-sm-12">
                    <tabsComponent
                        :table_data="data_for_tab"
                        :loading="is_loading"
                        @update="get_payments"
                        @open_grant="open_grant"
                        @refund_payment="id => set_status(id, 'refunded')"
                        @cancel_payment="id => set_status(id, 'canceled')"
                    />
                </div>
            </div>
        </div>
    </div>
</template>

<script>
    import admin_attention from '../../items/dashboards/AdminAttentionComponent.vue'
    import tabsComponent from '../../items/data_table/TabsComponent.vue'
    import breadcrumb from '../../items/BreadcrumbComponent.vue'

    // Training → Payments: every subscription row (web, Google Play, trial, manual),
    // manual grant, refund / cancel. docs/FUNCTIONS_DOCS/training/paid_categories.md#admin
    export default {
        components: { admin_attention, tabsComponent, breadcrumb },

        data() {
            return {
                data_for_tab: [],
                is_loading: false,
                groups: [],
                grant_open: false,
                saving: false,
                errors: {},
                grant: { user: '', category_group_id: null, period: 'month', expires_at: '', note: '' },
            }
        },

        mounted() {
            this.get_payments()
            axios.get('/set_training/get_category_groups').then(r => { this.groups = r.data || [] }).catch(() => {})
        },

        methods: {
            tab(id, name, rows) {
                return {
                    id,
                    table_name: name,
                    add_action: this.can('add', 'training_payment')
                        ? { action: 'fun', link: 'open_grant', class: 'btn btn-primary', btn_title: this.$t('admin.training_payment.grant_btn') }
                        : null,
                    tab_data: {
                        data: rows,
                        tab: {
                            head: [
                                this.$t('common.id'),
                                this.$t('admin.training_payment.user'),
                                this.$t('admin.training_payment.category'),
                                this.$t('admin.training_payment.period'),
                                this.$t('admin.training_payment.amount'),
                                this.$t('admin.training_payment.status'),
                                this.$t('admin.training_payment.provider'),
                                this.$t('admin.training_payment.active'),
                                this.$t('admin.training_payment.starts_at'),
                                this.$t('admin.training_payment.expires_at'),
                                this.$t('admin.training_payment.note'),
                                this.$t('admin.training_payment.refund'),
                                this.$t('admin.training_payment.cancel'),
                            ],
                            body: [
                                ['data', ['id']],
                                ['data', ['user_label']],
                                ['data', ['group_name']],
                                ['data', ['period']],
                                ['data', ['amount_label']],
                                ['data', ['status']],
                                ['data', ['provider']],
                                ['data', ['is_active'], 'bool'],
                                ['data', ['starts_at']],
                                ['data', ['expires_at']],
                                ['data', ['note']],
                                ['action_fun_id', 'refund_payment', 'btn btn-outline-danger btn-sm', '<i aria-hidden="true" class="fa fa-undo"></i>'],
                                ['action_fun_id', 'cancel_payment', 'btn btn-outline-secondary btn-sm', '<i aria-hidden="true" class="fa fa-ban"></i>'],
                            ],
                            perm: [
                                ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'],
                                ['training_payment', 'edit'],
                                ['training_payment', 'edit'],
                            ],
                        },
                    },
                }
            },
            can(action, subject) {
                return !!(this.$ability && this.$ability.can(action, subject))   // CASL (app.js); the API checks again
            },
            get_payments() {
                this.is_loading = true
                axios.get('/set_training_payment/get_all_payments')
                    .then(response => {
                        const rows = response.data || []
                        this.data_for_tab = [
                            this.tab(1, this.$t('admin.training_payment.tab_active'), rows.filter(r => r.is_active)),
                            this.tab(2, this.$t('admin.training_payment.tab_all'), rows),
                            this.tab(3, this.$t('admin.training_payment.tab_pending'), rows.filter(r => r.status === 'pending')),
                            this.tab(4, this.$t('admin.training_payment.tab_trials'), rows.filter(r => r.period === 'trial')),
                            this.tab(5, this.$t('admin.training_payment.tab_ended'), rows.filter(r => ['failed', 'canceled', 'refunded'].includes(r.status))),
                        ]
                    })
                    .catch(error => console.log(error))
                    .finally(() => { this.is_loading = false })
            },
            open_grant() {
                this.errors = {}
                this.grant_open = true
            },
            send_grant() {
                this.saving = true
                this.errors = {}
                const body = { ...this.grant, expires_at: this.grant.period === 'lifetime' ? null : (this.grant.expires_at || null) }
                axios.post('/set_training_payment/grant', body)
                    .then(() => {
                        this.grant_open = false
                        this.grant = { user: '', category_group_id: null, period: 'month', expires_at: '', note: '' }
                        this.get_payments()
                    })
                    .catch(error => {
                        if (error.response && error.response.status === 422) this.errors = error.response.data.errors || {}
                        else console.log(error)
                    })
                    .finally(() => { this.saving = false })
            },
            set_status(id, status) {
                if (!confirm(this.$t('admin.training_payment.confirm_' + status))) return
                axios.post('/set_training_payment/set_status/' + id, { status })
                    .then(() => this.get_payments())
                    .catch(error => console.log(error))
            },
        },
    }
</script>
