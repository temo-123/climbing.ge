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
                <div class="col-sm-12">
                    <p class="text-muted">{{ $t('admin.training_category.hint') }}</p>
                    <div v-if="error" class="alert alert-danger">{{ error }}</div>
                    <tabsComponent
                        :table_data="data_for_tab"
                        :loading="is_loading"
                        @update="get_groups"
                        @del_group="del_group"
                    />
                </div>
            </div>
        </div>
    </div>
</template>

<script>
    import tabsComponent from '../../items/data_table/TabsComponent.vue'
    import breadcrumb from '../../items/BreadcrumbComponent.vue'

    // Training → Price categories (training_category_groups). docs/FUNCTIONS_DOCS/training/paid_categories.md#admin
    export default {
        components: { tabsComponent, breadcrumb },

        data() {
            return { data_for_tab: [], is_loading: false, error: null }
        },

        mounted() {
            this.get_groups()
        },

        methods: {
            get_groups() {
                this.is_loading = true
                axios.get('/set_training_category/get_all_category_groups')
                    .then(response => {
                        const rows = (response.data || []).map(g => ({
                            ...g,
                            prices_label: ['month', 'quarter', 'year', 'lifetime']
                                .filter(p => g['price_' + p] !== null)
                                .map(p => this.$t('admin.training_category.period_' + p) + ' ' + g['price_' + p])
                                .join(' · ') || '—',
                        }))
                        this.data_for_tab = [{
                            id: 1,
                            table_name: this.$t('admin.training_category.table'),
                            add_action: { action: 'route', link: 'trainingCategoryAdd', class: 'btn btn-primary' },
                            tab_data: {
                                data: rows,
                                tab: {
                                    head: [
                                        this.$t('common.id'),
                                        this.$t('common.name'),
                                        this.$t('admin.training_category.tier'),
                                        this.$t('admin.training_category.prices'),
                                        this.$t('admin.training_category.trial_days'),
                                        this.$t('admin.training_category.trainings_count'),
                                        this.$t('admin.training_category.active_users'),
                                        this.$t('admin.common.public'),
                                        this.$t('common.edit'),
                                        this.$t('common.delete'),
                                    ],
                                    body: [
                                        ['data', ['id']],
                                        ['data', ['us_name']],
                                        ['data', ['tier']],
                                        ['data', ['prices_label']],
                                        ['data', ['trial_days']],
                                        ['data', ['trainings_count']],
                                        ['data', ['active_users']],
                                        ['data', ['is_published'], 'bool'],
                                        ['action_router', 'trainingCategoryEdit', 'btn btn-primary', '<i aria-hidden="true" class="fa fa-pencil"></i>'],
                                        ['action_fun_id', 'del_group', 'btn btn-danger', '<i aria-hidden="true" class="fa fa-trash"></i>'],
                                    ],
                                    perm: [
                                        ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'],
                                        ['training_category', 'edit'],
                                        ['training_category', 'del'],
                                    ],
                                },
                            },
                        }]
                    })
                    .catch(error => console.log(error))
                    .finally(() => { this.is_loading = false })
            },
            del_group(id) {
                if (!confirm(this.$t('admin.training_category.confirm_delete'))) return
                this.error = null
                axios.delete('/set_training_category/del_category_group/' + id)
                    .then(() => this.get_groups())
                    .catch(error => {
                        const code = error.response && error.response.data && error.response.data.error
                        this.error = code ? this.$t('admin.training_category.cannot_delete_' + code) : this.$t('common.error')
                    })
            },
        },
    }
</script>
