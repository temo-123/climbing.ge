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
                <admin_attention :blocks="['shop']" :title="$t('admin.overview.orders_title')" />
                <div class="row">
                    <div class="col-sm-12">
                        <tabsComponent
                            ref="tabsComponent"
                            :table_data="data_for_tab"
                            @update="get_orders"

                            @del_region="del_region"
                            @show_siped_region_edit_modal="show_siped_region_edit_modal"
                            @show_siped_region_add_modal="show_siped_region_add_modal"

                            @show_order_detals_modal="show_order_detals_modal"
                            @show_order_status_modal="show_order_status_modal"
                            @show_order_tracking_odal="show_order_tracking_odal"

                            @add_costom_order="add_costom_order"

                            @delete_selected="delete_selected"
                        />
                    </div>
                </div>
            </div>
            <orderDetalsModal ref='orderDetalsModal' @update="get_orders"/>
            <orderStatusModal ref='orderStatusModal' @update="get_orders"/>
            <editOrderStatusModal ref='editOrderStatusModal' @update="get_orders"/>

            <addCustomOrderModal ref="addCustomOrderModal" @orderAdded="get_orders" />

            <shipedRegionEditModal ref='shipedRegionEditModal' @update="get_orders"/>
            <shipedRegionAddModal ref='shipedRegionAddModal' @update="get_orders"/>
        </div>
</template>

<script>
    import admin_attention from '../../items/dashboards/AdminAttentionComponent.vue'
    import tabsComponent  from '../../items/data_table/TabsComponent.vue'
    import breadcrumb from '../../items/BreadcrumbComponent.vue'

    import orderDetalsModal from '../../items/modal/orders/orderDetalsModal.vue'
    import { with_order_labels } from '../../../../services/shop/orderLabels.js'
    import orderStatusModal from '../../items/modal/orders/orderStatusModal.vue'
    import editOrderStatusModal from '../../items/modal/orders/editOrderStatusModal.vue'
    import addCustomOrderModal from '../../items/modal/orders/AddCustomOrderModal.vue'

    import shipedRegionEditModal from "../../items/modal/tab_modals/edit/EditShipingRegionModalComponent.vue";
    import shipedRegionAddModal from "../../items/modal/tab_modals/add/AddShipingRegionModalComponent.vue";
    export default {
        components: { admin_attention,
            breadcrumb,
            tabsComponent,

            orderDetalsModal,
            orderStatusModal,
            editOrderStatusModal,
            addCustomOrderModal,

            shipedRegionEditModal,
            shipedRegionAddModal
        },
        data(){
            return {
                data_for_tab: [],
            }
        },
        mounted() {
            this.get_orders()
            // ?order=ID (pick list, Today page) opens that order's details
            const id = parseInt(this.$route.query.order, 10)
            if (id) this.$nextTick(() => { if (this.$refs.orderDetalsModal) this.show_order_detals_modal(id) })
        },
        watch: {
            '$route' (to, from) {
                this.data_for_tab = [],
                this.get_orders()
                window.scrollTo(0,0)
            }
        },
        methods: {
            get_orders(){
                this.data_for_tab = []
                axios
                .get("get_order/get_all_orders")
                .then(response => {
                    this.data_for_tab.push({
                                            'id': 1,
                                            'table_name': this.$t('admin.orders.orders_table'),
                                            'add_action': {
                                                'action': 'function',
                                                'link': 'add_costom_order',
                                                'class': 'btn btn-primary',
                                                'btn_title' : this.$t('admin.orders.add_custom_order_btn')
                                            },
                                            'tab_data': {
                                                // *_label columns: readable order type / payment / shipping / total (orderLabels.js)
                                                'data': response.data.map(row => with_order_labels(this.$t, row)),
                                                'tab': {
                                                    'head': [
                                                        this.$t('common.id'),
                                                        this.$t('user.order_view.col_order_type'),
                                                        this.$t('admin.orders.buyer_col'),
                                                        this.$t('common.email'),
                                                        this.$t('admin.orders.phone_label'),
                                                        this.$t('admin.orders.status_label'),
                                                        this.$t('admin.orders.confirmed_col'),
                                                        this.$t('admin.orders.payment_col'),
                                                        this.$t('admin.orders.shipping_col'),
                                                        this.$t('user.order_view.total'),
                                                        this.$t('common.date'),
                                                        this.$t('admin.orders.review_col'),
                                                        this.$t('admin.orders.edit_status_col'),
                                                        this.$t('admin.orders.show_details_col'),
                                                    ],
                                                    'body': [
                                                        ['data', ['id']],
                                                        ['data', ['order_type_label']],
                                                        ['data', ['buyer_name']],
                                                        ['data', ['buyer_email']],
                                                        ['data', ['buyer_phone']],
                                                        ['data', ['status']],
                                                        ['data', ['confirm'], 'bool'],
                                                        ['data', ['payment_label']],
                                                        ['data', ['shipping_label']],
                                                        ['data', ['total_label']],
                                                        ['data', ['created_at']],
                                                        ['data', ['review_label']],
                                                        ['action_fun_id', 'show_order_tracking_odal', 'btn btn-primary btn-sm', '<i aria-hidden="true" class="fa fa-pencil"></i>'],
                                                        ['action_fun_id', 'show_order_detals_modal', 'btn btn-info btn-sm', '<i class="fa fa-eye" aria-hidden="true"></i>'],
                                                    ],
                                                    'perm': [
                                                        ['no'],
                                                        ['no'],
                                                        ['no'],
                                                        ['no'],
                                                        ['no'],
                                                        ['no'],
                                                        ['no'],
                                                        ['no'],
                                                        ['no'],
                                                        ['no'],
                                                        ['no'],
                                                        ['no'],
                                                        ['order', 'edit'],
                                                        ['no'],
                                                    ]
                                                }
                                            },
                                        });
                    this.get_shipd_regions()
                    this.get_donation_infos()
                })
                .catch(
                    error => console.log(error)
                );
            },
            get_shipd_regions(){
                axios
                .get("get_shiped_region/get_all_shiped_regions")
                .then(response => {
                    this.data_for_tab.push({
                                            'id': 2,
                                            'table_name': this.$t('admin.orders.shipped_regions_table'),
                                            'add_action': {
                                                'action': 'function',
                                                'link': 'show_siped_region_add_modal',
                                                'class': 'btn btn-primary'
                                            },
                                            'tab_data': {
                                                'data': response.data,
                                                'tab': {
                                                    'head': [
                                                        this.$t('common.id'),
                                                        this.$t('common.title'),
                                                        this.$t('admin.orders.deliver_price_col'),
                                                        this.$t('admin.orders.min_price_col'),
                                                        this.$t('admin.orders.free_after_col'),
                                                        this.$t('common.edit'),
                                                        this.$t('common.delete'),
                                                    ],
                                                    'body': [
                                                        ['data', ['id']],
                                                        ['data', ['region']],
                                                        ['data', ['shiping_price']],
                                                        ['data', ['ship_min_price']],
                                                        ['data', ['free_shiping_price_after']],
                                                        ['action_fun_id', 'show_siped_region_edit_modal', 'btn btn-primary', '<i aria-hidden="true" class="fa fa-pencil"></i>'],
                                                        ['action_fun_id', 'del_region', 'btn btn-danger', '<i aria-hidden="true" class="fa fa-trash"></i>'],
                                                    ],
                                                    'perm': [
                                                        ['no'],
                                                        ['no'],
                                                        ['no'],
                                                        ['no'],
                                                        ['no'],
                                                        ['shipping_region', 'edit'],
                                                        ['shipping_region', 'del'],
                                                    ]
                                                }
                                            },
                                        });
                })
                .catch(
                    error => console.log(error)
                );
            },
            // orders with donation products + the buyer's donation details (docs/FUNCTIONS_DOCS/shop/donation_products.md)
            get_donation_infos(){
                axios
                .get("get_order/get_donation_infos")
                .then(response => {
                    this.data_for_tab.push({
                                            'id': 3,
                                            'table_name': this.$t('admin.orders.donations_table'),
                                            'tab_data': {
                                                'data': response.data.map(row => ({
                                                    ...row,
                                                    donor_label: row.is_anonymous ? this.$t('admin.orders.donation_anonymous') : (row.display_name || '—'),
                                                    total_label: (Number(row.donation_total) || 0).toFixed(2) + ' ₾',
                                                })),
                                                'tab': {
                                                    'head': [
                                                        this.$t('admin.orders.order_id_col'),
                                                        this.$t('admin.orders.buyer_col'),
                                                        this.$t('common.email'),
                                                        this.$t('admin.orders.donation_products_col'),
                                                        this.$t('user.order_view.total'),
                                                        this.$t('admin.orders.donation_info_col'),
                                                        this.$t('admin.orders.donation_display_name'),
                                                        this.$t('admin.orders.donation_dedication'),
                                                        this.$t('admin.orders.donation_message'),
                                                        this.$t('admin.orders.donation_receipt'),
                                                        this.$t('admin.orders.status_label'),
                                                        this.$t('common.date'),
                                                        this.$t('admin.orders.show_details_col'),
                                                    ],
                                                    'body': [
                                                        ['data', ['order_id']],
                                                        ['data', ['buyer_name']],
                                                        ['data', ['buyer_email']],
                                                        ['data', ['products_label']],
                                                        ['data', ['total_label']],
                                                        ['data', ['has_info'], 'bool'],
                                                        ['data', ['donor_label']],
                                                        ['data', ['dedication']],
                                                        ['data', ['message']],
                                                        ['data', ['wants_receipt'], 'bool'],
                                                        ['data', ['status']],
                                                        ['data', ['created_at']],
                                                        ['action_fun_id', 'show_order_detals_modal', 'btn btn-info btn-sm', '<i class="fa fa-eye" aria-hidden="true"></i>'],
                                                    ],
                                                    'perm': [
                                                        ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'],
                                                        ['no'], ['no'], ['no'], ['no'], ['no'], ['no'],
                                                    ]
                                                }
                                            },
                                        });
                })
                .catch(
                    error => console.log(error)
                );
            },
            del_region(id){
                if(confirm(this.$t('admin.common.confirm_delete'))){
                    axios
                    .post('/set_shiped_region/del_region/'+id, {
                        id: id,
                        _method: 'DELETE'
                    })
                    .then(Response => {
                        this.get_orders()
                    })
                    .catch(error => console.log(error))
                }
            },
            show_siped_region_add_modal(){
                this.$refs.shipedRegionAddModal.show_modal()
            },
            show_siped_region_edit_modal(region_id){
                // Find the full row data for the region
                const shipedRegionsTab = this.data_for_tab.find(tab => tab.id === 2);
                if (shipedRegionsTab && shipedRegionsTab.tab_data && shipedRegionsTab.tab_data.data) {
                    const regionData = shipedRegionsTab.tab_data.data.find(item => item.id === region_id);
                    if (regionData) {
                        this.$refs.shipedRegionEditModal.show_modal(regionData);
                    }
                }
            },
            
            show_order_detals_modal(order_id){
                this.$refs.orderDetalsModal.show_modal(order_id)
            },

            show_order_status_modal(order_id){
                this.$refs.orderStatusModal.show_modal(order_id)
            },

            show_order_tracking_odal(order_id){
                this.$refs.editOrderStatusModal.show_modal(order_id)
            },

            add_costom_order(){
                this.$refs.addCustomOrderModal.show_modal()
            },

            delete_selected(ids){
                // Bulk delete is only wired for the "shipped regions" tab (id 2) —
                // the "orders" tab (id 1) has no delete action at all, so ignore it there.
                const activeTab = this.$refs.tabsComponent ? this.$refs.tabsComponent.tab_num : null;
                if (activeTab !== 2) return;

                axios
                .post('/set_shiped_region/bulk_delete', { ids })
                .then(Response => {
                    this.get_orders()
                })
                .catch(error => console.log(error))
            },

        }
    }
</script>