<template>
    <!-- "Complete your profile" (every subdomain) — docs/FUNCTIONS_DOCS/user/profile_completion.md
         required: Google / Facebook sign-up with missing data → can't be closed until saved
         checkout: opened by `profile-incomplete` (an order needs this data) → can be closed -->
    <Teleport to="body">
        <div v-if="is_open" class="cg-pc-overlay" role="dialog" aria-modal="true" :aria-label="$t('global.profile_complete.title')" @click.self="close">
            <form class="cg-pc" novalidate @submit.prevent="save">
                <header class="cg-pc__head">
                    <i class="fa fa-id-card-o cg-pc__icon" aria-hidden="true"></i>
                    <h2 class="cg-pc__title">{{ $t('global.profile_complete.title') }}</h2>
                    <button v-if="!required" type="button" class="cg-pc__close" :aria-label="$t('common.close')" @click="close">
                        <i class="fa fa-times" aria-hidden="true"></i>
                    </button>
                </header>

                <div class="cg-pc__body">
                    <p class="mb-3">{{ reason === 'checkout' ? $t('global.profile_complete.text_checkout') : $t('global.profile_complete.text') }}</p>

                    <div class="row g-3">
                        <div v-for="f in fields" :key="f" :class="f === 'name' || f === 'surname' || f === 'country' || f === 'city' ? 'col-sm-6' : 'col-12'">
                            <label :for="'cg_pc_' + f" class="form-label small fw-semibold">{{ $t('global.profile_complete.fields.' + f) }} *</label>
                            <input
                                :id="'cg_pc_' + f"
                                v-model.trim="form[f]"
                                :type="input_type(f)"
                                :autocomplete="autocomplete(f)"
                                :max="f === 'birthday' ? today : null"
                                :maxlength="f === 'name' ? 25 : (f === 'surname' ? 55 : 255)"
                                class="form-control"
                                :class="{ 'is-invalid': errors[f] }"
                                :placeholder="$t('global.profile_complete.placeholders.' + f)"
                            >
                            <div v-if="errors[f]" class="invalid-feedback">{{ errors[f] }}</div>
                        </div>
                    </div>

                    <p class="small text-muted mt-3 mb-0">
                        <i class="fa fa-lock" aria-hidden="true"></i> {{ $t('global.profile_complete.privacy') }}
                    </p>
                    <div v-if="error" class="alert alert-danger py-2 mt-3 mb-0">{{ error }}</div>
                </div>

                <footer class="cg-pc__foot">
                    <button v-if="required" type="button" class="btn btn-link btn-sm text-muted me-auto px-0" @click="logout">
                        {{ $t('global.profile_complete.logout') }}
                    </button>
                    <button v-else type="button" class="btn btn-light me-auto" @click="close">{{ $t('common.cancel') }}</button>
                    <button type="submit" class="btn btn-primary" :disabled="saving">
                        <span v-if="saving" class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                        <i v-else class="fa fa-check" aria-hidden="true"></i>
                        {{ $t('global.profile_complete.save') }}
                    </button>
                </footer>
            </form>
        </div>
    </Teleport>
</template>

<script>
import { get_auth_user, forget_auth_user } from '../../services/authUser.js'

// Pages that must stay usable while the profile is incomplete: the social sign-up's
// password step, legal pages, account deletion, e-mail verification
const SKIP_PATHS = /\/(create_password|login\/[^/]+\/callback|privacy_policy|terms_of_use|donation_terms|delete-account|verify_email|verify)(\/|$)/

const ORDER = ['name', 'surname', 'birthday', 'phone_number', 'country', 'city']

export default {
    name: 'ProfileCompleteNotice',
    data() {
        return {
            is_open: false,
            required: false,     // the account is blocked by the form (no close)
            reason: 'required',  // 'required' | 'checkout'
            missing: [],
            form: {},
            errors: {},
            error: '',
            saving: false,
            checked_token: null,
            unsubs: [],
        }
    },
    computed: {
        fields() {
            return ORDER.filter(f => this.missing.includes(f))
        },
        today() {
            return new Date().toISOString().slice(0, 10)
        },
    },
    watch: {
        '$route.fullPath'() { this.check() },
    },
    mounted() {
        this.unsubs = [
            this.$bus.$on('logged-in', () => this.check(true)),
            this.$bus.$on('permissions-loaded', () => this.check(true)),
            this.$bus.$on('logged-out', () => { this.is_open = false; this.checked_token = '' }),
            // checkout: { missing: [...] } from the quote's profile_incomplete issue
            this.$bus.$on('profile-incomplete', (payload) => this.open_for_checkout(payload)),
        ]
        this.check()
    },
    beforeUnmount() {
        this.unsubs.forEach(off => off && off())
    },
    methods: {
        skipped() {
            return SKIP_PATHS.test(window.location.pathname)
        },
        check(force = false) {
            const token = localStorage.getItem('auth_token') || ''
            if (!token) { this.is_open = false; this.checked_token = ''; return }
            if (this.is_open && this.reason === 'checkout') return
            if (!force && token === this.checked_token) {
                // same user, new page: a skipped page hides the form, the next page shows it again
                if (this.required) this.is_open = !this.skipped()
                return
            }
            this.checked_token = token

            get_auth_user({ force })
                .then(response => {
                    const user = response.data || {}
                    // under 13 the age alert replaces everything (AgeRestrictionNoticeComponent)
                    this.required = !!user.id && !!user.profile_required && !user.is_underage
                    if (this.required) {
                        this.set_missing(user.profile_missing || [], user)
                        this.reason = 'required'
                        this.is_open = !this.skipped()
                    } else if (this.reason !== 'checkout') {
                        this.is_open = false
                    }
                })
                .catch(() => {})
        },
        open_for_checkout(payload = {}) {
            get_auth_user({ force: true }).then(response => {
                const user = response.data || {}
                const missing = (payload.missing && payload.missing.length) ? payload.missing : (user.profile_missing || [])
                if (!missing.length || user.is_underage) return
                this.set_missing(missing, user)
                this.reason = 'checkout'
                this.is_open = true
            }).catch(() => {})
        },
        set_missing(missing, user) {
            this.missing = missing
            const form = {}
            ORDER.forEach(f => { form[f] = (user && user[f]) || '' })
            this.form = form
            this.errors = {}
            this.error = ''
        },
        input_type(f) {
            return { birthday: 'date', phone_number: 'tel' }[f] || 'text'
        },
        autocomplete(f) {
            return { name: 'given-name', surname: 'family-name', birthday: 'bday', phone_number: 'tel', country: 'country-name', city: 'address-level2' }[f]
        },
        validate() {
            const e = {}
            this.fields.forEach(f => {
                if (!String(this.form[f] || '').trim()) e[f] = this.$t('global.profile_complete.required')
            })
            if (this.form.phone_number && this.fields.includes('phone_number') && !/^\+?[0-9 ()\-.]{6,30}$/.test(this.form.phone_number)) {
                e.phone_number = this.$t('global.profile_complete.phone_invalid')
            }
            this.errors = e
            return !Object.keys(e).length
        },
        save() {
            if (this.saving || !this.validate()) return
            this.saving = true
            this.error = ''
            const body = {}
            this.fields.forEach(f => { body[f] = this.form[f] })

            axios.post('get_options/complete_profile', body)
                .then(response => {
                    forget_auth_user()
                    const left = response.data.profile_missing || []
                    if (left.length) { this.missing = left; return }
                    this.is_open = false
                    this.required = false
                    this.$bus.$emit('profile-completed')
                    this.$bus.$emit('toast', { type: 'success', message: this.$t('global.profile_complete.saved') })
                    // the birthday may have made the account underage → the age notice takes over
                    if (response.data.is_underage) this.$bus.$emit('logged-in')
                })
                .catch(error => {
                    const data = (error.response && error.response.data) || {}
                    if (data.errors) {
                        const e = {}
                        Object.keys(data.errors).forEach(k => { e[k] = [].concat(data.errors[k])[0] })
                        this.errors = e
                    } else {
                        this.error = data.message || this.$t('global.profile_complete.save_error')
                    }
                })
                .finally(() => { this.saving = false })
        },
        close() {
            if (this.required) return
            this.is_open = false
            this.reason = 'required'
        },
        logout() {
            axios.post('logout')
                .finally(() => {
                    forget_auth_user()
                    localStorage.removeItem('x_xsrf_token')
                    localStorage.removeItem('user_permissions')
                    localStorage.removeItem('auth_token')
                    if (this.$ability) this.$ability.update([])
                    this.is_open = false
                    this.required = false
                    this.$bus.$emit('logged-out')
                    window.location.reload()
                })
        },
    },
}
</script>

<style scoped>
.cg-pc-overlay {
    position: fixed;
    inset: 0;
    z-index: 2000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
    background: rgba(21, 33, 43, .6);
    overflow-y: auto;
}
.cg-pc {
    width: 100%;
    max-width: 560px;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
    border-radius: var(--bs-border-radius-lg);
    box-shadow: 0 1rem 3rem rgba(0, 0, 0, .25);
    border-top: 4px solid var(--cg-accent);
    margin: auto;
}
.cg-pc__head {
    display: flex;
    align-items: center;
    gap: .6rem;
    padding: 1rem 1.25rem .25rem;
}
.cg-pc__icon {
    font-size: 1.4rem;
    color: var(--cg-accent);
}
.cg-pc__title {
    font-size: 1.25rem;
    margin: 0;
    flex: 1;
}
.cg-pc__close {
    border: 0;
    background: none;
    font-size: 1.1rem;
    color: var(--bs-secondary-color);
}
.cg-pc__body {
    padding: .75rem 1.25rem 1rem;
}
.cg-pc__foot {
    display: flex;
    align-items: center;
    gap: .5rem;
    padding: .75rem 1.25rem 1rem;
    border-top: 1px solid var(--bs-border-color);
}
</style>
