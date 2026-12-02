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
                    <ul class="nav nav-tabs mb-3" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link" :class="{ active: view === 'groups' }" @click="set_view('groups')">
                                <i class="fa fa-tags" aria-hidden="true"></i> {{ $t('admin.training_category.table') }}
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link" :class="{ active: view === 'access' }" @click="set_view('access')">
                                <i class="fa fa-th" aria-hidden="true"></i> {{ $t('admin.training_category.matrix_tab') }}
                            </button>
                        </li>
                    </ul>
                    <div v-if="error" class="alert alert-danger">{{ error }}</div>
                    <tabsComponent
                        v-show="view === 'groups'"
                        :table_data="data_for_tab"
                        :loading="is_loading"
                        @update="get_groups"
                        @del_group="del_group"
                    />
                    <!-- plans + workouts × Free / paid categories; a radio per crossing -->
                    <access_matrix v-if="view === 'access'" :groups="groups" @changed="get_groups" />
                </div>
            </div>
        </div>
    </div>
</template>

<script>
    import tabsComponent from '../../items/data_table/TabsComponent.vue'
    import breadcrumb from '../../items/BreadcrumbComponent.vue'
    import access_matrix from './items/TrainingAccessMatrix.vue'

    // Training → Price categories (training_category_groups). docs/FUNCTIONS_DOCS/training/paid_categories.md#admin
    export default {
        components: { tabsComponent, breadcrumb, access_matrix },

        data() {
            return { data_for_tab: [], is_loading: false, error: null, groups: [], view: this.$route.query.view === 'access' ? 'access' : 'groups' }
        },

        mounted() {
            this.get_groups()
        },

        methods: {
            get_groups() {
                this.is_loading = true
                axios.get('/set_training_category/get_all_category_groups')
                    .then(response => {
                        this.groups = response.data || []
                        const rows = this.groups.map(g => ({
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
                                        this.$t('admin.training_category.plans_count'),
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
                                        ['data', ['plans_count']],
                                        ['data', ['active_users']],
                                        ['data', ['is_published'], 'bool'],
                                        ['action_router', 'trainingCategoryEdit', 'btn btn-primary', '<i aria-hidden="true" class="fa fa-pencil"></i>'],
                                        ['action_fun_id', 'del_group', 'btn btn-danger', '<i aria-hidden="true" class="fa fa-trash"></i>'],
                                    ],
                                    perm: [
                                        ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'],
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
            // ?view=access keeps the tab on reload / back
            set_view(view) {
                this.view = view
                const query = { ...this.$route.query }
                if (view === 'access') query.view = 'access'; else delete query.view
                this.$router.replace({ query }).catch(() => {})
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
