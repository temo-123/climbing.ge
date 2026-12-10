<template>
    <!-- Ascents (admin): logged ascents of sport routes (tab 1, route › show) and multi-pitch
         routes (tab 2, mtp › show) in one page. /mtp_ascents redirects here with ?tab=2.
         docs/FRONTEND/ADMIN_PAGES_AUDIT.md -->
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
                    <tabsComponent
                        ref="tabsComponent"
                        :table_data="data_for_tab"
                        @update="load_all"
                        @del_route_ascent="del_route_ascent"
                        @del_mtp_ascent="del_mtp_ascent"
                        @delete_selected="bulk_delete"
                    />
                </div>
            </div>
        </div>
    </div>
</template>

<script>
    import tabsComponent from '../../items/data_table/TabsComponent.vue'
    import breadcrumb    from '../../items/BreadcrumbComponent.vue'
    import { preselect_tab } from '../../../../services/tabFromQuery.js'

    export default {
        components: { tabsComponent, breadcrumb },

        data() {
            return {
                route_table: null,
                mtp_table: null,
            }
        },

        computed: {
            // only the tabs this user may see, in a fixed order
            data_for_tab() { return [this.route_table, this.mtp_table].filter(Boolean) },
        },

        created() { preselect_tab(this.$route) },

        mounted() { this.load_all() },

        methods: {
            load_all() {
                if (this.$can('show', 'route')) this.load_route_ascents()
                if (this.$can('show', 'mtp')) this.load_mtp_ascents()
            },

            load_route_ascents() {
                axios.get('/set_route_ascent/get_all_route_ascents_admin')
                    .then(response => {
                        this.route_table = {
                            id: 1,
                            table_name: this.$t('user.route_ascents.admin_table_name'),
                            tab_data: {
                                data: response.data.map(ascent => ({
                                    ...ascent,
                                    style_name: this.$t('guide.route_ascent.style.' + ascent.ascent_style),
                                })),
                                tab: {
                                    head: [
                                        this.$t('common.id'),
                                        this.$t('user.route_ascents.col_route'),
                                        this.$t('user.route_ascents.col_grade'),
                                        this.$t('common.name'),
                                        this.$t('common.email'),
                                        this.$t('common.date'),
                                        this.$t('user.route_ascents.col_style'),
                                        this.$t('user.route_ascents.col_suggested_grade'),
                                        this.$t('user.route_ascents.col_comment'),
                                        this.$t('common.delete'),
                                    ],
                                    body: [
                                        ['data', ['id']],
                                        ['data', ['route_name']],
                                        ['data', ['route_grade']],
                                        ['data', ['user_name']],
                                        ['data', ['user_email']],
                                        ['data', ['ascent_date']],
                                        ['data', ['style_name']],
                                        ['data', ['suggested_grade']],
                                        ['data', ['comment']],
                                        ['action_fun_id', 'del_route_ascent', 'btn btn-danger btn-sm', '<i aria-hidden="true" class="fa fa-trash"></i>', ['id']],
                                    ],
                                    perm: [
                                        ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'],
                                        ['route', 'del'],
                                    ],
                                },
                            },
                        }
                    })
                    .catch(error => console.log(error))
            },

            load_mtp_ascents() {
                axios.get('/set_mtp_ascent/get_all_mtp_ascents_admin')
                    .then(response => {
                        this.mtp_table = {
                            id: 2,
                            table_name: this.$t('user.mtp_ascents.admin_table_name'),
                            tab_data: {
                                data: response.data,
                                tab: {
                                    head: [
                                        this.$t('common.id'),
                                        this.$t('user.mtp_ascents.col_mtp'),
                                        this.$t('common.name'),
                                        this.$t('common.email'),
                                        this.$t('common.date'),
                                        this.$t('user.mtp_ascents.col_style'),
                                        this.$t('user.mtp_ascents.col_comment'),
                                        this.$t('common.delete'),
                                    ],
                                    body: [
                                        ['data', ['id']],
                                        ['data', ['mtp_name']],
                                        ['data', ['user_name']],
                                        ['data', ['user_email']],
                                        ['data', ['ascent_date']],
                                        ['data', ['ascent_style']],
                                        ['data', ['comment']],
                                        ['action_fun_id', 'del_mtp_ascent', 'btn btn-danger btn-sm', '<i aria-hidden="true" class="fa fa-trash"></i>', ['id']],
                                    ],
                                    perm: [
                                        ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'],
                                        ['mtp', 'del'],
                                    ],
                                },
                            },
                        }
                    })
                    .catch(error => console.log(error))
            },

            del_route_ascent(id) {
                if (!confirm(this.$t('user.ascents.confirm_delete'))) return
                axios.delete('/set_route_ascent/del_route_ascent_admin/' + id)
                    .then(() => this.load_route_ascents())
                    .catch(error => console.log(error))
            },

            del_mtp_ascent(id) {
                if (!confirm(this.$t('user.ascents.confirm_delete'))) return
                axios.delete('/set_mtp_ascent/del_mtp_ascent_admin/' + id)
                    .then(() => this.load_mtp_ascents())
                    .catch(error => console.log(error))
            },

            // bulk delete acts on the open tab
            bulk_delete(ids) {
                const mtp = this.$refs.tabsComponent?.tab_num === 2
                const url = mtp ? '/set_mtp_ascent/del_mtp_ascent_admin/' : '/set_route_ascent/del_route_ascent_admin/'
                Promise.all(ids.map(id => axios.delete(url + id)))
                    .finally(() => (mtp ? this.load_mtp_ascents() : this.load_route_ascents()))
            },
        },
    }
</script>
