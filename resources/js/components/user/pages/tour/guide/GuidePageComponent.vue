<template>
    <!-- Guide page (/guide_page, tour_guide › show — role "Guide"): the tours I guide, the
         reservations in my charge and the climbing.ge fees I owe. The reservations table has two
         tabs: recent (60 days back … ahead) and the full history — the old "My tours reservations"
         page (/user_tours_reservations_list) redirects here with ?tab=2. docs/FRONTEND/ADMIN_PAGES_AUDIT.md
         docs/FUNCTIONS_DOCS/shop/tour_guides.md#guide-role--guide-page -->
    <div class="row">
        <left-menu />
        <div class="col-sm-12">
            <div class="row"><div class="col-md-12"><breadcrumb /></div></div>

            <div class="gp">
                <header class="gp__head">
                    <h1>{{ $t('admin.guide_page.title') }}</h1>
                    <p>{{ $t('admin.guide_page.subtitle') }}</p>
                </header>

                <div v-if="loading" class="text-center py-5"><div class="spinner-border text-primary" role="status"></div></div>
                <div v-else-if="error" class="alert alert-danger">{{ error }}</div>

                <template v-else-if="data">
                    <!-- same dashboard as the admin reservations page, only reservations in my
                         charge: cards, month calendar of my trips, month chart, top tours -->
                    <reservationsDashboard mine ref="dashboard" @open="show_reservation" />

                    <section class="gp__panel">
                        <h2><i class="fa fa-compass" aria-hidden="true"></i> {{ $t('admin.guide_page.my_tours') }}</h2>
                        <p v-if="!data.tours.length" class="gp__muted">{{ $t('admin.guide_page.no_tours') }}</p>
                        <tabsComponent
                            v-if="data.tours.length"
                            :table_data="tours_table"
                            :selection_functions="false"
                            @update="load"
                            @show_tour="show_tour"
                        />
                    </section>

                    <section class="gp__panel">
                        <div class="gp__panel-head">
                            <h2><i class="fa fa-calendar" aria-hidden="true"></i> {{ $t('admin.guide_page.my_reservations') }}</h2>
                            <!-- a guest booked with me by phone / WhatsApp… → add it (in my charge) -->
                            <button v-if="data.tours.length" type="button" class="btn btn-sm btn-primary" @click="$refs.manualModal.show_add()">
                                <i class="fa fa-plus" aria-hidden="true"></i> {{ $t('admin.tour_manual.open_btn') }}
                            </button>
                        </div>
                        <p v-if="!(data.reservations || []).length && !(all_rows || []).length" class="gp__muted">{{ $t('admin.guide_page.no_upcoming') }}</p>
                        <tabsComponent
                            v-else
                            :table_data="reservations_table"
                            :selection_functions="false"
                            @update="refresh"
                            @show_reservation="show_reservation"
                            @show_tour_of="show_tour_of"
                        />
                    </section>
                </template>
            </div>
        </div>
        <guideTourDetailsModal ref="guideTourDetailsModal" @show_reservation="show_reservation" />
        <!-- the admin reservation modal, read-only (guide) -->
        <tourReservationDetailsModal guide ref="reservationDetailsModal" @show_tour="show_tour" @edit="r => $refs.manualModal.show_edit(r)" />
        <!-- add a reservation by hand / edit one I added (tour_manual_reservations.md) -->
        <tourManualReservationModal ref="manualModal" @saved="on_manual_saved" />
    </div>
</template>

<script>
    import breadcrumb from '../../../items/BreadcrumbComponent.vue'
    import { money, reservation_amount } from '../../../../../services/shop/tourPrice.js'
    import { gear_label, transfer_label, experience_label, confirm_label, reservation_row_marks } from '../../../../../services/shop/tourTrip.js'
    import guideTourDetailsModal from '../modal/GuideTourDetailsModal.vue'
    import tourReservationDetailsModal from '../modal/TourReservationDetailsModal.vue'
    import tourManualReservationModal from '../modal/TourManualReservationModal.vue'
    import reservationsDashboard from '../list/for_admin/ReservationsDashboardComponent.vue'
    import tabsComponent from '../../../items/data_table/TabsComponent.vue'
    import { preselect_tab } from '../../../../../services/tabFromQuery.js'

    export default {
        name: 'GuidePageComponent',
        components: { breadcrumb, guideTourDetailsModal, tourReservationDetailsModal, tourManualReservationModal, reservationsDashboard, tabsComponent },
        data() { return { loading: true, error: '', data: null, all_rows: null }; },
        computed: {
            // admin table (TabsComponent): rows flattened to display fields
            tours_table() {
                const rows = ((this.data && this.data.tours) || []).map(t => ({
                    id: t.id,
                    title: this.tour_title(t),
                    category_label: t.category ? (this.$i18n.locale === 'ka' ? (t.category.ka || t.category.us) : t.category.us) : '',
                    role_label: t.is_main ? '★ ' + this.$t('admin.tour_guides.general') : (t.in_charge_only ? this.$t('admin.guide_page.in_charge_only') : this.$t('admin.guide_page.helper')),
                    is_main: t.is_main,
                    published: t.published,
                    guides_count: t.guides_count,
                    my_upcoming: t.my_upcoming,
                }));
                return [{
                    id: 1,
                    table_name: this.$t('admin.guide_page.my_tours'),
                    tab_data: {
                        data: rows,
                        tab: {
                            head: [
                                this.$t('common.id'),
                                this.$t('admin.guide_page.col_tour'),
                                this.$t('admin.guide_page.col_category'),
                                this.$t('admin.guide_page.col_role'),
                                this.$t('admin.guide_page.published'),
                                this.$t('admin.guide_page.col_guides'),
                                this.$t('admin.guide_page.col_my_upcoming'),
                                this.$t('admin.guide_tour.details_btn'),
                            ],
                            body: [
                                ['data', ['id']],
                                ['data_action_id', ['title'], 'show_tour'],
                                ['data', ['category_label']],
                                ['data', ['role_label']],
                                ['data', ['published'], 'bool'],
                                ['data', ['guides_count']],
                                ['data', ['my_upcoming']],
                                ['action_fun_id', 'show_tour', 'btn btn-sm btn-primary', '<i class="fa fa-eye" aria-hidden="true"></i>'],
                            ],
                            perm: [['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no']],
                            row_marks: [
                                { field: ['is_main'], when: 'true', class: 'cg-row-accent', label: this.$t('admin.tour_guides.general') },
                            ],
                        },
                    },
                }];
            },
            // all my reservations (60 days back … ahead), upcoming first, past trips greyed out
            reservations_table() {
                const all = (this.data && this.data.reservations) || [];
                const rows = [...all.filter(r => r.upcoming), ...all.filter(r => !r.upcoming).reverse()].map(r => ({
                    id: r.id,
                    tour_id: r.tour_id,
                    check_in: String(r.check_in || '').slice(0, 10),
                    tour_title: r.tour ? this.tour_title(r.tour) : '#' + r.tour_id,
                    name: r.name || '—',
                    persons: r.persons,
                    days: r.days || '',
                    contact_label: [r.phone, r.email].filter(Boolean).join(' · '),
                    language_label: r.tour_language ? this.$t('shop.tour.lang.' + r.tour_language) : '',
                    experience_label: experience_label(r, this.$t),
                    gear_label: gear_label(r, this.$t, this.$i18n.locale),
                    transfer_label: transfer_label(r, this.$t),
                    confirm_label: confirm_label(r, this.$t),
                    price_label: reservation_amount(r) !== null ? money(reservation_amount(r), r.price_currency) : this.$t('shop.tour.calc.on_request'),
                    fee_label: this.fee_label(r),
                    verified: r.verified,
                    completed: r.completed,
                    commission_percent: r.commission_percent,
                    commission_paid: r.commission_paid,
                    is_past: !r.upcoming,
                }));
                return [{
                    id: 1,
                    table_name: this.$t('admin.guide_page.my_reservations'),
                    tab_data: {
                        data: rows,
                        tab: {
                            head: [
                                this.$t('common.id'),
                                this.$t('admin.guide_page.col_tour'),
                                this.$t('admin.tour.check_in_col'),
                                this.$t('admin.tour.rd_duration'),
                                this.$t('admin.tour.persons_col'),
                                this.$t('admin.tour.reserver_name_col'),
                                this.$t('admin.guide_tour.contact'),
                                this.$t('shop.tour.lang.label'),
                                this.$t('admin.tour_trip.col_experience'),
                                this.$t('admin.tour_trip.col_gear'),
                                this.$t('admin.tour_trip.col_transfer'),
                                this.$t('admin.tour.rd_price'),
                                this.$t('admin.tour_fee.fee_col'),
                                this.$t('admin.tour_trip.col_confirmation'),
                                this.$t('admin.tour_fee.completed'),
                                this.$t('admin.tour.details_col'),
                            ],
                            body: [
                                ['data', ['id']],
                                ['data_action_id', ['tour_title'], 'show_tour_of'],
                                ['data', ['check_in']],
                                ['data', ['days']],
                                ['data', ['persons']],
                                ['data_action_id', ['name'], 'show_reservation'],
                                ['data', ['contact_label']],
                                ['data', ['language_label']],
                                ['data', ['experience_label']],
                                ['data', ['gear_label']],
                                ['data', ['transfer_label']],
                                ['data', ['price_label']],
                                ['data', ['fee_label']],
                                ['data', ['confirm_label']],
                                ['data', ['completed'], 'bool'],
                                ['action_fun_id', 'show_reservation', 'btn btn-sm btn-primary', '<i class="fa fa-eye" aria-hidden="true"></i>'],
                            ],
                            perm: [['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no']],
                            // red = not confirmed, yellow = confirmed, green = finished but fee unpaid, plain = finished
                            row_marks: reservation_row_marks(this.$t),
                        },
                    },
                }].concat(this.all_reservations_table());
            },
        },
        created() {
            preselect_tab(this.$route);
        },
        mounted() {
            this.load();
        },
        methods: {
            load() {
                axios.get('/set_tour/get_guide_panel')
                    .then(r => { this.data = r.data; this.error = ''; })
                    .catch(() => { this.error = this.$t('admin.tour_guides.failed'); })
                    .finally(() => { this.loading = false; });
                this.load_all_reservations();
            },
            // full history of the reservations in my charge (moved here from My tours reservations)
            load_all_reservations() {
                axios.get('/set_tour/get_reservation/get_user_reservations/')
                    .then(r => { this.all_rows = r.data || []; })
                    .catch(() => {});
            },
            all_reservations_table() {
                if (!this.all_rows || !this.all_rows.length) return [];
                const today = new Date().toISOString().slice(0, 10);
                return [{
                    id: 2,
                    table_name: this.$t('admin.guide_page.all_reservations'),
                    tab_data: {
                        // rows flattened to display fields (all guest data, also before confirming)
                        data: this.all_rows.map(r => ({
                            ...r,
                            check_in: String(r.check_in || '').slice(0, 10),
                            tour_label: r.tour_title || ('#' + r.tour_id),
                            contact_label: [r.phone, r.email].filter(Boolean).join(' · '),
                            language_label: r.tour_language ? this.$t('shop.tour.lang.' + r.tour_language) : '',
                            experience_label: experience_label(r, this.$t),
                            gear_label: gear_label(r, this.$t, this.$i18n.locale),
                            transfer_label: transfer_label(r, this.$t),
                            confirm_label: confirm_label(r, this.$t),
                            price_label: reservation_amount(r) !== null ? money(reservation_amount(r), r.price_currency) : this.$t('shop.tour.calc.on_request'),
                            fee_label: r.commission_percent
                                ? (r.commission_amount != null ? money(r.commission_amount, r.price_currency) : r.commission_percent + '%') + ' · ' + (r.commission_paid_at ? this.$t('admin.tour_fee.paid') : this.$t('admin.tour_fee.unpaid'))
                                : '',
                            completed: !!r.completed_at,
                            is_past: !!r.check_in && String(r.check_in).slice(0, 10) < today,
                        })),
                        tab: {
                            head: [
                                this.$t('common.id'),
                                this.$t('admin.tour.rd_tour'),
                                this.$t('admin.tour.check_in_col'),
                                this.$t('admin.tour.rd_duration'),
                                this.$t('admin.tour.persons_col'),
                                this.$t('admin.tour.reserver_name_col'),
                                this.$t('admin.guide_tour.contact'),
                                this.$t('shop.tour.lang.label'),
                                this.$t('admin.tour_trip.col_experience'),
                                this.$t('admin.tour_trip.col_gear'),
                                this.$t('admin.tour_trip.col_transfer'),
                                this.$t('admin.tour.rd_price'),
                                this.$t('admin.tour_fee.fee_col'),
                                this.$t('admin.tour_trip.col_confirmation'),
                                this.$t('admin.tour_fee.completed'),
                                this.$t('admin.tour.details_col'),
                            ],
                            body: [
                                ['data', ['id']],
                                ['data_action_id', ['tour_label'], 'show_tour_of'],
                                ['data', ['check_in']],
                                ['data', ['days']],
                                ['data', ['persons']],
                                ['data_action_id', ['name'], 'show_reservation'],
                                ['data', ['contact_label']],
                                ['data', ['language_label']],
                                ['data', ['experience_label']],
                                ['data', ['gear_label']],
                                ['data', ['transfer_label']],
                                ['data', ['price_label']],
                                ['data', ['fee_label']],
                                ['data', ['confirm_label']],
                                ['data', ['completed'], 'bool'],
                                ['action_fun_id', 'show_reservation', 'btn btn-sm btn-primary', '<i class="fa fa-eye" aria-hidden="true"></i>'],
                            ],
                            perm: [['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no']],
                            row_marks: reservation_row_marks(this.$t),
                        },
                    },
                }];
            },
            money(v, c) { return money(v, c); },
            fee_label(r) {
                if (!r.commission_percent) return '';
                const amount = r.commission_amount !== null && r.commission_amount !== undefined ? money(r.commission_amount, r.price_currency) : r.commission_percent + '%';
                return amount + ' · ' + (r.commission_paid ? this.$t('admin.tour_fee.paid') : this.$t('admin.tour_fee.unpaid'));
            },
            refresh() { this.load(); if (this.$refs.dashboard) this.$refs.dashboard.load(); },
            show_tour(id) { this.$refs.guideTourDetailsModal.show_modal(id); },
            show_reservation(id) { this.$refs.reservationDetailsModal.open_by_id(id); },
            on_manual_saved(id) { this.refresh(); if (id) this.show_reservation(id); },
            // tour cell → the table sends the reservation id
            show_tour_of(reservation_id) {
                const r = [...((this.data && this.data.reservations) || []), ...(this.all_rows || [])].find(x => String(x.id) === String(reservation_id));
                if (r && r.tour_id) this.show_tour(r.tour_id);
            },
            tour_title(t) { return (this.$i18n.locale === 'ka' ? (t.ka_title || t.ka) : (t.us_title || t.us)) || t.us_title || t.us || ''; },
        },
    };
</script>

<style scoped>
.gp { margin-bottom: 2rem; }
.gp__head h1 { margin: 0 0 .25rem; font-family: var(--cg-font-display); font-size: 2rem; color: var(--cg-ink); }
.gp__head p { color: var(--cg-stone); }
.gp__panel { margin-bottom: 1rem; padding: 1rem 1.1rem; border: 1px solid var(--cg-line); border-radius: var(--cg-r); background: #fff; }
.gp__panel-head { display: flex; justify-content: space-between; align-items: center; gap: .75rem; flex-wrap: wrap; margin-bottom: .75rem; }
.gp__panel-head h2 { margin-bottom: 0 !important; }
.gp__panel h2 { display: flex; align-items: center; gap: .45rem; margin: 0 0 .75rem; font-size: .85rem; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; color: var(--cg-stone); }
.gp__panel h2 .fa { color: var(--cg-accent-dark); }
.gp__muted { color: var(--cg-muted); }
</style>
