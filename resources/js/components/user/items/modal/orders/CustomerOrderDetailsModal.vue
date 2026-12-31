<template>
    <StackModal
        v-model="visible"
        :title="$t('user.orders.detail_modal_title')"
        size="xl"
        @close="visible = false">
        <div v-if="loading" class="text-center py-4">
            <i class="fa fa-spinner fa-spin fa-2x"></i>
        </div>

        <div v-else-if="order">

            <!-- Status badge -->
            <div class="mb-3 d-flex align-items-center flex-wrap" style="gap:6px">
                <span class="badge text-bg-secondary">{{ $t('user.orders.order_number', { id: order.id }) }}</span>
                <span :class="statusBadgeClass">{{ statusLabel }}</span>
                <span v-if="order.confirm == 1" class="badge text-bg-success">{{ $t('user.orders.confirmed_yes') }}</span>
                <span v-else class="badge text-bg-warning">{{ $t('user.orders.confirmed_no') }}</span>
                <span class="badge text-bg-info">
                    <i class="fa fa-clock-o"></i> {{ $t('user.orders.delivery_days', { days: delivery_days }) }}
                </span>
            </div>

            <div v-if="needs_confirmation" class="alert alert-danger py-2 mb-3">
                <i class="fa fa-exclamation-triangle"></i> {{ $t('user.orders.not_confirmed_warning') }}
            </div>

            <!-- unpaid / failed online payment: the buyer can try again -->
            <div v-if="can_pay" class="alert alert-warning py-3 mb-3">
                <PayOrderButton :order_id="order.id" />
            </div>

            <!-- Status timeline: four buyer milestones; skipped statuses show as done (orderLabels.js) -->
            <div class="mb-3">
                <ol v-if="statusSteps.length" class="cg-os-steps">
                    <li v-for="step in statusSteps" :key="step.key" :class="'is-' + step.state">
                        <span class="cg-os-steps__dot"><i v-if="step.state === 'done'" class="fa fa-check" aria-hidden="true"></i></span>
                        <span class="cg-os-steps__label">{{ step.label }}</span>
                    </li>
                </ol>
                <small class="text-muted" v-if="order.status_updating_data">
                    {{ $t('user.orders.last_updated', { date: order.status_updating_data }) }}
                </small>
            </div>

            <hr>

            <!-- Delivery / pickup -->
            <h6 class="text-muted mb-2"><i class="fa fa-map-marker"></i> {{ $t('user.order_view.delivery_title') }}</h6>
            <OrderDeliveryCard v-if="delivery" :delivery="delivery" />

            <div class="mb-3">
                <small class="text-muted d-block">{{ $t('common.payment') }}</small>
                <strong>{{ paymentLabel }}</strong>
            </div>

            <!-- Products + price summary (server totals) -->
            <h6 class="text-muted mb-2"><i class="fa fa-shopping-bag"></i> {{ $t('user.orders.products') }}</h6>
            <OrderItemsTable :items="order_products" :totals="totals" :shipping_method="delivery ? delivery.method : 'delivery'" />

            <DonationInfoCard :order_id="order.id" class="mt-3" />

            <div class="mt-3 text-muted small">
                {{ $t('user.orders.ordered_on', { date: order.created_at ? order.created_at.slice(0, 10) : '—' }) }}
            </div>
        </div>

        <div v-else class="text-center text-muted py-4">{{ $t('user.orders.load_error') }}</div>

        <template #footer>
            <div class="modal-footer">
                <OrderInvoiceButton v-if="order" :order_id="order.id" mine class="me-auto" />
                <button type="button" class="btn btn-secondary" @click="visible = false">{{ $t('common.close') }}</button>
            </div>
        </template>
    </StackModal>
</template>

<script>
import { is_made_to_order } from '../../../../../services/shop/saleTypes.js'
import { deliveryDays } from '../../../../../services/coefficients.js'
import { payment_method_label, order_stage, order_stage_steps, order_status_label } from '../../../../../services/shop/orderLabels.js'
import OrderDeliveryCard from './assets/OrderDeliveryCard.vue'
import OrderItemsTable from './assets/OrderItemsTable.vue'
import OrderInvoiceButton from './assets/OrderInvoiceButton.vue'
import DonationInfoCard from './assets/DonationInfoCard.vue'
import PayOrderButton from '../../orders/PayOrderButton.vue'

// Buyer's own order. Totals / delivery come from OrderService via get_my_purchase_detail.
export default {
    components: { OrderDeliveryCard, OrderItemsTable, OrderInvoiceButton, DonationInfoCard, PayOrderButton },
    data() {
        return {
            visible: false,
            loading: false,
            order: null,
            payment_method: null,
            delivery: null,
            totals: {},
            order_products: [],
        }
    },
    computed: {
        is_pickup() {
            return this.delivery ? this.delivery.method === 'self_delivery' : false
        },
        statusSteps() {
            return order_stage_steps(this.$t, this.order?.status, this.is_pickup)
        },
        statusLabel() {
            return order_status_label(this.$t, this.order?.status)
        },
        statusBadgeClass() {
            const stage = order_stage(this.order?.status, this.is_pickup)
            const map = { received: 'text-bg-warning', preparing: 'text-bg-info', on_the_way: 'text-bg-primary', delivered: 'text-bg-success', cancelled: 'text-bg-secondary', failed: 'text-bg-danger' }
            return 'badge ' + (map[stage] || 'text-bg-secondary')
        },
        paymentLabel() {
            return payment_method_label(this.$t, this.payment_method)
        },
        has_produced_by_order() {
            return this.order_products.some(item => item.product && is_made_to_order(item.product.sale_type))
        },
        // Email confirmation is only required for cash-on-delivery orders —
        // an online payment confirms itself.
        needs_confirmation() {
            const payment = this.order?.payment
            return this.order?.confirm != 1 && (payment === 'deliverd payment' || payment === 'deliverd_payment')
        },
        can_pay() {
            const o = this.order
            return !!o && o.confirm != 1 && ['online payment', 'online_payment'].includes(o.payment)
                && ['pending', 'payment_failed'].includes(o.status || 'pending')
        },
        delivery_days() {
            return deliveryDays(this.has_produced_by_order)
        },
    },
    methods: {
        show_modal(order_id) {
            this.order = null
            this.delivery = null
            this.totals = {}
            this.order_products = []
            this.loading = true
            this.visible = true
            axios.get('get_order/get_my_purchase_detail/' + order_id, { params: { locale: this.$i18n?.locale === 'ka' ? 'ka' : 'en' } })
                .then(response => {
                    this.order = response.data.order
                    this.payment_method = response.data.payment_method
                    this.order_products = response.data.order_products || []
                    this.totals = response.data.totals || {}
                    this.delivery = response.data.delivery || null
                })
                .catch(error => console.log(error))
                .finally(() => this.loading = false)
        },
    }
}
</script>

<style scoped>
/* order progress: dots on a line, done = green check, current = accent ring */
.cg-os-steps { display: flex; list-style: none; margin: 0 0 .4rem; padding: 0; }
.cg-os-steps li { position: relative; flex: 1; display: flex; flex-direction: column; align-items: center; gap: .3rem; text-align: center; min-width: 0; }
.cg-os-steps li:not(:last-child)::after { content: ""; position: absolute; top: .7rem; left: calc(50% + .9rem); right: calc(-50% + .9rem); height: 2px; background: var(--cg-line, #e3ded4); }
.cg-os-steps li.is-done:not(:last-child)::after { background: var(--bs-success, #1f7a4d); }
.cg-os-steps__dot { width: 1.4rem; height: 1.4rem; display: inline-flex; align-items: center; justify-content: center; border-radius: 50%; border: 2px solid var(--cg-line, #e3ded4); background: #fff; color: #fff; font-size: .7rem; }
.is-done .cg-os-steps__dot { background: var(--bs-success, #1f7a4d); border-color: var(--bs-success, #1f7a4d); }
.is-current .cg-os-steps__dot { border-color: var(--cg-accent); box-shadow: 0 0 0 3px rgba(var(--cg-accent-rgb), .2); }
.cg-os-steps__label { font-size: .75rem; line-height: 1.2; color: var(--cg-muted, #87939b); }
.is-done .cg-os-steps__label, .is-current .cg-os-steps__label { color: var(--cg-ink); font-weight: 700; }
</style>
