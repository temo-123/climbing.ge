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
            <!-- dashboard: stat cards, calendar of reserved trips, month chart, top tours -->
            <div class="row">
                <div class="col-sm-12">
                    <admin_attention ref="glance" :blocks="['tours']" :title="$t('admin.overview.tours_title')" />
                    <reservationsDashboard ref="dashboard" glance @open="show_reservation_details" />
                </div>
            </div>
            <!-- a guest who booked by phone / WhatsApp… → add it by hand (tour_manual_reservations.md) -->
            <div class="row" v-if="$can('add', 'tour_reservation')">
                <div class="col-sm-12 d-flex justify-content-end mb-2">
                    <button type="button" class="btn btn-primary" @click="$refs.manual_modal.show_add()">
                        <i class="fa fa-plus" aria-hidden="true"></i> {{ $t('admin.tour_manual.open_btn') }}
                    </button>
                </div>
            </div>
            <div class="row">
                <div class="col-sm-12">
                    <tabsComponent 
                        :table_data="this.data_for_tab"

                        @update="get_reservations"

                        @show_reservation_calendar_modal="show_reservation_calendar_modal"

                        @del_tour_reservation="del_tour_reservation"

                        @show_reservation_details="show_reservation_details"
                        @manage_tour="manage_tour"

                        @delete_selected="delete_selected"
                    />
                </div>
            </div>

            <!-- Calendar Modal -->
            <toureReservationCalendarModal 
                ref="toure_reservation_calendar_modal"
                @open-google-calendar-sync="openGoogleCalendarSync"
            />

            <!-- Google Calendar Sync Modal (separate level) -->
            <googleCalendarSyncModal ref="google_calendar_sync_modal" />

            <!-- Reservation Details Modal -->
            <tourReservationDetailsModal 
                ref="tour_reservation_details_modal"
                @deleted="onReservationDeleted"
                @verified="refresh_all"
                @edit="r => $refs.manual_modal.show_edit(r)"
            />

            <!-- add / edit a reservation by hand -->
            <tourManualReservationModal ref="manual_modal" @saved="on_manual_saved" />

            <!-- "Manage tour & guides" for the reservation's tour -->
            <tour_guide_modal ref="tour_guide_modal" @updated="refresh_all" />
        </div>
    </div>
</template>

<script>
    import admin_attention from '../../../../items/dashboards/AdminAttentionComponent.vue'
    import { money, reservation_amount } from '../../../../../../services/shop/tourPrice.js'
    import { gear_label, transfer_label, experience_label, confirm_label, reservation_row_marks } from '../../../../../../services/shop/tourTrip.js'
    import tabsComponent  from '../../../../items/data_table/TabsComponent.vue'
    import reservationsDashboard from './ReservationsDashboardComponent.vue'
    import tour_guide_modal from '../../../../items/modal/tab_modals/TourGuideRelationModalComponent.vue'
    import breadcrumb from '../../../../items/BreadcrumbComponent.vue'

    import toureReservationCalendarModal from '../../modal/ToureReservationCalendarModal.vue'
    import googleCalendarSyncModal from '../../modal/GoogleCalendarSyncModal.vue'
    import tourReservationDetailsModal from '../../modal/TourReservationDetailsModal.vue'
    import tourManualReservationModal from '../../modal/TourManualReservationModal.vue'

    export default {
        components: { admin_attention,
            reservationsDashboard,
            tour_guide_modal,
            tabsComponent,
            breadcrumb,

            toureReservationCalendarModal,
            googleCalendarSyncModal,
            tourReservationDetailsModal,
            tourManualReservationModal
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

                const tabHead = [this.$t('common.id'), this.$t('admin.tour.persons_col'), this.$t('admin.tour_prices.days_col'), this.$t('admin.tour_prices.price_col'), this.$t('admin.tour.check_in_col'), this.$t('common.name'), this.$t('common.email'), this.$t('shop.tour.lang.label'), this.$t('admin.tour_trip.col_experience'), this.$t('admin.tour_trip.col_gear'), this.$t('admin.tour_trip.col_transfer'), this.$t('admin.tour_guides.guide_in_charge'), this.$t('admin.tour_fee.fee_col'), this.$t('admin.tour_fee.completed_col'), this.$t('admin.tour.verified_col'), this.$t('admin.tour_trip.col_confirmation'), this.$t('admin.tour.details_col'), this.$t('admin.tour_guides.manage_tour_col'), this.$t('common.delete')];
                const tabBody = [
                    ['data', ['id']],
                    ['data', ['persons']],
                    ['data', ['days']],
                    ['data', ['price_label']],
                    ['data', ['check_in']],
                    ['data', ['name']],
                    ['data', ['email']],
                    ['data', ['language_label']],
                    ['data', ['experience_label']],
                    ['data', ['gear_label']],
                    ['data', ['transfer_label']],
                    ['data', ['guide_name']],
                    ['data', ['fee_label']],
                    ['data', ['is_completed'], 'bool'],
                    ['data', ['verificate'], 'bool'],
                    ['data', ['verified_at_label']],
                    ['action_fun_id', 'show_reservation_details', 'btn btn-info', '<i aria-hidden="true" class="fa fa-eye"></i>'],
                    ['action_fun_id', 'manage_tour', 'btn btn-secondary', '<i aria-hidden="true" class="fa fa-users"></i>'],
                    ['action_fun_id', 'del_tour_reservation', 'btn btn-danger', '<i aria-hidden="true" class="fa fa-trash"></i>'],
                ];
                const tabPerm = [
                    ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'],
                    ['no'], ['no'], ['no'],
                    ['tour', 'show'],
                    ['tour', 'del'],
                ];

                Promise.all([
                    axios.get("/set_tour/get_reservation/get_all_reservations/"),
                    axios.get("/set_tour/get_reservation/get_declarations/"),
                ]).then(([allResponse, declResponse]) => {
                    const prepare = rows => (rows || []).map(row => ({
                        ...row,
                        // "✓ Confirmed · 12 Nov, 14:05 · by email" / "⏳ Waiting for the guest · mail sent …"
                        verified_at_label: confirm_label(row, this.$t),
                        // saved price + gear rent (server calculation); days chosen but no rule → on request
                        price_label: reservation_amount(row) !== null
                            ? money(reservation_amount(row), row.price_currency)
                            : (row.days ? this.$t('admin.tour_prices.on_request') : ''),
                        language_label: row.tour_language ? this.$t('shop.tour.lang.' + row.tour_language) : '',
                        // trip answers from the form (docs/FUNCTIONS_DOCS/shop/tour_gear.md)
                        experience_label: experience_label(row, this.$t),
                        gear_label: gear_label(row, this.$t, this.$i18n.locale),
                        transfer_label: transfer_label(row, this.$t),
                        is_completed: !!row.completed_at,
                        // "81 € · unpaid" / "81 € · paid ✓" — only reservations with a helper guide
                        fee_label: this.fee_label(row),
                        fee_unpaid: !!row.commission_percent && !row.commission_paid_at,
                    }));
                    // red = not confirmed, blue = with another (helper) guide, yellow = confirmed,
                    // green = finished but the fee isn't paid, plain = finished (services/shop/tourTrip.js)
                    const row_marks = reservation_row_marks(this.$t, { admin: true });
                    this.data_for_tab.push({
                        'id': 1,
                        'table_name': this.$t('admin.tour.all_reservations_table'),
                        'add_action': {
                            'action': 'fun',
                            'link': 'show_reservation_calendar_modal',
                            'class': 'btn btn-primary'
                        },
                        'tab_data': {
                            'data': prepare(allResponse.data),
                            'tab': { 'row_marks': row_marks, 'head': tabHead, 'body': tabBody, 'perm': tabPerm }
                        },
                    });
                    this.data_for_tab.push({
                        'id': 2,
                        'table_name': this.$t('admin.tour.declarations_table'),
                        'tab_data': {
                            'data': prepare(declResponse.data),
                            'tab': { 'row_marks': row_marks, 'head': tabHead, 'body': tabBody, 'perm': tabPerm }
                        },
                    });
                })
                .catch(error => console.log(error));
            },
            fee_label(row){
                if (!row.commission_percent) return '';
                const amount = row.commission_amount !== null && row.commission_amount !== undefined ? money(row.commission_amount, row.price_currency) : (row.commission_percent + '%');
                return amount + ' · ' + (row.commission_paid_at ? this.$t('admin.tour_fee.paid') + ' ✓' : this.$t('admin.tour_fee.unpaid'));
            },
            show_reservation_calendar_modal(){
                if (this.data_for_tab.length > 0 && 
                    this.data_for_tab[0].tab_data && 
                    this.data_for_tab[0].tab_data.data) {
                    this.$refs.toure_reservation_calendar_modal.show_reservation_calendar_modal_func(
                        this.data_for_tab[0].tab_data.data
                    );
                }
            },
            // the table button sends the row id; the modal needs the whole row
            show_reservation_details(reservation){
                let row = reservation;
                if (typeof reservation !== 'object') {
                    const rows = this.data_for_tab.flatMap(tab => (tab.tab_data && tab.tab_data.data) || []);
                    row = rows.find(r => String(r.id) === String(reservation));
                }
                if (row) this.$refs.tour_reservation_details_modal.show_modal_func({ ...row });
                // not in the table (e.g. a calendar trip): the modal loads it by id
                else if (reservation) this.$refs.tour_reservation_details_modal.open_by_id(reservation);
            },
            openGoogleCalendarSync(){
                this.$refs.google_calendar_sync_modal.open_google_calendar_sync_modal();
            },
            del_tour_reservation(id){
                if(confirm(this.$t('admin.common.confirm_delete'))){
                    axios
                    .post('/set_tour/set_reservation/del_reservation/'+id, {
                        _method: 'DELETE'
                    })
                    .then(Response => {
                        this.get_reservations()
                    })
                    .catch(error => console.log(error))
                }
            },
            // the table button sends the reservation id → open its tour in the guides modal
            manage_tour(reservation_id){
                const rows = this.data_for_tab.flatMap(tab => (tab.tab_data && tab.tab_data.data) || []);
                const row = rows.find(r => String(r.id) === String(reservation_id));
                if (row) this.$refs.tour_guide_modal.show_modal(row.tour_id, row.tour_title || '');
            },
            // table + dashboard numbers
            refresh_all(){
                this.get_reservations();
                if (this.$refs.dashboard) this.$refs.dashboard.load();
                if (this.$refs.glance) this.$refs.glance.load();
            },
            // added / edited by hand → refresh and show it
            on_manual_saved(id){
                this.refresh_all();
                if (id) this.$refs.tour_reservation_details_modal.open_by_id(id);
            },
            onReservationDeleted(deletedId){
                // Refresh the reservations list + dashboard after deletion
                this.refresh_all();
            },
            delete_selected(ids){
                axios
                .post('/set_tour/set_reservation/bulk_delete', { ids })
                .then(Response => {
                    this.get_reservations()
                })
                .catch(error => console.log(error))
            },
        }
    }
</script>
