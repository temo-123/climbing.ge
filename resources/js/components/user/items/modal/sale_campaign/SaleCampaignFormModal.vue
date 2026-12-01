<template>
    <StackModal
        :show="show"
        size="xl"
        :title="data.id ? $t('admin.sale_campaign.edit_title') : $t('admin.sale_campaign.add_title')"
        :saveButton="{ visible: true, title: saving ? $t('admin.sale_campaign.saving') : $t('common.save'), btnClass: { 'btn btn-primary': true } }"
        :cancelButton="{ visible: true, title: $t('common.close'), btnClass: { 'btn btn-secondary': true } }"
        @save="$refs.form.requestSubmit()"
        @close="close"
    >
        <div v-if="loading" class="text-center py-5 text-muted">
            <span class="spinner-border spinner-border-sm" aria-hidden="true"></span> {{ $t('common.loading') }}
        </div>

        <form v-else ref="form" class="scf" @submit.prevent="save">
            <div v-if="errors.length" class="alert alert-danger py-2" role="alert">
                <div v-for="(e, i) in errors" :key="i">{{ e }}</div>
            </div>

            <!-- 1. name + banner -->
            <section class="scf__section">
                <h3 class="scf__h"><span class="scf__step">1</span>{{ $t('admin.sale_campaign.s_name') }}</h3>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="scf-us">{{ $t('admin.sale_campaign.f_title') }} (EN)</label>
                        <input id="scf-us" v-model.trim="data.us_title" class="form-control" maxlength="255" required :placeholder="$t('admin.sale_campaign.title_ph')">
                        <label class="form-label mt-2" for="scf-usd">{{ $t('admin.sale_campaign.f_description') }} (EN)</label>
                        <textarea id="scf-usd" v-model="data.us_description" class="form-control" rows="2" maxlength="1000" :placeholder="$t('admin.sale_campaign.description_ph')"></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="scf-ka">{{ $t('admin.sale_campaign.f_title') }} (KA)</label>
                        <input id="scf-ka" v-model.trim="data.ka_title" class="form-control" maxlength="255">
                        <label class="form-label mt-2" for="scf-kad">{{ $t('admin.sale_campaign.f_description') }} (KA)</label>
                        <textarea id="scf-kad" v-model="data.ka_description" class="form-control" rows="2" maxlength="1000"></textarea>
                    </div>
                </div>
                <div class="scf__colors mt-2">
                    <span class="form-label mb-0 me-2">{{ $t('admin.sale_campaign.f_color') }}</span>
                    <button
                        v-for="c in colors" :key="c || 'accent'" type="button" class="scf__swatch"
                        :class="{ 'is-on': (data.color || null) === c }"
                        :style="{ background: c || 'var(--cg-accent)' }"
                        :title="c || $t('admin.sale_campaign.color_accent')" :aria-label="c || $t('admin.sale_campaign.color_accent')"
                        @click="data.color = c"
                    ></button>
                    <input v-model="data.color" type="color" class="form-control form-control-color scf__picker" :aria-label="$t('admin.sale_campaign.f_color')">
                </div>
                <!-- live banner preview -->
                <div class="scf__banner mt-3" :style="{ '--sale-c': data.color || 'var(--cg-accent)' }" aria-hidden="true">
                    <span class="scf__banner-pct" v-if="max_pct">−{{ max_pct }}%</span>
                    <div>
                        <strong>{{ data.us_title || $t('admin.sale_campaign.title_ph') }}</strong>
                        <div class="small">{{ data.us_description || $t('admin.sale_campaign.banner_preview') }}</div>
                    </div>
                </div>
            </section>

            <!-- 2. dates -->
            <section class="scf__section">
                <h3 class="scf__h"><span class="scf__step">2</span>{{ $t('admin.sale_campaign.s_dates') }}</h3>
                <div class="row g-3 align-items-end">
                    <div class="col-sm-4">
                        <label class="form-label" for="scf-start">{{ $t('admin.sale_campaign.f_start') }}</label>
                        <input id="scf-start" v-model="start_local" type="datetime-local" class="form-control" required>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label" for="scf-end">{{ $t('admin.sale_campaign.f_end') }}</label>
                        <input id="scf-end" v-model="end_local" type="datetime-local" class="form-control" required :min="start_local">
                    </div>
                    <div class="col-sm-4">
                        <div class="scf__duration" v-if="duration_days !== null">
                            <i class="fa fa-calendar" aria-hidden="true"></i>
                            <span v-if="duration_days > 0">{{ $t('admin.sale_campaign.duration_days', { count: duration_days }, duration_days) }}</span>
                            <span v-else class="text-danger">{{ $t('admin.sale_campaign.end_before_start') }}</span>
                        </div>
                    </div>
                </div>
                <div class="scf__quick mt-2">
                    <span class="small text-muted me-1">{{ $t('admin.sale_campaign.quick_length') }}</span>
                    <button v-for="d in [3, 7, 14, 30]" :key="d" type="button" class="btn btn-outline-secondary btn-sm" @click="set_length(d)">{{ $t('admin.sale_campaign.days_n', { count: d }, d) }}</button>
                </div>
            </section>

            <!-- 3. groups -->
            <section class="scf__section">
                <h3 class="scf__h"><span class="scf__step">3</span>{{ $t('admin.sale_campaign.s_groups') }}</h3>
                <p class="scf__hint">
                    <i class="fa fa-info-circle" aria-hidden="true"></i>
                    {{ $t('admin.sale_campaign.groups_hint') }}
                </p>

                <div v-for="(g, i) in data.groups" :key="g._key" class="scf__group">
                    <div class="scf__group-head">
                        <div class="scf__pct">
                            <label class="visually-hidden" :for="'scf-pct-' + g._key">{{ $t('admin.sale_campaign.f_discount') }}</label>
                            <input :id="'scf-pct-' + g._key" v-model.number="g.discount" type="number" min="0" max="100" step="1" class="form-control" required>
                            <span>%</span>
                        </div>
                        <div class="scf__pct-chips">
                            <button v-for="p in [10, 15, 20, 30, 50]" :key="p" type="button" class="btn btn-sm" :class="g.discount === p ? 'btn-primary' : 'btn-outline-secondary'" @click="g.discount = p">{{ p }}%</button>
                            <button type="button" class="btn btn-sm" :class="g.discount === 0 ? 'btn-dark' : 'btn-outline-secondary'" :title="$t('admin.sale_campaign.exclude_hint')" @click="g.discount = 0">{{ $t('admin.sale_campaign.exclude') }}</button>
                        </div>
                        <input v-model.trim="g.name" class="form-control form-control-sm scf__gname" maxlength="120" :placeholder="$t('admin.sale_campaign.group_name_ph')" :aria-label="$t('admin.sale_campaign.group_name_ph')">
                        <button type="button" class="btn btn-sm btn-outline-danger" :disabled="data.groups.length === 1" :title="$t('common.delete')" :aria-label="$t('common.delete')" @click="data.groups.splice(i, 1)">
                            <i class="fa fa-trash" aria-hidden="true"></i>
                        </button>
                    </div>

                    <div class="scf__types" role="radiogroup" :aria-label="$t('admin.sale_campaign.f_target')">
                        <button
                            v-for="t in targets" :key="t.key" type="button" role="radio"
                            class="scf__type" :class="{ 'is-on': g.target_type === t.key }" :aria-checked="g.target_type === t.key"
                            @click="set_type(g, t.key)"
                        >
                            <i class="fa" :class="t.icon" aria-hidden="true"></i>
                            {{ $t('admin.sale_campaign.t_' + t.key) }}
                        </button>
                    </div>

                    <sale-group-target-picker
                        v-model="g.target_ids"
                        :type="g.target_type"
                        :picker="picker"
                    />
                    <div v-if="g.discount === 0" class="scf__exclude-note">
                        <i class="fa fa-ban" aria-hidden="true"></i> {{ $t('admin.sale_campaign.exclude_note') }}
                    </div>
                </div>

                <button type="button" class="btn btn-outline-primary btn-sm" @click="add_group()">
                    <i class="fa fa-plus" aria-hidden="true"></i> {{ $t('admin.sale_campaign.add_group') }}
                </button>
            </section>

            <!-- 4. preview -->
            <section class="scf__section">
                <h3 class="scf__h"><span class="scf__step">4</span>{{ $t('admin.sale_campaign.s_preview') }}
                    <span v-if="preview_loading" class="spinner-border spinner-border-sm ms-2" aria-hidden="true"></span>
                </h3>
                <div class="scf__tiles">
                    <div class="scf__tile"><b>{{ preview.summary.products }}</b><span>{{ $t('admin.sale_campaign.pv_products') }}</span></div>
                    <div class="scf__tile"><b>{{ preview.summary.variants }}</b><span>{{ $t('admin.sale_campaign.pv_variants') }}</span></div>
                    <div class="scf__tile"><b>{{ preview.summary.own_bigger }}</b><span>{{ $t('admin.sale_campaign.pv_own_bigger') }}</span></div>
                    <div class="scf__tile"><b>{{ preview.summary.excluded }}</b><span>{{ $t('admin.sale_campaign.pv_excluded') }}</span></div>
                </div>
                <button v-if="preview.rows.length" type="button" class="btn btn-link btn-sm px-0" @click="show_rows = !show_rows" :aria-expanded="show_rows">
                    {{ show_rows ? $t('admin.sale_campaign.pv_hide') : $t('admin.sale_campaign.pv_show') }}
                </button>
                <div v-if="show_rows" class="table-responsive scf__pv">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>{{ $t('admin.sale_campaign.pv_product') }}</th>
                                <th>{{ $t('admin.sale_campaign.pv_variant') }}</th>
                                <th class="text-end">{{ $t('admin.sale_campaign.pv_price') }}</th>
                                <th class="text-end">{{ $t('admin.sale_campaign.pv_discount') }}</th>
                                <th class="text-end">{{ $t('admin.sale_campaign.pv_new_price') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="r in preview.rows" :key="r.id">
                                <tr v-for="(v, vi) in r.variants" :key="v.id" :class="{ 'text-muted': v.campaign === 0 }">
                                    <td v-if="vi === 0" :rowspan="r.variants.length" class="fw-semibold">{{ r.title }}</td>
                                    <td>{{ v.name || '#' + v.id }} <small v-if="v.group" class="text-muted">· {{ v.group }}</small></td>
                                    <td class="text-end">{{ v.price }} {{ v.currency }}</td>
                                    <td class="text-end">
                                        <span v-if="v.campaign === 0">{{ $t('admin.sale_campaign.excluded') }}</span>
                                        <span v-else-if="v.own >= v.campaign" :title="$t('admin.sale_campaign.own_kept')">−{{ v.own }}% <i class="fa fa-tag" aria-hidden="true"></i></span>
                                        <span v-else>−{{ v.campaign }}%<small v-if="v.own > 0" class="text-muted"> ({{ $t('admin.sale_campaign.was') }} −{{ v.own }}%)</small></span>
                                    </td>
                                    <td class="text-end fw-semibold">{{ v.new_price }} {{ v.currency }}</td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- 5. publish + notify -->
            <section class="scf__section">
                <h3 class="scf__h"><span class="scf__step">5</span>{{ $t('admin.sale_campaign.s_publish') }}</h3>
                <div class="form-check form-switch">
                    <input id="scf-pub" v-model="data.published" class="form-check-input" type="checkbox" role="switch">
                    <label class="form-check-label" for="scf-pub">{{ $t('admin.sale_campaign.f_published') }}</label>
                    <div class="form-text">{{ $t('admin.sale_campaign.published_hint') }}</div>
                </div>
                <div class="form-check form-switch mt-2">
                    <input id="scf-banner" v-model="data.show_banner" class="form-check-input" type="checkbox" role="switch">
                    <label class="form-check-label" for="scf-banner">{{ $t('admin.sale_campaign.f_show_banner') }}</label>
                    <div class="form-text">{{ $t('admin.sale_campaign.show_banner_hint') }}</div>
                </div>
                <div class="form-check form-switch mt-2">
                    <input id="scf-notify" v-model="data.notify_subscribers" class="form-check-input" type="checkbox" role="switch" :disabled="!!data.announced_at">
                    <label class="form-check-label" for="scf-notify">{{ $t('admin.sale_campaign.f_notify', { days: picker.announce_days || 7 }) }}</label>
                    <div class="form-text" v-if="data.announced_at">
                        <i class="fa fa-check text-success" aria-hidden="true"></i>
                        {{ $t('admin.sale_campaign.announced_at', { date: fmt_date(data.announced_at), count: data.announced_count || 0 }) }}
                    </div>
                    <div class="form-text" v-else>{{ notify_hint }}</div>
                </div>

                <div v-if="data.id" class="scf__mail-actions mt-3">
                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="send_test" :disabled="busy">
                        <i class="fa fa-envelope-o" aria-hidden="true"></i> {{ $t('admin.sale_campaign.send_test') }}
                    </button>
                    <button v-if="!data.announced_at" type="button" class="btn btn-outline-primary btn-sm" @click="announce_now" :disabled="busy || !data.published">
                        <i class="fa fa-paper-plane" aria-hidden="true"></i> {{ $t('admin.sale_campaign.announce_now') }}
                    </button>
                </div>
            </section>
        </form>
    </StackModal>
</template>

<script>
    import SaleGroupTargetPicker from './SaleGroupTargetPicker.vue'

    let key_seq = 0
    const new_group = (over = {}) => ({ _key: ++key_seq, name: '', discount: 20, target_type: 'all', target_ids: [], ...over })
    const pad = n => String(n).padStart(2, '0')
    // Date → "YYYY-MM-DDTHH:mm" in the browser's time zone (what <input type=datetime-local> wants)
    const to_local = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`

    const EMPTY = () => ({
        id: null, us_title: '', ka_title: '', us_description: '', ka_description: '', color: null,
        published: true, show_banner: true, notify_subscribers: true, announced_at: null, announced_count: null,
        groups: [new_group()],
    })

    export default {
        components: { SaleGroupTargetPicker },
        emits: ['saved'],
        data() {
            return {
                show: false, loading: false, saving: false, busy: false,
                data: EMPTY(), start_local: '', end_local: '',
                picker: { categories: [], subcategories: [], brands: [], products: [], audience: 0, announce_days: 7 },
                picker_loaded: false,
                preview: { rows: [], summary: { products: 0, variants: 0, own_bigger: 0, excluded: 0 } },
                preview_loading: false, show_rows: false, preview_timer: null,
                errors: [], dirty: false,
                colors: [null, '#d6293e', '#e8590c', '#111827', '#0f766e', '#7c3aed'],
                targets: [
                    { key: 'all', icon: 'fa-globe' },
                    { key: 'category', icon: 'fa-folder-open' },
                    { key: 'subcategory', icon: 'fa-folder' },
                    { key: 'brand', icon: 'fa-certificate' },
                    { key: 'products', icon: 'fa-cube' },
                    { key: 'options', icon: 'fa-th-list' },
                ],
            }
        },
        computed: {
            max_pct() { return Math.max(0, ...this.data.groups.map(g => Number(g.discount) || 0)) },
            duration_days() {
                if (!this.start_local || !this.end_local) return null
                const ms = new Date(this.end_local) - new Date(this.start_local)
                return ms <= 0 ? 0 : Math.max(1, Math.round(ms / 86400000))
            },
            notify_hint() {
                const days = this.picker.announce_days || 7
                if (!this.data.notify_subscribers) return this.$t('admin.sale_campaign.notify_off')
                const start = this.start_local ? new Date(this.start_local) : null
                if (!start || start <= new Date()) return this.$t('admin.sale_campaign.notify_started')
                const send = new Date(start.getTime() - days * 86400000)
                return send <= new Date()
                    ? this.$t('admin.sale_campaign.notify_soon', { count: this.picker.audience })
                    : this.$t('admin.sale_campaign.notify_on_date', { date: this.fmt_date(send), count: this.picker.audience })
            },
            groups_payload() {
                return this.data.groups.map(g => ({
                    name: g.name, discount: Number(g.discount) || 0, target_type: g.target_type,
                    target_ids: g.target_type === 'all' ? [] : g.target_ids,
                }))
            },
        },
        watch: {
            groups_payload: { deep: true, handler() { this.dirty = true; this.schedule_preview() } },
        },
        methods: {
            async open(id = null) {
                this.errors = []
                this.show_rows = false
                this.show = true
                this.loading = true
                try {
                    if (!this.picker_loaded) {
                        const r = await axios.get('/set_product/set_sale_campaign/picker_data')
                        this.picker = r.data
                        this.picker_loaded = true
                    }
                    if (id) {
                        const r = await axios.get('/set_product/set_sale_campaign/get/' + id)
                        const c = r.data
                        this.data = {
                            ...EMPTY(), ...c,
                            groups: (c.groups || []).map(g => new_group({ ...g, target_ids: (g.target_ids || []).map(String) })),
                        }
                        this.start_local = to_local(new Date(c.start_at))
                        this.end_local = to_local(new Date(c.end_at))
                    } else {
                        this.data = EMPTY()
                        const s = new Date(); s.setDate(s.getDate() + 1); s.setHours(0, 0, 0, 0)
                        const e = new Date(s); e.setDate(e.getDate() + 7); e.setHours(23, 59, 0, 0)
                        this.start_local = to_local(s)
                        this.end_local = to_local(e)
                    }
                } catch (err) {
                    this.errors = [this.$t('admin.sale_campaign.load_error')]
                } finally {
                    this.loading = false
                    this.$nextTick(() => { this.dirty = false; this.run_preview() })
                }
            },
            close() {
                if (this.dirty && !confirm(this.$t('admin.live_camera.confirm_close_form_discard'))) return
                this.show = false
            },
            set_type(g, type) {
                if (g.target_type === type) return
                g.target_type = type
                g.target_ids = []
            },
            add_group() {
                // a new group under "all" usually narrows: default to category
                this.data.groups.push(new_group({ target_type: this.data.groups.some(g => g.target_type === 'all') ? 'category' : 'all', discount: this.max_pct || 20 }))
            },
            set_length(days) {
                const s = this.start_local ? new Date(this.start_local) : new Date()
                const e = new Date(s.getTime() + days * 86400000)
                e.setHours(23, 59, 0, 0)
                this.end_local = to_local(e)
            },
            schedule_preview() {
                clearTimeout(this.preview_timer)
                this.preview_timer = setTimeout(this.run_preview, 450)
            },
            run_preview() {
                if (!this.show || this.loading) return
                this.preview_loading = true
                axios.post('/set_product/set_sale_campaign/preview', { groups: this.groups_payload })
                    .then(r => { this.preview = r.data })
                    .catch(() => {})
                    .finally(() => { this.preview_loading = false })
            },
            fmt_date(d) {
                return new Date(d).toLocaleString(this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
            },
            save() {
                if (this.saving) return
                this.errors = []
                if (this.duration_days === 0) { this.errors = [this.$t('admin.sale_campaign.end_before_start')]; return }
                const empty = this.data.groups.findIndex(g => g.target_type !== 'all' && !g.target_ids.length)
                if (empty !== -1) { this.errors = [this.$t('admin.sale_campaign.group_empty', { n: empty + 1 })]; return }

                const payload = {
                    us_title: this.data.us_title, ka_title: this.data.ka_title,
                    us_description: this.data.us_description, ka_description: this.data.ka_description,
                    color: this.data.color,
                    start_at: new Date(this.start_local).toISOString(),
                    end_at: new Date(this.end_local).toISOString(),
                    published: this.data.published, show_banner: this.data.show_banner,
                    notify_subscribers: this.data.notify_subscribers,
                    groups: this.groups_payload,
                }
                const url = this.data.id ? '/set_product/set_sale_campaign/update/' + this.data.id : '/set_product/set_sale_campaign/store'
                this.saving = true
                axios.post(url, payload)
                    .then(() => {
                        this.dirty = false
                        this.show = false
                        this.$bus.$emit('toast', { type: 'success', message: this.$t('admin.sale_campaign.saved') })
                        this.$emit('saved')
                    })
                    .catch(err => {
                        const e = err.response && err.response.data
                        this.errors = (e && e.errors) ? Object.values(e.errors).flat() : [(e && e.message) || this.$t('admin.sale_campaign.save_error')]
                    })
                    .finally(() => { this.saving = false })
            },
            send_test() {
                this.busy = true
                axios.post('/set_product/set_sale_campaign/send_test/' + this.data.id)
                    .then(r => this.$bus.$emit('toast', { type: 'success', message: this.$t('admin.sale_campaign.test_sent', { email: r.data.email }) }))
                    .catch(err => this.$bus.$emit('toast', { type: 'danger', message: (err.response && err.response.data && err.response.data.message) || this.$t('admin.sale_campaign.save_error') }))
                    .finally(() => { this.busy = false })
            },
            async announce_now() {
                this.busy = true
                try {
                    const dry = await axios.post('/set_product/set_sale_campaign/announce/' + this.data.id, { dry: 1 })
                    if (!confirm(this.$t('admin.sale_campaign.confirm_announce', { count: dry.data.count }))) return
                    const r = await axios.post('/set_product/set_sale_campaign/announce/' + this.data.id)
                    this.data.announced_at = new Date().toISOString()
                    this.data.announced_count = r.data.count
                    this.$bus.$emit('toast', { type: 'success', message: this.$t('admin.sale_campaign.announced', { count: r.data.count }) })
                    this.$emit('saved')
                } catch (err) {
                    this.$bus.$emit('toast', { type: 'danger', message: (err.response && err.response.data && err.response.data.message) || this.$t('admin.sale_campaign.save_error') })
                } finally {
                    this.busy = false
                }
            },
        },
    }
</script>

<style scoped>
    .scf__section { padding: 1rem 0; border-bottom: 1px solid var(--cg-border, #e5e7eb); }
    .scf__section:first-of-type { padding-top: 0; }
    .scf__section:last-child { border-bottom: 0; }
    .scf__h { font-size: 1rem; font-weight: 700; margin-bottom: .75rem; display: flex; align-items: center; }
    .scf__step {
        display: inline-flex; align-items: center; justify-content: center; width: 1.6rem; height: 1.6rem;
        border-radius: 50%; background: var(--cg-accent); color: #fff; font-size: .8rem; margin-right: .5rem;
    }
    .scf__hint { font-size: .85rem; color: var(--cg-muted); background: var(--cg-surface-2, #f6f7f9); border-radius: .5rem; padding: .5rem .75rem; }
    .scf__colors { display: flex; align-items: center; gap: .4rem; flex-wrap: wrap; }
    .scf__swatch { width: 1.6rem; height: 1.6rem; border-radius: 50%; border: 2px solid transparent; cursor: pointer; box-shadow: 0 0 0 1px rgba(0,0,0,.15); }
    .scf__swatch.is-on { border-color: #fff; box-shadow: 0 0 0 2px var(--cg-text, #111); }
    .scf__picker { width: 2.4rem; height: 1.8rem; padding: .1rem; }
    .scf__banner {
        display: flex; align-items: center; gap: 1rem; padding: .75rem 1rem; border-radius: .75rem;
        background: var(--sale-c); color: #fff;
    }
    .scf__banner-pct { font-size: 1.6rem; font-weight: 800; line-height: 1; }
    .scf__duration { font-weight: 600; padding-bottom: .4rem; }
    .scf__quick { display: flex; gap: .35rem; align-items: center; flex-wrap: wrap; }
    .scf__group { border: 1px solid var(--cg-border, #e5e7eb); border-radius: .75rem; padding: .75rem; margin-bottom: .75rem; background: var(--cg-surface, #fff); }
    .scf__group-head { display: flex; align-items: center; gap: .5rem; flex-wrap: wrap; margin-bottom: .6rem; }
    .scf__pct { display: flex; align-items: center; gap: .25rem; font-weight: 700; }
    .scf__pct input { width: 5rem; font-weight: 700; font-size: 1.1rem; }
    .scf__pct-chips { display: flex; gap: .25rem; flex-wrap: wrap; }
    .scf__gname { flex: 1 1 160px; max-width: 260px; margin-left: auto; }
    .scf__types { display: flex; gap: .35rem; flex-wrap: wrap; margin-bottom: .6rem; }
    .scf__type {
        border: 1px solid var(--cg-border, #dee2e6); background: transparent; border-radius: .5rem;
        padding: .3rem .65rem; font-size: .85rem; cursor: pointer;
    }
    .scf__type.is-on { border-color: var(--cg-accent); color: var(--cg-accent); font-weight: 600; box-shadow: inset 0 0 0 1px var(--cg-accent); }
    .scf__exclude-note { font-size: .8rem; color: var(--cg-muted); margin-top: .4rem; }
    .scf__tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: .5rem; }
    .scf__tile { border-radius: .6rem; background: var(--cg-surface-2, #f6f7f9); padding: .6rem .75rem; display: flex; flex-direction: column; }
    .scf__tile b { font-size: 1.4rem; line-height: 1.1; }
    .scf__tile span { font-size: .78rem; color: var(--cg-muted); }
    .scf__pv { max-height: 340px; overflow-y: auto; margin-top: .5rem; }
    .scf__mail-actions { display: flex; gap: .5rem; flex-wrap: wrap; }
</style>
