<template>
    <StackModal v-model="is_open" :title="gear_id ? $t('admin.gear_rental.edit_gear_title') : $t('admin.gear_rental.add_gear')" size="lg" @close="is_open = false">
        <form class="gf" @submit.prevent="save" novalidate>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">{{ $t('admin.gear_rental.name_en') }} *</label>
                    <input type="text" class="form-control" :class="{ 'is-invalid': err('us_name') }" v-model.trim="form.us_name" maxlength="255" required>
                    <div class="invalid-feedback">{{ err('us_name') }}</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ $t('admin.gear_rental.name_ka') }}</label>
                    <input type="text" class="form-control" v-model.trim="form.ka_name" maxlength="255">
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ $t('admin.gear_rental.description_en') }}</label>
                    <textarea class="form-control" :class="{ 'is-invalid': err('us_description') }" rows="2" v-model.trim="form.us_description" maxlength="500"></textarea>
                    <div class="invalid-feedback">{{ err('us_description') }}</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ $t('admin.gear_rental.description_ka') }}</label>
                    <textarea class="form-control" :class="{ 'is-invalid': err('ka_description') }" rows="2" v-model.trim="form.ka_description" maxlength="500"></textarea>
                    <div class="invalid-feedback">{{ err('ka_description') }}</div>
                </div>
                <div class="col-12 mt-1"><small class="form-text text-muted">{{ $t('admin.gear_rental.description_hint') }}</small></div>
                <div class="col-md-4">
                    <label class="form-label">{{ $t('admin.gear_rental.category_col') }}</label>
                    <input type="text" class="form-control" v-model.trim="form.category" list="gf_categories" maxlength="120">
                    <datalist id="gf_categories"><option v-for="c in categories" :key="c" :value="c" /></datalist>
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ $t('admin.gear_rental.code') }}</label>
                    <input type="text" class="form-control" v-model.trim="form.code" maxlength="120">
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ $t('admin.gear_rental.deposit_per_piece') }}</label>
                    <div class="input-group">
                        <input type="number" min="0" step="0.01" class="form-control" v-model="form.deposit">
                        <span class="input-group-text">₾</span>
                    </div>
                </div>
                <div class="col-md-8">
                    <div class="form-check form-switch mt-md-4">
                        <input id="gf_shop" class="form-check-input" type="checkbox" role="switch" v-model="form.show_in_shop">
                        <label for="gf_shop" class="form-check-label">{{ $t('admin.gear_rental.show_in_shop') }}</label>
                    </div>
                    <small class="form-text text-muted">{{ $t('admin.gear_rental.show_in_shop_hint') }}</small>
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ $t('admin.gear_rental.sort_order') }}</label>
                    <input type="number" min="0" class="form-control" v-model.number="form.sort_order">
                </div>
            </div>

            <!-- gear life: age, lifespan, safety checks -->
            <h3 class="gf__h">{{ $t('admin.gear_rental.life_title') }}</h3>
            <p class="small text-muted">{{ $t('admin.gear_rental.life_hint') }}</p>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="gf_bought">{{ $t('admin.gear_rental.purchased_at') }}</label>
                    <input id="gf_bought" type="date" class="form-control" :class="{ 'is-invalid': err('purchased_at') }" v-model="form.purchased_at" :max="today">
                    <div class="invalid-feedback">{{ err('purchased_at') }}</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="gf_life">{{ $t('admin.gear_rental.lifespan_years') }}</label>
                    <div class="input-group">
                        <input id="gf_life" type="number" min="1" max="50" class="form-control" :class="{ 'is-invalid': err('lifespan_years') }" v-model="form.lifespan_years">
                        <span class="input-group-text">{{ $t('admin.gear_rental.years_unit') }}</span>
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="gf_check">{{ $t('admin.gear_rental.inspect_every_days') }}</label>
                    <div class="input-group">
                        <input id="gf_check" type="number" min="1" max="3650" class="form-control" :class="{ 'is-invalid': err('inspect_every_days') }" v-model="form.inspect_every_days">
                        <span class="input-group-text">{{ $t('admin.gear_rental.days_unit') }}</span>
                    </div>
                </div>
                <div v-if="life" class="col-12 small">
                    <span v-if="life.retire_at" class="me-3" :class="{ 'text-danger fw-bold': life.retire_due }"><i class="fa fa-hourglass-end" aria-hidden="true"></i> {{ $t('admin.gear_rental.retire_by', { date: date(life.retire_at, true) }) }}</span>
                    <span v-if="life.inspection_due_at" :class="{ 'text-danger fw-bold': life.inspection_due }"><i class="fa fa-stethoscope" aria-hidden="true"></i> {{ $t('admin.gear_rental.next_check', { date: date(life.inspection_due_at, true) }) }}</span>
                </div>
            </div>

            <!-- prices per period -->
            <h3 class="gf__h">{{ $t('admin.gear_rental.prices_title') }}</h3>
            <p class="small text-muted">{{ $t('admin.gear_rental.prices_hint') }}</p>
            <div v-for="(p, i) in form.prices" :key="p.key" class="gf__price">
                <div class="input-group">
                    <input type="number" min="1" max="365" class="form-control" :class="{ 'is-invalid': err('prices.' + i + '.days') }" v-model.number="p.days">
                    <span class="input-group-text">{{ $t('admin.gear_rental.days_unit') }}</span>
                </div>
                <div class="input-group">
                    <input type="number" min="0" step="0.01" class="form-control" :class="{ 'is-invalid': err('prices.' + i + '.price') }" v-model="p.price">
                    <span class="input-group-text">₾</span>
                </div>
                <span class="gf__per-day text-muted small">{{ per_day(p) }}</span>
                <button type="button" class="btn btn-sm btn-outline-danger" @click="form.prices.splice(i, 1)" :aria-label="$t('common.delete')"><i class="fa fa-times" aria-hidden="true"></i></button>
            </div>
            <div v-if="err('prices')" class="text-danger small">{{ err('prices') }}</div>
            <div class="d-flex flex-wrap gap-2 mt-2">
                <button type="button" class="btn btn-sm btn-outline-primary" @click="add_price()"><i class="fa fa-plus" aria-hidden="true"></i> {{ $t('admin.gear_rental.add_period') }}</button>
                <button v-for="d in missing_presets" :key="d" type="button" class="btn btn-sm btn-outline-secondary" @click="add_price(d)">+ {{ period(d) }}</button>
            </div>

            <!-- stock per warehouse -->
            <h3 class="gf__h">{{ $t('admin.gear_rental.stock_title') }}</h3>
            <p v-if="!warehouses.length" class="small text-muted">{{ $t('admin.gear_rental.no_warehouses_yet') }}</p>
            <div v-for="(s, i) in form.stock" :key="s.warehouse_id" class="gf__stock">
                <label class="form-label mb-0" :for="'gf_stock_' + s.warehouse_id">
                    {{ s.name }} <span v-if="s.general" class="badge text-bg-secondary">{{ $t('admin.gear_rental.general') }}</span>
                </label>
                <input :id="'gf_stock_' + s.warehouse_id" type="number" min="0" class="form-control" :class="{ 'is-invalid': err('stock.' + i + '.quantity') }" v-model.number="s.quantity">
                <small class="text-muted">{{ $t('admin.gear_rental.out_now', { n: s.rented }) }}</small>
                <div class="invalid-feedback d-block" v-if="err('stock.' + i + '.quantity')">{{ err('stock.' + i + '.quantity') }}</div>
            </div>

            <!-- safety checks (saved at once, not with the form) -->
            <template v-if="gear_id">
                <h3 class="gf__h">{{ $t('admin.gear_rental.checks_title') }}</h3>
                <div v-if="$can('edit', 'gear_rental')" class="gf__check-form">
                    <input type="date" class="form-control" v-model="check.inspected_at" :max="today" :aria-label="$t('admin.gear_rental.check_date')">
                    <select class="form-select" v-model="check.result" :aria-label="$t('admin.gear_rental.check_result')">
                        <option value="ok">{{ $t('admin.gear_rental.check_ok') }}</option>
                        <option value="repair">{{ $t('admin.gear_rental.check_repair') }}</option>
                        <option value="retired">{{ $t('admin.gear_rental.check_retired') }}</option>
                    </select>
                    <template v-if="check.result !== 'ok'">
                        <input type="number" min="0" class="form-control" v-model.number="check.pieces" :placeholder="$t('admin.gear_rental.check_pieces')" :aria-label="$t('admin.gear_rental.check_pieces')">
                        <select v-if="check.result === 'retired'" class="form-select" v-model="check.rental_warehouse_id" :aria-label="$t('admin.gear_rental.warehouse')">
                            <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option>
                        </select>
                    </template>
                    <input type="text" class="form-control gf__check-note" v-model.trim="check.note" maxlength="1000" :placeholder="$t('admin.gear_rental.check_note')" :aria-label="$t('admin.gear_rental.check_note')">
                    <button type="button" class="btn btn-outline-primary" :disabled="check_busy" @click="add_check">
                        <i class="fa fa-plus" aria-hidden="true"></i> {{ $t('admin.gear_rental.add_check') }}
                    </button>
                </div>
                <small v-if="check.result === 'retired'" class="text-muted d-block mb-1">{{ $t('admin.gear_rental.retired_hint') }}</small>
                <div v-if="check_error" class="text-danger small mb-2">{{ check_error }}</div>
                <ul v-if="checks.length" class="gf__checks">
                    <li v-for="c in checks" :key="c.id">
                        <span class="badge" :class="{ 'text-bg-success': c.result === 'ok', 'text-bg-warning': c.result === 'repair', 'text-bg-danger': c.result === 'retired' }">{{ $t('admin.gear_rental.check_' + c.result) }}</span>
                        {{ date(c.inspected_at, true) }}<template v-if="c.pieces"> · {{ c.pieces }} {{ $t('admin.gear_rental.pieces_short') }}</template><template v-if="c.warehouse_name"> · {{ c.warehouse_name }}</template><template v-if="c.note"> · {{ c.note }}</template>
                        <small v-if="c.user" class="text-muted"> — {{ c.user.name }} {{ c.user.surname }}</small>
                        <button v-if="$can('del', 'gear_rental')" type="button" class="btn btn-link btn-sm text-danger p-0 ms-2" @click="del_check(c)" :aria-label="$t('common.delete')"><i class="fa fa-times" aria-hidden="true"></i></button>
                    </li>
                </ul>
                <p v-else class="small text-muted">{{ $t('admin.gear_rental.no_checks') }}</p>
            </template>

            <!-- who has it -->
            <template v-if="renters.length">
                <h3 class="gf__h">{{ $t('admin.gear_rental.renters_col') }}</h3>
                <ul class="gf__renters">
                    <li v-for="r in renters" :key="r.rental_id">#{{ r.rental_id }} · {{ r.name }} × {{ r.quantity }} · {{ $t('admin.gear_rental.due_col') }} {{ date(r.due_at) }}</li>
                </ul>
            </template>

        </form>

        <template #footer>
            <div class="modal-footer">
                <button type="button" class="btn btn-light me-auto" @click="is_open = false">{{ $t('common.cancel') }}</button>
                <button type="button" class="btn btn-primary" :disabled="saving" @click="save">
                    <span v-if="saving" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                    <i v-else class="fa fa-check" aria-hidden="true"></i> {{ $t('common.save') }}
                </button>
            </div>
        </template>
    </StackModal>
</template>

<script>
import StackModal from '../../../global_components/modals/StackModal.vue'
import { rental_money, period_label, PERIOD_PRESETS } from './rentalFormat.js'

let seq = 0

export default {
    name: 'GearFormModal',
    components: { StackModal },
    props: {
        warehouses: { type: Array, default: () => [] },
        categories: { type: Array, default: () => [] },
    },
    emits: ['saved'],
    data() {
        return {
            is_open: false, saving: false, gear_id: null, form: {}, renters: [], errors: {}, life: null,
            checks: [], check: this.blank_check(), check_busy: false, check_error: '',
        }
    },
    computed: {
        today() {
            const d = new Date(), p = n => String(n).padStart(2, '0')
            return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate())
        },
        missing_presets() {
            const have = new Set((this.form.prices || []).map(p => Number(p.days)))
            return PERIOD_PRESETS.filter(d => !have.has(d))
        },
    },
    methods: {
        period(d) { return period_label(this.$t, d) },
        date(v, year = false) {
            const d = new Date(String(v).replace(' ', 'T'))
            const opt = { day: 'numeric', month: 'short' }
            if (year) opt.year = 'numeric'
            return isNaN(d.getTime()) ? v : d.toLocaleDateString(this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB', opt)
        },
        blank_check() {
            const general = (this.warehouses || []).find(w => w.general) || (this.warehouses || [])[0]
            return { inspected_at: '', result: 'ok', pieces: '', rental_warehouse_id: general ? general.id : null, note: '' }
        },
        load_checks() {
            if (!this.gear_id) { this.checks = []; return }
            axios.get('/set_gear_rental/inspections/' + this.gear_id, { _silent: true }).then(r => { this.checks = r.data || [] }).catch(() => {})
        },
        add_check() {
            this.check_error = ''
            this.check_busy = true
            const payload = { ...this.check, inspected_at: this.check.inspected_at || null, pieces: this.check.pieces === '' ? 0 : Number(this.check.pieces) }
            axios.post('/set_gear_rental/add_inspection/' + this.gear_id, payload)
                .then(() => {
                    this.check = this.blank_check()
                    this.load_checks()
                    this.$bus.$emit('toast', { type: 'success', message: this.$t('admin.gear_rental.check_saved') })
                    this.$emit('saved')
                })
                .catch(e => {
                    const errs = e.response && e.response.status === 422 && e.response.data.errors
                    this.check_error = errs ? Object.values(errs)[0][0] : ''
                })
                .finally(() => { this.check_busy = false })
        },
        del_check(c) {
            if (!confirm(this.$t('admin.gear_rental.confirm_del_check'))) return
            axios.delete('/set_gear_rental/del_inspection/' + c.id).then(() => { this.load_checks(); this.$emit('saved') }).catch(() => {})
        },
        per_day(p) {
            const d = Number(p.days), v = Number(p.price)
            if (!(d > 1) || !(v > 0)) return ''
            return this.$t('admin.gear_rental.per_day', { price: rental_money(Math.round(v / d * 100) / 100) })
        },
        open(gear = null) {
            this.errors = {}
            this.gear_id = gear ? gear.id : null
            this.renters = gear ? (gear.renters || []) : []
            const stock_of = id => ((gear && gear.warehouses) || []).find(w => w.id === id) || {}
            this.form = {
                us_name: gear ? gear.us_name : '',
                ka_name: gear ? (gear.ka_name || '') : '',
                category: gear ? (gear.category || '') : '',
                code: gear ? (gear.code || '') : '',
                deposit: gear && gear.deposit !== null ? gear.deposit : '',
                show_in_shop: gear ? !!gear.show_in_shop : true,
                sort_order: gear ? (gear.sort_order || 0) : 0,
                us_description: gear ? (gear.us_description || '') : '',
                ka_description: gear ? (gear.ka_description || '') : '',
                purchased_at: gear && gear.purchased_at ? String(gear.purchased_at).slice(0, 10) : '',
                lifespan_years: gear && gear.lifespan_years ? gear.lifespan_years : '',
                inspect_every_days: gear && gear.inspect_every_days ? gear.inspect_every_days : '',
                prices: gear
                    ? (gear.prices || []).map(p => ({ key: ++seq, days: p.days, price: p.price }))
                    : [1, 2, 3].map(d => ({ key: ++seq, days: d, price: '' })),
                stock: this.warehouses.map(w => ({
                    warehouse_id: w.id, name: w.name, general: w.general,
                    quantity: stock_of(w.id).quantity || 0, rented: stock_of(w.id).rented || 0,
                })),
            }
            this.life = gear && (gear.retire_at || gear.inspection_due_at) ? gear : null
            this.check = this.blank_check()
            this.check_error = ''
            this.checks = []
            this.load_checks()
            this.is_open = true
        },
        add_price(days = '') {
            this.form.prices.push({ key: ++seq, days, price: '' })
            this.form.prices.sort((a, b) => (Number(a.days) || 999) - (Number(b.days) || 999))
        },
        err(key) {
            const e = this.errors[key]
            return e ? (Array.isArray(e) ? e[0] : e) : ''
        },
        save() {
            this.errors = {}
            const payload = {
                ...this.form,
                deposit: this.form.deposit === '' ? null : Number(this.form.deposit),
                purchased_at: this.form.purchased_at || null,
                lifespan_years: this.form.lifespan_years === '' ? null : Number(this.form.lifespan_years),
                inspect_every_days: this.form.inspect_every_days === '' ? null : Number(this.form.inspect_every_days),
                prices: this.form.prices.filter(p => p.days !== '' && p.price !== '').map(p => ({ days: Number(p.days), price: Number(p.price) })),
                stock: this.form.stock.map(s => ({ warehouse_id: s.warehouse_id, quantity: Math.max(0, Number(s.quantity) || 0) })),
            }
            this.saving = true
            const url = this.gear_id ? '/set_gear_rental/edit_gear/' + this.gear_id : '/set_gear_rental/add_gear'
            axios.post(url, payload)
                .then(r => {
                    this.$bus.$emit('toast', { type: 'success', message: this.$t('admin.gear_rental.gear_saved') })
                    this.is_open = false
                    this.$emit('saved', r.data)
                })
                .catch(e => {
                    if (e.response && e.response.status === 422) this.errors = e.response.data.errors || {}
                })
                .finally(() => { this.saving = false })
        },
    },
}
</script>

<style scoped>
.gf__h { font-size: .8rem; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: var(--cg-muted); margin: 1.5rem 0 .5rem; }
.gf__price { display: grid; grid-template-columns: minmax(0, 9rem) minmax(0, 10rem) 1fr auto; gap: .5rem; align-items: center; margin-bottom: .5rem; }
@media (max-width: 575.98px) { .gf__price { grid-template-columns: 1fr 1fr auto; } .gf__per-day { display: none; } }
.gf__stock { display: grid; grid-template-columns: minmax(0, 1fr) 8rem auto; gap: .25rem .75rem; align-items: center; padding: .4rem 0; border-top: 1px dashed var(--cg-line); }
.gf__renters { padding-left: 1.1rem; font-size: .9rem; }
.gf__check-form { display: flex; flex-wrap: wrap; gap: .5rem; margin-bottom: .5rem; }
.gf__check-form > * { width: auto; flex: 0 1 10rem; }
.gf__check-form .gf__check-note { flex: 1 1 14rem; }
.gf__check-form .btn { flex: 0 0 auto; }
.gf__checks { list-style: none; padding: 0; margin: 0; font-size: .9rem; }
.gf__checks li { padding: .35rem 0; border-top: 1px dashed var(--cg-line); }
</style>
