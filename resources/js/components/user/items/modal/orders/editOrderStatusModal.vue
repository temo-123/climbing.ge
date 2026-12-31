<template>
    <StackModal
        v-model="is_order_status_edit_model"
        :title="$t('admin.orders.edit_order_status_title')"
        @close="is_order_status_edit_model=false"
        @save="edit_order_status"
        :saveButton="{ visible: true, title: $t('admin.orders.edit_status_btn'), btnClass: { 'btn btn-primary': true }, onClick: edit_order_status }"
        :cancelButton="{ visible: false, title: $t('common.close'), btnClass: { 'btn btn-danger': true } }"
    >
        <div>
            <h4>{{ $t('admin.orders.active_order_status_title') }}</h4>

            <div v-if="!order_status_updating_loader">
                <div class="p-4">
                    <table class="table table-bordered track_tbl">
                        <thead>
                            <tr>
                                <th>{{ $t('admin.orders.status_label') }}</th>
                                <th>{{ $t('admin.orders.updating_date_col') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>{{ order_status.status || '—' }}</td>
                                <td>{{ order_status.status_updating_data || '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <h4>{{ $t('admin.orders.edit_order_status_title') }}</h4>

                <select class="form-control" v-model="selected_order_status">
                    <option value="Treatment" disabled>{{ $t('admin.orders.status_option_treatment') }}</option>
                    <option value="Preparation for shipment">{{ $t('admin.orders.status_option_preparation_for_shipment') }}</option>
                    <option value="Ready to ship">{{ $t('admin.orders.status_option_ready_to_ship') }}</option>
                    <option value="Order has been sent">{{ $t('admin.orders.status_option_order_has_been_sent') }}</option>
                    <option value="Transferred to the delivery service">{{ $t('admin.orders.status_option_transferred_to_delivery') }}</option>
                    <option value="Delivered">{{ $t('admin.orders.status_option_delivered') }}</option>
                    <option value="Order Complete">{{ $t('admin.orders.status_option_order_complete') }}</option>
                    <option value="cancelled">{{ $t('admin.orders.status_option_cancelled') }}</option>
                </select>
                <!-- what the buyer gets when this is saved (OrderController::edit_order_status) -->
                <small v-if="selected_order_status" class="d-block mt-2" :class="status_changed ? 'text-success' : 'text-muted'">
                    <i class="fa" :class="status_changed ? 'fa-envelope-o' : 'fa-info-circle'" aria-hidden="true"></i>
                    {{ mail_hint }}
                </small>
                <p v-if="is_cancelling" class="alert alert-warning py-2 mt-2 mb-0">{{ $t('admin.orders.status_cancel_hint') }}</p>
                <p v-if="save_error" class="alert alert-danger py-2 mt-2 mb-0" role="alert">{{ save_error }}</p>
            </div>
            <div v-if="order_status_updating_loader" class="d-flex justify-content-center p-4">
                <div class="spinner-border" role="status">
                    <span class="visually-hidden">{{ $t('admin.export.loading_ellipsis') }}</span>
                </div>
            </div>
        </div>
    </StackModal>
</template>

<script>
export default {
    emits: ['update'],
    components: {},
    data(){
        return {
            is_order_status_edit_model: false,
            activ_order_id: null,
            order_status: {},
            selected_order_status: '',
            order_status_updating_loader: false,
            save_error: '',
        }
    },
    mounted() {
        //
    },
    computed: {
        // same status (any case) = no mail; "Order Complete" = the thank-you + review mail
        status_changed() {
            const norm = v => String(v || '').trim().toLowerCase()
            return norm(this.selected_order_status) !== norm(this.order_status.status)
        },
        is_cancelling() {
            return this.status_changed && this.selected_order_status === 'cancelled'
        },
        mail_hint() {
            if (!this.status_changed) return this.$t('admin.orders.status_mail_none')
            return this.selected_order_status === 'Order Complete'
                ? this.$t('admin.orders.status_mail_complete')
                : this.$t('admin.orders.status_mail_update')
        },
    },
    methods: {
        show_modal(order_id){
            this.activ_order_id = order_id
            this.save_error = ''
            this.get_activ_order()
        },

        get_activ_order(){
                axios
                .get("/get_order/get_activ_order/"+this.activ_order_id)
                .then(response => {
                    this.order_status = response.data
                    this.selected_order_status = response.data.status
                    this.is_order_status_edit_model = true
                })
                .catch(
                    error => console.log(error)
                );
            },


            edit_order_status(){
                if(this.selected_order_status){
                    if (this.is_cancelling && !confirm(this.$t('admin.orders.status_cancel_confirm'))) return
                    this.save_error = ''

                    this.order_status_updating_loader = true

                    axios
                    .post("/set_order/edit_order_status/"+this.activ_order_id,{
                        status: this.selected_order_status
                    })
                    .then(response => {
                        this.is_order_status_edit_model = false

                        this.$emit('update')
                        if (response.data.refund_needed) alert(this.$t('admin.orders.status_refund_needed'))
                    })
                    .catch(error => {
                        this.save_error = error.response?.data?.error || this.$t('admin.orders.status_save_error')
                    })
                    .finally(() => this.order_status_updating_loader = false);
                }
                else{
                    alert(this.$t('admin.orders.please_select_order_status'))
                }
            },
    }
}
</script>