<template>
    <!-- "Pay now" for an unpaid online order: opens TBC's page again (order_lifecycle.md) -->
    <div>
        <button type="button" class="btn btn-primary" :disabled="paying" @click="pay">
            <i class="fa" :class="paying ? 'fa-spinner fa-spin' : 'fa-credit-card'" aria-hidden="true"></i>
            {{ $t('user.checkout.pay_again') }}
        </button>
        <p v-if="error" class="text-danger small mt-2 mb-0" role="alert">{{ error }}</p>
    </div>
</template>

<script>
export default {
    props: {
        order_id: { type: [Number, String], required: true },
    },
    data() {
        return { paying: false, error: '' }
    },
    methods: {
        pay() {
            this.paying = true
            this.error = ''
            axios.post('payment/shop/initiate/' + this.order_id, { lang: this.$i18n.locale === 'ka' ? 'ka' : 'en' })
                .then(res => { window.location.href = res.data.payment_url })
                .catch(error => {
                    const key = { out_of_stock: 'pay_again_out_of_stock', cancelled: 'pay_again_cancelled', already_paid: 'pay_again_paid', sale_code_used: 'pay_again_code_used' }[error.response?.data?.code]
                    this.error = this.$t('user.checkout.' + (key || 'pay_again_error'))
                    this.paying = false
                })
        },
    },
}
</script>
