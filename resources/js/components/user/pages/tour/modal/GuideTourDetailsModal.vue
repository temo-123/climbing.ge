<template>
    <!-- Tour details (read-only): everything about a tour, also for unpublished tours that
         have no public page. Guide page / My tours reservations, and the admin tours list
         (`admin`: no "my reservations" / my role — editing is in "Manage tour & guides").
         GET /set_tour/get_guide_tour/{id} — docs/FUNCTIONS_DOCS/shop/tour_guides.md#guide-role--guide-page -->
    <stack-modal
        :show="is_modal_show"
        :title="$t('admin.guide_tour.title')"
        size="xl"
        @close="close_modal"
        :saveButton="{ visible: false }"
        :cancelButton="{ visible: true, title: $t('common.close'), btnClass: { 'btn btn-secondary': true } }"
    >
        <div class="gt">
            <div v-if="loading" class="text-center py-5"><div class="spinner-border text-primary" role="status"></div></div>
            <div v-else-if="error" class="alert alert-danger">{{ error }}</div>

            <template v-else-if="tour">
                <header class="gt__head">
                    <div>
                        <h3>{{ txt.title || tour.url_title }}</h3>
                        <p>
                            <span v-if="category">{{ category }}</span>
                            <span v-if="!tour.published" class="gt__badge is-off">{{ $t('admin.tour.rd_unpublished') }}</span>
                            <span v-if="my_role && !admin" class="gt__badge">{{ my_role }}</span>
                        </p>
                    </div>
                    <div class="gt__head-actions">
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button" class="btn" :class="lang === 'us' ? 'btn-primary' : 'btn-outline-secondary'" @click="lang = 'us'">EN</button>
                            <button type="button" class="btn" :class="lang === 'ka' ? 'btn-primary' : 'btn-outline-secondary'" @click="lang = 'ka'">KA</button>
                        </div>
                        <a v-if="tour.public_url" :href="tour.public_url" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">
                            <i class="fa fa-external-link" aria-hidden="true"></i> {{ $t('admin.guide_tour.open_public') }}
                        </a>
                    </div>
                </header>

                <div class="gt__grid">
                    <div class="gt__main">
                        <div v-if="tour.images.length" class="gt__photo">
                            <site-img :src="'/public/images/tour_img/' + tour.images[photo]" :alt="txt.title || tour.url_title" img_class="gt__photo-img" />
                        </div>
                        <div v-if="tour.images.length > 1" class="gt__thumbs">
                            <button v-for="(img, i) in tour.images" :key="img" type="button" class="gt__thumb" :class="{ 'is-on': i === photo }" @click="photo = i">
                                <site-img :src="'/public/images/tour_img/' + img" alt="" />
                            </button>
                        </div>

                        <div v-if="txt.short_description" class="gt__lead" v-html="txt.short_description"></div>
                        <div v-if="txt.text" class="gt__text" v-html="txt.text"></div>
                        <p v-if="!txt.short_description && !txt.text" class="gt__muted">{{ $t('admin.guide_tour.no_text') }}</p>
                    </div>

                    <aside class="gt__side">
                        <section class="gt__card">
                            <h4><i class="fa fa-info-circle" aria-hidden="true"></i> {{ $t('admin.guide_tour.facts') }}</h4>
                            <dl class="gt__facts">
                                <template v-if="txt.location">
                                    <dt>{{ $t('shop.tour.location') }}</dt>
                                    <dd v-html="txt.location"></dd>
                                </template>
                                <dt>{{ $t('shop.tour.duration') }}</dt>
                                <dd v-if="sched.duration">{{ sched.duration === '1' ? $t('shop.tour.calc.one_day') : $t('shop.tour.calc.n_days', { n: sched.duration }) }}</dd>
                                <dd v-else-if="txt.duration" v-html="txt.duration"></dd>
                                <dd v-else>—</dd>
                                <dt>{{ $t('shop.tour.schedule.season') }}</dt>
                                <dd>{{ sched.season || $t('shop.tour.schedule.all_year') }}</dd>
                                <template v-if="weekdays">
                                    <dt>{{ $t('admin.guide_tour.start_days') }}</dt>
                                    <dd>{{ weekdays }}</dd>
                                </template>
                                <template v-if="tour.schedule.lead_days">
                                    <dt>{{ $t('admin.guide_tour.booking') }}</dt>
                                    <dd>{{ $t('shop.tour.schedule.lead', { n: tour.schedule.lead_days }) }}</dd>
                                </template>
                                <template v-if="tour.schedule.max_persons">
                                    <dt>{{ $t('admin.guide_tour.group') }}</dt>
                                    <dd>{{ $t('shop.tour.calc.max_persons', { n: tour.schedule.max_persons }) }}</dd>
                                </template>
                            </dl>
                        </section>

                        <section class="gt__card">
                            <h4><i class="fa fa-money" aria-hidden="true"></i> {{ $t('admin.guide_tour.prices') }}</h4>
                            <p v-if="!tour.prices.length" class="gt__muted mb-0">{{ $t('shop.tour.calc.no_prices') }}</p>
                            <table v-else class="table table-sm mb-0 gt__prices">
                                <thead>
                                    <tr>
                                        <th>{{ $t('shop.tour.calc.duration') }}</th>
                                        <th>{{ $t('shop.tour.calc.group') }}</th>
                                        <th class="text-end">{{ $t('shop.tour.calc.total') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="p in tour.prices" :key="p.id">
                                        <td>{{ Number(p.days) === 1 ? $t('shop.tour.calc.one_day') : $t('shop.tour.calc.n_days', { n: p.days }) }}</td>
                                        <td>{{ persons(p) }}</td>
                                        <td class="text-end text-nowrap">
                                            <template v-if="p.price === null">{{ $t('shop.tour.calc.on_request') }}</template>
                                            <template v-else-if="p.price_type === 'per_person'">{{ $t('shop.tour.calc.per_person', { price: money(p.price, tour.currency) }) }}</template>
                                            <template v-else>{{ money(p.price, tour.currency) }}</template>
                                            <small v-if="p.transfer_price !== null && p.transfer_price !== undefined" class="gt__muted d-block">
                                                <i class="fa fa-bus" aria-hidden="true"></i>
                                                {{ p.transfer_price > 0 ? '+ ' + $t('shop.tour.calc.per_person', { price: money(p.transfer_price, tour.currency) }) : $t('shop.tour.calc.transfer_free') }}
                                            </small>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </section>

                        <!-- gear list + rent prices (per person / day) — docs/FUNCTIONS_DOCS/shop/tour_gear.md#gear-prices -->
                        <section class="gt__card">
                            <h4><i class="fa fa-shopping-bag" aria-hidden="true"></i> {{ $t('admin.tour_trip.tour_gear') }}</h4>
                            <p v-if="!(tour.gear || []).length" class="gt__muted mb-0">{{ $t('admin.tour_gear.empty') }}</p>
                            <table v-else class="table table-sm mb-0 gt__prices">
                                <thead>
                                    <tr>
                                        <th>{{ $t('admin.tour_gear.item') }}</th>
                                        <th class="text-end">{{ $t('admin.tour_gear.rent_price_col') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="g in tour.gear" :key="g.id">
                                        <td>
                                            {{ (lang === 'ka' && g.ka_name) || g.us_name }}
                                            <small v-if="!g.required" class="gt__muted"> · {{ $t('shop.tour.trip.recommended') }}</small>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <span v-if="!g.rentable" class="gt__muted">{{ $t('shop.tour.trip.not_for_rent') }}</span>
                                            <template v-else-if="Number(g.rent_price) > 0">{{ $t('admin.tour_gear.price_per_day', { price: money(g.rent_price, tour.currency) }) }}</template>
                                            <span v-else class="gt__muted">{{ $t('admin.tour_gear.free') }}</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </section>

                        <section class="gt__card">
                            <h4><i class="fa fa-users" aria-hidden="true"></i> {{ $t('admin.tour_guides.guides') }}</h4>
                            <div v-for="g in tour.guides" :key="g.user.id" class="gt__guide">
                                <span class="gt__avatar" :style="avatar(g.user)"></span>
                                <div>
                                    <strong>{{ g.user.name }} {{ g.user.surname }}</strong>
                                    <span v-if="g.is_main" class="gt__badge"><i class="fa fa-star" aria-hidden="true"></i> {{ $t('admin.tour_guides.general') }}</span>
                                    <small v-if="g.user.phone_number || g.user.email" class="gt__contact">
                                        <a v-if="g.user.phone_number" :href="'tel:' + g.user.phone_number">{{ g.user.phone_number }}</a>
                                        <a v-if="g.user.email" :href="'mailto:' + g.user.email">{{ g.user.email }}</a>
                                    </small>
                                </div>
                            </div>
                        </section>
                    </aside>
                </div>

                <section v-if="!admin" class="gt__card gt__res">
                    <h4><i class="fa fa-calendar" aria-hidden="true"></i> {{ $t('admin.guide_tour.my_reservations') }} <span class="gt__count">{{ (tour.my_reservations || []).length }}</span></h4>
                    <p v-if="!(tour.my_reservations || []).length" class="gt__muted mb-0">{{ $t('admin.guide_tour.no_reservations') }}</p>
                    <tabsComponent
                        v-else
                        :table_data="reservations_table"
                        :selection_functions="false"
                        @update="reload"
                        @show_reservation="id => $emit('show_reservation', id)"
                    />
                </section>
            </template>
        </div>
    </stack-modal>
</template>

<script>
import { profile_img } from '../../../../../services/image/profileImage.js'
import { money, reservation_amount } from '../../../../../services/shop/tourPrice.js'
import { gear_label, transfer_label, experience_label, confirm_label, reservation_row_marks } from '../../../../../services/shop/tourTrip.js'
import { schedule_summary } from '../../../../../services/shop/tourSchedule.js'
import { get_auth_user } from '../../../../../services/authUser.js'
import tabsComponent from '../../../items/data_table/TabsComponent.vue'

export default {
    name: 'GuideTourDetailsModal',
    components: { tabsComponent },
    // a reservation row (👁 / guest name) → the page opens the reservation details modal
    emits: ['show_reservation'],
    props: {
        // admin tours list: tour details only
        admin: { type: Boolean, default: false },
    },
    data() {
        return {
            is_modal_show: false,
            loading: false,
            error: '',
            tour: null,
            tour_id: null,
            photo: 0,
            lang: 'us',
            me_id: null,
        }
    },
    computed: {
        locale() { return this.lang === 'ka' ? 'ka-GE' : 'en-GB'; },
        // texts of the chosen language, falling back to English
        txt() {
            if (!this.tour) return {};
            const pick = this.tour[this.lang] || {};
            const us = this.tour.us || {};
            const out = {};
            ['title', 'short_description', 'text', 'duration', 'location'].forEach(k => { out[k] = pick[k] || us[k] || ''; });
            return out;
        },
        category() { return this.tour && this.tour.category ? (this.tour.category[this.lang] || this.tour.category.us) : ''; },
        sched() { return schedule_summary(this.tour && this.tour.summary, this.locale); },
        weekdays() {
            const wd = this.tour && this.tour.schedule.start_weekdays;
            if (!Array.isArray(wd) || !wd.length) return '';
            // 2024-09-01 is a Sunday → index 0 = Sunday, same as Date.getDay()
            return wd.map(d => new Date(2024, 8, 1 + d).toLocaleDateString(this.locale, { weekday: 'short' })).join(', ');
        },
        // admin table (TabsComponent) of this tour's reservations in my charge (last 60 days on).
        // All guest data (contacts, message, trip answers, confirmation), also before confirming.
        reservations_table() {
            const rows = ((this.tour && this.tour.my_reservations) || []).map(r => ({
                id: r.id,
                check_in: String(r.check_in || '').slice(0, 10),
                name: r.name || '',
                contact: [r.phone, r.email].filter(Boolean).join(' · '),
                persons: r.persons,
                days: r.days || '',
                language_label: r.tour_language ? this.$t('shop.tour.lang.' + r.tour_language) : '',
                experience_label: experience_label(r, this.$t),
                gear_label: gear_label(r, this.$t, this.$i18n.locale),
                transfer_label: transfer_label(r, this.$t),
                confirm_label: confirm_label(r, this.$t),
                price_label: reservation_amount(r) !== null ? money(reservation_amount(r), r.price_currency) : this.$t('shop.tour.calc.on_request'),
                fee_label: r.commission_percent
                    ? (r.commission_amount !== null && r.commission_amount !== undefined ? money(r.commission_amount, r.price_currency) : r.commission_percent + '%') + ' · ' + (r.commission_paid ? this.$t('admin.tour_fee.paid') : this.$t('admin.tour_fee.unpaid'))
                    : '',
                message: r.text || '',
                verified: r.verified,
                completed: r.completed,
                commission_percent: r.commission_percent,
                commission_paid: r.commission_paid,
                upcoming: r.upcoming,
            }));
            return [{
                id: 1,
                table_name: this.$t('admin.guide_tour.my_reservations'),
                tab_data: {
                    data: rows,
                    tab: {
                        head: [
                            this.$t('common.id'),
                            this.$t('admin.tour.check_in_col'),
                            this.$t('common.name'),
                            this.$t('admin.guide_tour.contact'),
                            this.$t('admin.tour.persons_col'),
                            this.$t('admin.tour_schedule.days_unit'),
                            this.$t('shop.tour.lang.label'),
                            this.$t('admin.tour_trip.col_experience'),
                            this.$t('admin.tour_trip.col_gear'),
                            this.$t('admin.tour_trip.col_transfer'),
                            this.$t('shop.tour.calc.total'),
                            this.$t('admin.tour_fee.fee'),
                            this.$t('admin.guide_tour.message'),
                            this.$t('admin.tour_trip.col_confirmation'),
                            this.$t('admin.tour_fee.completed'),
                            this.$t('admin.tour.details_col'),
                        ],
                        body: [
                            ['data', ['id']],
                            ['data', ['check_in']],
                            ['data_action_id', ['name'], 'show_reservation'],
                            ['data', ['contact']],
                            ['data', ['persons']],
                            ['data', ['days']],
                            ['data', ['language_label']],
                            ['data', ['experience_label']],
                            ['data', ['gear_label']],
                            ['data', ['transfer_label']],
                            ['data', ['price_label']],
                            ['data', ['fee_label']],
                            ['data', ['message']],
                            ['data', ['confirm_label']],
                            ['data', ['completed'], 'bool'],
                            ['action_fun_id', 'show_reservation', 'btn btn-sm btn-primary', '<i class="fa fa-eye" aria-hidden="true"></i>'],
                        ],
                        perm: [['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no']],
                        // red = not confirmed, yellow = confirmed, green = finished but fee unpaid, plain = finished
                        row_marks: reservation_row_marks(this.$t),
                    },
                },
            }];
        },
        my_role() {
            const g = this.tour && this.me_id ? this.tour.guides.find(x => String(x.user.id) === String(this.me_id)) : null;
            if (!g) return '';
            return g.is_main ? '★ ' + this.$t('admin.tour_guides.general') : this.$t('admin.guide_page.helper');
        },
    },
    methods: {
        profile_img,
        show_modal(tour_id) {
            Object.assign(this, { is_modal_show: true, loading: true, error: '', tour: null, tour_id, photo: 0, lang: this.$i18n.locale === 'ka' ? 'ka' : 'us' });
            get_auth_user().then(r => { this.me_id = r && r.data && r.data.id; }).catch(() => {});
            this.reload();
        },
        reload() {
            if (!this.tour_id) return;
            axios.get('/set_tour/get_guide_tour/' + this.tour_id)
                .then(res => { this.tour = res.data; this.error = ''; })
                .catch(() => { this.error = this.$t('admin.tour.failed_load_data'); })
                .finally(() => { this.loading = false; });
        },
        close_modal() {
            this.is_modal_show = false;
            this.tour = null;
        },
        money(v, c) { return money(v, c); },
        persons(p) {
            const a = Number(p.persons_min) || 1, b = p.persons_max ? Number(p.persons_max) : null;
            if (b === a) return a === 1 ? this.$t('shop.tour.calc.one_person') : this.$t('shop.tour.calc.n_persons', { n: a });
            return this.$t('shop.tour.calc.n_persons', { n: b ? a + '–' + b : a + '+' });
        },
        avatar(u) {
            return u.image
                ? 'background-image:url("' + profile_img(u.image) + '")'
                : 'background-image:url(/public/images/site_img/demo_imgs/user_demo_img.gif)';
        },
    },
}
</script>

<style scoped>
.gt__head { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; flex-wrap: wrap; margin-bottom: 1rem; }
.gt__head h3 { margin: 0 0 .25rem; font-family: var(--cg-font-display); font-size: 1.5rem; color: var(--cg-ink); }
.gt__head p { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; margin: 0; color: var(--cg-stone); font-size: .9rem; }
.gt__head-actions { display: flex; align-items: center; gap: .5rem; }
.gt__badge { display: inline-flex; align-items: center; gap: .25rem; padding: .1rem .5rem; border-radius: 999px; background: var(--cg-accent); color: #fff; font-size: .72rem; font-weight: 700; }
.gt__badge.is-off { background: var(--cg-stone); }
.gt__grid { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); gap: 1rem; align-items: start; }
.gt__photo { position: relative; border-radius: var(--cg-r); overflow: hidden; aspect-ratio: 16 / 9; max-height: 420px; width: 100%; background: var(--cg-line); }
/* <site-img> wraps the <img> in div#image (.cg-wm) with no height — stretch it over the
   frame, else height: 100% on the img is ignored and the photo keeps its own ratio */
.gt__photo :deep(#image), .gt__thumb :deep(#image) { position: absolute; inset: 0; width: 100%; height: 100%; }
.gt__photo :deep(img), .gt__thumb :deep(img) { width: 100% !important; height: 100% !important; max-width: none; object-fit: cover; display: block; }
.gt__thumbs { display: flex; gap: .4rem; margin-top: .5rem; overflow-x: auto; }
.gt__thumb { position: relative; flex: 0 0 72px; height: 52px; padding: 0; border: 2px solid transparent; border-radius: 6px; overflow: hidden; background: none; }
.gt__thumb.is-on { border-color: var(--cg-accent); }
.gt__lead { margin-top: 1rem; font-weight: 600; color: var(--cg-ink); }
.gt__text { margin-top: .5rem; color: var(--cg-ink); }
.gt__text :deep(h2), .gt__text :deep(h3) { font-size: 1.05rem; margin: 1rem 0 .4rem; }
.gt__text :deep(img) { max-width: 100%; height: auto; }
.gt__side { display: flex; flex-direction: column; gap: .9rem; }
.gt__card { padding: 1rem 1.1rem; border: 1px solid var(--cg-line); border-radius: var(--cg-r); background: var(--cg-surface, #fff); }
.gt__card h4 { display: flex; align-items: center; gap: .45rem; margin: 0 0 .75rem; font-size: .8rem; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; color: var(--cg-stone); }
.gt__facts { display: grid; grid-template-columns: auto 1fr; gap: .35rem .9rem; margin: 0; font-size: .9rem; }
.gt__facts dt { color: var(--cg-stone); font-weight: 600; }
.gt__facts dd { margin: 0; color: var(--cg-ink); }
.gt__facts dd :deep(p) { margin: 0; }
.gt__prices { font-size: .88rem; }
.gt__guide { display: flex; gap: .65rem; align-items: center; padding: .45rem 0; }
.gt__guide + .gt__guide { border-top: 1px solid var(--cg-line); }
.gt__guide strong { margin-right: .35rem; }
.gt__avatar { flex: 0 0 38px; height: 38px; border-radius: 50%; background-size: cover; background-position: center; background-color: var(--cg-line); }
.gt__contact { display: flex; flex-wrap: wrap; gap: .6rem; margin-top: .15rem; }
.gt__muted { color: var(--cg-stone); }
.gt__res { margin-top: 1rem; }
.gt__count { padding: 0 .45rem; border-radius: 999px; background: var(--cg-chalk-2, #eee); color: var(--cg-ink); font-size: .72rem; letter-spacing: 0; }
@media (max-width: 991.98px) {
    .gt__grid { grid-template-columns: 1fr; }
}
</style>
