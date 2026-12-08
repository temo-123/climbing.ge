<template>
    <StackModal v-model="is_open" :title="r ? $t('admin.gear_rental.rental_title', { id: r.id }) : ''" size="xl" @close="is_open = false">
        <div v-if="loading && !r" class="text-center py-4"><span class="spinner-border text-primary" aria-hidden="true"></span></div>

        <div v-else-if="r" class="rd">
            <!-- status -->
            <div class="rd__status" :class="'is-' + state">
                <i class="fa" :class="state_icon" aria-hidden="true"></i>
                <div>
                    <strong>{{ state_title }}</strong>
                    <span>{{ state_text }}</span>
                </div>
                <span class="rd__badges">
                    <span v-if="r.is_partly_back" class="badge text-bg-info">{{ $t('admin.gear_rental.partly_back', { n: r.pieces_out }) }}</span>
                    <span v-if="r.late_days" class="badge text-bg-danger">{{ $t('admin.gear_rental.late_days', { n: r.late_days }, r.late_days) }}</span>
                    <span class="badge" :class="r.is_paid ? 'text-bg-success' : 'text-bg-warning'">{{ r.is_paid ? $t('admin.gear_rental.paid') : $t('admin.gear_rental.unpaid') }}</span>
                    <span v-if="r.deposit" class="badge" :class="r.deposit_returned ? 'text-bg-secondary' : 'text-bg-info'">
                        {{ $t('admin.gear_rental.deposit') }} {{ money(r.deposit) }} · {{ r.deposit_returned ? $t('admin.gear_rental.deposit_returned') : $t('admin.gear_rental.deposit_held') }}
                    </span>
                </span>
            </div>

            <div class="row g-4">
                <!-- renter -->
                <div class="col-lg-5">
                    <h3 class="rd__h">{{ $t('admin.gear_rental.renter_title') }}</h3>
                    <dl class="rd__dl">
                        <dt>{{ $t('common.name') }}</dt><dd>{{ r.renter }}</dd>
                        <dt>{{ $t('admin.gear_rental.phone_col') }}</dt><dd><a :href="'tel:' + r.phone">{{ r.phone }}</a></dd>
                        <template v-if="r.email"><dt>{{ $t('common.email') }}</dt><dd class="text-break"><a :href="'mailto:' + r.email">{{ r.email }}</a></dd></template>
                        <template v-if="r.id_number"><dt>{{ $t('admin.gear_rental.id_number') }}</dt><dd>{{ r.id_number }}</dd></template>
                        <dt>{{ $t('admin.gear_rental.mail_lang') }}</dt><dd>{{ r.lang === 'us' ? 'English' : 'ქართული' }}</dd>
                        <dt>{{ $t('admin.gear_rental.account') }}</dt>
                        <dd>
                            <span v-if="r.user" class="text-success fw-semibold"><i class="fa fa-link" aria-hidden="true"></i> {{ r.user.name }} {{ r.user.surname }} #{{ r.user.id }}</span>
                            <span v-else class="text-muted">{{ $t('admin.gear_rental.not_registered') }}</span>
                        </dd>
                    </dl>

                    <h3 class="rd__h">{{ $t('admin.gear_rental.id_card') }}</h3>
                    <IdCardImage v-if="r.has_id_card" :rental_id="r.id" :version="card_version" />
                    <p v-else-if="r.id_card_deleted_at" class="text-muted small">{{ $t('admin.gear_rental.id_card_auto_deleted', { date: date(r.id_card_deleted_at) }) }}</p>
                    <p v-else class="text-muted small">{{ $t('admin.gear_rental.no_id_card') }}</p>
                    <div v-if="$can('edit', 'gear_rental')" class="mt-2">
                        <IdCardCapture v-if="new_card_open" ref="capture" @update:file="upload_card" />
                        <div v-else class="d-flex gap-2 flex-wrap">
                            <button type="button" class="btn btn-sm btn-outline-secondary" @click="new_card_open = true">
                                <i class="fa fa-camera" aria-hidden="true"></i> {{ r.has_id_card ? $t('admin.gear_rental.id_card_replace') : $t('admin.gear_rental.id_card_add') }}
                            </button>
                            <button v-if="r.has_id_card" type="button" class="btn btn-sm btn-outline-danger" @click="del_card">
                                <i class="fa fa-trash" aria-hidden="true"></i> {{ $t('admin.gear_rental.id_card_remove') }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- rental -->
                <div class="col-lg-7">
                    <h3 class="rd__h">{{ $t('admin.gear_rental.period_title') }}</h3>
                    <dl class="rd__dl">
                        <dt>{{ $t('admin.gear_rental.warehouse') }}</dt><dd>{{ r.warehouse_name || '—' }}</dd>
                        <dt>{{ $t('admin.gear_rental.start_label') }}</dt><dd>{{ date(r.start_at) }}</dd>
                        <dt>{{ $t('admin.gear_rental.days_label') }}</dt><dd>{{ period(r.days) }}</dd>
                        <dt>{{ $t('admin.gear_rental.due_col') }}</dt><dd :class="{ 'text-danger fw-bold': r.is_overdue }">{{ date(r.due_at) }}</dd>
                        <template v-if="r.returned_at"><dt>{{ $t('admin.gear_rental.returned_at') }}</dt><dd>{{ date(r.returned_at) }}</dd></template>
                        <template v-if="r.creator"><dt>{{ $t('admin.gear_rental.created_by') }}</dt><dd>{{ r.creator.name }} {{ r.creator.surname }} · {{ date(r.created_at) }}</dd></template>
                    </dl>

                    <h3 class="rd__h">{{ $t('admin.gear_rental.gear_title') }}</h3>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th>{{ $t('admin.gear_rental.gear_col') }}</th>
                                    <th class="text-end">{{ $t('admin.gear_rental.qty_col') }}</th>
                                    <th v-if="has_return_data" class="text-end">{{ $t('admin.gear_rental.back_col') }}</th>
                                    <th class="text-end">{{ $t('admin.gear_rental.unit_price_col', { period: period(r.days) }) }}</th>
                                    <th class="text-end">{{ $t('admin.gear_rental.line_total_col') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="i in r.items" :key="i.id">
                                    <td>{{ i.gear_name }}<small v-if="i.damage_note" class="d-block text-danger">{{ i.damage_note }}</small></td>
                                    <td class="text-end">{{ i.quantity }}</td>
                                    <td v-if="has_return_data" class="text-end">
                                        {{ i.returned_quantity }}<span v-if="i.lost_quantity" class="text-danger"> · {{ $t('admin.gear_rental.lost_n', { n: i.lost_quantity }) }}</span><span v-if="r.status === 'active' && i.outstanding" class="text-warning"> · {{ $t('admin.gear_rental.out_n', { n: i.outstanding }) }}</span>
                                    </td>
                                    <td class="text-end">{{ money(i.unit_price) }}</td>
                                    <td class="text-end">{{ money(i.line_total) }}</td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr v-if="r.discount"><td :colspan="cols" class="text-end">{{ $t('admin.gear_rental.discount') }}</td><td class="text-end">−{{ money(r.discount) }}</td></tr>
                                <tr><th :colspan="cols" class="text-end">{{ $t('admin.gear_rental.total_col') }}</th><th class="text-end">{{ money(r.total) }}</th></tr>
                                <tr v-if="r.late_fee"><td :colspan="cols" class="text-end">{{ $t('admin.gear_rental.late_fee') }}</td><td class="text-end">{{ money(r.late_fee) }}</td></tr>
                                <tr v-if="r.damage_charge"><td :colspan="cols" class="text-end">{{ $t('admin.gear_rental.damage_charge') }}</td><td class="text-end">{{ money(r.damage_charge) }}</td></tr>
                                <tr v-if="r.late_fee || r.damage_charge"><th :colspan="cols" class="text-end">{{ $t('admin.gear_rental.grand_total') }}</th><th class="text-end">{{ money(r.grand_total) }}</th></tr>
                                <tr v-if="r.deposit_kept"><td :colspan="cols" class="text-end">{{ $t('admin.gear_rental.deposit_kept') }}</td><td class="text-end">{{ money(r.deposit_kept) }}</td></tr>
                            </tfoot>
                        </table>
                    </div>
                    <p v-if="r.notes" class="rd__notes"><i class="fa fa-sticky-note-o" aria-hidden="true"></i> {{ r.notes }}</p>
                    <p v-if="r.return_note" class="rd__notes"><i class="fa fa-undo" aria-hidden="true"></i> {{ r.return_note }}</p>

                    <!-- return: all at once or a part now; scan a code to count a piece back -->
                    <div v-if="r.status === 'active' && $can('edit', 'gear_rental')" ref="return_box" class="rd__return">
                        <h3 class="rd__h mb-2">{{ $t('admin.gear_rental.return_title') }}</h3>
                        <div class="input-group input-group-sm mb-2 rd__scan">
                            <span class="input-group-text"><i class="fa fa-barcode" aria-hidden="true"></i></span>
                            <input type="text" class="form-control" v-model.trim="scan" :placeholder="$t('admin.gear_rental.scan_back_placeholder')" :aria-label="$t('admin.gear_rental.scan_back_placeholder')" @keydown.enter.prevent="scan_back">
                        </div>
                        <small v-if="scan_msg" class="d-block mb-2" :class="scan_ok ? 'text-success' : 'text-danger'">{{ scan_msg }}</small>
                        <table class="table table-sm align-middle mb-2">
                            <thead>
                                <tr>
                                    <th>{{ $t('admin.gear_rental.gear_col') }}</th>
                                    <th class="text-end">{{ $t('admin.gear_rental.out_col') }}</th>
                                    <th class="rd__num">{{ $t('admin.gear_rental.back_now_col') }}</th>
                                    <th class="rd__num">{{ $t('admin.gear_rental.lost_col') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template v-for="line in ret.items" :key="line.id">
                                    <tr v-if="line.out > 0">
                                        <td>{{ line.name }}</td>
                                        <td class="text-end">{{ line.out }}</td>
                                        <td><input type="number" min="0" :max="line.out" class="form-control form-control-sm" v-model.number="line.returned" :aria-label="$t('admin.gear_rental.back_now_col')"></td>
                                        <td><input type="number" min="0" :max="line.out" class="form-control form-control-sm" v-model.number="line.lost" :aria-label="$t('admin.gear_rental.lost_col')"></td>
                                    </tr>
                                    <tr v-if="line.out > 0 && (line.lost > 0 || line.show_note)">
                                        <td colspan="4"><input type="text" class="form-control form-control-sm" v-model.trim="line.damage_note" maxlength="500" :placeholder="$t('admin.gear_rental.damage_note_placeholder')" :aria-label="$t('admin.gear_rental.damage_note_placeholder')"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <button type="button" class="btn btn-link btn-sm p-0" @click="all_back">{{ $t('admin.gear_rental.all_back') }}</button>
                            <button type="button" class="btn btn-link btn-sm p-0" @click="ret.items.forEach(l => l.show_note = true)">{{ $t('admin.gear_rental.add_damage_note') }}</button>
                        </div>

                        <div class="row g-2">
                            <div class="col-sm-4">
                                <label class="form-label small mb-1" for="rd_late">{{ $t('admin.gear_rental.late_fee') }}</label>
                                <div class="input-group input-group-sm">
                                    <input id="rd_late" type="number" min="0" step="0.01" class="form-control" v-model="ret.late_fee">
                                    <span class="input-group-text">₾</span>
                                </div>
                                <small v-if="r.late_days" class="text-muted">{{ $t('admin.gear_rental.late_suggested', { n: r.late_days, amount: money(r.late_fee_suggested) }) }}</small>
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label small mb-1" for="rd_damage">{{ $t('admin.gear_rental.damage_charge') }}</label>
                                <div class="input-group input-group-sm">
                                    <input id="rd_damage" type="number" min="0" step="0.01" class="form-control" v-model="ret.damage_charge">
                                    <span class="input-group-text">₾</span>
                                </div>
                            </div>
                            <div v-if="r.deposit" class="col-sm-4">
                                <label class="form-label small mb-1" for="rd_kept">{{ $t('admin.gear_rental.deposit_kept') }}</label>
                                <div class="input-group input-group-sm">
                                    <input id="rd_kept" type="number" min="0" :max="r.deposit" step="0.01" class="form-control" v-model="ret.deposit_kept">
                                    <span class="input-group-text">₾</span>
                                </div>
                                <small class="text-muted">{{ $t('admin.gear_rental.deposit_give_back', { amount: money(deposit_back) }) }}</small>
                            </div>
                        </div>
                        <input type="text" class="form-control form-control-sm mt-2" v-model.trim="ret.return_note" maxlength="5000" :placeholder="$t('admin.gear_rental.return_note_placeholder')" :aria-label="$t('admin.gear_rental.return_note_placeholder')">

                        <div class="rd__to-pay mt-2" v-if="to_pay > 0">
                            {{ $t('admin.gear_rental.to_pay_now', { amount: money(to_pay) }) }}
                        </div>
                        <div class="form-check mt-2">
                            <input id="rd_paid" class="form-check-input" type="checkbox" v-model="return_paid" :disabled="r.is_paid">
                            <label for="rd_paid" class="form-check-label">{{ $t('admin.gear_rental.return_paid', { amount: money(r.total) }) }}</label>
                        </div>
                        <div v-if="r.deposit && all_coming_back" class="form-check">
                            <input id="rd_dep" class="form-check-input" type="checkbox" v-model="return_deposit">
                            <label for="rd_dep" class="form-check-label">{{ $t('admin.gear_rental.return_deposit', { amount: money(deposit_back) }) }}</label>
                        </div>
                        <button type="button" class="btn btn-success mt-2" :disabled="busy || !any_change" @click="do_return">
                            <i class="fa fa-check" aria-hidden="true"></i> {{ all_coming_back ? $t('admin.gear_rental.return_btn') : $t('admin.gear_rental.partial_return_btn', { n: pieces_now }) }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <template #footer>
            <div class="modal-footer" v-if="r">
                <button v-if="$can('del', 'gear_rental')" type="button" class="btn btn-outline-danger" :disabled="busy" @click="del">
                    <i class="fa fa-trash" aria-hidden="true"></i> {{ $t('common.delete') }}
                </button>
                <div class="me-auto d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-secondary" @click="print" :title="$t('admin.gear_rental.print_receipt')">
                        <i class="fa fa-print" aria-hidden="true"></i> {{ $t('admin.gear_rental.print_receipt') }}
                    </button>
                    <button type="button" class="btn btn-outline-secondary" :disabled="busy || !r.email" @click="email_receipt" :title="r.email ? r.email : $t('admin.gear_rental.no_email')">
                        <i class="fa fa-envelope-o" aria-hidden="true"></i> {{ $t('admin.gear_rental.email_receipt') }}
                    </button>
                    <button v-if="$can('add', 'gear_rental')" type="button" class="btn btn-outline-primary" @click="rent_again">
                        <i class="fa fa-repeat" aria-hidden="true"></i> {{ $t('admin.gear_rental.rent_again') }}
                    </button>
                </div>
                <template v-if="$can('edit', 'gear_rental')">
                    <button v-if="r.status === 'active'" type="button" class="btn btn-outline-secondary" :disabled="busy" @click="cancel">
                        {{ $t('admin.gear_rental.cancel_rental') }}
                    </button>
                    <button type="button" class="btn btn-outline-success" :disabled="busy" @click="toggle_paid">
                        {{ r.is_paid ? $t('admin.gear_rental.mark_unpaid') : $t('admin.gear_rental.mark_paid') }}
                    </button>
                    <button type="button" class="btn btn-primary" :disabled="busy" @click="edit">
                        <i class="fa fa-pencil" aria-hidden="true"></i> {{ $t('common.edit') }}
                    </button>
                </template>
            </div>
        </template>
    </StackModal>
</template>

<script>
import StackModal from '../../../global_components/modals/StackModal.vue'
import IdCardImage from './IdCardImage.vue'
import IdCardCapture from './IdCardCapture.vue'
import { rental_money, period_label } from './rentalFormat.js'
import { print_receipt } from './rentalReceipt.js'

export default {
    name: 'RentalDetailsModal',
    components: { StackModal, IdCardImage, IdCardCapture },
    props: {
        gear: { type: Array, default: () => [] },   // for scan codes
    },
    emits: ['edit', 'changed', 'rent-again'],
    data() {
        return {
            is_open: false, loading: false, busy: false, r: null,
            return_paid: true, return_deposit: true, new_card_open: false, card_version: 0,
            ret: { items: [], late_fee: '', damage_charge: '', deposit_kept: '', return_note: '' },
            scan: '', scan_msg: '', scan_ok: false,
        }
    },
    computed: {
        has_return_data() {
            return !!this.r && (this.r.items || []).some(i => i.returned_quantity || i.lost_quantity)
        },
        cols() { return this.has_return_data ? 4 : 3 },
        pieces_now() { return this.ret.items.reduce((s, l) => s + this.n(l.returned) + this.n(l.lost), 0) },
        all_coming_back() { return this.ret.items.every(l => this.n(l.returned) + this.n(l.lost) >= l.out) },
        any_change() {
            return this.pieces_now > 0 || this.n(this.ret.late_fee) > 0 || this.n(this.ret.damage_charge) > 0 || this.ret.items.some(l => l.damage_note)
        },
        // what the renter pays at the desk now: unpaid rental + late fee + damage − deposit kept
        to_pay() {
            if (!this.r) return 0
            const rent = this.r.is_paid ? 0 : Number(this.r.total) || 0
            return Math.max(0, rent + this.n(this.ret.late_fee) + this.n(this.ret.damage_charge) - this.n(this.ret.deposit_kept))
        },
        deposit_back() { return Math.max(0, (Number(this.r && this.r.deposit) || 0) - this.n(this.ret.deposit_kept)) },
        state() {
            if (!this.r) return ''
            if (this.r.status === 'active') return this.r.is_overdue ? 'overdue' : 'active'
            return this.r.status
        },
        state_icon() {
            return { active: 'fa-handshake-o', overdue: 'fa-clock-o', returned: 'fa-check-circle', cancelled: 'fa-ban' }[this.state] || 'fa-circle'
        },
        state_title() {
            return this.$t('admin.gear_rental.status_' + this.state)
        },
        state_text() {
            if (!this.r) return ''
            if (this.state === 'overdue') return this.$t('admin.gear_rental.overdue_since', { date: this.date(this.r.due_at) })
            if (this.state === 'active') return this.$t('admin.gear_rental.due_back', { date: this.date(this.r.due_at) })
            if (this.state === 'returned') return this.$t('admin.gear_rental.returned_on', { date: this.date(this.r.returned_at) })
            return ''
        },
    },
    methods: {
        n(v) { const x = Number(v); return isNaN(x) || x < 0 ? 0 : x },
        money(v) { return rental_money(v) },
        reset_return() {
            const r = this.r
            this.ret = {
                items: (r.items || []).map(i => ({ id: i.id, gear_id: i.rental_gear_id, name: i.gear_name, out: i.outstanding, returned: i.outstanding, lost: 0, damage_note: '', show_note: false })),
                late_fee: r.late_fee ? r.late_fee : (r.late_fee_suggested ? r.late_fee_suggested : ''),
                damage_charge: r.damage_charge || '',
                deposit_kept: r.deposit_kept || '',
                return_note: r.return_note || '',
            }
            this.scan = ''
            this.scan_msg = ''
        },
        all_back() { this.ret.items.forEach(l => { l.returned = l.out; l.lost = 0 }) },
        // scanner types the gear code + Enter → one more piece back (first scan starts the count from 0)
        scan_back() {
            const code = this.scan.toLowerCase()
            this.scan = ''
            if (!code) return
            const g = this.gear.find(x => x.code && String(x.code).toLowerCase() === code)
            const line = g && this.ret.items.find(l => l.gear_id === g.id && l.out > 0)
            if (!line) { this.scan_ok = false; this.scan_msg = this.$t('admin.gear_rental.scan_not_on_rental', { code }); return }
            if (!this._scanning) { this.ret.items.forEach(l => { l.returned = 0 }); this._scanning = true }
            if (this.n(line.returned) + this.n(line.lost) < line.out) line.returned = this.n(line.returned) + 1
            this.scan_ok = true
            this.scan_msg = this.$t('admin.gear_rental.scan_counted', { name: line.name, n: line.returned, of: line.out })
        },
        print() {
            if (!print_receipt(this.r, this.r.shop || {})) this.$bus.$emit('toast', { type: 'warning', message: this.$t('admin.gear_rental.popup_blocked') })
        },
        email_receipt() {
            this.busy = true
            axios.post('/set_gear_rental/send_receipt/' + this.r.id)
                .then(res => this.$bus.$emit('toast', { type: 'success', message: this.$t('admin.gear_rental.receipt_sent', { email: res.data.email }) }))
                .catch(() => {})
                .finally(() => { this.busy = false })
        },
        rent_again() {
            const r = this.r
            this.is_open = false
            this.$emit('rent-again', {
                user_id: r.user_id, name: r.name, surname: r.surname, email: r.email || '', phone: r.phone, id_number: r.id_number || '', lang: r.lang || 'ka',
                rental_warehouse_id: r.rental_warehouse_id, days: r.days,
                items: (r.items || []).filter(i => i.rental_gear_id).map(i => ({ gear_id: i.rental_gear_id, quantity: i.quantity })),
            })
        },
        // open on the return box (list row "Return" button)
        open_return(id) {
            this.open(id)
            this.$nextTick(() => setTimeout(() => { if (this.$refs.return_box) this.$refs.return_box.scrollIntoView({ behavior: 'smooth', block: 'center' }) }, 400))
        },
        period(d) { return period_label(this.$t, d) },
        date(v) {
            if (!v) return '—'
            const d = new Date(String(v).replace(' ', 'T'))
            return isNaN(d.getTime()) ? v : d.toLocaleString(this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
        },
        open(id) {
            this.is_open = true
            this.new_card_open = false
            if (!this.r || this.r.id !== Number(id)) this.r = null
            this.load(id)
        },
        load(id) {
            this.loading = true
            return axios.get('/set_gear_rental/rental/' + id)
                .then(res => {
                    this.r = res.data
                    this.return_paid = true
                    this.return_deposit = true
                    this._scanning = false
                    this.reset_return()
                })
                .catch(() => { this.is_open = false })
                .finally(() => { this.loading = false })
        },
        after(msg) {
            if (msg) this.$bus.$emit('toast', { type: 'success', message: this.$t(msg) })
            this.$emit('changed')
            return this.load(this.r.id)
        },
        do_return() {
            this.busy = true
            const all = this.all_coming_back
            axios.post('/set_gear_rental/return_rental/' + this.r.id, {
                items: this.ret.items.filter(l => l.out > 0).map(l => ({ id: l.id, returned: this.n(l.returned), lost: this.n(l.lost), damage_note: l.damage_note || null })),
                late_fee: this.ret.late_fee === '' ? 0 : this.n(this.ret.late_fee),
                damage_charge: this.ret.damage_charge === '' ? 0 : this.n(this.ret.damage_charge),
                deposit_kept: this.ret.deposit_kept === '' ? 0 : Math.min(this.n(this.ret.deposit_kept), Number(this.r.deposit) || 0),
                return_note: this.ret.return_note || null,
                paid: this.return_paid,
                deposit_returned: this.return_deposit,
            })
                .then(() => this.after(all ? 'admin.gear_rental.returned_toast' : 'admin.gear_rental.partial_return_toast'))
                .catch(() => {})
                .finally(() => { this.busy = false })
        },
        cancel() {
            if (!confirm(this.$t('admin.gear_rental.confirm_cancel'))) return
            this.busy = true
            axios.post('/set_gear_rental/cancel_rental/' + this.r.id)
                .then(() => this.after('admin.gear_rental.cancelled_toast'))
                .catch(() => {})
                .finally(() => { this.busy = false })
        },
        toggle_paid() {
            this.busy = true
            axios.post('/set_gear_rental/set_paid/' + this.r.id, { paid: !this.r.is_paid })
                .then(() => this.after(null))
                .catch(() => {})
                .finally(() => { this.busy = false })
        },
        edit() {
            this.is_open = false
            this.$emit('edit', this.r.id)
        },
        del() {
            if (!confirm(this.$t('admin.gear_rental.confirm_delete_rental'))) return
            this.busy = true
            axios.delete('/set_gear_rental/del_rental/' + this.r.id)
                .then(() => { this.is_open = false; this.$emit('changed') })
                .catch(() => {})
                .finally(() => { this.busy = false })
        },
        upload_card(file) {
            if (!file) return
            const fd = new FormData()
            fd.append('id_card', file)
            axios.post('/set_gear_rental/upload_id_card/' + this.r.id, fd, { headers: { 'Content-Type': 'multipart/form-data' } })
                .then(() => {
                    this.new_card_open = false
                    this.card_version++
                    this.after('admin.gear_rental.id_card_saved')
                })
                .catch(() => {})
        },
        del_card() {
            if (!confirm(this.$t('admin.gear_rental.confirm_del_id_card'))) return
            axios.delete('/set_gear_rental/del_id_card/' + this.r.id)
                .then(() => this.after('admin.gear_rental.id_card_removed'))
                .catch(() => {})
        },
    },
}
</script>

<style scoped>
.rd__status {
    display: flex; flex-wrap: wrap; align-items: center; gap: .75rem;
    padding: .75rem 1rem; margin-bottom: 1.25rem;
    border-radius: var(--cg-r-lg); border: 1px solid var(--cg-line); border-left-width: 5px; background: var(--cg-chalk);
}
.rd__status > .fa { font-size: 1.5rem; }
.rd__status strong { display: block; }
.rd__status span { font-size: .9rem; }
.rd__status.is-active { border-left-color: var(--cg-accent); }
.rd__status.is-active > .fa { color: var(--cg-accent); }
.rd__status.is-overdue { border-left-color: #dc3545; background: #fdf2f3; }
.rd__status.is-overdue > .fa { color: #dc3545; }
.rd__status.is-returned { border-left-color: #2fa36b; }
.rd__status.is-returned > .fa { color: #2fa36b; }
.rd__status.is-cancelled > .fa { color: var(--cg-muted); }
.rd__badges { margin-left: auto; display: flex; gap: .35rem; flex-wrap: wrap; }
.rd__h { font-size: .8rem; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: var(--cg-muted); margin: 0 0 .5rem; }
.rd__dl { display: grid; grid-template-columns: max-content 1fr; gap: .3rem 1rem; margin-bottom: 1.25rem; }
.rd__dl dt { font-weight: 600; color: var(--cg-stone); }
.rd__dl dd { margin: 0; min-width: 0; }
.rd__notes { padding: .6rem .8rem; border-radius: var(--cg-r); background: #fffaf0; }
.rd__return { margin-top: 1rem; padding: 1rem; border: 1px solid #b9e2cb; border-radius: var(--cg-r-lg); background: #f3fbf6; }
.rd__num { width: 6rem; }
.rd__scan { max-width: 22rem; }
.rd__to-pay { font-weight: 800; font-size: 1.05rem; }
</style>
