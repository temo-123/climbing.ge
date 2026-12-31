<template>
    <!-- Manual (custom) reservation: a guest booked by phone / WhatsApp / Facebook… and staff or
         the guide adds it here, so it counts in every table, calendar, capacity, fee and stat.
         Add: show_add(tour_id?) · Edit: show_edit(reservation row).
         docs/FUNCTIONS_DOCS/shop/tour_manual_reservations.md -->
    <stack-modal
        :show="is_open"
        :title="editing ? $t('admin.tour_manual.edit_title') : $t('admin.tour_manual.add_title')"
        size="lg"
        @close="close"
        :saveButton="{ visible: false }"
        :cancelButton="{ visible: false }"
    >
        <form class="mr" @submit.prevent="save">
            <p class="mr__lead">{{ $t('admin.tour_manual.lead') }}</p>

            <div v-if="load_error" class="alert alert-danger">{{ load_error }}</div>

            <!-- 1. tour + where it came from -->
            <fieldset class="mr__block">
                <legend>{{ $t('admin.tour_manual.block_booking') }}</legend>
                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label" for="mr_tour">{{ $t('admin.tour_manual.tour') }} *</label>
                        <select id="mr_tour" class="form-select" v-model="tour_id" :disabled="editing" @change="load_tour">
                            <option :value="null" disabled>{{ $t('admin.tour_manual.choose_tour') }}</option>
                            <option v-for="t in tours" :key="t.id" :value="t.id">
                                {{ tour_title(t) }}<template v-if="!t.published"> ({{ $t('admin.tour_manual.unpublished') }})</template>
                            </option>
                        </select>
                        <small v-if="editing" class="text-muted">{{ editing_tour_title }}</small>
                        <div v-if="!editing && loaded && !tours.length" class="form-text text-danger">{{ $t('admin.tour_manual.no_tours') }}</div>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="mr_source">{{ $t('admin.tour_manual.source') }} <template v-if="!editing || form.source">*</template></label>
                        <select id="mr_source" class="form-select" v-model="form.source" :disabled="editing && !form.source">
                            <option v-if="editing && !form.source" :value="null">{{ $t('admin.tour_manual.source_site') }}</option>
                            <option v-for="s in sources" :key="s" :value="s">{{ $t('admin.tour_manual.sources.' + s) }}</option>
                        </select>
                        <div v-if="err('source')" class="mr__err">{{ err('source') }}</div>
                    </div>
                    <div class="col-12">
                        <input class="form-control" v-model="form.source_note" maxlength="255" :placeholder="$t('admin.tour_manual.source_note_ph')" :aria-label="$t('admin.tour_manual.source_note')">
                    </div>
                </div>
            </fieldset>

            <!-- 2. guest -->
            <fieldset class="mr__block">
                <legend>{{ $t('admin.tour_manual.block_guest') }}</legend>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="mr_name">{{ $t('common.name') }} *</label>
                        <input id="mr_name" class="form-control" v-model="form.name" maxlength="255" required>
                        <div v-if="err('name')" class="mr__err">{{ err('name') }}</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="mr_phone">{{ $t('admin.tour_manual.phone') }}</label>
                        <input id="mr_phone" class="form-control" type="tel" v-model="form.phone" maxlength="50">
                        <div v-if="err('phone')" class="mr__err">{{ err('phone') }}</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="mr_email">{{ $t('common.email') }}</label>
                        <input id="mr_email" class="form-control" type="email" v-model="form.email" maxlength="255">
                        <div v-if="err('email')" class="mr__err">{{ err('email') }}</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="mr_country">{{ $t('admin.tour_manual.country') }}</label>
                        <input id="mr_country" class="form-control" v-model="form.country" maxlength="255">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="mr_city">{{ $t('admin.tour_manual.city') }}</label>
                        <input id="mr_city" class="form-control" v-model="form.city" maxlength="255">
                    </div>
                    <div class="col-12"><small class="text-muted">{{ $t('admin.tour_manual.contact_hint') }}</small></div>
                </div>
            </fieldset>

            <!-- 3. trip + price -->
            <fieldset class="mr__block">
                <legend>{{ $t('admin.tour_manual.block_trip') }}</legend>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="mr_date">{{ $t('admin.tour_manual.start_date') }} *</label>
                        <input id="mr_date" class="form-control" type="date" v-model="form.check_in" required>
                        <small v-if="is_past" class="text-muted">{{ $t('admin.tour_manual.past_date') }}</small>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="mr_days">{{ $t('admin.tour_prices.days_col') }} *</label>
                        <select v-if="durations.length && durations.includes(Number(form.days))" id="mr_days" class="form-select" v-model.number="form.days">
                            <option v-for="d in durations" :key="d" :value="d">{{ d }}</option>
                        </select>
                        <input v-else id="mr_days" class="form-control" type="number" min="1" max="60" v-model.number="form.days" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="mr_persons">{{ $t('admin.tour.persons_col') }} *</label>
                        <input id="mr_persons" class="form-control" type="number" min="1" max="100" v-model.number="form.persons" required>
                    </div>
                    <div class="col-12" v-if="err('check_in')">
                        <div class="mr__err">{{ err('check_in') }}</div>
                        <div class="form-check mt-1">
                            <input id="mr_cap" class="form-check-input" type="checkbox" v-model="form.ignore_capacity">
                            <label class="form-check-label" for="mr_cap">{{ $t('admin.tour_manual.ignore_capacity') }}</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="mr_lang">{{ $t('shop.tour.lang.label') }}</label>
                        <select id="mr_lang" class="form-select" v-model="form.tour_language">
                            <option :value="null">—</option>
                            <option value="en">{{ $t('shop.tour.lang.en') }}</option>
                            <option value="ka">{{ $t('shop.tour.lang.ka') }}</option>
                        </select>
                    </div>
                    <div class="col-md-6" v-if="!editing && can_pick_guide && current_tour && current_tour.guides.length">
                        <label class="form-label" for="mr_guide">{{ $t('admin.tour_guides.guide_in_charge') }}</label>
                        <select id="mr_guide" class="form-select" v-model="form.guide_id">
                            <option :value="null">{{ $t('admin.tour_manual.guide_auto') }}</option>
                            <option v-for="g in current_tour.guides" :key="g.id" :value="g.id">{{ g.name }}<template v-if="g.is_main"> ★</template></option>
                        </select>
                    </div>
                </div>

                <!-- price: from the tour's rules, or agreed by hand -->
                <div class="mr__price">
                    <div>
                        <span class="mr__price-label">{{ $t('admin.tour_manual.price') }}</span>
                        <strong v-if="form.price_agreed">{{ money(form.price_total, currency) || '—' }}</strong>
                        <strong v-else-if="quote">{{ money(quote.total, currency) }}</strong>
                        <strong v-else>{{ $t('admin.tour_manual.price_on_request') }}</strong>
                        <small v-if="!form.price_agreed && quote" class="text-muted"> · {{ $t('admin.tour_manual.from_rules') }}</small>
                        <small v-if="!form.price_agreed && quote && quote.transfer_total !== null" class="text-muted"> · {{ quote.transfer_total > 0 ? $t('shop.tour.calc.incl_transfer', { price: money(quote.transfer_total, currency) }) : $t('shop.tour.calc.transfer_free') }}</small>
                        <small v-if="gear_total" class="text-muted"> · {{ $t('admin.tour_trip.gear_rent_plus', { price: money(gear_total, currency) }) }}</small>
                    </div>
                    <div class="form-check form-switch">
                        <input id="mr_agreed" class="form-check-input" type="checkbox" v-model="form.price_agreed">
                        <label class="form-check-label" for="mr_agreed">{{ $t('admin.tour_manual.price_agreed') }}</label>
                    </div>
                    <div v-if="form.price_agreed" class="input-group mr__price-input">
                        <input class="form-control" type="number" min="0" step="0.01" v-model="form.price_total" :aria-label="$t('admin.tour_manual.price')">
                        <span class="input-group-text">{{ currency }}</span>
                    </div>
                    <div v-if="err('price_total')" class="mr__err">{{ err('price_total') }}</div>
                    <!-- no price → the booking isn't in the money cards / revenue / fee -->
                    <div v-if="prices && !quote && !(form.price_agreed && form.price_total !== '')" class="mr__warn">
                        <i class="fa fa-exclamation-triangle" aria-hidden="true"></i> {{ $t('admin.tour_manual.no_price_warning') }}
                    </div>
                </div>
            </fieldset>

            <!-- 4. trip answers — optional, the guide may ask later -->
            <details class="mr__block mr__more" :open="details_open">
                <summary>{{ $t('admin.tour_manual.block_details') }} <small class="text-muted">· {{ $t('admin.tour_manual.optional') }}</small></summary>
                <div class="row g-3 mt-1">
                    <div class="col-md-6">
                        <label class="form-label" for="mr_exp">{{ $t('admin.tour_trip.col_experience') }}</label>
                        <select id="mr_exp" class="form-select" v-model="form.climbing_experience">
                            <option :value="null">{{ $t('admin.tour_manual.unknown') }}</option>
                            <option v-for="e in ['first_time', 'some', 'experienced']" :key="e" :value="e">{{ $t('shop.tour.trip.exp_' + e) }}</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="mr_tr">{{ $t('admin.tour_trip.col_transfer') }}</label>
                        <select id="mr_tr" class="form-select" v-model="form.transfer">
                            <option :value="null">{{ $t('admin.tour_manual.unknown') }}</option>
                            <option value="tbilisi">{{ $t('shop.tour.trip.transfer_tbilisi') }}</option>
                            <option value="self">{{ $t('shop.tour.trip.transfer_self') }}</option>
                        </select>
                    </div>

                    <div class="col-12" v-if="gear_list.length">
                        <label class="form-label">{{ $t('admin.tour_trip.col_gear') }}</label>
                        <div class="mr__gear" v-for="g in gear_list" :key="g.id">
                            <span>{{ gear_name(g) }}<small v-if="g.rentable && g.rent_price" class="text-muted"> · {{ $t('admin.tour_gear.price_per_day', { price: money(g.rent_price, currency) }) }}</small></span>
                            <div class="btn-group btn-group-sm" role="group">
                                <button type="button" class="btn" :class="!form.gear[g.id] ? 'btn-secondary' : 'btn-outline-secondary'" @click="set_gear(g.id, null)">?</button>
                                <button type="button" class="btn" :class="form.gear[g.id] === 'have' ? 'btn-success' : 'btn-outline-success'" @click="set_gear(g.id, 'have')">{{ $t('admin.tour_manual.gear_have') }}</button>
                                <button type="button" class="btn" :class="form.gear[g.id] === 'need' ? 'btn-warning' : 'btn-outline-warning'" @click="set_gear(g.id, 'need')">{{ $t('admin.tour_manual.gear_need') }}</button>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6" v-else>
                        <label class="form-label" for="mr_gc">{{ $t('admin.tour_trip.col_gear') }}</label>
                        <select id="mr_gc" class="form-select" v-model="form.gear_choice">
                            <option :value="null">{{ $t('admin.tour_manual.unknown') }}</option>
                            <option value="own">{{ $t('admin.tour_manual.gear_own') }}</option>
                            <option value="rent">{{ $t('admin.tour_manual.gear_rent') }}</option>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="mr_en">{{ $t('admin.tour_manual.emergency_name') }}</label>
                        <input id="mr_en" class="form-control" v-model="form.emergency_name" maxlength="120">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="mr_ep">{{ $t('admin.tour_manual.emergency_phone') }}</label>
                        <input id="mr_ep" class="form-control" v-model="form.emergency_phone" maxlength="50">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="mr_health">{{ $t('admin.tour_manual.health_notes') }}</label>
                        <textarea id="mr_health" class="form-control" rows="2" v-model="form.health_notes" maxlength="1000"></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="mr_text">{{ $t('admin.tour_manual.notes') }}</label>
                        <textarea id="mr_text" class="form-control" rows="3" v-model="form.text" maxlength="2000" :placeholder="$t('admin.tour_manual.notes_ph')"></textarea>
                    </div>
                </div>
            </details>

            <!-- 5. status + mails (add only) -->
            <fieldset class="mr__block" v-if="!editing">
                <legend>{{ $t('admin.tour_manual.block_status') }}</legend>
                <div class="form-check form-switch">
                    <input id="mr_conf" class="form-check-input" type="checkbox" v-model="form.confirmed">
                    <label class="form-check-label" for="mr_conf">{{ $t('admin.tour_manual.confirmed') }}</label>
                </div>
                <small class="text-muted d-block mb-2">{{ form.confirmed ? $t('admin.tour_manual.confirmed_hint') : $t('admin.tour_manual.unconfirmed_hint') }}</small>
                <div class="form-check form-switch">
                    <input id="mr_notify" class="form-check-input" type="checkbox" v-model="form.notify_guest" :disabled="!form.email">
                    <label class="form-check-label" for="mr_notify">{{ $t('admin.tour_manual.notify_guest') }}</label>
                </div>
                <small class="text-muted d-block">{{ form.email ? (form.confirmed ? $t('admin.tour_manual.notify_confirmed_hint') : $t('admin.tour_manual.notify_unconfirmed_hint')) : $t('admin.tour_manual.notify_no_email') }}</small>
            </fieldset>

            <div v-if="error" class="alert alert-danger mt-3">{{ error }}</div>

            <div class="mr__foot">
                <button type="button" class="btn btn-outline-secondary" @click="close">{{ $t('common.cancel') }}</button>
                <button type="submit" class="btn btn-primary" :disabled="saving || !tour_id">
                    <span v-if="saving" class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                    {{ editing ? $t('admin.tour_manual.save') : $t('admin.tour_manual.add_btn') }}
                </button>
            </div>
        </form>
    </stack-modal>
</template>

<script>
import { quote_price, money, gear_price } from '../../../../../services/shop/tourPrice.js'

const empty_form = () => ({
    name: '', phone: '', email: '', country: '', city: '',
    source: 'phone', source_note: '',
    check_in: new Date().toISOString().slice(0, 10), days: 1, persons: 1,
    tour_language: null, guide_id: null,
    price_agreed: false, price_total: '',
    climbing_experience: null, transfer: null, gear: {}, gear_choice: null,
    emergency_name: '', emergency_phone: '', health_notes: '', text: '',
    confirmed: true, notify_guest: false, ignore_capacity: false,
});

export default {
    emits: ['saved'],
    data() {
        return {
            is_open: false,
            loaded: false,
            load_error: '',
            tours: [],
            sources: [],
            can_pick_guide: false,
            tour_id: null,
            prices: null,           // get_tour/get_tour_prices: rules, durations, gear, currency
            reservation_id: null,   // set = editing
            editing_tour_title: '',
            form: empty_form(),
            errors: {},
            error: '',
            saving: false,
            details_open: false,
        }
    },
    computed: {
        editing() { return !!this.reservation_id },
        current_tour() { return this.tours.find(t => t.id === this.tour_id) || null },
        currency() { return (this.prices && this.prices.currency) || 'EUR' },
        durations() { return (this.prices && this.prices.durations || []).map(Number) },
        gear_list() { return (this.prices && this.prices.gear) || [] },
        quote() { return this.prices ? quote_price(this.prices.rules, this.form.days, this.form.persons, this.form.transfer === 'tbilisi') : null },
        gear_total() {
            const need = this.gear_list.filter(g => this.form.gear[g.id] === 'need');
            return gear_price(need, this.form.persons, this.form.days).total;
        },
        is_past() { return this.form.check_in && this.form.check_in < new Date().toISOString().slice(0, 10) },
    },
    watch: {
        'form.email'(v) { if (!v) this.form.notify_guest = false },
    },
    methods: {
        money,
        tour_title(t) { return (this.$i18n.locale === 'ka' && t.ka_title) ? t.ka_title : (t.us_title || ('#' + t.id)) },
        gear_name(g) { return (this.$i18n.locale === 'ka' && g.ka_name) ? g.ka_name : g.us_name },
        err(field) {
            const e = this.errors['form_data.' + field];
            return e ? (Array.isArray(e) ? e[0] : e) : '';
        },
        set_gear(id, value) {
            const gear = { ...this.form.gear };
            if (value) gear[id] = value; else delete gear[id];
            this.form.gear = gear;
        },
        reset() {
            this.form = empty_form();
            this.errors = {};
            this.error = '';
            this.prices = null;
            this.details_open = false;
        },
        load_form_data() {
            this.load_error = '';
            return axios.get('/set_tour/manual_reservation/form_data')
                .then(res => {
                    this.tours = res.data.tours || [];
                    this.sources = res.data.sources || [];
                    this.can_pick_guide = !!res.data.can_pick_guide;
                    this.loaded = true;
                })
                .catch(() => { this.load_error = this.$t('admin.tour_manual.load_failed') });
        },
        load_tour() {
            this.prices = null;
            this.form.guide_id = null;
            if (!this.tour_id) return Promise.resolve();
            return axios.get('/get_tour/get_tour_prices/' + this.tour_id)
                .then(res => {
                    this.prices = res.data;
                    // a new booking starts at the tour's shortest duration
                    if (!this.editing && this.durations.length && !this.durations.includes(Number(this.form.days))) {
                        this.form.days = this.durations[0];
                    }
                })
                .catch(() => {});
        },
        // tour_id: preselect (e.g. from the guide's tour); otherwise the only / first choice
        show_add(tour_id = null) {
            this.reservation_id = null;
            this.reset();
            this.is_open = true;
            this.load_form_data().then(() => {
                const ids = this.tours.map(t => t.id);
                this.tour_id = tour_id && ids.includes(Number(tour_id)) ? Number(tour_id) : (ids.length === 1 ? ids[0] : null);
                this.load_tour();
            });
        },
        // r: a reservation row / details payload
        show_edit(r) {
            this.reset();
            this.reservation_id = r.id;
            this.tour_id = r.tour_id;
            this.editing_tour_title = r.tour_title || (r.tour && (r.tour.us_title || r.tour.ka_title)) || '';
            const has = v => v !== null && v !== undefined ? v : '';
            const gear = {};
            (Array.isArray(r.gear_rent) ? r.gear_rent : []).forEach(g => { gear[g.id] = 'need' });
            Object.assign(this.form, {
                name: has(r.name), phone: has(r.phone), email: has(r.email), country: has(r.country), city: has(r.city),
                source: r.source || null, source_note: has(r.source_note),
                check_in: r.check_in ? String(r.check_in).slice(0, 10) : this.form.check_in,
                days: Number(r.days) || 1, persons: Number(r.persons) || 1,
                tour_language: r.tour_language || null,
                price_agreed: !!r.price_manual, price_total: r.price_manual ? r.price_total : '',
                climbing_experience: r.climbing_experience || null, transfer: r.transfer || null,
                gear, gear_choice: ['own', 'rent'].includes(r.gear_choice) ? r.gear_choice : null,
                emergency_name: has(r.emergency_name), emergency_phone: has(r.emergency_phone),
                health_notes: has(r.health_notes), text: has(r.text),
            });
            this.details_open = true;
            this.is_open = true;
            this.load_form_data();
            this.load_tour().then(() => {
                // gear items marked "have" aren't stored: everything not needed counts as "have" once the list is known
                if (r.gear_choice && r.gear_choice !== 'rent' && this.gear_list.length) {
                    const g = { ...this.form.gear };
                    this.gear_list.forEach(item => { if (!g[item.id]) g[item.id] = 'have' });
                    this.form.gear = g;
                }
            });
        },
        close() {
            this.is_open = false;
        },
        save() {
            if (!this.tour_id || this.saving) return;
            this.saving = true;
            this.errors = {};
            this.error = '';
            const f = this.form;
            const form_data = {
                name: f.name, phone: f.phone || null, email: f.email || null, country: f.country || null, city: f.city || null,
                source: f.source, source_note: f.source_note || null,
                check_in: f.check_in, days: f.days, persons: f.persons,
                tour_language: f.tour_language, lang: this.$i18n.locale === 'ka' ? 'ka' : 'us',
                price_total: f.price_agreed && f.price_total !== '' ? f.price_total : null,
                climbing_experience: f.climbing_experience, transfer: f.transfer,
                gear: f.gear, gear_choice: f.gear_choice,
                emergency_name: f.emergency_name || null, emergency_phone: f.emergency_phone || null,
                health_notes: f.health_notes || null, text: f.text || null,
                ignore_capacity: f.ignore_capacity,
            };
            if (!this.editing) {
                Object.assign(form_data, { guide_id: f.guide_id, confirmed: f.confirmed, notify_guest: f.notify_guest });
            }
            const url = this.editing
                ? '/set_tour/manual_reservation/edit/' + this.reservation_id
                : '/set_tour/manual_reservation/add/' + this.tour_id;
            axios.post(url, { form_data })
                .then(res => {
                    this.is_open = false;
                    this.$emit('saved', res.data.id);
                })
                .catch(e => {
                    if (e.response && e.response.status === 422) {
                        this.errors = e.response.data.errors || {};
                        // an error in the optional block → open it so it can be seen
                        if (Object.keys(this.errors).some(k => /gear|transfer|experience|emergency|health|text/.test(k))) this.details_open = true;
                    } else {
                        this.error = (e.response && e.response.data && (e.response.data.message || e.response.data.error)) || this.$t('admin.tour_manual.save_failed');
                    }
                })
                .finally(() => { this.saving = false });
        },
    },
}
</script>

<style scoped>
.mr__lead { color: var(--cg-stone); margin-bottom: 1rem; }
.mr__block { border: 1px solid var(--cg-line, #e5e5e5); border-radius: 12px; padding: .9rem 1rem 1rem; margin-bottom: 1rem; }
.mr__block legend { float: none; width: auto; padding: 0 .4rem; margin: 0; font-size: .85rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--cg-stone); }
.mr__more summary { cursor: pointer; font-weight: 700; color: var(--cg-ink); }
.mr__err { color: var(--bs-danger, #dc3545); font-size: .85rem; margin-top: .25rem; }
.mr__price { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem 1.25rem; margin-top: 1rem; padding: .75rem 1rem; border-radius: 10px; background: var(--cg-accent-soft, rgba(0, 0, 0, .04)); }
.mr__price-label { color: var(--cg-stone); margin-right: .4rem; }
.mr__price-input { max-width: 220px; }
.mr__gear { display: flex; justify-content: space-between; align-items: center; gap: .75rem; padding: .35rem 0; border-bottom: 1px dashed var(--cg-line, #e5e5e5); }
.mr__gear:last-child { border-bottom: 0; }
.mr__warn { flex-basis: 100%; color: var(--bs-warning-text-emphasis, #997404); font-size: .85rem; font-weight: 600; }
.mr__foot { display: flex; justify-content: flex-end; gap: .5rem; margin-top: 1rem; }
</style>
