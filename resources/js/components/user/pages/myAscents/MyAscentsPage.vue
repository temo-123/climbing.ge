<template>
    <!-- My ascents: sport routes (tab 1, with the grade stats), multi-pitch routes (tab 2) and
         summits (tab 3, GPS track / Strava). /my_mtp_ascents → ?tab=2, /my_ascents → ?tab=3
         (Strava's callback lands there with ?strava=). docs/FRONTEND/ADMIN_PAGES_AUDIT.md -->
    <div class="row">
        <left-menu />
        <div class="col-sm-12">
            <div class="row">
                <div class="col-md-12">
                    <breadcrumb />
                </div>
            </div>
            <div class="row" v-if="stats.total > 0">
                <div class="col-sm-12">
                    <div class="route_ascent_stats">
                        <span class="badge bg-secondary">{{ $t('user.route_ascents.total') }}: {{ stats.total }}</span>
                        <span class="badge bg-success" v-if="stats.hardest">{{ $t('user.route_ascents.hardest') }}: {{ stats.hardest }}</span>
                        <span class="badge bg-success" v-if="stats.hardest_boulder">{{ $t('user.route_ascents.hardest_boulder') }}: {{ stats.hardest_boulder }}</span>
                        <span class="badge bg-info text-dark" v-for="(count, style) in stats.styles" :key="style">
                            {{ $t('guide.route_ascent.style.' + style) }}: {{ count }}
                        </span>
                    </div>
                </div>
            </div>
            <climbingStats :ascents="route_ascents" />
            <div class="row">
                <div class="col-sm-12">
                    <tabsComponent
                        ref="tabsComponent"
                        :table_data="data_for_tab"
                        @update="load_all"
                        @del_route_ascent="del_route_ascent"
                        @del_mtp_ascent="del_mtp_ascent"
                        @show_ascent_detail="show_ascent_detail"
                        @open_track="open_track"
                        @edit_ascent="edit_ascent"
                        @del_summit_ascent="del_summit_ascent"
                        @delete_selected="bulk_delete"
                    />
                </div>
            </div>
        </div>

        <AscentDetailModal ref="ascentDetailModal" />
        <EditAscentModal ref="editAscentModal" @saved="load_summit_ascents" />
        <TrackVerifyModal ref="trackModal" @saved="load_summit_ascents" />
    </div>
</template>

<script>
    import tabsComponent from '../../items/data_table/TabsComponent.vue'
    import breadcrumb    from '../../items/BreadcrumbComponent.vue'
    import climbingStats from '../../items/ClimbingStatsComponent.vue'
    import AscentDetailModal from '../../items/modal/AscentDetailModal.vue'
    import EditAscentModal from '../../items/modal/EditAscentModal.vue'
    import TrackVerifyModal from '../../items/modal/TrackVerifyModal.vue'
    import { preselect_tab } from '../../../../services/tabFromQuery.js'

    // French sport grades in ascending order — used to find the hardest clean lead send
    const SPORT_GRADES = [
        '4', '5a', '5a+', '5b', '5b+', '5c', '5c+',
        '6a', '6a+', '6b', '6b+', '6c', '6c+',
        '7a', '7a+', '7b', '7b+', '7c', '7c+',
        '8a', '8a+', '8b', '8b+', '8c', '8c+',
        '9a', '9a+', '9b', '9b+', '9c',
    ]

    export default {
        components: { tabsComponent, breadcrumb, climbingStats, AscentDetailModal, EditAscentModal, TrackVerifyModal },

        data() {
            return {
                // one slot per tab, so the tabs keep their order whatever loads first
                tables: { route: null, mtp: null, summit: null },
                route_ascents: [],
                summit_ascents: [],
                stats: { total: 0, hardest: null, hardest_boulder: null, styles: {} },
            }
        },

        computed: {
            data_for_tab() { return Object.values(this.tables).filter(Boolean) },
        },

        created() { preselect_tab(this.$route) },

        mounted() {
            this.load_all()
            // back from Strava's consent page (StravaCallbackController → /my_ascents → here, tab 3)
            const strava = this.$route.query.strava
            if (strava) {
                this.$bus.$emit('toast', strava === 'connected'
                    ? { type: 'success', message: this.$t('user.track.strava_connected') }
                    : { type: 'warning', duration: 7000, message: this.$t('user.track.strava_failed') })
                const query = { ...this.$route.query }
                delete query.strava
                this.$router.replace({ query })
            }
        },

        methods: {
            load_all() {
                this.load_route_ascents()
                this.load_mtp_ascents()
                this.load_summit_ascents()
            },

            load_route_ascents() {
                axios.get('/set_route_ascent/get_my_route_ascents')
                    .then(response => {
                        const ascents = response.data.map(ascent => ({
                            ...ascent,
                            style_name: this.$t('guide.route_ascent.style.' + ascent.ascent_style),
                        }))
                        this.stats = this.build_stats(ascents)
                        this.route_ascents = ascents

                        this.tables.route = {
                            id: 1,
                            table_name: this.$t('user.route_ascents.my_table_name'),
                            tab_data: {
                                data: ascents,
                                tab: {
                                    head: [
                                        this.$t('user.route_ascents.col_route'),
                                        this.$t('user.route_ascents.col_grade'),
                                        this.$t('user.route_ascents.col_sector'),
                                        this.$t('common.date'),
                                        this.$t('user.route_ascents.col_style'),
                                        this.$t('user.route_ascents.col_attempts'),
                                        this.$t('user.route_ascents.col_suggested_grade'),
                                        this.$t('user.route_ascents.col_comment'),
                                        this.$t('common.delete'),
                                    ],
                                    body: [
                                        ['data', ['route_name']],
                                        ['data', ['route_grade']],
                                        ['data', ['sector_name']],
                                        ['data', ['ascent_date']],
                                        ['data', ['style_name']],
                                        ['data', ['attempts']],
                                        ['data', ['suggested_grade']],
                                        ['data', ['comment']],
                                        ['action_fun_id', 'del_route_ascent', 'btn btn-danger btn-sm', '<i aria-hidden="true" class="fa fa-trash"></i>', ['id']],
                                    ],
                                    perm: [
                                        ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'],
                                    ],
                                },
                            },
                        }
                    })
                    .catch(error => console.log(error))
            },

            load_mtp_ascents() {
                axios.get('/set_mtp_ascent/get_my_mtp_ascents')
                    .then(response => {
                        this.tables.mtp = {
                            id: 2,
                            table_name: this.$t('user.mtp_ascents.my_table_name'),
                            tab_data: {
                                data: response.data,
                                tab: {
                                    head: [
                                        this.$t('user.mtp_ascents.col_mtp'),
                                        this.$t('common.date'),
                                        this.$t('user.mtp_ascents.col_style'),
                                        this.$t('user.mtp_ascents.col_comment'),
                                        this.$t('common.delete'),
                                    ],
                                    body: [
                                        ['data', ['mtp_name']],
                                        ['data', ['ascent_date']],
                                        ['data', ['ascent_style']],
                                        ['data', ['comment']],
                                        ['action_fun_id', 'del_mtp_ascent', 'btn btn-danger btn-sm', '<i aria-hidden="true" class="fa fa-trash"></i>', ['id']],
                                    ],
                                    perm: [
                                        ['no'], ['no'], ['no'], ['no'], ['no'],
                                    ],
                                },
                            },
                        }
                    })
                    .catch(error => console.log(error))
            },

            load_summit_ascents() {
                axios.get('/get_user_ascents/get_all_my_ascents')
                    .then(response => {
                        this.summit_ascents = response.data
                        this.tables.summit = {
                            id: 3,
                            table_name: this.$t('user.ascents.table_name'),
                            tab_data: {
                                data: response.data,
                                tab: {
                                    head: [
                                        this.$t('common.summit'),
                                        this.$t('common.date'),
                                        this.$t('common.route'),
                                        this.$t('user.ascents.col_gps'),
                                        this.$t('user.track.col_track'),
                                        this.$t('user.ascents.col_archive'),
                                        this.$t('user.ascents.col_details'),
                                        this.$t('user.track.col_action'),
                                        this.$t('user.ascents.col_edit'),
                                        this.$t('common.delete'),
                                    ],
                                    body: [
                                        ['data', ['summit', 'title']],
                                        ['data', ['ascent_date']],
                                        ['data', ['route_name']],
                                        ['data', ['is_gps_validated'], 'bool'],
                                        ['data', ['track_verified'], 'bool'],
                                        ['data', ['is_archive'], 'bool'],
                                        ['action_fun_id', 'show_ascent_detail', 'btn btn-info btn-sm',    '<i aria-hidden="true" class="fa fa-eye"></i>',    ['id']],
                                        ['action_fun_id', 'open_track',         'btn btn-success btn-sm', '<i aria-hidden="true" class="fa fa-map-signs"></i>', ['id']],
                                        ['action_fun_id', 'edit_ascent',        'btn btn-warning btn-sm', '<i aria-hidden="true" class="fa fa-pencil"></i>', ['id']],
                                        ['action_fun_id', 'del_summit_ascent',  'btn btn-danger btn-sm',  '<i aria-hidden="true" class="fa fa-trash"></i>',  ['id']],
                                    ],
                                    perm: [
                                        ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'],
                                    ],
                                },
                            },
                        }
                    })
                    .catch(error => console.log(error))
            },

            // Hardest = highest-graded onsight/flash/redpoint (toprope doesn't count as a send)
            build_stats(ascents) {
                const styles = {}
                let hardest_index = -1
                let hardest_boulder = -1
                ascents.forEach(ascent => {
                    styles[ascent.ascent_style] = (styles[ascent.ascent_style] || 0) + 1
                    if (ascent.ascent_style == 'toprope' || !ascent.route || !ascent.route.grade) return
                    const boulder = /^V(\d+)/i.exec(ascent.route.grade)
                    if (boulder) {
                        hardest_boulder = Math.max(hardest_boulder, parseInt(boulder[1]))
                        return
                    }
                    hardest_index = Math.max(hardest_index, SPORT_GRADES.indexOf(ascent.route.grade))
                })
                return {
                    total: ascents.length,
                    hardest: hardest_index >= 0 ? SPORT_GRADES[hardest_index] : null,
                    hardest_boulder: hardest_boulder >= 0 ? 'V' + hardest_boulder : null,
                    styles,
                }
            },

            del_route_ascent(id) {
                if (!confirm(this.$t('user.ascents.confirm_delete'))) return
                axios.delete('/set_route_ascent/del_my_route_ascent/' + id)
                    .then(() => this.load_route_ascents())
                    .catch(error => console.log(error))
            },

            del_mtp_ascent(id) {
                if (!confirm(this.$t('user.ascents.confirm_delete'))) return
                axios.delete('/set_mtp_ascent/del_my_mtp_ascent/' + id)
                    .then(() => this.load_mtp_ascents())
                    .catch(error => console.log(error))
            },

            show_ascent_detail(id) {
                const ascent = this.summit_ascents.find(a => a.id == id)
                if (ascent) this.$refs.ascentDetailModal.show_modal(ascent)
            },

            // GPS track: GPX upload / Strava import (TrackVerifyModal)
            open_track(id) {
                const ascent = this.summit_ascents.find(a => a.id == id)
                if (ascent) this.$refs.trackModal.open(ascent)
            },

            edit_ascent(id) {
                const ascent = this.summit_ascents.find(a => a.id == id)
                if (ascent) this.$refs.editAscentModal.show_modal(ascent)
            },

            del_summit_ascent(id) {
                if (!confirm(this.$t('user.ascents.confirm_delete'))) return
                axios.delete('/get_user_ascents/del_ascent/' + id)
                    .then(() => this.load_summit_ascents())
                    .catch(error => console.log(error))
            },

            // bulk delete acts on the open tab
            bulk_delete(ids) {
                const tab = this.$refs.tabsComponent?.tab_num
                if (tab === 1) {
                    Promise.all(ids.map(id => axios.delete('/set_route_ascent/del_my_route_ascent/' + id)))
                        .finally(() => this.load_route_ascents())
                } else if (tab === 2) {
                    Promise.all(ids.map(id => axios.delete('/set_mtp_ascent/del_my_mtp_ascent/' + id)))
                        .finally(() => this.load_mtp_ascents())
                } else if (tab === 3) {
                    axios.post('/get_user_ascents/bulk_delete', { ids })
                        .then(() => this.load_summit_ascents())
                        .catch(error => console.log(error))
                }
            },
        },
    }
</script>

<style scoped>
.route_ascent_stats {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-bottom: 12px;
}
.route_ascent_stats .badge {
    font-size: 0.95rem;
}
</style>
