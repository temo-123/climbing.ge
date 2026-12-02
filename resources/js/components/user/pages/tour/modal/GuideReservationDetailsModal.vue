<template>
    <!-- "My tours reservations" → reservation details for guides (read-only, no admin
         permission needed). GET /set_tour/get_reservation/get_guide_reservation/{id}.
         Guest contacts / message only after the guest confirmed.
         docs/FUNCTIONS_DOCS/shop/tour_guides.md#guide-role--guide-page -->
    <stack-modal
        :show="is_modal_show"
        :title="$t('admin.guide_reservation.title', { id: reservation_id || '' })"
        size="lg"
        @close="close_modal"
        :saveButton="{ visible: false }"
        :cancelButton="{ visible: true, title: $t('common.close'), btnClass: { 'btn btn-secondary': true } }"
    >
        <div class="gr">
            <div v-if="loading" class="text-center py-5"><div class="spinner-border text-primary" role="status"></div></div>
            <div v-else-if="error" class="alert alert-danger">{{ error }}</div>

            <template v-else-if="r">
                <!-- status -->
                <div class="gr__status" :class="status.cls">
                    <i :class="'fa ' + status.icon" aria-hidden="true"></i>
                    <div>
                        <strong>{{ status.text }}</strong>
                        <small v-if="r.check_in">{{ long_date(r.check_in) }} · {{ relative(r.check_in) }}</small>
                    </div>
                    <span v-if="r.is_mine" class="gr__badge">{{ $t('admin.tour_guides.assigned_to_me') }}</span>
                </div>

                <div class="gr__grid">
                    <!-- trip -->
                    <section class="gr__card">
                        <h4><i class="fa fa-compass" aria-hidden="true"></i> {{ $t('admin.tour.rd_tour') }}</h4>
                        <template v-if="r.tour">
                            <button type="button" class="gr__link" @click="$emit('show_tour', r.tour.id)">{{ tour_title }}</button>
                            <small v-if="!r.tour.published" class="gr__muted ms-1">({{ $t('admin.tour.rd_unpublished') }})</small>
                        </template>
                        <span v-else-if="r.tour_title">{{ (ka && r.tour_title_ka) || r.tour_title }} <small class="gr__muted">({{ $t('admin.tour.rd_tour_deleted') }})</small></span>
                        <span v-else>—</span>
                        <dl class="gr__facts">
                            <template v-if="tour_location">
                                <dt>{{ $t('admin.tour.rd_location') }}</dt><dd v-html="tour_location"></dd>
                            </template>
                            <dt>{{ $t('admin.tour.check_in_col') }}</dt><dd>{{ r.check_in ? long_date(r.check_in) : '—' }}</dd>
                            <dt>{{ $t('admin.tour.rd_duration') }}</dt><dd>{{ r.days ? (Number(r.days) === 1 ? $t('shop.tour.calc.one_day') : $t('shop.tour.calc.n_days', { n: r.days })) : '—' }}</dd>
                            <dt>{{ $t('admin.tour.persons_col') }}</dt><dd>{{ r.persons || '—' }}</dd>
                            <dt>{{ $t('shop.tour.lang.label') }}</dt><dd>{{ r.tour_language ? $t('shop.tour.lang.' + r.tour_language) : '—' }}</dd>
                            <dt>{{ $t('admin.tour.rd_price') }}</dt>
                            <dd>
                                <strong v-if="r.price_total !== null">{{ money(r.price_total, r.price_currency) }}</strong>
                                <span v-else>{{ $t('shop.tour.calc.on_request') }}</span>
                                <small v-if="per_person" class="gr__muted d-block">{{ $t('shop.tour.calc.per_person', { price: per_person }) }}</small>
                            </dd>
                            <template v-if="r.commission_percent">
                                <dt>{{ $t('admin.tour_fee.fee') }}</dt>
                                <dd :class="r.commission_paid_at ? 'text-success' : 'text-danger'">
                                    {{ r.commission_amount !== null ? money(r.commission_amount, r.price_currency) : r.commission_percent + '%' }}
                                    · {{ r.commission_paid_at ? $t('admin.tour_fee.paid') : $t('admin.tour_fee.unpaid') }}
                                </dd>
                            </template>
                            <dt>{{ $t('admin.tour_fee.completed') }}</dt>
                            <dd>{{ r.completed_at ? '✓ ' + short_date(r.completed_at) : '—' }}</dd>
                        </dl>
                    </section>

                    <!-- guest -->
                    <section class="gr__card">
                        <h4><i class="fa fa-user" aria-hidden="true"></i> {{ $t('admin.tour.rd_reserver') }}</h4>
                        <strong class="gr__name">{{ r.name || '—' }}</strong>
                        <template v-if="r.verified">
                            <dl class="gr__facts">
                                <template v-if="r.phone"><dt>{{ $t('admin.tour.rd_phone') }}</dt><dd><a :href="'tel:' + r.phone">{{ r.phone }}</a></dd></template>
                                <template v-if="r.email"><dt>{{ $t('common.email') }}</dt><dd><a :href="'mailto:' + r.email">{{ r.email }}</a></dd></template>
                                <template v-if="r.country || r.city"><dt>{{ $t('admin.tour.rd_from') }}</dt><dd>{{ [r.city, r.country].filter(Boolean).join(', ') }}</dd></template>
                            </dl>
                            <div class="gr__actions">
                                <a v-if="r.phone" :href="'tel:' + r.phone" class="btn btn-sm btn-success"><i class="fa fa-phone" aria-hidden="true"></i> {{ $t('admin.tour.rd_call') }}</a>
                                <a v-if="r.email" :href="mail_link" class="btn btn-sm btn-outline-primary"><i class="fa fa-envelope-o" aria-hidden="true"></i> {{ $t('common.email') }}</a>
                            </div>
                            <h5 class="gr__sub">{{ $t('admin.tour.rd_message') }}</h5>
                            <p v-if="r.text" class="gr__msg">“{{ r.text }}”</p>
                            <p v-else class="gr__muted mb-0">{{ $t('admin.tour.rd_no_message') }}</p>
                        </template>
                        <p v-else class="gr__wait"><i class="fa fa-hourglass-half" aria-hidden="true"></i> {{ $t('admin.guide_page.waiting') }}</p>
                    </section>
                </div>

                <!-- guides -->
                <section class="gr__card mt-3">
                    <h4><i class="fa fa-users" aria-hidden="true"></i> {{ $t('admin.tour_guides.guide_in_charge') }}</h4>
                    <p v-if="r.guide" class="mb-2">
                        <strong>{{ r.guide.name }}</strong>
                        <span v-if="main_guide_id === r.guide.id" class="gr__badge is-gold ms-1">★ {{ $t('admin.tour_guides.general') }}</span>
                        <small class="gr__contact">
                            <a v-if="r.guide.phone" :href="'tel:' + r.guide.phone">{{ r.guide.phone }}</a>
                            <a v-if="r.guide.email" :href="'mailto:' + r.guide.email">{{ r.guide.email }}</a>
                        </small>
                    </p>
                    <p v-else class="gr__muted">{{ $t('admin.tour.rd_no_guide') }}</p>
                    <p v-if="other_guides.length" class="gr__muted mb-0">
                        {{ $t('admin.tour_guides.guides') }}:
                        <span v-for="(g, i) in other_guides" :key="g.id">{{ i ? ', ' : '' }}{{ g.name }}<template v-if="g.is_main"> ★</template></span>
                    </p>

                    <template v-if="r.guide_history && r.guide_history.length">
                        <h5 class="gr__sub">{{ $t('admin.guide_reservation.history') }}</h5>
                        <ul class="gr__history">
                            <li v-for="h in r.guide_history" :key="h.id">
                                {{ h.from || '—' }} → <strong>{{ h.to || '—' }}</strong>
                                <span class="gr__muted"> · {{ short_date(h.at) }}<template v-if="h.by"> · {{ h.by }}</template></span>
                                <em v-if="h.note"> “{{ h.note }}”</em>
                            </li>
                        </ul>
                    </template>
                </section>

                <p class="gr__muted small mt-2 mb-0">
                    {{ $t('admin.tour.rd_made') }} {{ short_date(r.created_at) }}<template v-if="r.verified_at"> · {{ $t('admin.tour.verified_at_col') }} {{ short_date(r.verified_at) }}</template>
                </p>
            </template>
        </div>
    </stack-modal>
</template>

<script>
import { money } from '../../../../../services/shop/tourPrice.js'

export default {
    name: 'GuideReservationDetailsModal',
    emits: ['show_tour'],
    data() {
        return { is_modal_show: false, loading: false, error: '', reservation_id: null, r: null };
    },
    computed: {
        locale() { return this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB'; },
        ka() { return this.$i18n.locale === 'ka'; },
        tour_title() { const t = this.r && this.r.tour; return t ? (this.ka ? t.ka_title : t.us_title) || t.us_title : ''; },
        tour_location() { const t = this.r && this.r.tour; return t ? (this.ka ? t.ka_location : t.us_location) || t.us_location || '' : ''; },
        per_person() {
            const d = this.r && this.r.price_details;
            return d && d.price_type === 'per_group' && d.per_person && Number(d.persons) > 1 ? money(d.per_person, this.r.price_currency) : '';
        },
        main_guide_id() { const g = ((this.r && this.r.tour_guides) || []).find(x => x.is_main); return g ? g.id : null; },
        other_guides() { return ((this.r && this.r.tour_guides) || []).filter(g => !this.r.guide || g.id !== this.r.guide.id); },
        upcoming() { const d = this.parse(this.r && this.r.check_in); const t = new Date(); t.setHours(0, 0, 0, 0); return !d || d >= t; },
        status() {
            if (!this.r) return {};
            if (this.r.completed_at) return { cls: 'is-done', icon: 'fa-flag-checkered', text: this.$t('admin.tour_fee.completed') };
            if (!this.upcoming) return { cls: 'is-past', icon: 'fa-history', text: this.$t('admin.tour.rd_status_past') };
            if (this.r.verified) return { cls: 'is-ok', icon: 'fa-check-circle', text: this.$t('admin.tour.rd_status_confirmed') };
            return { cls: 'is-wait', icon: 'fa-hourglass-half', text: this.$t('admin.tour.rd_status_waiting') };
        },
        mail_link() {
            const subject = this.$t('admin.tour.rd_mail_subject', { tour: this.tour_title });
            return 'mailto:' + this.r.email + '?subject=' + encodeURIComponent(subject);
        },
    },
    methods: {
        show_modal(id) {
            Object.assign(this, { is_modal_show: true, loading: true, error: '', reservation_id: id, r: null });
            axios.get('/set_tour/get_reservation/get_guide_reservation/' + id)
                .then(res => { this.r = res.data; })
                .catch(() => { this.error = this.$t('admin.tour.failed_load_data'); })
                .finally(() => { this.loading = false; });
        },
        close_modal() { this.is_modal_show = false; this.r = null; },
        money(v, c) { return money(v, c); },
        parse(v) { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(v || '')); return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null; },
        long_date(v) { const d = this.parse(v); return d ? d.toLocaleDateString(this.locale, { weekday: 'short', day: 'numeric', month: 'long', year: 'numeric' }) : ''; },
        short_date(v) { const d = v ? new Date(v) : null; return d && !isNaN(d) ? d.toLocaleDateString(this.locale, { day: 'numeric', month: 'short', year: 'numeric' }) : ''; },
        relative(v) {
            const d = this.parse(v); if (!d) return '';
            const t = new Date(); t.setHours(0, 0, 0, 0);
            const n = Math.round((d - t) / 86400000);
            if (n === 0) return this.$t('admin.tour.rd_today');
            return n > 0 ? this.$t('admin.tour.rd_in_days', { n }) : this.$t('admin.tour.rd_days_ago', { n: -n });
        },
    },
}
</script>

<style scoped>
.gr__status { display: flex; align-items: center; gap: .75rem; padding: .75rem 1rem; margin-bottom: 1rem; border-radius: var(--cg-r); border: 1px solid var(--cg-line); border-left: 4px solid var(--cg-stone); }
.gr__status > i { font-size: 1.5rem; color: var(--cg-stone); }
.gr__status > div { display: flex; flex-direction: column; flex: 1; }
.gr__status small { color: var(--cg-stone); }
.gr__status.is-ok { border-left-color: #2e9d57; } .gr__status.is-ok > i { color: #2e9d57; }
.gr__status.is-wait { border-left-color: #e0a100; background: #fff8e6; } .gr__status.is-wait > i { color: #e0a100; }
.gr__status.is-done { border-left-color: var(--cg-accent); } .gr__status.is-done > i { color: var(--cg-accent); }
.gr__grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
.gr__card { padding: 1rem 1.1rem; border: 1px solid var(--cg-line); border-radius: var(--cg-r); background: var(--cg-surface, #fff); }
.gr__card h4 { display: flex; align-items: center; gap: .45rem; margin: 0 0 .6rem; font-size: .8rem; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; color: var(--cg-stone); }
.gr__sub { margin: .9rem 0 .35rem; font-size: .75rem; font-weight: 800; text-transform: uppercase; letter-spacing: .04em; color: var(--cg-stone); }
.gr__facts { display: grid; grid-template-columns: auto 1fr; gap: .3rem .9rem; margin: .6rem 0 0; font-size: .9rem; }
.gr__facts dt { color: var(--cg-stone); font-weight: 600; }
.gr__facts dd { margin: 0; color: var(--cg-ink); }
.gr__facts dd :deep(p) { margin: 0; }
.gr__link { padding: 0; border: 0; background: none; color: var(--cg-ink); font-weight: 700; text-align: left; cursor: pointer; }
.gr__link:hover { color: var(--cg-accent); text-decoration: underline; }
.gr__name { font-size: 1.05rem; color: var(--cg-ink); }
.gr__actions { display: flex; gap: .4rem; margin-top: .6rem; }
.gr__msg { margin: 0; font-style: italic; color: var(--cg-ink); white-space: pre-line; }
.gr__wait { margin: .6rem 0 0; padding: .5rem .7rem; border-radius: var(--cg-r-sm, .5rem); background: #fff8e6; color: #7a5a00; font-size: .9rem; }
.gr__badge { padding: .1rem .55rem; border-radius: 999px; background: var(--cg-accent); color: #fff; font-size: .72rem; font-weight: 700; white-space: nowrap; }
.gr__badge.is-gold { background: #ffc233; color: #5a4300; }
.gr__contact { display: inline-flex; flex-wrap: wrap; gap: .6rem; margin-left: .5rem; }
.gr__history { margin: 0; padding-left: 1.1rem; font-size: .88rem; }
.gr__muted { color: var(--cg-stone); }
@media (max-width: 767.98px) {
    .gr__grid { grid-template-columns: 1fr; }
}
</style>
