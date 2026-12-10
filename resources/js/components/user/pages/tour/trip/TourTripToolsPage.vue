<template>
    <!-- Trip tools (/tour_trip_tools — guides and reservation staff), laid out like the Guide page:
         stat cards + white panels, one tab per job, each with a one-line "what is this for":
           sheet     who is on a trip on a day: groups per tour, guest cards (contact, day N of M,
                     trip answers, gear, safety) — print for the field
           requests  guest change / cancel / question requests waiting for an answer
           off       my days off (new bookings skip me on those dates)
           fees      climbing.ge fee statement per month (staff: any guide)
           reviews   guest reviews (staff: hide / delete)
         Guides see only the reservations in their charge (TourTripController).
         docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md -->
    <div class="row">
        <left-menu />
        <div class="col-sm-12">
            <div class="row"><div class="col-md-12"><breadcrumb /></div></div>
            <div class="tt">
                <header class="tt__head">
                    <div>
                        <h1>{{ $t('admin.tour_trip_tools.title') }}</h1>
                        <p>{{ $t('admin.tour_trip_tools.subtitle') }}</p>
                    </div>
                    <router-link v-if="$can('show', 'tour_guide')" :to="{ name: 'guidePage' }" class="btn btn-outline-secondary btn-sm">
                        <i class="fa fa-compass" aria-hidden="true"></i> {{ $t('admin.guide_page.title') }}
                    </router-link>
                </header>

                <!-- tabs: icon + name + counter, and what the open tab is for -->
                <nav class="tt__tabs" role="tablist">
                    <button v-for="t in tabs" :key="t.key" type="button" role="tab" class="tt__tab" :class="{ 'is-active': tab === t.key }" :aria-selected="tab === t.key ? 'true' : 'false'" @click="go(t.key)">
                        <i class="fa" :class="t.icon" aria-hidden="true"></i>
                        <span>{{ $t('admin.tour_trip_tools.tab_' + t.key) }}</span>
                        <span v-if="t.count" class="tt__count" :class="t.count_class">{{ t.count }}</span>
                    </button>
                </nav>
                <p class="tt__help"><i class="fa fa-info-circle" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.help_' + tab) }}</p>

                <!-- ───────── trip sheet ───────── -->
                <template v-if="tab === 'sheet'">
                    <!-- month calendar like the guide dashboard: click a day → its trip sheet below -->
                    <section class="tt__panel">
                        <tripCalendar
                            mode="day"
                            :events="cal_events"
                            :offs="days_off"
                            :selected="date"
                            :loading="cal_loading"
                            @select="d => { date = d; load_sheet() }"
                            @open="open"
                        >
                            <template #tools>
                                <select v-if="is_staff && guide_options.length" v-model="sheet_guide" class="form-select form-select-sm tt__date" :aria-label="$t('admin.tour_trip_tools.guide')" @change="load_sheet">
                                    <option value="">{{ $t('admin.tour_trip_tools.all_guides') }}</option>
                                    <option v-for="g in guide_options" :key="g.guide_id" :value="g.guide_id">{{ g.name }}</option>
                                </select>
                            </template>
                        </tripCalendar>
                    </section>

                    <!-- the chosen day -->
                    <section class="tt__dayhead">
                        <div class="tt__daynav">
                            <button type="button" class="btn btn-outline-secondary btn-sm" :aria-label="$t('admin.tour_trip_tools.prev_day')" @click="shift_day(-1)"><i class="fa fa-chevron-left" aria-hidden="true"></i></button>
                            <div class="tt__dayname">
                                <strong>{{ long_date(date) }}</strong>
                                <small>{{ relative_day(date) }}</small>
                            </div>
                            <button type="button" class="btn btn-outline-secondary btn-sm" :aria-label="$t('admin.tour_trip_tools.next_day')" @click="shift_day(1)"><i class="fa fa-chevron-right" aria-hidden="true"></i></button>
                        </div>
                        <div class="tt__chips">
                            <button type="button" class="tt__chip" :class="{ 'is-on': date === today_s }" @click="set_day(0)">{{ $t('admin.tour_trip_tools.today') }}</button>
                            <button type="button" class="tt__chip" :class="{ 'is-on': date === day_s(1) }" @click="set_day(1)">{{ $t('admin.tour_trip_tools.tomorrow') }}</button>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" :disabled="!sheet || !sheet.groups.length" @click="print">
                            <i class="fa fa-print" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.print') }}
                        </button>
                    </section>

                    <div v-if="loading" class="text-center py-5"><span class="spinner-border text-primary" role="status"></span></div>
                    <template v-else-if="sheet">
                        <div class="tt__cards">
                            <div class="tt__card is-accent">
                                <span class="tt__label"><i class="fa fa-map-signs" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.card_trips') }}</span>
                                <strong>{{ sheet.groups.length }}</strong>
                                <span class="tt__sub">{{ $t('admin.tour_trip_tools.card_bookings', { n: sheet.reservations }) }}</span>
                            </div>
                            <div class="tt__card">
                                <span class="tt__label"><i class="fa fa-users" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.card_guests') }}</span>
                                <strong>{{ sheet.persons }}</strong>
                                <span class="tt__sub">{{ $t('admin.tour_trip_tools.card_guests_sub') }}</span>
                            </div>
                            <div class="tt__card">
                                <span class="tt__label"><i class="fa fa-bus" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.card_transfer') }}</span>
                                <strong>{{ sheet_totals.seats }}</strong>
                                <span class="tt__sub">{{ $t('admin.tour_trip_tools.card_transfer_sub') }}</span>
                            </div>
                            <div class="tt__card" :class="sheet_totals.gear ? 'is-warn' : 'is-ok'">
                                <span class="tt__label"><i class="fa fa-suitcase" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.card_gear') }}</span>
                                <strong>{{ sheet_totals.gear }}</strong>
                                <span class="tt__sub">{{ sheet_totals.gear ? $t('admin.tour_trip_tools.card_gear_sub') : $t('admin.tour_trip_tools.card_gear_ok') }}</span>
                            </div>
                            <div class="tt__card" :class="sheet_totals.waiting ? 'is-danger' : 'is-ok'">
                                <span class="tt__label"><i class="fa fa-hourglass-half" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.card_waiting') }}</span>
                                <strong>{{ sheet_totals.waiting }}</strong>
                                <span class="tt__sub">{{ sheet_totals.waiting ? $t('admin.tour_trip_tools.card_waiting_sub') : $t('admin.tour_trip_tools.card_waiting_ok') }}</span>
                            </div>
                        </div>

                        <div v-if="!sheet.groups.length" class="tt__panel tt__empty">
                            <i class="fa fa-sun-o" aria-hidden="true"></i>
                            <p>{{ $t('admin.tour_trip_tools.no_trips') }}</p>
                            <button v-if="date !== day_s(1)" type="button" class="btn btn-outline-primary btn-sm" @click="set_day(1)">{{ $t('admin.tour_trip_tools.see_tomorrow') }}</button>
                        </div>

                        <!-- one panel per tour -->
                        <section v-for="g in sheet.groups" :key="g.tour_id || 0" class="tt__panel tt__group">
                            <div class="tt__group-head">
                                <div>
                                    <h2>{{ g.tour }}</h2>
                                    <p class="tt__meta">
                                        <span><i class="fa fa-users" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.persons_n', { n: g.persons }) }}</span>
                                        <span v-if="g.transfer_seats"><i class="fa fa-bus" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.seats', { n: g.transfer_seats }) }}</span>
                                        <span v-if="meeting(g)"><i class="fa fa-map-marker" aria-hidden="true"></i> {{ meeting(g).point }}<template v-if="meeting(g).time"> · {{ meeting(g).time }}</template></span>
                                    </p>
                                </div>
                                <span v-if="g.gear_to_prepare" class="tt__pill is-warn"><i class="fa fa-suitcase" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.gear_open', { n: g.gear_to_prepare }) }}</span>
                            </div>

                            <div class="tt__guests">
                                <article v-for="r in g.reservations" :key="r.id" class="tt__guest" :class="{ 'is-waiting': !r.verified }">
                                    <header class="tt__guest-head">
                                        <button type="button" class="tt__guest-name" @click="open(r.id)">{{ r.name }}</button>
                                        <span class="tt__pill">{{ $t('admin.tour_trip_tools.day_n', { n: r.day_n, of: r.days }) }}</span>
                                    </header>
                                    <p class="tt__guest-meta">
                                        <span><i class="fa fa-user" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.persons_n', { n: r.persons }) }}</span>
                                        <span v-if="r.tour_language"><i class="fa fa-comments-o" aria-hidden="true"></i> {{ r.tour_language }}</span>
                                        <span class="text-muted">#{{ r.id }}</span>
                                    </p>
                                    <p v-if="!r.verified" class="tt__flag is-danger"><i class="fa fa-hourglass-half" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.not_confirmed') }}</p>

                                    <div class="tt__contact">
                                        <a v-if="r.phone" :href="'tel:' + r.phone"><i class="fa fa-phone" aria-hidden="true"></i> {{ r.phone }}</a>
                                        <a v-if="r.email" :href="'mailto:' + r.email"><i class="fa fa-envelope-o" aria-hidden="true"></i> {{ r.email }}</a>
                                    </div>

                                    <ul v-if="r.trip && r.trip.length" class="tt__trip">
                                        <li v-for="line in r.trip" :key="line.label"><span aria-hidden="true">{{ line.icon }}</span> {{ line.value }}</li>
                                    </ul>
                                    <p v-if="needs_gear(r)" class="tt__flag" :class="r.gear_ready ? 'is-ok' : 'is-warn'">
                                        <i class="fa" :class="r.gear_ready ? 'fa-check' : 'fa-suitcase'" aria-hidden="true"></i>
                                        {{ r.gear_ready ? $t('admin.tour_trip_tools.gear_ready') : $t('admin.tour_trip_tools.gear_not_ready') }}
                                    </p>

                                    <div v-if="r.emergency_name || r.emergency_phone || r.health_notes" class="tt__safety">
                                        <p v-if="r.emergency_name || r.emergency_phone"><strong>{{ $t('admin.tour_trip_tools.emergency') }}:</strong> {{ r.emergency_name }} <a v-if="r.emergency_phone" :href="'tel:' + r.emergency_phone">{{ r.emergency_phone }}</a></p>
                                        <p v-if="r.health_notes" class="tt__pre"><strong>{{ $t('admin.tour_trip_tools.health') }}:</strong> {{ r.health_notes }}</p>
                                    </div>
                                    <p v-if="r.text" class="tt__note tt__pre">“{{ r.text }}”</p>
                                    <footer v-if="r.guide && is_staff" class="tt__guest-foot"><i class="fa fa-compass" aria-hidden="true"></i> {{ r.guide.name }}</footer>
                                </article>
                            </div>
                        </section>
                    </template>

                    <!-- all my tours (guides: get_guide_panel) — jump to the next trip, details, add a booking -->
                    <section v-if="my_tours.length" class="tt__panel tt__tours">
                        <div class="tt__tours-head">
                            <h2 class="tt__h"><i class="fa fa-compass" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.my_tours', { n: my_tours.length }) }}</h2>
                            <div class="tt__chips">
                                <button v-for="f in ['all', 'upcoming', 'general']" :key="f" type="button" class="tt__chip" :class="{ 'is-on': tours_filter === f }" @click="tours_filter = f">
                                    {{ $t('admin.tour_trip_tools.tours_' + f) }}
                                </button>
                            </div>
                        </div>
                        <p v-if="!shown_tours.length" class="tt__muted">{{ $t('admin.tour_trip_tools.tours_none') }}</p>
                        <div class="tt__tour-grid">
                            <article v-for="t in shown_tours" :key="t.id" class="tt__tour" :class="{ 'is-main': t.is_main, 'is-hidden': !t.published }">
                                <header class="tt__tour-head">
                                    <button type="button" class="tt__tour-title" @click="show_tour(t.id)">{{ tour_title(t) }}</button>
                                    <span class="tt__pill" :class="t.is_main ? 'is-ok' : ''">
                                        <template v-if="t.is_main">★ {{ $t('admin.tour_guides.general') }}</template>
                                        <template v-else-if="t.in_charge_only">{{ $t('admin.guide_page.in_charge_only') }}</template>
                                        <template v-else>{{ $t('admin.guide_page.helper') }}</template>
                                    </span>
                                </header>
                                <p class="tt__meta">
                                    <span v-if="t.category"><i class="fa fa-tag" aria-hidden="true"></i> {{ $i18n.locale === 'ka' ? (t.category.ka || t.category.us) : t.category.us }}</span>
                                    <span v-if="!t.published" class="text-danger"><i class="fa fa-eye-slash" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.not_published') }}</span>
                                    <span v-if="t.guides_count > 1"><i class="fa fa-users" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.n_guides', { n: t.guides_count }) }}</span>
                                </p>

                                <button v-if="ts(t).next_trip" type="button" class="tt__next" @click="go_day(ts(t).next_trip)">
                                    <i class="fa fa-calendar-check-o" aria-hidden="true"></i>
                                    <span>{{ $t('admin.tour_trip_tools.next_trip') }} <strong>{{ short_date(ts(t).next_trip) }}</strong> <small>· {{ relative_day(ts(t).next_trip) }}</small></span>
                                </button>
                                <p v-else class="tt__next is-none"><i class="fa fa-calendar-o" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.no_next_trip') }}</p>

                                <dl class="tt__tour-stats">
                                    <div><dt>{{ $t('admin.guide_page.col_bookings') }}</dt><dd>{{ ts(t).bookings || 0 }}</dd></div>
                                    <div><dt>{{ $t('admin.guide_page.col_guests') }}</dt><dd>{{ ts(t).guests || 0 }}</dd></div>
                                    <div><dt>{{ $t('admin.guide_page.col_done') }}</dt><dd>{{ ts(t).done || 0 }}</dd></div>
                                    <div><dt>{{ $t('admin.guide_page.col_rating') }}</dt><dd>{{ ts(t).rating ? ts(t).rating + ' ★' : '—' }}</dd></div>
                                    <div><dt>{{ $t('admin.guide_page.col_revenue') }}</dt><dd>{{ ts(t).revenue_year ? money(ts(t).revenue_year, ts(t).currency) : '—' }}</dd></div>
                                </dl>

                                <footer class="tt__tour-foot">
                                    <button type="button" class="btn btn-sm btn-outline-primary" @click="show_tour(t.id)"><i class="fa fa-eye" aria-hidden="true"></i> {{ $t('admin.guide_tour.details_btn') }}</button>
                                    <button v-if="can_add_booking(t)" type="button" class="btn btn-sm btn-outline-secondary" @click="$refs.manual.show_add(t.id)"><i class="fa fa-plus" aria-hidden="true"></i> {{ $t('admin.tour_manual.open_btn') }}</button>
                                    <a v-if="t.published && t.public_url" :href="t.public_url" target="_blank" rel="noopener" class="btn btn-sm btn-link ms-auto" :title="$t('admin.tour_trip_tools.public_page')"><i class="fa fa-external-link" aria-hidden="true"></i></a>
                                </footer>
                            </article>
                        </div>
                    </section>

                    <!-- my reservations (same rows as the Guide page): filter, search, open details -->
                    <section v-if="my_res.length" class="tt__panel tt__tours">
                        <div class="tt__tours-head">
                            <h2 class="tt__h"><i class="fa fa-list-ul" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.my_res', { n: my_res.length }) }}</h2>
                            <div class="tt__chips">
                                <button v-for="f in ['upcoming', 'waiting', 'past', 'all']" :key="f" type="button" class="tt__chip" :class="{ 'is-on': res_filter === f }" @click="res_filter = f">
                                    {{ $t('admin.tour_trip_tools.res_' + f) }} <span class="tt__chip-n">{{ res_count(f) }}</span>
                                </button>
                            </div>
                        </div>
                        <input v-model.trim="res_q" type="search" class="form-control form-control-sm tt__res-search" :placeholder="$t('admin.tour_trip_tools.res_search')" :aria-label="$t('admin.tour_trip_tools.res_search')">
                        <p v-if="!shown_res.length" class="tt__muted">{{ $t('admin.tour_trip_tools.res_none') }}</p>
                        <div v-else class="table-responsive">
                            <table class="table table-sm align-middle tt__table tt__res">
                                <thead>
                                    <tr>
                                        <th>{{ $t('admin.tour.check_in_col') }}</th>
                                        <th>{{ $t('admin.guide_page.col_tour') }}</th>
                                        <th>{{ $t('admin.tour.reserver_name_col') }}</th>
                                        <th class="text-center">{{ $t('admin.tour.persons_col') }}</th>
                                        <th>{{ $t('admin.tour_trip.col_gear') }}</th>
                                        <th>{{ $t('admin.tour_trip.col_transfer') }}</th>
                                        <th class="text-end">{{ $t('admin.tour.rd_price') }}</th>
                                        <th>{{ $t('admin.tour_trip.col_confirmation') }}</th>
                                        <th><span class="visually-hidden">{{ $t('admin.tour.details_col') }}</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="r in shown_res" :key="r.id" :class="row_class(r)" class="tt__res-row" @click="open(r.id)">
                                        <td class="text-nowrap">
                                            <strong>{{ short_date(r.check_in) }}</strong>
                                            <small v-if="Number(r.days) > 1" class="d-block text-muted">{{ $t('admin.tour_trip_tools.n_days', { n: r.days }) }}</small>
                                        </td>
                                        <td>{{ res_tour(r) }}</td>
                                        <td>
                                            <strong>{{ r.name || '—' }}</strong>
                                            <small class="d-block text-muted">
                                                <a v-if="r.phone" :href="'tel:' + r.phone" @click.stop>{{ r.phone }}</a><template v-if="r.phone && r.email"> · </template><a v-if="r.email" :href="'mailto:' + r.email" @click.stop>{{ r.email }}</a>
                                            </small>
                                        </td>
                                        <td class="text-center">{{ r.persons }}</td>
                                        <td><small>{{ gear_label(r, $t, $i18n.locale) || '—' }}</small></td>
                                        <td><small>{{ transfer_label(r, $t) || '—' }}</small></td>
                                        <td class="text-end text-nowrap">{{ res_price(r) }}</td>
                                        <td><small>{{ confirm_label(r, $t) }}</small></td>
                                        <td class="text-end"><button type="button" class="btn btn-sm btn-outline-primary" :title="$t('admin.tour.details_col')" @click.stop="open(r.id)"><i class="fa fa-eye" aria-hidden="true"></i></button></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="tt__legend-note"><span class="tt__sw table-danger"></span> {{ $t('admin.tour_trip.row_unverified') }} <span class="tt__sw table-warning"></span> {{ $t('admin.tour_trip.row_verified') }} <span class="tt__sw table-success"></span> {{ $t('admin.tour_trip.row_fee_unpaid') }}</p>
                    </section>
                </template>

                <!-- ───────── guest requests ───────── -->
                <template v-if="tab === 'requests'">
                    <div v-if="!requests.length" class="tt__panel tt__empty">
                        <i class="fa fa-check-circle" aria-hidden="true"></i>
                        <p>{{ $t('admin.tour_trip_tools.no_requests') }}</p>
                    </div>
                    <section v-else class="tt__panel">
                        <article v-for="q in requests" :key="q.id" class="tt__item">
                            <span class="tt__type" :class="'is-' + q.type"><i class="fa" :class="request_icon(q.type)" aria-hidden="true"></i> {{ $t('shop.tour.manage.type_' + q.type) }}</span>
                            <div class="tt__item-body">
                                <strong>{{ q.name }}</strong>
                                <p class="tt__meta">
                                    <span>{{ q.tour_title }}</span>
                                    <span><i class="fa fa-calendar" aria-hidden="true"></i> {{ short_date(q.check_in) }}</span>
                                    <span><i class="fa fa-users" aria-hidden="true"></i> {{ q.persons }}</span>
                                    <span v-if="q.created_at" class="text-muted">{{ $t('admin.tour_trip_tools.asked', { when: short_date(q.created_at) }) }}</span>
                                </p>
                                <p v-if="q.new_check_in || q.new_days || q.new_persons" class="tt__change">
                                    <i class="fa fa-long-arrow-right" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.wants') }}
                                    <template v-if="q.new_check_in"> {{ short_date(q.new_check_in) }}</template>
                                    <template v-if="q.new_days"> · {{ q.new_days }} {{ $t('admin.tour_trip_tools.days') }}</template>
                                    <template v-if="q.new_persons"> · {{ $t('admin.tour_trip_tools.persons_n', { n: q.new_persons }) }}</template>
                                </p>
                                <p v-if="q.message" class="tt__note tt__pre">“{{ q.message }}”</p>
                            </div>
                            <button type="button" class="btn btn-sm btn-primary" @click="open(q.reservation_id)">{{ $t('admin.tour_trip_tools.answer_btn') }}</button>
                        </article>
                    </section>
                </template>

                <!-- ───────── days off ───────── -->
                <template v-if="tab === 'off'">
                    <section class="tt__panel">
                        <h2 class="tt__h"><i class="fa fa-plus-circle" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.add_off') }}</h2>
                        <!-- pick the days on the calendar (your trips are shown, so you see clashes) -->
                        <tripCalendar
                            mode="range"
                            class="mb-3"
                            :events="cal_events"
                            :offs="days_off"
                            :from="off.date_from"
                            :to="off.date_to"
                            :min="today_s"
                            :loading="cal_loading"
                            @range="r => { off.date_from = r.from; off.date_to = r.to }"
                            @open="open"
                        />
                        <form class="tt__form" @submit.prevent="add_off">
                            <label>
                                <span>{{ $t('admin.tour_trip_tools.from') }}</span>
                                <input v-model="off.date_from" type="date" :min="today_s" class="form-control form-control-sm" required>
                            </label>
                            <label>
                                <span>{{ $t('admin.tour_trip_tools.to') }}</span>
                                <input v-model="off.date_to" type="date" :min="off.date_from || today_s" class="form-control form-control-sm" required>
                            </label>
                            <label class="tt__grow">
                                <span>{{ $t('admin.tour_trip_tools.note') }}</span>
                                <input v-model="off.note" type="text" maxlength="255" class="form-control form-control-sm" :placeholder="$t('admin.tour_trip_tools.note_ph')">
                            </label>
                            <button type="submit" class="btn btn-primary btn-sm" :disabled="!off.date_from || !off.date_to || busy">{{ $t('admin.tour_trip_tools.add') }}</button>
                        </form>
                        <div v-if="clashes.length" class="alert alert-warning small mt-3 mb-0">
                            <strong>{{ $t('admin.tour_trip_tools.clashes') }}</strong>
                            <ul class="mb-0"><li v-for="c in clashes" :key="c.id"><button type="button" class="btn btn-link btn-sm p-0" @click="open(c.id)">#{{ c.id }} {{ c.name }}</button> · {{ c.tour }} · {{ short_date(c.check_in) }}</li></ul>
                        </div>
                    </section>
                    <section class="tt__panel">
                        <h2 class="tt__h"><i class="fa fa-calendar-times-o" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.planned_off') }}</h2>
                        <p v-if="!days_off.length" class="tt__muted">{{ $t('admin.tour_trip_tools.no_off') }}</p>
                        <article v-for="d in days_off" :key="d.id" class="tt__item">
                            <span class="tt__type is-off"><i class="fa fa-moon-o" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.n_days', { n: span_days(d) }) }}</span>
                            <div class="tt__item-body">
                                <strong>{{ short_date(d.date_from) }}<template v-if="d.date_to !== d.date_from"> → {{ short_date(d.date_to) }}</template></strong>
                                <p v-if="d.note" class="tt__meta"><span>{{ d.note }}</span></p>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-danger" :disabled="busy" :aria-label="$t('common.delete')" @click="del_off(d.id)"><i class="fa fa-trash" aria-hidden="true"></i></button>
                        </article>
                    </section>
                </template>

                <!-- ───────── fee statement ───────── -->
                <template v-if="tab === 'fees'">
                    <section class="tt__panel tt__toolbar">
                        <div class="tt__daynav">
                            <button type="button" class="btn btn-outline-secondary btn-sm" :aria-label="$t('admin.tour_trip_tools.prev_month')" @click="shift_month(-1)"><i class="fa fa-chevron-left" aria-hidden="true"></i></button>
                            <div class="tt__dayname"><strong>{{ month_name(month) }}</strong><small v-if="fees && fees.guide">{{ fees.guide.name }}</small></div>
                            <button type="button" class="btn btn-outline-secondary btn-sm" :aria-label="$t('admin.tour_trip_tools.next_month')" @click="shift_month(1)"><i class="fa fa-chevron-right" aria-hidden="true"></i></button>
                        </div>
                        <div class="tt__chips">
                            <select v-if="is_staff && guide_options.length" v-model="fee_guide" class="form-select form-select-sm tt__date" :aria-label="$t('admin.tour_trip_tools.guide')" @change="load_fees">
                                <option value="">{{ $t('admin.tour_trip_tools.me') }}</option>
                                <option v-for="g in guide_options" :key="g.guide_id" :value="g.guide_id">{{ g.name }}</option>
                            </select>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" :disabled="!fees" @click="print_fees"><i class="fa fa-print" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.print') }}</button>
                    </section>

                    <template v-if="fees">
                        <div class="tt__cards">
                            <div class="tt__card is-accent">
                                <span class="tt__label"><i class="fa fa-percent" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.month_total') }}</span>
                                <strong>{{ sums(fees.total) }}</strong>
                                <span class="tt__sub">{{ $t('admin.tour_trip_tools.card_trips_n', { n: fees.lines.length }) }}</span>
                            </div>
                            <div class="tt__card is-ok">
                                <span class="tt__label"><i class="fa fa-check-circle" aria-hidden="true"></i> {{ $t('admin.tour_fee.paid') }}</span>
                                <strong>{{ sums(fees.paid) }}</strong>
                                <span class="tt__sub">{{ $t('admin.tour_trip_tools.this_month') }}</span>
                            </div>
                            <div class="tt__card" :class="has_sum(fees.unpaid) ? 'is-warn' : ''">
                                <span class="tt__label"><i class="fa fa-clock-o" aria-hidden="true"></i> {{ $t('admin.tour_fee.unpaid') }}</span>
                                <strong>{{ sums(fees.unpaid) }}</strong>
                                <span class="tt__sub">{{ $t('admin.tour_trip_tools.this_month') }}</span>
                            </div>
                            <div class="tt__card" :class="fees.unpaid_all_count ? 'is-danger' : 'is-ok'">
                                <span class="tt__label"><i class="fa fa-exclamation-circle" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.unpaid_all') }}</span>
                                <strong>{{ sums(fees.unpaid_all) }}</strong>
                                <span class="tt__sub">{{ $t('admin.tour_trip_tools.card_trips_n', { n: fees.unpaid_all_count }) }}</span>
                            </div>
                        </div>

                        <section class="tt__panel">
                            <div ref="fees">
                                <h2 class="tt__h"><i class="fa fa-list-alt" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.fees_for', { name: fees.guide ? fees.guide.name : '', month: month_name(fees.month) }) }}</h2>
                                <p class="tt__muted small">{{ $t('admin.tour_fee.rule') }}</p>
                                <div v-if="!fees.lines.length" class="tt__empty is-inline"><i class="fa fa-smile-o" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.no_fees') }}</div>
                                <div v-else class="table-responsive">
                                    <table class="table table-sm align-middle tt__table">
                                        <thead><tr><th>{{ $t('admin.tour_trip_tools.trip') }}</th><th>{{ $t('admin.tour_trip_tools.guest') }}</th><th>{{ $t('admin.tour_trip_tools.completed') }}</th><th class="text-end">{{ $t('admin.tour_trip_tools.price') }}</th><th class="text-end">{{ $t('admin.tour_fee.fee') }}</th><th></th></tr></thead>
                                        <tbody>
                                            <tr v-for="l in fees.lines" :key="l.id">
                                                <td><button type="button" class="btn btn-link btn-sm p-0 fw-bold" @click="open(l.id)">{{ l.tour }}</button><small class="d-block text-muted">#{{ l.id }} · {{ short_date(l.check_in) }}</small></td>
                                                <td>{{ l.name }}<small class="d-block text-muted">{{ $t('admin.tour_trip_tools.persons_n', { n: l.persons }) }}</small></td>
                                                <td>{{ short_date(l.completed_at) }}</td>
                                                <td class="text-end">{{ money(l.price, l.currency) }}</td>
                                                <td class="text-end"><strong>{{ money(l.amount, l.currency) }}</strong> <small class="text-muted">{{ Number(l.percent) }}%</small></td>
                                                <td class="text-end"><span class="tt__pill" :class="l.paid ? 'is-ok' : 'is-warn'">{{ l.paid ? $t('admin.tour_fee.paid') : $t('admin.tour_fee.unpaid') }}</span></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </section>
                    </template>
                </template>

                <!-- ───────── reviews (staff) ───────── -->
                <template v-if="tab === 'reviews'">
                    <div v-if="reviews.length" class="tt__cards">
                        <div class="tt__card is-accent">
                            <span class="tt__label"><i class="fa fa-star" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.card_rating') }}</span>
                            <strong>{{ review_avg }}</strong>
                            <span class="tt__sub">{{ $t('admin.tour_trip_tools.card_reviews', { n: reviews.length }) }}</span>
                        </div>
                        <div class="tt__card" :class="hidden_reviews ? 'is-warn' : ''">
                            <span class="tt__label"><i class="fa fa-eye-slash" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.card_hidden') }}</span>
                            <strong>{{ hidden_reviews }}</strong>
                            <span class="tt__sub">{{ $t('admin.tour_trip_tools.card_hidden_sub') }}</span>
                        </div>
                    </div>
                    <div v-if="!reviews.length" class="tt__panel tt__empty">
                        <i class="fa fa-star-o" aria-hidden="true"></i>
                        <p>{{ $t('admin.tour_trip_tools.no_reviews') }}</p>
                    </div>
                    <section v-else class="tt__panel">
                        <article v-for="v in reviews" :key="v.id" class="tt__item" :class="{ 'is-hidden': !v.published }">
                            <span class="tt__stars" :aria-label="v.rating + '/5'">{{ '★'.repeat(v.rating) }}<span class="tt__stars-off">{{ '★'.repeat(5 - v.rating) }}</span></span>
                            <div class="tt__item-body">
                                <strong>{{ v.name }}</strong>
                                <span v-if="!v.published" class="tt__pill ms-1">{{ $t('admin.tour_trip_tools.hidden') }}</span>
                                <p class="tt__meta">
                                    <span>{{ v.tour_title }}</span>
                                    <span v-if="v.guide_rating"><i class="fa fa-compass" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.guide_stars', { n: v.guide_rating }) }}</span>
                                    <span class="text-muted">{{ short_date(v.created_at) }}</span>
                                </p>
                                <p v-if="v.text" class="tt__note tt__pre">“{{ v.text }}”</p>
                            </div>
                            <span class="tt__actions">
                                <button v-if="v.reservation_id" type="button" class="btn btn-sm btn-outline-primary" @click="open(v.reservation_id)">#{{ v.reservation_id }}</button>
                                <button v-if="$can('edit', 'tour_reservation')" type="button" class="btn btn-sm btn-outline-secondary" @click="toggle_review(v)">
                                    <i class="fa" :class="v.published ? 'fa-eye-slash' : 'fa-eye'" aria-hidden="true"></i> {{ v.published ? $t('admin.tour_trip_tools.hide') : $t('admin.tour_trip_tools.show') }}
                                </button>
                                <button v-if="$can('del', 'tour_reservation')" type="button" class="btn btn-sm btn-outline-danger" :aria-label="$t('common.delete')" @click="del_review(v)"><i class="fa fa-trash" aria-hidden="true"></i></button>
                            </span>
                        </article>
                    </section>
                </template>
            </div>
        </div>

        <tourReservationDetailsModal ref="details" :guide="!is_staff" @verified="refresh" @edit="r => $refs.manual.show_edit(r)" />
        <guideTourDetailsModal ref="tour_details" @show_reservation="open" />
        <tourManualReservationModal ref="manual" @saved="on_manual_saved" />
    </div>
</template>

<script>
import breadcrumb from '../../../items/BreadcrumbComponent.vue'
import tourReservationDetailsModal from '../modal/TourReservationDetailsModal.vue'
import { money, reservation_amount } from '../../../../../services/shop/tourPrice.js'
import { gear_label, transfer_label, confirm_label, reservation_row_class } from '../../../../../services/shop/tourTrip.js'
import { print_trip_sheet } from './tripSheetPrint.js'
import tripCalendar from '../../../items/calendar/BookingCalendarComponent.vue'
import guideTourDetailsModal from '../modal/GuideTourDetailsModal.vue'
import tourManualReservationModal from '../modal/TourManualReservationModal.vue'

const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0')
const parse_day = s => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(s || '')); return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null }

export default {
    name: 'TourTripToolsPage',
    components: { breadcrumb, tourReservationDetailsModal, tripCalendar, guideTourDetailsModal, tourManualReservationModal },
    data() {
        const now = new Date()
        return {
            tab: 'sheet',
            today_s: ymd(now),
            date: ymd(now),
            sheet: null, loading: false, busy: false, sheet_guide: '',
            requests: [],
            days_off: [], clashes: [], off: { date_from: '', date_to: '', note: '' },
            month: ymd(now).slice(0, 7), fees: null, fee_guide: '', guide_options: [],
            reviews: [],
            calendar: [], cal_loading: false,
            my_tours: [], tours_filter: 'all',  // the guide's tours (bottom of the sheet)
            my_res: [], res_filter: 'upcoming', res_q: '',  // the guide's reservations (under the tours)   // trips for the calendars (reservations dashboard data)
        }
    },
    computed: {
        is_staff() { return this.$can('show', 'tour_reservation') },
        tabs() {
            const t = [
                { key: 'sheet', icon: 'fa-clipboard', count: this.sheet ? this.sheet.reservations : 0, count_class: '' },
                { key: 'requests', icon: 'fa-inbox', count: this.requests.length, count_class: 'is-warn' },
                { key: 'off', icon: 'fa-calendar-times-o', count: this.days_off.length, count_class: '' },
                { key: 'fees', icon: 'fa-percent', count: 0, count_class: '' },
            ]
            if (this.is_staff) t.push({ key: 'reviews', icon: 'fa-star', count: 0, count_class: '' })
            return t
        },
        locale() { return this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB' },
        sheet_totals() {
            const groups = (this.sheet && this.sheet.groups) || []
            const all = groups.flatMap(g => g.reservations || [])
            return {
                seats: groups.reduce((s, g) => s + (g.transfer_seats || 0), 0),
                gear: groups.reduce((s, g) => s + (g.gear_to_prepare || 0), 0),
                waiting: all.filter(r => !r.verified).length,
            }
        },
        review_avg() {
            if (!this.reviews.length) return '—'
            const avg = this.reviews.reduce((s, v) => s + Number(v.rating || 0), 0) / this.reviews.length
            return avg.toFixed(1) + ' ★'
        },
        // staff filtering one guide → only that guide's trips on the calendar
        cal_events() {
            return this.sheet_guide ? this.calendar.filter(e => String(e.guide_id) === String(this.sheet_guide)) : this.calendar
        },
        // next trip first, then the busiest
        shown_tours() {
            const ts = this.ts
            const list = this.my_tours.filter(t => this.tours_filter === 'all'
                || (this.tours_filter === 'upcoming' && ts(t).next_trip)
                || (this.tours_filter === 'general' && t.is_main))
            return list.sort((a, b) => {
                const na = ts(a).next_trip || '9999', nb = ts(b).next_trip || '9999'
                return na < nb ? -1 : na > nb ? 1 : (ts(b).bookings || 0) - (ts(a).bookings || 0)
            })
        },
        // upcoming soonest first, past newest first
        shown_res() {
            const q = this.res_q.toLowerCase()
            const list = this.my_res.filter(r => this.res_match(r, this.res_filter)
                && (!q || [r.name, r.phone, r.email, this.res_tour(r), '#' + r.id].some(v => String(v || '').toLowerCase().includes(q))))
            const key = r => String(r.check_in || '')
            return list.sort((a, b) => (a.upcoming && b.upcoming) ? key(a).localeCompare(key(b)) : (a.upcoming !== b.upcoming ? (a.upcoming ? -1 : 1) : key(b).localeCompare(key(a))))
        },
        hidden_reviews() { return this.reviews.filter(v => !v.published).length },
    },
    mounted() {
        const t = this.$route.query.tab
        if (t && this.tabs.some(x => x.key === t)) this.tab = t
        this.load_sheet()
        this.load_calendar()
        this.load_tours()
        this.load_requests()
        this.load_off()
        this.load_guides()
        this.load_tab()
    },
    methods: {
        go(t) {
            this.tab = t
            this.$router.replace({ query: { ...this.$route.query, tab: t } }).catch(() => {})
            this.load_tab()
        },
        load_tab() {
            if (this.tab === 'off') this.load_off()
            if (this.tab === 'fees') this.load_fees()
            if (this.tab === 'reviews') this.load_reviews()
            if (this.tab === 'requests') this.load_requests()
        },
        refresh() { this.load_sheet(); this.load_calendar(); this.load_tours(); this.load_requests(); if (this.tab === 'fees') this.load_fees() },
        fail(e) { this.$bus.$emit('toast', { type: 'danger', message: (e.response && e.response.data && e.response.data.message) || this.$t('admin.tour_guides.failed') }) },
        open(id) { this.$refs.details.open_by_id(id) },

        // ── dates ──
        day_s(n) { const d = new Date(); d.setDate(d.getDate() + n); return ymd(d) },
        set_day(n) { this.date = this.day_s(n); this.load_sheet() },
        shift_day(n) { const d = parse_day(this.date) || new Date(); d.setDate(d.getDate() + n); this.date = ymd(d); this.load_sheet() },
        long_date(s) { const d = parse_day(s); return d ? d.toLocaleDateString(this.locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) : '' },
        short_date(s) { const d = parse_day(s); return d ? d.toLocaleDateString(this.locale, { day: 'numeric', month: 'short', year: d.getFullYear() === new Date().getFullYear() ? undefined : 'numeric' }) : (s || '') },
        relative_day(s) {
            const d = parse_day(s), t = parse_day(this.today_s)
            if (!d || !t) return ''
            const n = Math.round((d - t) / 86400000)
            if (n === 0) return this.$t('admin.tour_trip_tools.today')
            if (n === 1) return this.$t('admin.tour_trip_tools.tomorrow')
            if (n === -1) return this.$t('admin.tour_trip_tools.yesterday')
            return n > 0 ? this.$t('admin.tour_trip_tools.in_days', { n }) : this.$t('admin.tour_trip_tools.days_ago', { n: -n })
        },
        span_days(d) { const a = parse_day(d.date_from), b = parse_day(d.date_to); return a && b ? Math.round((b - a) / 86400000) + 1 : 1 },
        month_name(m) { const d = parse_day((m || '') + '-01'); return d ? d.toLocaleDateString(this.locale, { month: 'long', year: 'numeric' }) : m },
        shift_month(n) { const d = parse_day(this.month + '-01'); d.setMonth(d.getMonth() + n); this.month = ymd(d).slice(0, 7); this.load_fees() },

        // ── sheet ──
        meeting(g) {
            const m = this.$i18n.locale === 'ka' && g.meeting_ka && g.meeting_ka.point ? g.meeting_ka : g.meeting
            return m && m.point ? m : null
        },
        needs_gear(r) { return ['rent', 'partial'].includes(r.gear_choice) },
        request_icon(type) { return { change: 'fa-exchange', cancel: 'fa-ban', message: 'fa-comment-o' }[type] || 'fa-envelope-o' },
        load_sheet() {
            this.loading = true
            axios.get('/set_tour/trip/trip_sheet', { params: { date: this.date, guide_id: this.sheet_guide || undefined } })
                .then(r => { this.sheet = r.data }).catch(this.fail).finally(() => { this.loading = false })
        },
        // the guide's tours with results (Guide page data) — only for guides
        load_tours() {
            if (!this.$can('show', 'tour_guide')) return
            axios.get('/set_tour/get_guide_panel').then(r => { this.my_tours = r.data.tours || []; this.my_res = r.data.reservations || [] }).catch(() => {})
        },
        ts(t) { return (t && t.stats) || {} },
        gear_label, transfer_label, confirm_label,
        row_class(r) { return reservation_row_class(r) },
        res_match(r, f) {
            if (f === 'upcoming') return r.upcoming
            if (f === 'waiting') return r.upcoming && !r.verified
            if (f === 'past') return !r.upcoming
            return true
        },
        res_count(f) { return this.my_res.filter(r => this.res_match(r, f)).length },
        res_tour(r) { return r.tour ? ((this.$i18n.locale === 'ka' ? r.tour.ka : r.tour.us) || r.tour.us) : '#' + r.tour_id },
        res_price(r) { const a = reservation_amount(r); return a !== null ? money(a, r.price_currency) : this.$t('shop.tour.calc.on_request') },
        tour_title(t) { return (this.$i18n.locale === 'ka' ? t.ka_title : t.us_title) || t.us_title || t.url_title || ('#' + t.id) },
        show_tour(id) { this.$refs.tour_details.show_modal(id) },
        // staff book any tour; a guide only tours they are a guide of (not "in charge only")
        can_add_booking(t) { return this.$can('add', 'tour_reservation') || !t.in_charge_only },
        // a tour's next trip → that day on the calendar + its sheet, scrolled up
        go_day(d) {
            this.date = String(d).slice(0, 10)
            this.load_sheet()
            window.scrollTo({ top: 0, behavior: 'smooth' })
        },
        on_manual_saved(id) {
            this.refresh()
            this.load_tours()
            if (id) this.open(id)
        },
        // same data as the reservations dashboard calendar: staff all trips, guides their own
        load_calendar() {
            this.cal_loading = true
            axios.get('/set_tour/get_reservation/' + (this.is_staff ? 'get_reservation_stats' : 'get_guide_reservation_stats'))
                .then(r => { this.calendar = r.data.calendar || [] })
                .catch(() => {})
                .finally(() => { this.cal_loading = false })
        },
        print() { if (!print_trip_sheet(this.sheet, (k, p) => this.$t(k, p))) this.fail({}) },

        // ── requests / days off ──
        load_requests() { axios.get('/set_tour/trip/open_requests').then(r => { this.requests = r.data }).catch(() => {}) },
        load_off() { axios.get('/set_tour/trip/days_off').then(r => { this.days_off = r.data.days_off }).catch(() => {}) },
        add_off() {
            this.busy = true
            axios.post('/set_tour/trip/days_off', this.off)
                .then(r => { this.days_off = r.data.days_off; this.clashes = r.data.clashes || []; this.off = { date_from: '', date_to: '', note: '' } })
                .catch(this.fail).finally(() => { this.busy = false })
        },
        del_off(id) {
            this.busy = true
            axios.delete('/set_tour/trip/days_off/' + id).then(r => { this.days_off = r.data.days_off }).catch(this.fail).finally(() => { this.busy = false })
        },

        // ── fees ──
        load_fees() {
            axios.get('/set_tour/trip/fee_statement', { params: { month: this.month, guide_id: this.fee_guide || undefined } })
                .then(r => { this.fees = r.data }).catch(this.fail)
        },
        load_guides() {
            if (!this.is_staff || this.guide_options.length) return
            axios.get('/set_tour/get_reservation/get_reservation_stats')
                .then(r => { this.guide_options = (r.data.by_guide || []).filter(g => g.guide_id) }).catch(() => {})
        },
        print_fees() {
            const w = window.open('', '_blank', 'width=900,height=800')
            if (!w || !this.$refs.fees) return
            w.document.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + this.$t('admin.tour_trip_tools.tab_fees') + '</title><style>body{font-family:system-ui,sans-serif;font-size:12px;margin:20px}h2{font-size:16px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #ccc;padding:4px;text-align:left}.text-end{text-align:right}small{display:block;color:#666}button{border:0;background:none;padding:0;font:inherit;font-weight:bold}.fa{display:none}</style></head><body>' + this.$refs.fees.innerHTML
                + '<p><strong>' + this.$t('admin.tour_trip_tools.month_total') + ':</strong> ' + this.sums(this.fees.total) + ' · <strong>' + this.$t('admin.tour_fee.unpaid') + ':</strong> ' + this.sums(this.fees.unpaid) + ' · <strong>' + this.$t('admin.tour_trip_tools.unpaid_all') + ':</strong> ' + this.sums(this.fees.unpaid_all) + '</p>'
                + '<script>window.onload=function(){window.print()}<\/script></body></html>')
            w.document.close()
        },

        // ── reviews ──
        load_reviews() { axios.get('/set_tour/trip/reviews').then(r => { this.reviews = r.data }).catch(this.fail) },
        toggle_review(v) {
            axios.post('/set_tour/trip/reviews/' + v.id, { published: !v.published }).then(() => { v.published = !v.published }).catch(this.fail)
        },
        del_review(v) {
            if (!window.confirm(this.$t('admin.tour_trip_tools.confirm_del_review'))) return
            axios.delete('/set_tour/trip/reviews/' + v.id).then(() => { this.reviews = this.reviews.filter(x => x.id !== v.id) }).catch(this.fail)
        },

        money(v, c) { return v === null || v === undefined ? '—' : money(v, c) },
        sums(obj) { const k = Object.keys(obj || {}); return k.length ? k.map(c => money(obj[c], c)).join(' + ') : money(0, 'EUR') },
        has_sum(obj) { return Object.values(obj || {}).some(v => Number(v) > 0) },
    },
}
</script>

<style scoped>
/* same look as the Guide page (GuidePageComponent) and the reservations dashboard cards */
.tt { margin-bottom: 2rem; }
.tt__head { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; flex-wrap: wrap; }
.tt__head h1 { margin: 0 0 .25rem; font-family: var(--cg-font-display); font-size: 2rem; color: var(--cg-ink); }
.tt__head p { color: var(--cg-stone); }

.tt__tabs { display: flex; flex-wrap: wrap; gap: .4rem; margin: .5rem 0 .5rem; }
.tt__tab { display: inline-flex; align-items: center; gap: .45rem; padding: .5rem .9rem; border: 1px solid var(--cg-line); border-radius: 999px; background: #fff; color: var(--cg-ink); font-weight: 700; font-size: .9rem; cursor: pointer; transition: background .15s, border-color .15s; }
.tt__tab:hover { border-color: var(--cg-accent); }
.tt__tab .fa { color: var(--cg-accent-dark, var(--cg-accent)); }
.tt__tab.is-active { background: var(--cg-accent); border-color: var(--cg-accent); color: #fff; }
.tt__tab.is-active .fa { color: #fff; }
.tt__count { min-width: 1.4rem; padding: .05rem .4rem; border-radius: 999px; background: rgba(0, 0, 0, .08); font-size: .75rem; text-align: center; }
.tt__count.is-warn { background: #e0a100; color: #fff; }
.tt__tab.is-active .tt__count { background: rgba(255, 255, 255, .25); color: #fff; }
.tt__help { margin: 0 0 1rem; color: var(--cg-stone); font-size: .88rem; }
.tt__help .fa { color: var(--cg-accent-dark, var(--cg-accent)); margin-right: .2rem; }

.tt__panel { margin-bottom: 1rem; padding: 1rem 1.1rem; border: 1px solid var(--cg-line); border-radius: var(--cg-r); background: #fff; }
.tt__h { display: flex; align-items: center; gap: .45rem; margin: 0 0 .75rem; font-size: .85rem; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; color: var(--cg-stone); }
.tt__h .fa { color: var(--cg-accent-dark, var(--cg-accent)); }
.tt__muted { color: var(--cg-muted); }

/* toolbar: day / month switcher, filters, print */
.tt__toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem 1.25rem; }
.tt__daynav { display: flex; align-items: center; gap: .6rem; }
.tt__dayname { display: flex; flex-direction: column; min-width: 13rem; text-align: center; }
.tt__dayname strong { font-size: 1.05rem; color: var(--cg-ink); text-transform: capitalize; }
.tt__dayname small { color: var(--cg-stone); }
.tt__chips { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; flex: 1; }
.tt__chip { padding: .3rem .75rem; border: 1px solid var(--cg-line); border-radius: 999px; background: #fff; font-size: .85rem; font-weight: 700; color: var(--cg-ink); cursor: pointer; }
.tt__chip.is-on { background: var(--cg-accent); border-color: var(--cg-accent); color: #fff; }
.tt__date { width: auto; }
.tt__dayhead { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem 1.25rem; margin: 0 0 1rem; padding: .6rem .2rem; }

/* stat cards (as in ReservationsDashboardComponent) */
.tt__cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: .75rem; margin-bottom: 1rem; }
.tt__card { display: flex; flex-direction: column; gap: .15rem; padding: .9rem 1rem; border: 1px solid var(--cg-line); border-left: 4px solid var(--cg-line); border-radius: var(--cg-r); background: #fff; }
.tt__card.is-accent { border-left-color: var(--cg-accent); }
.tt__card.is-warn { border-left-color: #e0a100; }
.tt__card.is-ok { border-left-color: #2fa36b; }
.tt__card.is-danger { border-left-color: #d64545; }
.tt__label { font-size: .75rem; font-weight: 800; letter-spacing: .03em; text-transform: uppercase; color: var(--cg-muted); }
.tt__label .fa { margin-right: .2rem; }
.tt__card strong { font-family: var(--cg-font-display); font-size: 1.6rem; line-height: 1.15; color: var(--cg-ink); }
.tt__sub { font-size: .82rem; color: var(--cg-stone); }

.tt__empty { display: flex; flex-direction: column; align-items: center; gap: .5rem; padding: 2rem 1rem; text-align: center; color: var(--cg-stone); }
.tt__empty .fa { font-size: 2rem; color: var(--cg-accent); }
.tt__empty p { margin: 0; }
.tt__empty.is-inline { flex-direction: row; justify-content: flex-start; padding: .5rem 0; }
.tt__empty.is-inline .fa { font-size: 1.2rem; }

/* trip sheet groups + guest cards */
.tt__group-head { display: flex; justify-content: space-between; align-items: flex-start; gap: .75rem; flex-wrap: wrap; margin-bottom: .75rem; padding-bottom: .75rem; border-bottom: 1px solid var(--cg-line); }
.tt__group-head h2 { margin: 0 0 .25rem; font-family: var(--cg-font-display); font-size: 1.3rem; color: var(--cg-ink); }
.tt__meta { display: flex; flex-wrap: wrap; gap: .25rem .9rem; margin: 0; color: var(--cg-stone); font-size: .88rem; }
.tt__meta .fa { color: var(--cg-accent-dark, var(--cg-accent)); margin-right: .15rem; }
.tt__guests { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: .75rem; }
.tt__guest { display: flex; flex-direction: column; gap: .4rem; padding: .8rem .9rem; border: 1px solid var(--cg-line); border-left: 4px solid #2fa36b; border-radius: var(--cg-r); background: var(--cg-surface-2, #fafaf8); }
.tt__guest.is-waiting { border-left-color: #d64545; }
.tt__guest p { margin: 0; }
.tt__guest-head { display: flex; justify-content: space-between; align-items: center; gap: .5rem; }
.tt__guest-name { padding: 0; border: 0; background: none; font-weight: 800; font-size: 1rem; color: var(--cg-ink); text-align: left; cursor: pointer; }
.tt__guest-name:hover { color: var(--cg-accent-dark, var(--cg-accent)); text-decoration: underline; }
.tt__guest-meta { display: flex; flex-wrap: wrap; gap: .2rem .8rem; color: var(--cg-stone); font-size: .85rem; }
.tt__contact { display: flex; flex-wrap: wrap; gap: .2rem .9rem; font-size: .88rem; }
.tt__contact a { color: var(--cg-accent-dark, var(--cg-accent)); text-decoration: none; word-break: break-all; }
.tt__trip { margin: 0; padding: 0; list-style: none; font-size: .85rem; color: var(--cg-ink); }
.tt__trip li { padding: .1rem 0; }
.tt__safety { padding: .45rem .6rem; border-radius: 8px; background: #fff4f4; border: 1px solid #f3cccc; font-size: .85rem; }
.tt__note { font-size: .85rem; font-style: italic; color: var(--cg-stone); }
.tt__guest-foot { margin-top: auto; padding-top: .35rem; border-top: 1px dashed var(--cg-line); font-size: .82rem; color: var(--cg-stone); }

.tt__pill { display: inline-flex; align-items: center; gap: .25rem; padding: .1rem .55rem; border-radius: 999px; background: rgba(0, 0, 0, .06); font-size: .75rem; font-weight: 700; white-space: nowrap; color: var(--cg-ink); }
.tt__pill.is-warn { background: #fff3cd; color: #8a6100; }
.tt__pill.is-ok { background: #e3f4ea; color: #1f7a4d; }
.tt__flag { display: inline-flex; align-items: center; gap: .3rem; font-size: .82rem; font-weight: 700; }
.tt__flag.is-danger { color: #c03434; }
.tt__flag.is-warn { color: #8a6100; }
.tt__flag.is-ok { color: #1f7a4d; }

/* list items: requests, days off, reviews */
.tt__item { display: flex; align-items: flex-start; gap: .9rem; padding: .8rem 0; border-bottom: 1px solid var(--cg-line); }
.tt__item:first-of-type { padding-top: 0; }
.tt__item:last-child { border-bottom: 0; padding-bottom: 0; }
.tt__item.is-hidden { opacity: .55; }
.tt__item-body { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: .2rem; }
.tt__item-body p { margin: 0; }
.tt__type { flex: 0 0 auto; display: inline-flex; align-items: center; gap: .3rem; min-width: 7.5rem; padding: .25rem .6rem; border-radius: 8px; background: rgba(0, 0, 0, .05); font-size: .8rem; font-weight: 800; color: var(--cg-ink); }
.tt__type.is-change { background: #e8f0fe; color: #1e4fa8; }
.tt__type.is-cancel { background: #fde8e8; color: #b42828; }
.tt__type.is-message { background: #fff3cd; color: #8a6100; }
.tt__type.is-off { background: #eef0f6; color: #4a5272; }
.tt__change { font-size: .88rem; font-weight: 700; color: #1e4fa8; }
.tt__actions { display: flex; flex-wrap: wrap; gap: .3rem; }
.tt__stars { flex: 0 0 auto; min-width: 5.5rem; color: #e0a100; letter-spacing: .05em; }
.tt__stars-off { color: #ddd; }

/* days off form */
.tt__form { display: flex; flex-wrap: wrap; align-items: flex-end; gap: .6rem; }
.tt__form label { display: flex; flex-direction: column; gap: .2rem; font-size: .8rem; font-weight: 700; color: var(--cg-stone); }
.tt__grow { flex: 1; min-width: 200px; }

/* my reservations */
.tt__res-search { max-width: 320px; margin-bottom: .6rem; }
.tt__res-row { cursor: pointer; }
.tt__res td { font-size: .9rem; }
.tt__chip-n { display: inline-block; min-width: 1.3em; margin-left: .2rem; padding: 0 .3rem; border-radius: 999px; background: rgba(0,0,0,.08); font-size: .72rem; text-align: center; }
.tt__chip.is-on .tt__chip-n { background: rgba(255,255,255,.3); }
.tt__legend-note { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; margin: .5rem 0 0; font-size: .8rem; color: var(--cg-muted); }
.tt__sw { display: inline-block; width: .9rem; height: .9rem; border-radius: 3px; border: 1px solid var(--cg-line); margin-left: .5rem; }
/* my tours (bottom of the sheet) */
.tt__tours { margin-top: 1.5rem; }
.tt__tours-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; margin-bottom: .75rem; }
.tt__tours-head .tt__h { margin: 0; }
.tt__tours-head .tt__chips { flex: 0 0 auto; }
.tt__tour-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); gap: .75rem; }
.tt__tour { display: flex; flex-direction: column; gap: .5rem; padding: .85rem .95rem; border: 1px solid var(--cg-line); border-top: 4px solid var(--cg-line); border-radius: var(--cg-r); background: #fff; }
.tt__tour.is-main { border-top-color: var(--cg-accent); }
.tt__tour.is-hidden { background: var(--cg-chalk); }
.tt__tour-head { display: flex; justify-content: space-between; align-items: flex-start; gap: .5rem; }
.tt__tour-title { padding: 0; border: 0; background: none; font-family: var(--cg-font-display); font-size: 1.1rem; line-height: 1.25; color: var(--cg-ink); text-align: left; cursor: pointer; }
.tt__tour-title:hover { color: var(--cg-accent-dark, var(--cg-accent)); text-decoration: underline; }
.tt__next { display: flex; align-items: center; gap: .45rem; width: 100%; margin: 0; padding: .45rem .6rem; border: 0; border-radius: 8px; background: var(--cg-accent-soft, #e6f4ee); color: var(--cg-ink); font-size: .88rem; text-align: left; cursor: pointer; }
.tt__next .fa { color: var(--cg-accent-dark, var(--cg-accent)); }
.tt__next:hover { filter: brightness(.97); }
.tt__next.is-none { background: var(--cg-chalk); color: var(--cg-muted); cursor: default; }
.tt__next.is-none .fa { color: var(--cg-muted); }
.tt__tour-stats { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: .25rem; margin: 0; }
.tt__tour-stats div { display: flex; flex-direction: column; align-items: center; padding: .3rem .1rem; border-radius: 6px; background: var(--cg-surface-2, #fafaf8); text-align: center; }
.tt__tour-stats dt { font-size: .62rem; font-weight: 800; letter-spacing: .02em; text-transform: uppercase; color: var(--cg-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }
.tt__tour-stats dd { margin: 0; font-weight: 800; font-size: .92rem; color: var(--cg-ink); white-space: nowrap; }
.tt__tour-foot { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; margin-top: auto; padding-top: .45rem; border-top: 1px dashed var(--cg-line); }

.tt__table th { font-size: .75rem; text-transform: uppercase; letter-spacing: .03em; color: var(--cg-muted); }
.tt__pre { white-space: pre-line; }

@media (max-width: 575px) {
    .tt__item { flex-wrap: wrap; }
    .tt__dayname { min-width: 0; }
}
</style>
