<template>
    <!-- Donation details of the buyer's own order (orders with donation products).
         docs/FUNCTIONS_DOCS/shop/donation_products.md -->
    <div v-if="has_donation" class="cg-don">
        <div class="cg-don__head">
            <i class="fa fa-heart cg-don__icon" aria-hidden="true"></i>
            <div class="flex-grow-1">
                <strong>{{ $t('user.donation_info.card_title') }}</strong>
                <div v-if="!info" class="small text-muted">{{ $t('user.donation_info.card_empty') }}</div>
                <div v-else class="small text-muted">
                    {{ info.is_anonymous ? $t('user.donation_info.anonymous') : (info.display_name || $t('user.donation_info.no_name')) }}
                    <template v-if="info.dedication"> · {{ info.dedication }}</template>
                </div>
            </div>
            <button type="button" class="btn btn-sm btn-outline-primary" @click="open">
                {{ info ? $t('user.donation_info.edit_btn') : $t('user.donation_info.add_btn') }}
            </button>
        </div>

        <StackModal v-model="is_open" :title="$t('user.donation_info.modal_title')" size="md" @close="is_open = false">
            <p class="mb-3">{{ $t('user.donation_info.intro') }}</p>

            <div class="form-check form-switch mb-3">
                <input id="cg_don_anon" v-model="form.is_anonymous" class="form-check-input" type="checkbox" role="switch">
                <label for="cg_don_anon" class="form-check-label">{{ $t('user.donation_info.anonymous_label') }}</label>
            </div>

            <div v-if="!form.is_anonymous" class="mb-3">
                <label for="cg_don_name" class="form-label small fw-semibold">{{ $t('user.donation_info.display_name_label') }}</label>
                <input id="cg_don_name" v-model.trim="form.display_name" type="text" maxlength="100" class="form-control" :class="{ 'is-invalid': errors.display_name }" :placeholder="$t('user.donation_info.display_name_placeholder')">
                <div class="form-text">{{ $t('user.donation_info.display_name_hint') }}</div>
                <div v-if="errors.display_name" class="invalid-feedback">{{ errors.display_name }}</div>
            </div>

            <div class="mb-3">
                <label for="cg_don_ded" class="form-label small fw-semibold">{{ $t('user.donation_info.dedication_label') }}</label>
                <input id="cg_don_ded" v-model.trim="form.dedication" type="text" maxlength="255" class="form-control" :class="{ 'is-invalid': errors.dedication }" :placeholder="$t('user.donation_info.dedication_placeholder')">
                <div v-if="errors.dedication" class="invalid-feedback">{{ errors.dedication }}</div>
            </div>

            <div class="mb-3">
                <label for="cg_don_msg" class="form-label small fw-semibold">{{ $t('user.donation_info.message_label') }}</label>
                <textarea id="cg_don_msg" v-model.trim="form.message" rows="3" maxlength="1000" class="form-control" :class="{ 'is-invalid': errors.message }" :placeholder="$t('user.donation_info.message_placeholder')"></textarea>
                <div v-if="errors.message" class="invalid-feedback">{{ errors.message }}</div>
            </div>

            <div class="form-check mb-1">
                <input id="cg_don_receipt" v-model="form.wants_receipt" class="form-check-input" type="checkbox">
                <label for="cg_don_receipt" class="form-check-label">{{ $t('user.donation_info.receipt_label') }}</label>
            </div>

            <div v-if="error" class="alert alert-danger py-2 mt-3 mb-0">{{ error }}</div>

            <template #footer>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light me-auto" @click="is_open = false">{{ info ? $t('common.cancel') : $t('user.donation_info.skip_btn') }}</button>
                    <button type="button" class="btn btn-primary" :disabled="saving" @click="save">
                        <span v-if="saving" class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                        <i v-else class="fa fa-check" aria-hidden="true"></i>
                        {{ $t('common.save') }}
                    </button>
                </div>
            </template>
        </StackModal>
    </div>
</template>

<script>
import StackModal from '../../../../../global_components/modals/StackModal.vue'

const EMPTY = { display_name: '', is_anonymous: false, dedication: '', message: '', wants_receipt: false }

export default {
    name: 'DonationInfoCard',
    components: { StackModal },
    props: {
        order_id: { type: [Number, String], required: true },
        // right after checkout: open the form once if nothing was filled yet
        auto_open: { type: Boolean, default: false },
    },
    emits: ['saved'],
    data() {
        return {
            has_donation: false,
            info: null,
            is_open: false,
            form: { ...EMPTY },
            errors: {},
            error: '',
            saving: false,
        }
    },
    watch: {
        order_id() { this.load() },
    },
    mounted() {
        this.load()
    },
    methods: {
        load() {
            if (!this.order_id) return
            axios.get('get_order/my_donation_info/' + this.order_id)
                .then(r => {
                    this.has_donation = !!r.data.has_donation
                    this.info = r.data.info || null
                    const key = 'cg_donation_asked_' + this.order_id
                    let asked = false
                    try { asked = sessionStorage.getItem(key) === '1' } catch (e) {}
                    if (this.auto_open && this.has_donation && !this.info && !asked) {
                        try { sessionStorage.setItem(key, '1') } catch (e) {}
                        this.open()
                    }
                })
                .catch(() => { this.has_donation = false })
        },
        open() {
            this.form = { ...EMPTY, ...(this.info || {}) }
            this.form.display_name = this.form.display_name || ''
            this.form.dedication = this.form.dedication || ''
            this.form.message = this.form.message || ''
            this.errors = {}
            this.error = ''
            this.is_open = true
        },
        save() {
            if (this.saving) return
            this.saving = true
            this.errors = {}
            this.error = ''
            const body = {
                is_anonymous: !!this.form.is_anonymous,
                display_name: this.form.is_anonymous ? null : (this.form.display_name || null),
                dedication: this.form.dedication || null,
                message: this.form.message || null,
                wants_receipt: !!this.form.wants_receipt,
            }
            axios.post('set_order/donation_info/' + this.order_id, body)
                .then(r => {
                    this.info = r.data.info
                    this.is_open = false
                    this.$bus.$emit('toast', { type: 'success', message: this.$t('user.donation_info.saved') })
                    this.$emit('saved', this.info)
                })
                .catch(e => {
                    const data = (e.response && e.response.data) || {}
                    if (data.errors) {
                        const errs = {}
                        Object.keys(data.errors).forEach(k => { errs[k] = [].concat(data.errors[k])[0] })
                        this.errors = errs
                    } else {
                        this.error = data.message || data.error || this.$t('user.donation_info.save_error')
                    }
                })
                .finally(() => { this.saving = false })
        },
    },
}
</script>

<style scoped>
.cg-don {
    border: 1px solid var(--bs-border-color);
    border-left: 4px solid var(--cg-accent);
    border-radius: var(--bs-border-radius);
    padding: .75rem 1rem;
    background: var(--bs-body-bg);
}
.cg-don__head {
    display: flex;
    align-items: center;
    gap: .75rem;
}
.cg-don__icon {
    color: var(--bs-danger);
    font-size: 1.2rem;
}
</style>
