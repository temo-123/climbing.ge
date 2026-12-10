<template>
    <!-- Tour edit → "Gear" tab: the gear the guest needs for this tour. Items come from a
         shared catalogue, so gear made for one tour can be picked for any other tour.
         Every change is saved at once (no main-Save step).
         docs/FUNCTIONS_DOCS/shop/tour_gear.md -->
    <div class="cg-tg">
        <div v-if="loading" class="text-center py-4"><div class="spinner-border text-primary" role="status"></div></div>

        <template v-else>
            <!-- this tour's list -->
            <section class="cg-tg__block">
                <h3><i class="fa fa-list-ul" aria-hidden="true"></i> {{ $t('admin.tour_gear.title') }} <span class="cg-tg__count">{{ gear.length }}</span></h3>
                <p class="cg-tg__help">{{ $t('admin.tour_gear.help') }}</p>

                <p v-if="!gear.length" class="cg-tg__empty">{{ $t('admin.tour_gear.empty') }}</p>
                <ul v-else class="cg-tg__list">
                    <li v-for="(g, i) in gear" :key="g.id" class="cg-tg__row">
                        <div class="cg-tg__order">
                            <button type="button" class="btn btn-sm btn-link" :disabled="saving || i === 0" :title="$t('admin.tour_gear.up')" @click="move(i, -1)"><i class="fa fa-chevron-up" aria-hidden="true"></i></button>
                            <button type="button" class="btn btn-sm btn-link" :disabled="saving || i === gear.length - 1" :title="$t('admin.tour_gear.down')" @click="move(i, 1)"><i class="fa fa-chevron-down" aria-hidden="true"></i></button>
                        </div>
                        <div class="cg-tg__name">
                            <strong>{{ g.us_name }}</strong>
                            <span v-if="g.ka_name" class="cg-tg__muted"> · {{ g.ka_name }}</span>
                            <small v-if="g.us_description" class="d-block cg-tg__muted">{{ g.us_description }}</small>
                        </div>
                        <span class="cg-tg__chip" :class="{ 'is-warn': !g.rentable }">{{ g.rentable ? $t('admin.tour_gear.rentable') : $t('admin.tour_gear.not_rentable') }}</span>
                        <!-- rent price per person per day (tour_gear.md#gear-prices) -->
                        <span v-if="g.rentable" class="cg-tg__price" :class="{ 'is-free': !g.rent_price }">{{ price_text(g) }}</span>
                        <div class="cg-tg__switch" role="radiogroup">
                            <button type="button" :class="{ 'is-active': g.required }" :disabled="saving" @click="set_required(g, true)">{{ $t('admin.tour_gear.required') }}</button>
                            <button type="button" :class="{ 'is-active': !g.required }" :disabled="saving" @click="set_required(g, false)">{{ $t('admin.tour_gear.recommended') }}</button>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="saving" :title="$t('admin.tour_gear.edit')" @click="start_edit(g)"><i class="fa fa-pencil" aria-hidden="true"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-danger" :disabled="saving" :title="$t('admin.tour_gear.remove')" @click="remove(g)"><i class="fa fa-times" aria-hidden="true"></i></button>
                    </li>
                </ul>
            </section>

            <!-- pick from gear already made (for this or other tours) -->
            <section class="cg-tg__block">
                <h3><i class="fa fa-archive" aria-hidden="true"></i> {{ $t('admin.tour_gear.add_existing') }}</h3>
                <p class="cg-tg__help">{{ $t('admin.tour_gear.add_existing_help') }}</p>
                <input v-model="search" type="search" class="form-control form-control-sm mb-2" :placeholder="$t('admin.tour_gear.search_ph')">
                <p v-if="!available.length" class="cg-tg__muted mb-0">{{ catalog.length ? $t('admin.tour_gear.all_added') : $t('admin.tour_gear.catalog_empty') }}</p>
                <div v-else class="cg-tg__catalog">
                    <div v-for="g in available" :key="g.id" class="cg-tg__item">
                        <div>
                            <strong>{{ g.us_name }}</strong><span v-if="g.ka_name" class="cg-tg__muted"> · {{ g.ka_name }}</span>
                            <small class="d-block cg-tg__muted">{{ $t('admin.tour_gear.used_on', { n: g.tours_count }) }}<template v-if="!g.rentable"> · {{ $t('admin.tour_gear.not_rentable') }}</template><template v-else> · {{ price_text(g) }}</template></small>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary" :disabled="saving" @click="add_existing(g)"><i class="fa fa-plus" aria-hidden="true"></i> {{ $t('admin.tour_gear.add_btn') }}</button>
                        <button type="button" class="btn btn-sm btn-link text-secondary" :disabled="saving" :title="$t('admin.tour_gear.edit')" @click="start_edit(g)"><i class="fa fa-pencil" aria-hidden="true"></i></button>
                        <button type="button" class="btn btn-sm btn-link text-danger" :disabled="saving" :title="$t('admin.tour_gear.delete_catalog')" @click="delete_item(g)"><i class="fa fa-trash" aria-hidden="true"></i></button>
                    </div>
                </div>
            </section>

            <!-- new item / edit an item (edits change it on every tour that uses it) -->
            <section class="cg-tg__block">
                <h3><i class="fa" :class="edit_id ? 'fa-pencil' : 'fa-plus-circle'" aria-hidden="true"></i> {{ edit_id ? $t('admin.tour_gear.edit_title') : $t('admin.tour_gear.new_title') }}</h3>
                <p v-if="edit_id" class="cg-tg__help">{{ $t('admin.tour_gear.edit_help', { n: edit_tours_count }) }}</p>
                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label" for="tg_us_name">{{ $t('admin.tour_gear.us_name') }} <span class="text-danger">*</span></label>
                        <input v-model="form.us_name" id="tg_us_name" type="text" maxlength="150" class="form-control form-control-sm" :class="{ 'is-invalid': form_errors.us_name }" :placeholder="$t('admin.tour_gear.us_name_ph')">
                        <div v-if="form_errors.us_name" class="invalid-feedback">{{ form_errors.us_name }}</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="tg_ka_name">{{ $t('admin.tour_gear.ka_name') }}</label>
                        <input v-model="form.ka_name" id="tg_ka_name" type="text" maxlength="150" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="tg_us_desc">{{ $t('admin.tour_gear.us_desc') }}</label>
                        <input v-model="form.us_description" id="tg_us_desc" type="text" maxlength="500" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="tg_ka_desc">{{ $t('admin.tour_gear.ka_desc') }}</label>
                        <input v-model="form.ka_description" id="tg_ka_desc" type="text" maxlength="500" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="tg_price">{{ $t('admin.tour_gear.rent_price') }}</label>
                        <div class="input-group input-group-sm">
                            <input v-model="form.rent_price" id="tg_price" type="number" min="0" step="0.5" class="form-control" :class="{ 'is-invalid': form_errors.rent_price }" :disabled="!form.rentable" :placeholder="$t('admin.tour_gear.rent_price_ph')">
                            <span class="input-group-text">€</span>
                            <div v-if="form_errors.rent_price" class="invalid-feedback">{{ form_errors.rent_price }}</div>
                        </div>
                        <small class="cg-tg__muted">{{ $t('admin.tour_gear.rent_price_help') }}</small>
                    </div>
                    <div class="col-12">
                        <label class="form-check">
                            <input v-model="form.rentable" type="checkbox" class="form-check-input">
                            <span class="form-check-label">{{ $t('admin.tour_gear.rentable_label') }}</span>
                        </label>
                        <label v-if="!edit_id" class="form-check">
                            <input v-model="form.required" type="checkbox" class="form-check-input">
                            <span class="form-check-label">{{ $t('admin.tour_gear.required_label') }}</span>
                        </label>
                    </div>
                </div>
                <div class="cg-tg__actions">
                    <button type="button" class="btn btn-sm btn-primary" :disabled="saving" @click="save_item">
                        <span v-if="saving" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
                        {{ edit_id ? $t('admin.tour_gear.save') : $t('admin.tour_gear.create_btn') }}
                    </button>
                    <button v-if="edit_id" type="button" class="btn btn-sm btn-outline-secondary" :disabled="saving" @click="reset_form">{{ $t('admin.tour_gear.cancel') }}</button>
                </div>
            </section>
        </template>
    </div>
</template>

<script>
import { money } from '../../../../../services/shop/tourPrice.js'

const EMPTY = () => ({ us_name: '', ka_name: '', us_description: '', ka_description: '', rentable: true, rent_price: '', required: true });

export default {
    name: 'TourGearEditor',
    props: ['tour_id'],
    data() {
        return { loading: false, saving: false, gear: [], catalog: [], search: '', form: EMPTY(), form_errors: {}, edit_id: null };
    },
    computed: {
        // catalogue items not on this tour yet, filtered by the search box
        available() {
            const on = new Set(this.gear.map(g => g.id));
            const q = this.search.trim().toLowerCase();
            return this.catalog.filter(g => !on.has(g.id) && (!q || [g.us_name, g.ka_name, g.us_description].filter(Boolean).join(' ').toLowerCase().includes(q)));
        },
        edit_tours_count() { const g = this.catalog.find(x => x.id === this.edit_id); return g ? g.tours_count : 0; },
    },
    mounted() { this.load(); },
    methods: {
        // "10 € / person / day" or "Free"
        price_text(g) { return g.rent_price ? this.$t('admin.tour_gear.price_per_day', { price: money(g.rent_price) }) : this.$t('admin.tour_gear.free'); },
        toast(type, message) { this.$bus.$emit('toast', { type, message }); },
        fail(e) { this.toast('danger', (e.response && e.response.data && e.response.data.message) || this.$t('admin.tour_gear.failed')); },
        apply(data) {
            if (data.gear) this.gear = data.gear;
            if (data.catalog) this.catalog = data.catalog;
        },
        load() {
            if (!this.tour_id) return;
            this.loading = true;
            axios.get('/set_tour/get_tour_gear/' + this.tour_id)
                .then(r => this.apply(r.data))
                .catch(e => this.fail(e))
                .finally(() => { this.loading = false; });
        },
        // send the whole list (order + required)
        save_list(list) {
            this.saving = true;
            return axios.post('/set_tour/save_tour_gear/' + this.tour_id, { items: list.map(g => ({ id: g.id, required: !!g.required })) })
                .then(r => { this.apply(r.data); this.toast('success', this.$t('admin.tour_gear.saved')); })
                .catch(e => this.fail(e))
                .finally(() => { this.saving = false; });
        },
        move(i, d) {
            const list = this.gear.slice();
            const [g] = list.splice(i, 1);
            list.splice(i + d, 0, g);
            this.save_list(list);
        },
        set_required(g, v) {
            if (g.required === v) return;
            this.save_list(this.gear.map(x => (x.id === g.id ? { ...x, required: v } : x)));
        },
        remove(g) { this.save_list(this.gear.filter(x => x.id !== g.id)); },
        add_existing(g) { this.save_list([...this.gear, { ...g, required: true }]); },

        start_edit(g) {
            this.edit_id = g.id;
            this.form = { us_name: g.us_name || '', ka_name: g.ka_name || '', us_description: g.us_description || '', ka_description: g.ka_description || '', rentable: !!g.rentable, rent_price: g.rent_price !== null && g.rent_price !== undefined ? g.rent_price : '', required: true };
            this.form_errors = {};
        },
        reset_form() { this.edit_id = null; this.form = EMPTY(); this.form_errors = {}; },
        save_item() {
            if (String(this.form.us_name).trim().length < 2) { this.form_errors = { us_name: this.$t('admin.tour_gear.err_name') }; return; }
            this.saving = true;
            // not for rent → no price
            const body = { ...this.form, rent_price: this.form.rentable && this.form.rent_price !== '' ? this.form.rent_price : null };
            const req = this.edit_id
                ? axios.post('/set_tour/edit_gear/' + this.edit_id, body)
                : axios.post('/set_tour/add_gear', { ...body, tour_id: this.tour_id });
            req.then(r => {
                this.apply(r.data);
                // an edited item: refresh its copy in this tour's list too
                if (this.edit_id && r.data.item) this.gear = this.gear.map(x => (x.id === r.data.item.id ? { ...r.data.item, required: x.required } : x));
                this.toast('success', this.$t('admin.tour_gear.saved'));
                this.reset_form();
            })
                .catch(e => {
                    const errs = e.response && e.response.data && e.response.data.errors;
                    if (errs) { const out = {}; Object.keys(errs).forEach(k => { out[k] = errs[k][0]; }); this.form_errors = out; } else this.fail(e);
                })
                .finally(() => { this.saving = false; });
        },
        delete_item(g) {
            if (!confirm(this.$t('admin.tour_gear.delete_confirm', { name: g.us_name, n: g.tours_count }))) return;
            this.saving = true;
            axios.post('/set_tour/del_gear/' + g.id, { _method: 'DELETE' })
                .then(r => {
                    this.apply(r.data);
                    this.gear = this.gear.filter(x => x.id !== g.id);
                    if (this.edit_id === g.id) this.reset_form();
                    this.toast('success', this.$t('admin.tour_gear.deleted'));
                })
                .catch(e => this.fail(e))
                .finally(() => { this.saving = false; });
        },
    },
}
</script>

<style scoped>
.cg-tg { width: 100%; }
.cg-tg__block { margin-bottom: 1.25rem; padding: 1rem 1.1rem; border: 1px solid var(--cg-line); border-radius: var(--cg-r); background: var(--cg-surface, #fff); }
.cg-tg__block h3 { display: flex; align-items: center; gap: .5rem; margin: 0 0 .35rem; font-size: 1.05rem; color: var(--cg-ink); }
.cg-tg__block h3 .fa { color: var(--cg-accent-dark); }
.cg-tg__count { padding: 0 .5rem; border-radius: 999px; background: var(--cg-accent-soft); color: var(--cg-accent-dark); font-size: .8rem; }
.cg-tg__help { margin: 0 0 .75rem; font-size: .88rem; color: var(--cg-stone); }
.cg-tg__empty { margin: 0; padding: .75rem; border: 1px dashed var(--cg-line); border-radius: var(--cg-r); color: var(--cg-muted); text-align: center; }
.cg-tg__list { list-style: none; margin: 0; padding: 0; }
.cg-tg__row { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; padding: .5rem 0; border-bottom: 1px solid var(--cg-line); }
.cg-tg__row:last-child { border-bottom: 0; }
.cg-tg__order { display: flex; flex-direction: column; }
.cg-tg__order .btn { padding: 0 .3rem; line-height: 1; }
.cg-tg__name { flex: 1 1 200px; min-width: 0; }
.cg-tg__name strong { color: var(--cg-ink); }
.cg-tg__muted { color: var(--cg-muted); }
.cg-tg__chip { padding: .1rem .55rem; border-radius: 999px; background: #e3f5ec; color: #1f7a4d; font-size: .75rem; font-weight: 700; white-space: nowrap; }
.cg-tg__price { padding: .1rem .55rem; border-radius: 999px; background: var(--cg-accent-soft); color: var(--cg-accent-dark); font-size: .75rem; font-weight: 700; white-space: nowrap; }
.cg-tg__price.is-free { background: var(--cg-chalk); color: var(--cg-muted); }
.cg-tg__chip.is-warn { background: #fff3cd; color: #8a6100; }
.cg-tg__switch { display: inline-flex; border: 1px solid var(--cg-line); border-radius: 999px; overflow: hidden; }
.cg-tg__switch button { padding: .2rem .7rem; border: 0; background: transparent; font-size: .8rem; color: var(--cg-stone); }
.cg-tg__switch button.is-active { background: var(--cg-accent); color: #fff; }
.cg-tg__catalog { display: grid; gap: .35rem; max-height: 320px; overflow-y: auto; }
.cg-tg__item { display: flex; align-items: center; gap: .5rem; padding: .45rem .6rem; border-radius: var(--cg-r-sm, .5rem); background: var(--cg-chalk); }
.cg-tg__item > div { flex: 1; min-width: 0; }
.cg-tg__actions { display: flex; gap: .5rem; margin-top: .75rem; }
</style>
