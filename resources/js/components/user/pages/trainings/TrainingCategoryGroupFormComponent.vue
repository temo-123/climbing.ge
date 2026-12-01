<template>
    <div class="tabs">
        <div class="row" v-show="is_loading">
            <div class="col-md-4">
                <img loading="eager" decoding="async" :src="'/images/site_img/loading.gif'" alt="loading">
            </div>
        </div>

        <div v-show="!is_loading">
            <div class="d-flex gap-2 mb-3">
                <button type="button" class="btn btn-primary" @click="$router.push({ name: 'trainingCategoriesList' })">{{ $t('common.back') }}</button>
                <button type="button" class="btn btn-primary" :disabled="saving" @click="save()">{{ $t('common.save') }}</button>
            </div>

            <div class="alert alert-danger" v-if="Object.keys(errors).length">
                <ul class="mb-0"><li v-for="(msgs, field) in errors" :key="field">{{ msgs[0] }}</li></ul>
            </div>

            <div class="row">
                <div class="form-group col-md-4">
                    <label>{{ $t('admin.training_category.slug') }} *</label>
                    <input class="form-control" v-model.trim="form.slug" maxlength="64" placeholder="pro">
                    <small class="text-muted">{{ $t('admin.training_category.slug_hint') }}</small>
                </div>
                <div class="form-group col-md-2">
                    <label>{{ $t('admin.training_category.tier') }} *</label>
                    <input type="number" min="1" class="form-control" v-model.number="form.tier">
                </div>
                <div class="form-group col-md-3">
                    <label>{{ $t('admin.training_category.sort_order') }}</label>
                    <input type="number" class="form-control" v-model.number="form.sort_order">
                </div>
                <div class="form-group col-md-3">
                    <label>{{ $t('admin.common.publish') }}</label>
                    <select class="form-control" v-model="form.is_published">
                        <option :value="false">{{ $t('admin.common.not_public') }}</option>
                        <option :value="true">{{ $t('admin.common.public') }}</option>
                    </select>
                </div>
            </div>

            <div class="form-check mb-3">
                <input type="checkbox" class="form-check-input" id="incl" v-model="form.includes_lower_tiers">
                <label class="form-check-label" for="incl">{{ $t('admin.training_category.includes_lower_tiers') }}</label>
            </div>

            <div class="row">
                <div class="col-md-6" v-for="lang in ['us', 'ka']" :key="lang">
                    <h6>{{ lang === 'us' ? $t('admin.training_category.english') : $t('common.georgian_text') }}</h6>
                    <div class="form-group">
                        <label>{{ $t('common.name') }}{{ lang === 'us' ? ' *' : '' }}</label>
                        <input class="form-control" v-model="form[lang + '_name']" maxlength="255">
                    </div>
                    <div class="form-group">
                        <label>{{ $t('admin.training_category.description') }}</label>
                        <textarea class="form-control" rows="3" v-model="form[lang + '_description']"></textarea>
                    </div>
                    <div class="form-group">
                        <label>{{ $t('admin.training_category.features') }}</label>
                        <textarea class="form-control" rows="4" v-model="features[lang]"></textarea>
                        <small class="text-muted">{{ $t('admin.training_category.features_hint') }}</small>
                    </div>
                </div>
            </div>

            <h6 class="mt-2">{{ $t('admin.training_category.prices') }}</h6>
            <p class="text-muted small">{{ $t('admin.training_category.prices_hint') }}</p>
            <div class="row">
                <div class="form-group col-md-2">
                    <label>{{ $t('admin.training_category.currency') }}</label>
                    <input class="form-control" v-model.trim="form.currency" maxlength="3">
                </div>
                <div class="form-group col-md-2" v-for="p in periods" :key="p">
                    <label>{{ $t('admin.training_category.period_' + p) }}</label>
                    <input type="number" min="0" step="0.01" class="form-control" v-model="form['price_' + p]">
                </div>
                <div class="form-group col-md-2">
                    <label>{{ $t('admin.training_category.trial_days') }}</label>
                    <input type="number" min="0" max="255" class="form-control" v-model.number="form.trial_days">
                </div>
            </div>

            <h6 class="mt-2">{{ $t('admin.training_category.store_skus') }}</h6>
            <p class="text-muted small">{{ $t('admin.training_category.store_skus_hint') }}</p>
            <div class="row">
                <div class="form-group col-md-3" v-for="p in periods" :key="'sku' + p">
                    <label>{{ $t('admin.training_category.period_' + p) }}</label>
                    <input class="form-control" v-model.trim="form.store_product_ids[p]" :placeholder="(form.slug || 'pro') + '_' + p">
                </div>
            </div>

            <div class="row">
                <div class="form-group col-md-3">
                    <label>{{ $t('admin.training_category.color') }}</label>
                    <div class="d-flex gap-2">
                        <input type="color" class="form-control form-control-color" v-model="color_picker">
                        <input class="form-control" v-model.trim="form.color" placeholder="#D99A12" maxlength="7">
                    </div>
                    <small class="text-muted">{{ $t('admin.training_category.color_hint') }}</small>
                </div>
                <div class="form-group col-md-3">
                    <label>{{ $t('admin.training_category.icon') }}</label>
                    <input class="form-control" v-model.trim="form.icon" placeholder="crown" maxlength="64">
                    <small class="text-muted">{{ $t('admin.training_category.icon_hint') }}</small>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
const PERIODS = ['month', 'quarter', 'year', 'lifetime']

const EMPTY = () => ({
    slug: '', tier: 1, sort_order: 0, is_published: false, includes_lower_tiers: true,
    us_name: '', ka_name: '', us_description: '', ka_description: '',
    currency: 'GEL', price_month: '', price_quarter: '', price_year: '', price_lifetime: '',
    trial_days: 0, color: '', icon: '',
    store_product_ids: { month: '', quarter: '', year: '', lifetime: '' },
})

// Add / edit one paid training category (route param id = edit).
export default {
    name: 'TrainingCategoryGroupFormComponent',
    data() {
        return {
            is_back_action_query: true,
            periods: PERIODS,
            form: EMPTY(),
            features: { us: '', ka: '' },
            errors: {},
            is_loading: false,
            saving: false,
        }
    },
    computed: {
        editing() { return !!this.$route.params.id },
        color_picker: {
            get() { return /^#[0-9A-Fa-f]{6}$/.test(this.form.color) ? this.form.color : '#000000' },
            set(v) { this.form.color = v },
        },
    },
    beforeRouteLeave(to, from, next) {
        // Same as the article forms: ask before leaving with unsaved changes
        // (form back button and browser back both pass through here).
        if (this.is_back_action_query && !window.confirm(this.$t('common.confirm_leave_unsaved'))) {
            next(false);
            return;
        }
        next();
    },
    mounted() {
        document.querySelector('body').style.marginLeft = '0'
        const nav = document.querySelector('.admin_page_header_navbar')
        if (nav) nav.style.marginLeft = '0'
        if (this.editing) this.load()
    },
    methods: {
        load() {
            this.is_loading = true
            axios.get('/set_training_category/get_category_group/' + this.$route.params.id)
                .then(({ data }) => {
                    const f = EMPTY()
                    Object.keys(f).forEach(k => { if (k !== 'store_product_ids' && data[k] !== undefined && data[k] !== null) f[k] = data[k] })
                    PERIODS.forEach(p => { f.store_product_ids[p] = (data.store_product_ids || {})[p] || '' })
                    this.form = f
                    this.features = { us: (data.us_features || []).join('\n'), ka: (data.ka_features || []).join('\n') }
                })
                .catch(error => console.log(error))
                .finally(() => { this.is_loading = false })
        },
        payload() {
            const nul = v => (v === '' || v === undefined ? null : v)
            const out = { ...this.form }
            PERIODS.forEach(p => { out['price_' + p] = nul(out['price_' + p]) })
            out.color = nul(out.color)
            out.icon = nul(out.icon)
            out.us_features = this.features.us.split('\n').map(s => s.trim()).filter(Boolean)
            out.ka_features = this.features.ka.split('\n').map(s => s.trim()).filter(Boolean)
            return out
        },
        save() {
            this.saving = true
            this.errors = {}
            const req = this.editing
                ? axios.post('/set_training_category/update_category_group/' + this.$route.params.id, this.payload())
                : axios.post('/set_training_category/create_category_group', this.payload())
            req.then(() => {
                    this.is_back_action_query = false
                    this.$router.push({ name: 'trainingCategoriesList' })
                })
                .catch(error => {
                    if (error.response && error.response.status === 422) this.errors = error.response.data.errors || {}
                    else this.errors = { server: [this.$t('common.server_error_try_again')] }
                    window.scrollTo({ top: 0, behavior: 'smooth' })
                })
                .finally(() => { this.saving = false })
        },
    },
}
</script>

<style scoped>
.form-control-color { width: 3rem; padding: .2rem; }
</style>
