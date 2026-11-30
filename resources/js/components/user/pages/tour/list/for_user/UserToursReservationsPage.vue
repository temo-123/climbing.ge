<template>
    <div class="row">
        <!-- <div class="col-sm-3"> -->
            <left-menu />
        <!-- </div> -->
        <div class="col-sm-12">
            <div class="row">
                <div class="col-md-12">
                    <breadcrumb />
                </div>
            </div>
            <!-- same dashboard as the admin reservations page, only reservations in my charge -->
            <div class="row">
                <div class="col-sm-12">
                    <reservationsDashboard mine ref="dashboard" @open="show_details" />
                </div>
            </div>
            <div class="row">
                <div class="col-sm-12">
                    <tabsComponent
                        :table_data="this.data_for_tab"
                        :selection_functions="false"
                        @update="refresh"
                        @show_details="show_details"
                        @show_tour_of="show_tour_of"
                    />
                </div>
            </div>
        </div>
        <guideReservationDetailsModal ref="reservationDetailsModal" @show_tour="show_tour" />
        <guideTourDetailsModal ref="guideTourDetailsModal" />
    </div>
</template>

<script>
    import { money } from '../../../../../../services/shop/tourPrice.js'
    import tabsComponent  from '../../../../items/data_table/TabsComponent.vue'
    import breadcrumb from '../../../../items/BreadcrumbComponent.vue'
    import guideReservationDetailsModal from '../../modal/GuideReservationDetailsModal.vue'
    import guideTourDetailsModal from '../../modal/GuideTourDetailsModal.vue'
    import reservationsDashboard from '../for_admin/ReservationsDashboardComponent.vue'
    export default {
        components: {
            tabsComponent ,
            breadcrumb,
            guideReservationDetailsModal,
            guideTourDetailsModal,
            reservationsDashboard,
        },
    
        data() {
            return {
                data_for_tab:[],
            }
        },

        mounted() {
            this.get_reservations();
        },
         
        methods: {
            get_reservations: function(){
                this.data_for_tab = []
                axios
                .get("/set_tour/get_reservation/get_user_reservations/")
                .then(response => {
                    const today = new Date().toISOString().slice(0, 10);
                    this.data_for_tab.push({
                        'id': 1,
                        'table_name': this.$t('admin.tour.all_tours_reservations_table'),
                        'tab_data': {
                            // rows flattened to display fields; guest contacts come only after
                            // the guest confirmed (server nulls them before)
                            'data': (response.data || []).map(r => ({
                                ...r,
                                check_in: String(r.check_in || '').slice(0, 10),
                                tour_label: r.tour_title || ('#' + r.tour_id),
                                contact_label: (r.verificate == 1) ? [r.phone, r.email].filter(Boolean).join(' · ') : this.$t('admin.guide_tour.after_confirm'),
                                language_label: r.tour_language ? this.$t('shop.tour.lang.' + r.tour_language) : '',
                                price_label: (r.price_total !== null && r.price_total !== undefined) ? money(r.price_total, r.price_currency) : this.$t('shop.tour.calc.on_request'),
                                fee_label: r.commission_percent
                                    ? (r.commission_amount != null ? money(r.commission_amount, r.price_currency) : r.commission_percent + '%') + ' · ' + (r.commission_paid_at ? this.$t('admin.tour_fee.paid') : this.$t('admin.tour_fee.unpaid'))
                                    : '',
                                completed: !!r.completed_at,
                                is_past: !!r.check_in && String(r.check_in).slice(0, 10) < today,
                            })),
                            'tab': {
                                'head': [
                                    this.$t('common.id'),
                                    this.$t('admin.tour.rd_tour'),
                                    this.$t('admin.tour.check_in_col'),
                                    this.$t('admin.tour.rd_duration'),
                                    this.$t('admin.tour.persons_col'),
                                    this.$t('admin.tour.reserver_name_col'),
                                    this.$t('admin.guide_tour.contact'),
                                    this.$t('shop.tour.lang.label'),
                                    this.$t('admin.tour.rd_price'),
                                    this.$t('admin.tour_fee.fee_col'),
                                    this.$t('admin.tour.verified_col'),
                                    this.$t('admin.tour_fee.completed'),
                                    this.$t('admin.tour.details_col'),
                                ],
                                'body': [
                                    ['data', ['id']],
                                    ['data_action_id', ['tour_label'], 'show_tour_of'],
                                    ['data', ['check_in']],
                                    ['data', ['days']],
                                    ['data', ['persons']],
                                    ['data_action_id', ['name'], 'show_details'],
                                    ['data', ['contact_label']],
                                    ['data', ['language_label']],
                                    ['data', ['price_label']],
                                    ['data', ['fee_label']],
                                    ['data', ['verificate'], 'bool'],
                                    ['data', ['completed'], 'bool'],
                                    ['action_fun_id', 'show_details', 'btn btn-sm btn-primary', '<i class="fa fa-eye" aria-hidden="true"></i>'],
                                ],
                                'perm': [
                                    ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'],
                                    ['no'], ['no'], ['no'], ['no'], ['no'], ['no'],
                                ],
                                'row_marks': [
                                    { field: ['verificate'], when: 'false', class: 'table-warning', label: this.$t('admin.tour.row_unverified') },
                                    { field: ['is_past'], when: 'true', class: 'cg-row-muted', label: this.$t('admin.guide_tour.past_trips') },
                                ],
                            }
                        },
                    });
                })
                .catch(
                    error => console.log(error)
                );
            },
            refresh() {
                this.get_reservations();
                if (this.$refs.dashboard) this.$refs.dashboard.load();
            },
            show_details(id) {
                this.$refs.reservationDetailsModal.show_modal(id);
            },
            // tour name cell → the table sends the reservation id
            show_tour_of(reservation_id) {
                const rows = (this.data_for_tab[0] && this.data_for_tab[0].tab_data.data) || [];
                const r = rows.find(x => String(x.id) === String(reservation_id));
                if (r && r.tour_id) this.show_tour(r.tour_id);
            },
            show_tour(tour_id) {
                this.$refs.guideTourDetailsModal.show_modal(tour_id);
            },
        }
    }
</script>