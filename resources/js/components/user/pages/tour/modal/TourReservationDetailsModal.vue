<template>
    <!-- One tour reservation. Opens with the table row (or just an id), then loads the full
         details (tour, guides, linked accounts, confirmation timeline, trip details) from
         set_tour/get_reservation/get_reservation/{id}.
         `guide`: the same modal for guides (Guide page / My tours reservations), read-only —
         no verify / resend / switch / completion / delete, no linked accounts; loads
         get_guide_reservation/{id} (guest contacts only after the guest confirms).
         docs/FUNCTIONS_DOCS/shop/tour_reservation_verification.md, tour_guides.md -->
    <div>
        <stack-modal
            :show="show_modal"
            :title="$t('admin.tour.reservation_details_title')"
            size="xl"
            @close="close_modal"
            :saveButton="{ visible: false }"
            :cancelButton="{ visible: true, title: $t('common.close'), btnClass: { 'btn btn-secondary': true } }"
        >
            <div class="cg-rd" v-if="reservation">
                <!-- head: tour + status -->
                <header class="cg-rd__head">
                    <div class="cg-rd__head-main">
                        <span class="cg-rd__status" :class="'is-' + status">
                            <i class="fa" :class="status_icon" aria-hidden="true"></i>
                            {{ status_label }}
                        </span>
                        <h3 class="cg-rd__title">
                            <button v-if="guide && reservation.tour_id && tour" type="button" class="cg-rd__title-link" @click="$emit('show_tour', reservation.tour_id)">{{ tour_title }}</button>
                            <template v-else>{{ tour_title }}</template>
                        </h3>
                        <p class="cg-rd__sub">
                            {{ $t('admin.tour.reservation_number_prefix') }}{{ reservation.id }}
                            <span v-if="reservation.created_at"> · {{ $t('admin.tour.rd_made') }} {{ fmt_datetime(reservation.created_at) }}</span>
                        </p>
                        <!-- manual reservation: where it came from, who added it (tour_manual_reservations.md) -->
                        <p v-if="reservation.source" class="cg-rd__sub cg-rd__source">
                            <span class="cg-rd__manual"><i class="fa fa-pencil" aria-hidden="true"></i> {{ $t('admin.tour_manual.manual_badge') }}</span>
                            {{ $t('admin.tour_manual.via', { source: $t('admin.tour_manual.sources.' + reservation.source) }) }}
                            <span v-if="reservation.source_note"> · {{ reservation.source_note }}</span>
                            <span v-if="reservation.created_by_name"> · {{ $t('admin.tour_manual.added_by', { name: reservation.created_by_name }) }}</span>
                        </p>
                    </div>
                    <button v-if="can_edit_details" type="button" class="btn btn-sm btn-outline-primary" @click="edit_details">
                        <i class="fa fa-pencil" aria-hidden="true"></i> {{ $t('admin.tour_manual.edit_btn') }}
                    </button>
                    <div v-if="details_loading" class="spinner-border spinner-border-sm text-secondary" role="status" :title="$t('user.notifications.please_wait')"></div>
                </header>

                <!-- key facts -->
                <div class="cg-rd__facts">
                    <div class="cg-rd__fact">
                        <span class="cg-rd__fact-label"><i class="fa fa-calendar" aria-hidden="true"></i> {{ $t('admin.tour.check_in_col') }}</span>
                        <strong>{{ fmt_date(reservation.check_in) }}</strong>
                        <span class="cg-rd__fact-note">
                            <span v-if="check_in_time">{{ check_in_time }}</span>
                            <span v-if="days_label" :class="{ 'is-past': status === 'past' }">{{ check_in_time ? ' · ' : '' }}{{ days_label }}</span>
                        </span>
                    </div>
                    <div class="cg-rd__fact">
                        <span class="cg-rd__fact-label"><i class="fa fa-users" aria-hidden="true"></i> {{ $t('admin.tour.persons_col') }}</span>
                        <strong>{{ reservation.persons || '—' }}</strong>
                        <span class="cg-rd__fact-note">{{ $t('admin.tour.rd_people') }}</span>
                    </div>
                    <div class="cg-rd__fact">
                        <span class="cg-rd__fact-label"><i class="fa fa-clock-o" aria-hidden="true"></i> {{ $t('admin.tour.rd_duration') }}</span>
                        <strong>{{ reservation.days ? days_text(reservation.days) : '—' }}</strong>
                        <span class="cg-rd__fact-note" v-if="tour_duration">{{ $t('admin.tour_prices.tour_length', { text: tour_duration }) }}</span>
                    </div>
                    <div class="cg-rd__fact" v-if="reservation.tour_language">
                        <span class="cg-rd__fact-label"><i class="fa fa-language" aria-hidden="true"></i> {{ $t('shop.tour.lang.label') }}</span>
                        <strong>{{ $t('shop.tour.lang.' + reservation.tour_language) }}</strong>
                    </div>
                    <div class="cg-rd__fact is-price">
                        <span class="cg-rd__fact-label"><i class="fa fa-tag" aria-hidden="true"></i> {{ $t('admin.tour.rd_price') }}</span>
                        <template v-if="reservation.price_total !== null && reservation.price_total !== undefined">
                            <strong>{{ money_of(has_gear_price ? Number(reservation.price_total) + Number(reservation.gear_price_total) : reservation.price_total) }}</strong>
                            <span class="cg-rd__fact-note">{{ price_breakdown }}</span>
                            <!-- tour + gear rent (tour_gear.md#gear-prices) -->
                            <span v-if="has_gear_price" class="cg-rd__fact-note">{{ $t('admin.tour_trip.price_split', { tour: money_of(reservation.price_total), gear: money_of(reservation.gear_price_total) }) }}</span>
                        </template>
                        <template v-else>
                            <strong>{{ reservation.days ? $t('admin.tour_prices.on_request') : '—' }}</strong>
                            <span class="cg-rd__fact-note" v-if="tour && tour.min_price">{{ $t('admin.tour_prices.tour_from', { price: price_label }) }}</span>
                            <span v-if="has_gear_price" class="cg-rd__fact-note">{{ $t('admin.tour_trip.gear_rent_plus', { price: money_of(reservation.gear_price_total) }) }}</span>
                        </template>
                    </div>
                </div>

                <div class="cg-rd__grid">
                    <!-- the guest's message: first and full width (admin and guide, before confirming too) -->
                    <section class="cg-rd__card cg-rd__msgcard">
                        <h4><i class="fa fa-comment-o" aria-hidden="true"></i> {{ $t('admin.tour.rd_message') }}</h4>
                        <p v-if="reservation.text" class="cg-rd__message">{{ reservation.text }}</p>
                        <p v-else class="cg-rd__muted">{{ $t('admin.tour.rd_no_message') }}</p>
                    </section>

                    <!-- confirmation timeline -->
                    <section class="cg-rd__card">
                        <h4><i class="fa fa-envelope-o" aria-hidden="true"></i> {{ $t('admin.tour.rd_confirmation') }}</h4>
                        <ol class="cg-rd__timeline">
                            <li class="is-done">
                                <strong>{{ $t('admin.tour.rd_step_made') }}</strong>
                                <span>{{ reservation.created_at ? fmt_datetime(reservation.created_at) : $t('admin.tour.rd_mail_unknown') }}</span>
                            </li>
                            <li :class="reservation.verify_sent_at || reservation.verify_method === 'email' ? 'is-done' : (['admin', 'manual'].includes(reservation.verify_method) ? 'is-skip' : 'is-wait')">
                                <strong>{{ $t('admin.tour.rd_step_mail') }}</strong>
                                <span v-if="reservation.verify_sent_at">
                                    {{ fmt_datetime(reservation.verify_sent_at) }}
                                    <em v-if="reservation.verify_sent_count > 1">· {{ $t('admin.tour.rd_sent_times', { n: reservation.verify_sent_count }) }}</em>
                                </span>
                                <span v-else-if="['admin', 'manual'].includes(reservation.verify_method)">{{ $t('admin.tour.rd_mail_skipped') }}</span>
                                <span v-else>{{ $t('admin.tour.rd_mail_unknown') }}</span>
                            </li>
                            <li :class="is_verified ? 'is-done' : 'is-wait'">
                                <strong>{{ is_verified ? $t('admin.tour.rd_step_confirmed') : $t('admin.tour.rd_step_waiting') }}</strong>
                                <span v-if="is_verified">
                                    {{ reservation.verified_at ? fmt_datetime(reservation.verified_at) : $t('admin.tour.verified_yes') }}
                                    <em v-if="reservation.verify_method">· {{ $t('admin.tour.verify_method_' + reservation.verify_method) }}</em>
                                </span>
                                <span v-else>{{ $t('admin.tour.waiting_email_confirm') }}</span>
                            </li>
                        </ol>
                        <div v-if="!is_verified && !guide" class="cg-rd__card-actions">
                            <button type="button" class="btn btn-success btn-sm" :disabled="isLoading" @click="verifyReservation">
                                <i class="fa fa-check" aria-hidden="true"></i> {{ $t('admin.tour.verify_btn') }}
                            </button>
                            <button v-if="reservation.email" type="button" class="btn btn-outline-secondary btn-sm" :disabled="isLoading" @click="resendVerification">
                                <i class="fa fa-refresh" aria-hidden="true"></i> {{ $t('admin.tour.resend_confirm_btn') }}
                            </button>
                        </div>
                    </section>

                    <!-- reserver -->
                    <section class="cg-rd__card">
                        <h4><i class="fa fa-user" aria-hidden="true"></i> {{ $t('admin.tour.rd_reserver') }}</h4>
                        <dl class="cg-rd__list">
                            <dt>{{ $t('common.name') }}</dt>
                            <dd>{{ reservation.name || '—' }}</dd>
                            <dt>{{ $t('common.email') }}</dt>
                            <dd><a v-if="reservation.email" :href="'mailto:' + reservation.email">{{ reservation.email }}</a><span v-else>—</span></dd>
                            <dt>{{ $t('admin.tour.rd_phone') }}</dt>
                            <dd><a v-if="reservation.phone" :href="'tel:' + reservation.phone">{{ reservation.phone }}</a><span v-else>—</span></dd>
                            <dt>{{ $t('admin.tour.rd_from') }}</dt>
                            <dd>{{ [reservation.city, reservation.country].filter(Boolean).join(', ') || '—' }}</dd>
                            <template v-if="!guide">
                            <dt>{{ $t('admin.tour.rd_account') }}</dt>
                            <dd>
                                <template v-if="accounts.length">
                                    <span v-for="u in accounts" :key="u.id" class="cg-rd__chip">
                                        <i class="fa fa-user-circle-o" aria-hidden="true"></i> {{ [u.name, u.surname].filter(Boolean).join(' ') }} <small>#{{ u.id }}</small>
                                    </span>
                                </template>
                                <span v-else class="cg-rd__muted">{{ $t('admin.tour.rd_guest') }}</span>
                            </dd>
                            </template>
                        </dl>
                        <p v-if="guide && !is_verified" class="cg-rd__wait">
                            <i class="fa fa-hourglass-half" aria-hidden="true"></i> {{ $t('admin.guide_page.waiting') }}
                        </p>
                        <p v-if="!guide && details && details.same_email_count" class="cg-rd__note">
                            <i class="fa fa-history" aria-hidden="true"></i>
                            {{ $t('admin.tour.rd_same_email', { n: details.same_email_count }) }}
                        </p>
                    </section>

                    <!-- trip details from the form: experience, gear, transfer (docs/FUNCTIONS_DOCS/shop/tour_gear.md) -->
                    <section class="cg-rd__card">
                        <h4><i class="fa fa-suitcase" aria-hidden="true"></i> {{ $t('admin.tour_trip.title') }}</h4>
                        <dl class="cg-rd__list">
                            <dt>{{ $t('shop.tour.trip.experience') }}</dt>
                            <dd>{{ reservation.climbing_experience ? $t('shop.tour.trip.exp_' + reservation.climbing_experience) : $t('admin.tour_trip.not_asked') }}</dd>
                            <dt>{{ $t('shop.tour.trip.gear') }}</dt>
                            <dd>
                                <template v-if="reservation.gear_choice">
                                    {{ $t('shop.tour.trip.gear_' + reservation.gear_choice) }}
                                    <div v-if="missing_gear.length && reservation.gear_choice !== 'own'" class="cg-rd__rent">
                                        <span v-for="g in missing_gear" :key="g.id" class="cg-rd__chip is-warn">
                                            <i class="fa fa-shopping-bag" aria-hidden="true"></i> {{ gear_name(g) }}<small v-if="g.rentable === false"> · {{ $t('shop.tour.trip.not_for_rent') }}</small><small v-else-if="Number(g.price) > 0"> · {{ $t('admin.tour_gear.price_per_day', { price: money_of(g.price) }) }}</small>
                                        </span>
                                    </div>
                                </template>
                                <span v-else class="cg-rd__muted">{{ reservation.climbing_experience ? $t('admin.tour_trip.not_said') : $t('admin.tour_trip.not_asked') }}</span>
                            </dd>
                            <!-- rent of the missing gear: Σ item price × persons × days, saved with the reservation -->
                            <template v-if="needs_gear">
                                <dt>{{ $t('admin.tour_trip.gear_rent') }}</dt>
                                <dd>
                                    <template v-if="has_gear_price">
                                        <strong>{{ money_of(reservation.gear_price_total) }}</strong>
                                        <small class="cg-rd__muted d-block">{{ gear_breakdown }}</small>
                                    </template>
                                    <span v-else class="cg-rd__muted">{{ $t('admin.tour_trip.gear_no_price') }}</span>
                                </dd>
                            </template>
                            <!-- needs gear → "Gear prepared" mark; until then it counts in the "Gear to prepare" alert -->
                            <template v-if="needs_gear">
                                <dt>{{ $t('admin.tour_trip.gear_ready') }}</dt>
                                <dd class="cg-rd__gearready">
                                    <span v-if="reservation.gear_ready_at" class="cg-rd__chip is-ok">{{ $t('admin.tour_trip.gear_prepared') }} · {{ fmt_date(reservation.gear_ready_at) }}</span>
                                    <span v-else class="cg-rd__chip is-warn"><i class="fa fa-shopping-bag" aria-hidden="true"></i> {{ $t('admin.tour_trip.gear_to_prepare') }}</span>
                                    <button v-if="!guide && $can('edit', 'tour_reservation')" type="button" class="btn btn-sm" :class="reservation.gear_ready_at ? 'btn-outline-secondary' : 'btn-success'" :disabled="isLoading" @click="setStatus({ gear_ready: !reservation.gear_ready_at })">
                                        {{ reservation.gear_ready_at ? $t('admin.tour_fee.undo') : $t('admin.tour_trip.mark_gear_ready') }}
                                    </button>
                                </dd>
                            </template>
                            <dt>{{ $t('shop.tour.trip.transfer') }}</dt>
                            <dd>
                                <template v-if="reservation.transfer">
                                    <i class="fa" :class="reservation.transfer === 'tbilisi' ? 'fa-bus' : 'fa-map-marker'" aria-hidden="true"></i>
                                    {{ $t('shop.tour.trip.transfer_' + reservation.transfer) }}
                                    <small v-if="reservation.transfer === 'tbilisi' && reservation.persons" class="cg-rd__muted d-block">{{ $t('admin.tour_trip.seats', { n: reservation.persons }) }}</small>
                                </template>
                                <span v-else class="cg-rd__muted">{{ $t('admin.tour_trip.not_asked') }}</span>
                            </dd>
                        </dl>
                        <template v-if="tour_gear.length">
                            <h5 class="cg-rd__sub">{{ $t('admin.tour_trip.tour_gear') }}</h5>
                            <ul class="cg-rd__gear">
                                <li v-for="g in tour_gear" :key="g.id" :class="{ 'is-rent': rents(g) }">
                                    <span>{{ gear_name(g) }}</span>
                                    <small v-if="!g.required" class="cg-rd__muted"> · {{ $t('shop.tour.trip.recommended') }}</small>
                                    <small v-if="g.rentable && Number(g.rent_price) > 0" class="cg-rd__muted"> · {{ $t('admin.tour_gear.price_per_day', { price: money_of(g.rent_price) }) }}</small>
                                    <template v-if="reservation.gear_choice">
                                        <span v-if="rents(g)" class="cg-rd__chip is-warn">{{ g.rentable ? $t('admin.tour_trip.needs') : $t('admin.tour_trip.missing') }}</span>
                                        <span v-else class="cg-rd__chip is-ok">{{ $t('admin.tour_trip.has') }}</span>
                                    </template>
                                </li>
                            </ul>
                        </template>
                    </section>

                    <!-- tour + guides -->
                    <section class="cg-rd__card" v-if="tour">
                        <h4><i class="fa fa-map-signs" aria-hidden="true"></i> {{ $t('admin.tour.rd_tour') }}</h4>
                        <dl class="cg-rd__list">
                            <dt>{{ $t('admin.tour.rd_tour') }}</dt>
                            <dd>
                                <a v-if="tour.public_url" :href="tour.public_url" target="_blank" rel="noopener">{{ tour_title }} <i class="fa fa-external-link" aria-hidden="true"></i></a>
                                <span v-else>{{ tour_title }}</span>
                                <button v-if="guide && reservation.tour_id" type="button" class="btn btn-sm btn-outline-primary ms-1" @click="$emit('show_tour', reservation.tour_id)">
                                    <i class="fa fa-eye" aria-hidden="true"></i> {{ $t('admin.guide_tour.details_btn') }}
                                </button>
                                <span v-if="!tour.published" class="cg-rd__chip is-warn">{{ $t('admin.tour.rd_unpublished') }}</span>
                            </dd>
                            <template v-if="tour_location">
                                <dt>{{ $t('admin.tour.rd_location') }}</dt>
                                <dd v-html="tour_location"></dd>
                            </template>
                            <dt>{{ $t('admin.tour.rd_guide') }}</dt>
                            <dd>
                                <div v-for="g in tour_guides" :key="g.id" class="cg-rd__guide">
                                    <strong>{{ g.name }} <span v-if="g.is_main" class="cg-rd__star" :title="$t('admin.tour_guides.general')">★</span></strong>
                                    <a v-if="g.email" :href="'mailto:' + g.email">{{ g.email }}</a>
                                </div>
                                <span v-if="!tour_guides.length" class="cg-rd__muted">{{ $t('admin.tour.rd_no_guide') }}</span>
                            </dd>
                        </dl>
                    </section>

                    <!-- guide in charge: switch (only to the tour's guides) + history -->
                    <section class="cg-rd__card cg-rd__guidecard">
                        <h4><i class="fa fa-compass" aria-hidden="true"></i> {{ $t('admin.tour_guides.guide_in_charge') }}</h4>
                        <div v-if="details && details.guide" class="cg-rd__incharge">
                            <strong>{{ details.guide.name }}</strong>
                            <span v-if="is_general(details.guide.id)" class="cg-rd__chip">★ {{ $t('admin.tour_guides.general') }}</span>
                            <small>
                                <a v-if="details.guide.email" :href="'mailto:' + details.guide.email">{{ details.guide.email }}</a>
                                <template v-if="details.guide.phone"> · <a :href="'tel:' + details.guide.phone">{{ details.guide.phone }}</a></template>
                            </small>
                        </div>
                        <p v-else-if="details" class="cg-rd__muted">{{ $t('admin.tour_guides.nobody') }}</p>

                        <div v-if="!guide && details && tour_guides.length > 1 && $can('edit', 'tour_reservation')" class="cg-rd__switch">
                            <label class="form-label">{{ $t('admin.tour_guides.switch_to') }}</label>
                            <div class="cg-rd__switch-row">
                                <select v-model="switch_form.user_id" class="form-select form-select-sm">
                                    <option value="">{{ $t('admin.tour_guides.choose_guide') }}</option>
                                    <option v-for="g in tour_guides.filter(x => !details.guide || x.id !== details.guide.id)" :key="g.id" :value="g.id">{{ g.name }}{{ g.is_main ? ' ★' : '' }}</option>
                                </select>
                                <button type="button" class="btn btn-sm btn-warning" :disabled="!switch_form.user_id || isLoading" @click="switchGuide">
                                    <i class="fa fa-exchange" aria-hidden="true"></i> {{ $t('admin.tour_guides.switch_btn') }}
                                </button>
                            </div>
                            <input v-model="switch_form.note" type="text" maxlength="500" class="form-control form-control-sm mt-2" :placeholder="$t('admin.tour_guides.note_ph')">
                            <small class="cg-rd__muted d-block mt-1"><i class="fa fa-envelope-o" aria-hidden="true"></i> {{ $t('admin.tour_guides.mails_hint') }}</small>
                        </div>

                        <ol v-if="details && details.guide_history && details.guide_history.length" class="cg-rd__ghist">
                            <li v-for="h in details.guide_history" :key="h.id">
                                <strong>{{ h.from || '—' }} → {{ h.to || '—' }}</strong>
                                <span>{{ fmt_datetime(h.at) }} · {{ $t('admin.tour_guides.reason_' + (h.reason || 'manual')) }}<template v-if="h.by"> · {{ h.by }}</template></span>
                                <em v-if="h.note">“{{ h.note }}”</em>
                            </li>
                        </ol>
                    </section>

                    <!-- safety: emergency contact + health / diet (guest form, optional) -->
                    <section v-if="reservation.emergency_name || reservation.emergency_phone || reservation.health_notes" class="cg-rd__card">
                        <h4><i class="fa fa-heartbeat" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.safety') }}</h4>
                        <dl class="cg-rd__list">
                            <template v-if="reservation.emergency_name || reservation.emergency_phone">
                                <dt>{{ $t('admin.tour_trip_tools.emergency') }}</dt>
                                <dd>{{ reservation.emergency_name }} <a v-if="reservation.emergency_phone" :href="'tel:' + reservation.emergency_phone">{{ reservation.emergency_phone }}</a></dd>
                            </template>
                            <template v-if="reservation.health_notes">
                                <dt>{{ $t('admin.tour_trip_tools.health') }}</dt>
                                <dd class="cg-rd__pre">{{ reservation.health_notes }}</dd>
                            </template>
                        </dl>
                    </section>

                    <!-- guest requests from the manage page (change dates / cancel / message) -->
                    <section v-if="requests.length" class="cg-rd__card">
                        <h4><i class="fa fa-hand-paper-o" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.requests') }}</h4>
                        <div v-for="q in requests" :key="q.id" class="cg-rd__req" :class="'is-' + q.state">
                            <div class="d-flex justify-content-between gap-2">
                                <strong>{{ $t('shop.tour.manage.type_' + q.type) }}</strong>
                                <span class="cg-rd__chip" :class="q.state === 'open' ? 'is-warn' : (q.state === 'done' ? 'is-ok' : '')">{{ $t('shop.tour.manage.state_' + q.state) }}</span>
                            </div>
                            <small class="cg-rd__muted d-block">{{ fmt_datetime(q.created_at) }}</small>
                            <div v-if="q.new_check_in" class="small">→ {{ fmt_date(q.new_check_in) }}<template v-if="q.new_days"> · {{ q.new_days }} {{ $t('admin.tour_trip_tools.days') }}</template><template v-if="q.new_persons"> · {{ q.new_persons }} 👤</template></div>
                            <p v-if="q.message" class="mb-1 small cg-rd__pre">{{ q.message }}</p>
                            <p v-if="q.answer" class="mb-0 small"><i class="fa fa-reply" aria-hidden="true"></i> {{ q.answer }} <span v-if="q.handled_by_name" class="cg-rd__muted">— {{ q.handled_by_name }}</span></p>
                            <div v-if="q.state === 'open' && can_act" class="mt-2">
                                <textarea v-model="answers[q.id]" rows="2" maxlength="1000" class="form-control form-control-sm" :placeholder="$t('admin.tour_trip_tools.answer_ph')"></textarea>
                                <div class="d-flex gap-2 mt-1">
                                    <button type="button" class="btn btn-sm btn-success" :disabled="isLoading" @click="handle_request(q, 'done')">✓ {{ $t('admin.tour_trip_tools.done') }}</button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="isLoading" @click="handle_request(q, 'declined')">{{ $t('admin.tour_trip_tools.decline') }}</button>
                                </div>
                                <small v-if="q.type === 'change'" class="cg-rd__muted d-block mt-1">{{ $t('admin.tour_trip_tools.change_hint') }}</small>
                                <small v-if="q.type === 'cancel'" class="cg-rd__muted d-block mt-1">{{ $t('admin.tour_trip_tools.cancel_hint') }}</small>
                            </div>
                        </div>
                    </section>

                    <!-- cancelled / no-show / expired + guest link + review -->
                    <section class="cg-rd__card">
                        <h4><i class="fa fa-toggle-on" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.state_title') }}</h4>
                        <div v-if="reservation.status" class="cg-rd__closed">
                            <strong>{{ $t('admin.tour_trip_tools.state_' + reservation.status) }}</strong>
                            <small class="cg-rd__muted d-block">{{ fmt_datetime(reservation.status_at) }} · {{ $t('admin.tour_trip_tools.by_' + (reservation.status_by || 'staff')) }}</small>
                            <p v-if="reservation.status_reason" class="mb-1 small">{{ reservation.status_reason }}</p>
                            <button v-if="can_act" type="button" class="btn btn-sm btn-outline-primary" :disabled="isLoading" @click="set_state(null)">{{ $t('admin.tour_trip_tools.reopen') }}</button>
                        </div>
                        <div v-else-if="can_act && !reservation.completed_at">
                            <input v-model="state_reason" type="text" maxlength="500" class="form-control form-control-sm mb-2" :placeholder="$t('admin.tour_trip_tools.reason_ph')">
                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-sm btn-outline-danger" :disabled="isLoading" @click="set_state('cancelled')">{{ $t('admin.tour_trip_tools.cancel') }}</button>
                                <button v-if="status === 'past'" type="button" class="btn btn-sm btn-outline-secondary" :disabled="isLoading" @click="set_state('no_show')">{{ $t('admin.tour_trip_tools.no_show') }}</button>
                            </div>
                            <small class="cg-rd__muted d-block mt-1">{{ $t('admin.tour_trip_tools.state_hint') }}</small>
                        </div>
                        <p v-else class="cg-rd__muted mb-0">{{ $t('admin.tour_trip_tools.state_open') }}</p>

                        <div v-if="reservation.manage_url" class="mt-2">
                            <button type="button" class="btn btn-sm btn-link px-0" @click="copy(reservation.manage_url)"><i class="fa fa-link" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.copy_guest_link') }}</button>
                        </div>
                        <small v-if="reservation.trip_reminder_sent_at" class="cg-rd__muted d-block">✉ {{ $t('admin.tour_trip_tools.reminder_sent') }} · {{ fmt_date(reservation.trip_reminder_sent_at) }}</small>
                        <small v-if="reservation.review_requested_at" class="cg-rd__muted d-block">✉ {{ $t('admin.tour_trip_tools.review_asked') }} · {{ fmt_date(reservation.review_requested_at) }}</small>

                        <div v-if="reservation.review" class="cg-rd__review mt-2">
                            <strong>{{ $t('admin.tour_trip_tools.review') }}:</strong>
                            <span class="cg-rd__stars">{{ '★'.repeat(reservation.review.rating) }}{{ '☆'.repeat(5 - reservation.review.rating) }}</span>
                            <small v-if="reservation.review.guide_rating" class="cg-rd__muted"> · {{ $t('admin.tour_trip_tools.guide_stars', { n: reservation.review.guide_rating }) }}</small>
                            <p v-if="reservation.review.text" class="mb-0 small cg-rd__pre">{{ reservation.review.text }}</p>
                        </div>
                    </section>

                    <!-- completion + climbing.ge fee (fee only when a helper guide has it) -->
                    <section class="cg-rd__card">
                        <h4><i class="fa fa-flag-checkered" aria-hidden="true"></i> {{ $t('admin.tour_fee.title') }}</h4>
                        <div class="cg-rd__state">
                            <div>
                                <strong>{{ $t('admin.tour_fee.tour') }}</strong>
                                <span v-if="reservation.completed_at" class="cg-rd__chip is-ok">✓ {{ $t('admin.tour_fee.completed') }} · {{ fmt_date(reservation.completed_at) }}</span>
                                <span v-else class="cg-rd__muted">{{ $t('admin.tour_fee.not_completed') }}</span>
                            </div>
                            <button v-if="!guide && $can('edit', 'tour_reservation')" type="button" class="btn btn-sm" :class="reservation.completed_at ? 'btn-outline-secondary' : 'btn-success'" :disabled="isLoading" @click="setStatus({ completed: !reservation.completed_at })">
                                {{ reservation.completed_at ? $t('admin.tour_fee.undo') : $t('admin.tour_fee.mark_completed') }}
                            </button>
                        </div>
                        <div class="cg-rd__state">
                            <div>
                                <strong>{{ $t('admin.tour_fee.fee') }}</strong>
                                <template v-if="reservation.commission_percent">
                                    <span class="cg-rd__fee">{{ reservation.commission_amount !== null && reservation.commission_amount !== undefined ? money_of(reservation.commission_amount) : '' }} ({{ Number(reservation.commission_percent) }}%)</span>
                                    <span v-if="reservation.commission_paid_at" class="cg-rd__chip is-ok">✓ {{ $t('admin.tour_fee.paid') }} · {{ fmt_date(reservation.commission_paid_at) }}</span>
                                    <span v-else class="cg-rd__chip is-warn">{{ $t('admin.tour_fee.unpaid') }}</span>
                                </template>
                                <span v-else class="cg-rd__muted">{{ $t('admin.tour_fee.no_fee') }}</span>
                            </div>
                            <button v-if="!guide && reservation.commission_percent && $can('edit', 'tour_reservation')" type="button" class="btn btn-sm" :class="reservation.commission_paid_at ? 'btn-outline-secondary' : 'btn-warning'" :disabled="isLoading" @click="setStatus({ commission_paid: !reservation.commission_paid_at })">
                                {{ reservation.commission_paid_at ? $t('admin.tour_fee.undo') : $t('admin.tour_fee.mark_paid') }}
                            </button>
                        </div>
                        <p class="cg-rd__note">{{ $t('admin.tour_fee.rule') }}</p>
                    </section>

                </div>

                <!-- actions -->
                <div class="cg-rd__actions">
                    <a v-if="reservation.email" class="btn btn-primary" :href="mail_link">
                        <i class="fa fa-envelope" aria-hidden="true"></i> {{ $t('admin.tour.send_email_btn') }}
                    </a>
                    <a v-if="reservation.phone" class="btn btn-outline-primary" :href="'tel:' + reservation.phone">
                        <i class="fa fa-phone" aria-hidden="true"></i> {{ $t('admin.tour.rd_call') }}
                    </a>
                    <button type="button" class="btn btn-outline-primary" @click="addToCalendar">
                        <i class="fa fa-calendar-plus-o" aria-hidden="true"></i> {{ $t('admin.tour.add_to_calendar_btn') }}
                    </button>
                    <button v-if="!guide && $can('del', 'tour_reservation')" type="button" class="btn btn-outline-danger ms-auto" @click="showDeleteConfirm = true">
                        <i class="fa fa-trash" aria-hidden="true"></i> {{ $t('common.delete') }}
                    </button>
                </div>

                <!-- delete confirmation -->
                <div v-if="showDeleteConfirm && !guide" class="cg-rd__confirm" role="alertdialog">
                    <p><strong>{{ $t('admin.tour.confirm_delete_title') }}</strong> {{ $t('admin.tour.confirm_delete_reservation_msg') }} <span class="cg-rd__muted">{{ $t('admin.tour.action_cannot_be_undone') }}</span></p>
                    <div>
                        <button type="button" class="btn btn-secondary btn-sm" @click="showDeleteConfirm = false">{{ $t('admin.comments.cancel_btn') }}</button>
                        <button type="button" class="btn btn-danger btn-sm" :disabled="isLoading" @click="deleteReservation">
                            <i class="fa fa-trash" aria-hidden="true"></i> {{ $t('common.delete') }}
                        </button>
                    </div>
                </div>
            </div>

            <div v-else-if="details_loading" class="text-center py-5"><div class="spinner-border text-primary" role="status"></div></div>
            <div v-else class="cg-rd__empty">
                <i class="fa fa-exclamation-circle" aria-hidden="true"></i>
                <h4>{{ $t('admin.tour.no_reservation_data_title') }}</h4>
                <p>{{ $t('admin.tour.unable_to_load_reservation') }}</p>
            </div>
        </stack-modal>
    </div>
</template>

<script>
    import { money, gear_price } from '../../../../../services/shop/tourPrice.js'

    // check_in is saved as "2026-12-01T10:00" (datetime-local) or an older "2026-12-01"
    function to_date(v) {
        if (!v) return null;
        const only = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(v));
        if (only) return new Date(+only[1], +only[2] - 1, +only[3]);
        const d = new Date(String(v).replace(' ', 'T'));
        return isNaN(d.getTime()) ? null : d;
    }
    const has_time = v => /\d{2}:\d{2}/.test(String(v || ''));

    export default {
        emits: ['deleted', 'verified', 'show_tour', 'edit'],
        props: {
            // read-only guide version (no admin permission needed)
            guide: { type: Boolean, default: false },
        },
        data(){
            return{
                show_modal: false,
                showDeleteConfirm: false,
                isLoading: false,
                details_loading: false,
                reservation: null,
                pending_id: null,
                details: null,
                switch_form: { user_id: '', note: '', notify: true },
                state_reason: '',
                answers: {},
            }
        },
        computed: {
            locale() { return this.$i18n.locale === 'ka' ? 'ka' : 'us'; },
            date_locale() { return this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB'; },
            tour() { return this.details && this.details.tour; },
            guides() { return (this.details && this.details.guides) || []; },
            accounts() { return (this.details && this.details.accounts) || []; },
            // the tour's guides (general first) — the only people a reservation can switch to
            tour_guides() { return (this.details && this.details.tour_guides) || []; },
            tour_gear() { return (this.details && this.details.tour_gear) || []; },
            // the items the guest doesn't have (names kept with the reservation)
            needs_gear() { return !!this.reservation && ['rent', 'partial'].includes(this.reservation.gear_choice); },
            missing_gear() { return ((this.reservation && this.reservation.gear_rent) || []).filter(g => this.gear_name(g)); },
            has_gear_price() { return !!this.reservation && Number(this.reservation.gear_price_total) > 0; },
            // "20 € × 3 persons × 2 days" — prices saved in the reservation's snapshot
            gear_breakdown() {
                const r = this.reservation;
                if (!r) return '';
                const g = gear_price(r.gear_rent, r.persons, r.days);
                return this.money_of(g.per_person_day) + ' × ' + this.$t('admin.tour_trip.n_persons', { n: Math.max(Number(r.persons) || 1, 1) }) + ' × ' + this.days_text(Math.max(Number(r.days) || 1, 1));
            },
            tour_title() {
                const t = this.tour;
                if (!t) {
                    // the tour was deleted: the title saved with the reservation
                    const r = (this.details && this.details.tour_title ? this.details : this.reservation) || {};
                    const saved = (this.locale === 'ka' && r.tour_title_ka) || r.tour_title;
                    if (saved) return saved + ' (' + this.$t('admin.tour.rd_tour_deleted') + ')';
                    return this.$t('admin.tour.tour_hash_prefix') + (this.reservation ? this.reservation.tour_id : '');
                }
                return t[this.locale + '_title'] || t.us_title || t.url_title;
            },
            tour_location() { return this.tour ? (this.tour[this.locale + '_location'] || this.tour.us_location || '') : ''; },
            tour_duration() { return this.tour ? (this.tour[this.locale + '_duration'] || this.tour.us_duration || '') : ''; },
            is_verified() {
                const v = this.reservation && this.reservation.verificate;
                return v === true || v === 1 || v === '1';
            },
            // past (check-in day gone) > confirmed > waiting
            status() {
                // cancelled / no-show / expired (TourTripService) beat the date
                if (this.reservation && this.reservation.status) return 'closed';
                const d = to_date(this.reservation && this.reservation.check_in);
                const today = new Date(); today.setHours(0, 0, 0, 0);
                if (d && d < today) return 'past';
                return this.is_verified ? 'confirmed' : 'waiting';
            },
            status_label() {
                return {
                    past: this.$t('admin.tour.rd_status_past'),
                    confirmed: this.$t('admin.tour.rd_status_confirmed'),
                    waiting: this.$t('admin.tour.rd_status_waiting'),
                    closed: this.reservation && this.reservation.status ? this.$t('admin.tour_trip_tools.state_' + this.reservation.status) : '',
                }[this.status];
            },
            status_icon() {
                return { past: 'fa-history', confirmed: 'fa-check-circle', waiting: 'fa-hourglass-half', closed: 'fa-ban' }[this.status];
            },
            check_in_time() {
                const v = this.reservation && this.reservation.check_in;
                const d = to_date(v);
                return d && has_time(v) ? d.toLocaleTimeString(this.date_locale, { hour: '2-digit', minute: '2-digit' }) : '';
            },
            // "in 12 days" / "today" / "5 days ago"
            days_label() {
                const d = to_date(this.reservation && this.reservation.check_in);
                if (!d) return '';
                const a = new Date(d); a.setHours(0, 0, 0, 0);
                const b = new Date(); b.setHours(0, 0, 0, 0);
                const days = Math.round((a - b) / 86400000);
                if (days === 0) return this.$t('admin.tour.rd_today');
                return days > 0 ? this.$t('admin.tour.rd_in_days', { n: days }) : this.$t('admin.tour.rd_days_ago', { n: -days });
            },
            // min_price is free text ("100", "100$", "from 80 GEL") — add ₾ only to a bare number
            price_label() {
                const p = String((this.tour && this.tour.min_price) || '').trim();
                return /^\d+([.,]\d+)?$/.test(p) ? p + ' ₾' : p;
            },
            // "180 ₾ × 3 persons" / "group price" — from the saved snapshot
            price_breakdown() {
                const q = this.reservation && this.reservation.price_details;
                if (!q) return '';
                // agreed by hand (tour_manual_reservations.md) — older snapshots have only `manual`
                if (q.manual || q.price_type === 'manual' || this.reservation.price_manual) return this.$t('admin.tour_manual.price_agreed_note', { n: q.persons || this.reservation.persons });
                const tour = q.price_type === 'per_group' ? this.$t('admin.tour_prices.per_group') : this.money_of(q.unit_price) + ' × ' + q.persons;
                // transfer from Tbilisi, part of price_total (snapshots before 2026-12-31 have none)
                if (q.transfer_total === null || q.transfer_total === undefined) return tour;
                return tour + ' · ' + (q.transfer_total > 0
                    ? this.$t('shop.tour.calc.incl_transfer', { price: this.money_of(q.transfer_total) })
                    : this.$t('shop.tour.calc.transfer_free'));
            },
            requests() { return (this.reservation && this.reservation.requests) || []; },
            // staff with edit, or the guide in charge (TourTripController::can)
            // edit the guest / trip / price (TourManualReservationModal): staff any reservation,
            // a guide the manual ones they added (server flag can_edit)
            can_edit_details() { return this.guide ? !!(this.details && this.details.can_edit) : this.$can('edit', 'tour_reservation'); },
            can_act() { return this.guide ? !!(this.details && this.details.is_mine) : this.$can('edit', 'tour_reservation'); },
            mail_link() {
                const subject = encodeURIComponent(this.$t('admin.tour.rd_mail_subject', { tour: this.tour_title }));
                return 'mailto:' + this.reservation.email + '?subject=' + subject;
            },
        },
        methods: {
            // guide pages / calendar: only the id is known — the row comes with the details
            open_by_id(id){
                this.show_modal_func({ id });
            },
            show_modal_func(reservation){
                // only an id: nothing to draw until the details arrive (spinner)
                this.reservation = reservation && Object.keys(reservation).length > 1 ? { ...reservation } : null;
                this.pending_id = reservation ? reservation.id : null;
                this.details = null;
                this.switch_form = { user_id: '', note: '', notify: true };
                this.showDeleteConfirm = false;
                this.state_reason = '';
                this.answers = {};
                this.show_modal = true;
                this.load_details();
            },
            // the page opens TourManualReservationModal with everything known about the reservation
            edit_details(){
                const r = { ...(this.reservation || {}) };
                this.close_modal();
                this.$emit('edit', r);
            },
            load_details(){
                const id = this.reservation ? this.reservation.id : this.pending_id;
                if (!id) return;
                this.details_loading = true;
                const url = this.guide
                    ? '/set_tour/get_reservation/get_guide_reservation/' + id
                    : '/set_tour/get_reservation/get_reservation/' + id;
                axios.get(url)
                .then(response => {
                    if (!this.show_modal || String(this.pending_id) !== String(id)) return;
                    this.details = response.data;
                    // the fresh row (verify_sent_at etc.) wins over the table copy
                    this.reservation = { ...(this.reservation || {}), ...response.data };
                })
                .catch(error => console.log(error))
                .finally(() => { this.details_loading = false; });
            },
            gear_name(g) { return (g && ((this.$i18n.locale === 'ka' && g.ka_name) || g.us_name)) || ''; },
            rents(g) { return ((this.reservation && this.reservation.gear_rent) || []).some(x => String(x.id) === String(g.id)); },
            close_modal(){
                this.show_modal = false;
                this.reservation = null;
                this.pending_id = null;
                this.details = null;
                this.showDeleteConfirm = false;
            },

            money_of(v) { return money(v, this.reservation && this.reservation.price_currency); },
            days_text(n) { return this.$t(Number(n) === 1 ? 'admin.tour_prices.one_day' : 'admin.tour_prices.n_days', { n }); },
            fmt_date(v){
                const d = to_date(v);
                if (!d) return v || '—';
                return d.toLocaleDateString(this.date_locale, { weekday: 'short', year: 'numeric', month: 'short', day: 'numeric' });
            },
            fmt_datetime(v){
                const d = to_date(v);
                if (!d) return v || '—';
                return d.toLocaleString(this.date_locale, { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
            },

            // tour completed / fee paid (or undo)
            setStatus(payload){
                if (!this.reservation || this.isLoading) return;
                this.isLoading = true;
                axios.post('/set_tour/set_reservation/set_status/' + this.reservation.id, payload)
                .then(r => {
                    this.details = r.data;
                    this.reservation = { ...this.reservation, ...r.data };
                    this.$emit('verified', this.reservation.id);
                    // home tiles / menu badges count to-complete and gear-to-prepare reservations
                    this.$bus.$emit('menu-badges-refresh');
                    this.$bus.$emit('toast', { type: 'success', message: this.$t('admin.tour_fee.saved') });
                })
                .catch(e => this.$bus.$emit('toast', { type: 'danger', message: (e.response && e.response.data && e.response.data.message) || this.$t('admin.tour_guides.failed') }))
                .finally(() => { this.isLoading = false; });
            },

            // cancelled / no_show, or null = reopen (TourTripController::set_state)
            set_state(state){
                if (!this.reservation || this.isLoading) return;
                if (state && !window.confirm(this.$t('admin.tour_trip_tools.confirm_' + state))) return;
                this.isLoading = true;
                axios.post('/set_tour/trip/set_state/' + this.reservation.id, { state, reason: this.state_reason || null })
                .then(r => {
                    this.details = r.data;
                    this.reservation = { ...this.reservation, ...r.data };
                    this.state_reason = '';
                    this.$emit('verified', this.reservation.id);
                    this.$bus.$emit('menu-badges-refresh');
                    this.$bus.$emit('toast', { type: 'success', message: this.$t('admin.tour_fee.saved') });
                })
                .catch(e => this.$bus.$emit('toast', { type: 'danger', message: (e.response && e.response.data && e.response.data.message) || this.$t('admin.tour_guides.failed') }))
                .finally(() => { this.isLoading = false; });
            },
            handle_request(q, state){
                if (this.isLoading) return;
                this.isLoading = true;
                axios.post('/set_tour/trip/handle_request/' + q.id, { state, answer: this.answers[q.id] || null })
                .then(r => {
                    this.details = r.data;
                    this.reservation = { ...this.reservation, ...r.data };
                    this.$emit('verified', this.reservation.id);
                    this.$bus.$emit('menu-badges-refresh');
                    this.$bus.$emit('toast', { type: 'success', message: this.$t('admin.tour_trip_tools.answered') });
                })
                .catch(e => this.$bus.$emit('toast', { type: 'danger', message: (e.response && e.response.data && e.response.data.message) || this.$t('admin.tour_guides.failed') }))
                .finally(() => { this.isLoading = false; });
            },
            copy(text){
                const done = () => this.$bus.$emit('toast', { type: 'success', message: this.$t('admin.tour_trip_tools.copied') });
                if (navigator.clipboard) navigator.clipboard.writeText(text).then(done).catch(() => window.prompt('', text));
                else window.prompt('', text);
            },

            is_general(id) { const g = this.tour_guides.find(x => x.id === id); return !!(g && g.is_main); },

            // switch the guide in charge; mails: new guide, previous guide, guest (optional)
            switchGuide(){
                if (!this.reservation || !this.switch_form.user_id || this.isLoading) return;
                this.isLoading = true;
                axios.post('/set_tour/set_reservation/assign_guide/' + this.reservation.id, {
                    user_id: this.switch_form.user_id,
                    note: this.switch_form.note || null,
                    notify_client: false,
                })
                .then(r => {
                    this.details = r.data;
                    this.reservation = { ...this.reservation, ...r.data };
                    this.switch_form = { user_id: '', note: '', notify: true };
                    this.$emit('verified', this.reservation.id);
                    this.$bus.$emit('toast', { type: 'success', message: this.$t('admin.tour_guides.switched', { id: this.reservation.id }) });
                })
                .catch(e => {
                    this.$bus.$emit('toast', { type: 'danger', message: (e.response && e.response.data && e.response.data.message) || this.$t('admin.tour_guides.failed') });
                })
                .finally(() => { this.isLoading = false; });
            },

            verifyReservation(){
                if (!this.reservation || this.isLoading) return;
                this.isLoading = true;
                axios.post('/set_tour/set_reservation/verifiation_reservation/' + this.reservation.id)
                .then(response => {
                    const fresh = response.data && response.data.reservation;
                    this.reservation = { ...this.reservation, verificate: 1, ...(fresh || {}) };
                    this.$emit('verified', this.reservation.id);
                    this.$bus.$emit('toast', { type: 'success', message: this.$t('admin.tour.reservation_verified_success') });
                })
                .catch(error => {
                    console.log(error);
                    this.$bus.$emit('toast', { type: 'danger', message: this.$t('admin.tour.failed_verify_reservation') });
                })
                .finally(() => { this.isLoading = false; });
            },

            // send the "confirm your reservation" mail again
            resendVerification(){
                if (!this.reservation || this.isLoading) return;
                this.isLoading = true;
                axios.post('/set_tour/set_reservation/resend_verification/' + this.reservation.id)
                .then(() => {
                    this.$bus.$emit('toast', { type: 'success', message: this.$t('admin.tour.resend_confirm_success') });
                    this.load_details();
                })
                .catch(() => {
                    this.$bus.$emit('toast', { type: 'danger', message: this.$t('admin.tour.resend_confirm_failed') });
                })
                .finally(() => { this.isLoading = false; });
            },

            // Google Calendar event: check-in time (or 09:00) for 8 hours
            addToCalendar(){
                if (!this.reservation) return;
                const start = to_date(this.reservation.check_in);
                if (!start) return;
                if (!has_time(this.reservation.check_in)) start.setHours(9, 0, 0, 0);
                const end = new Date(start.getTime() + 8 * 3600000);
                const pad = n => String(n).padStart(2, '0');
                const stamp = d => `${d.getFullYear()}${pad(d.getMonth() + 1)}${pad(d.getDate())}T${pad(d.getHours())}${pad(d.getMinutes())}00`;
                const r = this.reservation;
                const text = encodeURIComponent(this.tour_title + ' — ' + (r.name || ''));
                const details = encodeURIComponent([
                    this.$t('common.name') + ': ' + (r.name || ''),
                    this.$t('common.email') + ': ' + (r.email || ''),
                    this.$t('admin.tour.rd_phone') + ': ' + (r.phone || ''),
                    this.$t('admin.tour.persons_col') + ': ' + (r.persons || ''),
                    r.text ? '\n' + r.text : '',
                ].join('\n'));
                const location = encodeURIComponent(this.tour_location || '');
                window.open(`https://calendar.google.com/calendar/render?action=TEMPLATE&text=${text}&details=${details}&location=${location}&dates=${stamp(start)}/${stamp(end)}`, '_blank');
            },

            deleteReservation(){
                if (!this.reservation || this.isLoading) return;
                const id = this.reservation.id;
                this.isLoading = true;
                axios.post('/set_tour/set_reservation/del_reservation/' + id, { _method: 'DELETE' })
                .then(() => {
                    this.$bus.$emit('toast', { type: 'success', message: this.$t('admin.tour.reservation_deleted_success') });
                    this.close_modal();
                    this.$emit('deleted', id);
                })
                .catch(error => {
                    console.log(error);
                    this.$bus.$emit('toast', { type: 'danger', message: this.$t('admin.tour.failed_delete_reservation') });
                })
                .finally(() => { this.isLoading = false; });
            },
        },
    }
</script>

<style scoped>
.cg-rd__source { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; }
.cg-rd__manual { display: inline-flex; align-items: center; gap: .25rem; padding: .05rem .5rem; border-radius: 999px; background: var(--cg-accent); color: #fff; font-size: .72rem; font-weight: 700; }
.cg-rd { font-size: .95rem; color: var(--cg-ink-2); }

.cg-rd__head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 1rem;
}
.cg-rd__status {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
    padding: .2rem .7rem;
    border-radius: 999px;
    font-size: .78rem;
    font-weight: 800;
    letter-spacing: .02em;
    text-transform: uppercase;
}
.cg-rd__status.is-waiting { background: #fff3cd; color: #8a6100; }
.cg-rd__status.is-confirmed { background: #e3f5ec; color: #1f7a4d; }
.cg-rd__status.is-past { background: var(--cg-chalk-2); color: var(--cg-stone); }
.cg-rd__status.is-closed { background: #fbe4e4; color: #a33; }
.cg-rd__req { border-top: 1px solid var(--cg-line); padding: .55rem 0; }
.cg-rd__req:first-of-type { border-top: 0; }
.cg-rd__req.is-open { background: #fffaf0; margin: 0 -.5rem; padding: .55rem .5rem; border-radius: .4rem; }
.cg-rd__pre { white-space: pre-line; }
.cg-rd__closed { background: #fbe4e4; border-radius: .4rem; padding: .5rem .7rem; }
.cg-rd__stars { color: #e0a100; letter-spacing: 1px; }
.cg-rd__title {
    margin: .45rem 0 .15rem;
    font-family: var(--cg-font-display);
    font-size: 1.55rem;
    line-height: 1.15;
    color: var(--cg-ink);
}
.cg-rd__sub { margin: 0; font-size: .85rem; color: var(--cg-muted); }
.cg-rd__card h5.cg-rd__sub { margin: .9rem 0 .35rem; font-size: .75rem; font-weight: 800; text-transform: uppercase; letter-spacing: .04em; color: var(--cg-stone); }
.cg-rd__title-link { padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: left; cursor: pointer; }
.cg-rd__title-link:hover { color: var(--cg-accent-dark); text-decoration: underline; }
.cg-rd__wait { margin: .75rem 0 0; padding: .5rem .7rem; border-radius: var(--cg-r-sm, .5rem); background: #fff8e6; color: #7a5a00; font-size: .9rem; }
.cg-rd__rent { margin-top: .3rem; }
.cg-rd__gear { margin: 0; padding-left: 1.1rem; font-size: .9rem; }
.cg-rd__gear li { margin-bottom: .2rem; color: var(--cg-ink); }
.cg-rd__gear li.is-rent span:first-child { font-weight: 700; }
.cg-rd__list dd :deep(p) { margin: 0; }

.cg-rd__facts {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: .75rem;
    margin-bottom: 1rem;
}
.cg-rd__fact {
    display: flex;
    flex-direction: column;
    gap: .15rem;
    padding: .75rem .9rem;
    border-radius: var(--cg-r);
    background: var(--cg-chalk);
}
.cg-rd__fact-label { font-size: .75rem; font-weight: 800; text-transform: uppercase; letter-spacing: .03em; color: var(--cg-muted); }
.cg-rd__fact-label .fa { margin-right: .2rem; }
.cg-rd__fact strong { font-size: 1.15rem; color: var(--cg-ink); }
.cg-rd__fact-note { font-size: .82rem; color: var(--cg-stone); }
.cg-rd__fact-note .is-past { color: #b54708; }
.cg-rd__fact.is-price { background: var(--cg-accent-soft); }

.cg-rd__grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: .9rem;
}
.cg-rd__card {
    padding: 1rem 1.1rem;
    border: 1px solid var(--cg-line);
    border-radius: var(--cg-r);
    background: var(--cg-surface, #fff);
}
.cg-rd__card h4 {
    display: flex;
    align-items: center;
    gap: .45rem;
    margin: 0 0 .75rem;
    font-size: .8rem;
    font-weight: 800;
    letter-spacing: .04em;
    text-transform: uppercase;
    color: var(--cg-stone);
}
.cg-rd__card h4 .fa { color: var(--cg-accent-dark); font-size: .95rem; }
.cg-rd__card-actions { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .75rem; }

.cg-rd__list {
    display: grid;
    grid-template-columns: max-content 1fr;
    gap: .45rem 1rem;
    margin: 0;
}
.cg-rd__list dt { font-weight: 600; color: var(--cg-muted); }
.cg-rd__list dd { margin: 0; font-weight: 600; color: var(--cg-ink); word-break: break-word; }
.cg-rd__list a { color: var(--cg-accent-dark); }
.cg-rd__muted { color: var(--cg-muted); font-weight: 500; }
.cg-rd__note { margin: .75rem 0 0; font-size: .85rem; color: var(--cg-stone); }

.cg-rd__chip {
    display: inline-flex;
    align-items: center;
    gap: .3rem;
    margin: 0 .3rem .2rem 0;
    padding: .1rem .55rem;
    border-radius: 999px;
    background: var(--cg-accent-soft);
    font-size: .82rem;
    color: var(--cg-accent-dark);
}
.cg-rd__chip small { color: var(--cg-muted); }
.cg-rd__chip.is-warn { background: #fff3cd; color: #8a6100; }
.cg-rd__guide { display: flex; flex-direction: column; margin-bottom: .35rem; }
.cg-rd__guide a { font-weight: 500; font-size: .88rem; }
.cg-rd__star { color: #e0a100; }
.cg-rd__state { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .5rem 0; border-bottom: 1px solid var(--cg-line); }
.cg-rd__state > div { display: flex; flex-wrap: wrap; align-items: center; gap: .3rem .5rem; }
.cg-rd__state strong { min-width: 3.5rem; color: var(--cg-ink); }
.cg-rd__fee { font-weight: 700; color: var(--cg-ink); }
.cg-rd__chip.is-ok { background: #e3f5ec; color: #1f7a4d; }
.cg-rd__guidecard,
.cg-rd__msgcard { grid-column: 1 / -1; }
.cg-rd__msgcard { border-left: 3px solid var(--cg-accent); }
.cg-rd__gearready { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; }
.cg-rd__incharge { display: flex; flex-wrap: wrap; align-items: center; gap: .3rem .6rem; margin-bottom: .6rem; }
.cg-rd__incharge strong { font-size: 1.05rem; color: var(--cg-ink); }
.cg-rd__incharge small { flex-basis: 100%; }
.cg-rd__switch { padding-top: .6rem; border-top: 1px solid var(--cg-line); }
.cg-rd__switch-row { display: flex; gap: .5rem; }
.cg-rd__ghist { list-style: none; margin: .75rem 0 0; padding: .6rem 0 0; border-top: 1px dashed var(--cg-line); font-size: .85rem; }
.cg-rd__ghist li { display: flex; flex-direction: column; margin-bottom: .4rem; }
.cg-rd__ghist strong { color: var(--cg-ink-2); }
.cg-rd__ghist span { color: var(--cg-muted); font-size: .8rem; }
.cg-rd__ghist em { color: var(--cg-stone); }

.cg-rd__message {
    margin: 0;
    white-space: pre-wrap;
    line-height: 1.55;
    color: var(--cg-ink);
}

.cg-rd__timeline { list-style: none; margin: 0; padding: 0; }
.cg-rd__timeline li {
    position: relative;
    display: flex;
    flex-direction: column;
    padding: 0 0 .85rem 1.6rem;
}
.cg-rd__timeline li:last-child { padding-bottom: 0; }
.cg-rd__timeline li::before {
    content: "";
    position: absolute;
    left: 0;
    top: .2rem;
    width: .9rem;
    height: .9rem;
    border-radius: 50%;
    border: 2px solid var(--cg-line);
    background: var(--cg-surface, #fff);
}
.cg-rd__timeline li:not(:last-child)::after {
    content: "";
    position: absolute;
    left: calc(.45rem - 1px);
    top: 1.15rem;
    bottom: .05rem;
    width: 2px;
    background: var(--cg-line);
}
.cg-rd__timeline li.is-done::before { border-color: #2fa36b; background: #2fa36b; }
.cg-rd__timeline li.is-wait::before { border-color: #e0a100; }
.cg-rd__timeline li.is-skip::before { border-style: dashed; }
.cg-rd__timeline strong { color: var(--cg-ink); }
.cg-rd__timeline span { font-size: .85rem; color: var(--cg-stone); }
.cg-rd__timeline em { font-style: normal; color: var(--cg-muted); }

.cg-rd__actions {
    display: flex;
    flex-wrap: wrap;
    gap: .5rem;
    margin-top: 1rem;
    padding-top: 1rem;
    border-top: 1px solid var(--cg-line);
}
.cg-rd__confirm {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: .5rem 1rem;
    margin-top: .75rem;
    padding: .75rem 1rem;
    border: 1px solid #f1b0b0;
    border-radius: var(--cg-r);
    background: #fdf0f0;
}
.cg-rd__confirm p { margin: 0; }
.cg-rd__confirm div { display: flex; gap: .5rem; }

.cg-rd__empty { padding: 2rem 1rem; text-align: center; color: var(--cg-muted); }
.cg-rd__empty .fa { font-size: 2rem; }

@media (max-width: 767.98px) {
    .cg-rd__grid { grid-template-columns: 1fr; }
    .cg-rd__title { font-size: 1.3rem; }
}
@media (max-width: 420px) {
    .cg-rd__list { grid-template-columns: 1fr; gap: .05rem; }
    .cg-rd__list dd { margin-bottom: .45rem; }
    .cg-rd__actions .btn { flex: 1 1 100%; }
    .cg-rd__actions .ms-auto { margin-left: 0 !important; }
}
</style>
