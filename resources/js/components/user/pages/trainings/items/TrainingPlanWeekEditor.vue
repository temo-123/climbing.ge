<template>
    <!-- Plan add/edit → Weekly schedule. One week, Monday … Sunday: a day is a training day
         (a plan session with an ordered workout list) or a rest day.
         Edits `sessions` in place. docs/FUNCTIONS_DOCS/training/admin_training_forms.md#weekly-schedule -->
    <div class="pw">
        <!-- program length + days per week (follows the schedule) -->
        <div class="pw-meta">
            <div class="pw-meta__item">
                <label class="form-label" for="pw-weeks">{{ $t('admin.training.plan_weeks_label') }}</label>
                <div class="input-group">
                    <input id="pw-weeks" type="number" min="0" class="form-control" :value="weeks" @input="$emit('update:weeks', to_int($event.target.value))">
                    <span class="input-group-text">{{ $t('admin.training.plan_weeks_unit') }}</span>
                </div>
                <small class="text-muted">{{ weeks > 0 ? $t('admin.training.plan_weeks_total', { n: weeks * sessions.length }) : $t('admin.training.plan_weeks_ongoing') }}</small>
            </div>
            <div class="pw-meta__item">
                <label class="form-label" for="pw-days">{{ $t('admin.training.days_per_week_label') }}</label>
                <input v-if="!sessions.length" id="pw-days" type="number" min="1" max="7" class="form-control" :value="days_per_week" @input="$emit('update:days_per_week', to_int($event.target.value))">
                <div v-else class="pw-meta__value">{{ sessions.length }}</div>
                <small class="text-muted">{{ sessions.length ? $t('admin.training.plan_days_auto') : $t('admin.training.plan_days_manual') }}</small>
            </div>
        </div>

        <!-- the week: click a rest day to make it a training day, a training day to jump to it -->
        <div class="pw-week" role="group" :aria-label="$t('admin.training.plan_week_title')">
            <button
                v-for="d in 7" :key="d"
                type="button"
                class="pw-day"
                :class="{ 'is-training': session_at(d - 1), 'is-open': open_day === d - 1 }"
                :title="session_at(d - 1) ? $t('admin.training.plan_day_open') : $t('admin.training.plan_day_add')"
                @click="click_day(d - 1)"
            >
                <span class="pw-day__name">{{ weekday(d - 1, 'short') }}</span>
                <template v-if="session_at(d - 1)">
                    <span class="pw-day__count">{{ session_at(d - 1).training_ids.length }}</span>
                    <span class="pw-day__sub">{{ $t('admin.training.plan_workouts_short') }}</span>
                </template>
                <template v-else>
                    <i class="fa fa-plus pw-day__plus" aria-hidden="true"></i>
                    <span class="pw-day__sub">{{ $t('admin.training.plan_rest') }}</span>
                </template>
            </button>
        </div>

        <p class="pw-summary">
            <i class="fa fa-calendar-check-o" aria-hidden="true"></i>
            {{ $t('admin.training.plan_summary', { days: sessions.length, rest: 7 - sessions.length, workouts: total_workouts }) }}
            <template v-if="week_seconds"> · ~{{ format_time(week_seconds) }} {{ $t('admin.training.plan_per_week') }}</template>
        </p>

        <p v-if="!trainings.length" class="alert alert-info py-2">{{ $t('admin.training.no_trainings_available_hint') }}</p>
        <p v-if="!sessions.length" class="pw-empty">{{ $t('admin.training.plan_empty_hint') }}</p>

        <!-- training days, Monday first -->
        <div v-for="session in sorted" :key="session.day_index" :ref="'day_' + session.day_index" class="pw-card" :class="{ 'is-open': open_day === session.day_index }">
            <div class="pw-card__head">
                <div class="pw-card__title">
                    <span class="pw-card__weekday">{{ weekday(session.day_index) }}</span>
                    <span class="text-muted small">
                        {{ $t('admin.training.plan_day_workouts', { n: session.training_ids.length }) }}<template v-if="day_seconds(session)"> · ~{{ format_time(day_seconds(session)) }}</template>
                    </span>
                </div>
                <div class="pw-card__actions">
                    <select class="form-select form-select-sm" :value="session.day_index" :title="$t('admin.training.plan_move_day')" @change="move_day(session, to_int($event.target.value))">
                        <option v-for="d in 7" :key="d" :value="d - 1" :disabled="d - 1 !== session.day_index && !!session_at(d - 1)">
                            {{ $t('admin.training.plan_move_to', { day: weekday(d - 1) }) }}
                        </option>
                    </select>
                    <select v-if="free_days.length" class="form-select form-select-sm" :title="$t('admin.training.plan_copy_day')" @change="copy_day(session, $event)">
                        <option value="">{{ $t('admin.training.plan_copy_day') }}</option>
                        <option v-for="d in free_days" :key="d" :value="d">{{ weekday(d) }}</option>
                    </select>
                    <button type="button" class="btn btn-sm btn-outline-danger" :title="$t('admin.training.plan_make_rest')" @click="remove_day(session)">
                        <i class="fa fa-trash" aria-hidden="true"></i> <span class="d-none d-md-inline">{{ $t('admin.training.plan_make_rest') }}</span>
                    </button>
                </div>
            </div>

            <div class="pw-card__label">
                <label class="form-label small mb-1" :for="'pw-label-' + session.day_index">{{ $t('admin.training.plan_day_label') }}</label>
                <input
                    :id="'pw-label-' + session.day_index"
                    v-model="session.day_label"
                    type="text"
                    maxlength="40"
                    class="form-control form-control-sm"
                    :placeholder="$t('admin.training.plan_day_label_placeholder')"
                    @blur="fill_label(session)"
                >
                <small class="text-muted">{{ $t('admin.training.plan_day_label_hint') }}</small>
            </div>

            <!-- optional warm-up / cool-down of the day (edited in the next step) -->
            <div class="pw-extra">
                <span class="pw-extra__item is-warmup">
                    <i class="fa fa-sun-o" aria-hidden="true"></i> {{ $t('admin.warmup.block_warmup') }}:
                    <strong>{{ (session.warmup_ids || []).length ? (session.warmup_ids || []).map(name_of).join(', ') : $t('admin.warmup.none_short') }}</strong>
                </span>
                <span class="pw-extra__item is-cooldown">
                    <i class="fa fa-moon-o" aria-hidden="true"></i> {{ $t('admin.warmup.block_cooldown') }}:
                    <strong>{{ (session.cooldown_ids || []).length ? (session.cooldown_ids || []).map(name_of).join(', ') : $t('admin.warmup.none_short') }}</strong>
                </span>
                <button type="button" class="btn btn-sm btn-link p-0" @click="$emit('go-warmup')">{{ $t('admin.warmup.edit_extra') }}</button>
            </div>

            <div class="pw-block-title">{{ $t('admin.warmup.block_main') }}</div>
            <!-- workouts, in the order the climber does them -->
            <ol v-if="session.training_ids.length" class="pw-list">
                <li v-for="(id, i) in session.training_ids" :key="id + '-' + i" class="pw-item">
                    <span class="pw-item__num">{{ i + 1 }}</span>
                    <div class="pw-item__body">
                        <span class="pw-item__name">{{ training(id) ? training(id).name : '#' + id }}</span>
                        <span class="pw-item__meta">
                            <template v-if="training(id)">
                                <span class="badge text-bg-light">{{ $t('admin.training.type_' + training(id).type) }}</span>
                                <span v-if="training(id).difficulty" class="badge text-bg-light">{{ $t('admin.training.difficulty_' + training(id).difficulty) }}</span>
                                <span v-if="training_seconds(id)">{{ format_time(training_seconds(id)) }}</span>
                                <span v-if="!training(id).is_published" class="badge text-bg-warning">{{ $t('admin.common.not_public') }}</span>
                                <span v-if="is_extra(training(id))" class="badge text-bg-warning" :title="$t('admin.warmup.extra_in_main_hint')">{{ $t('admin.warmup.role_' + training(id).role) }}</span>
                            </template>
                            <span v-else class="badge text-bg-danger">{{ $t('admin.training.plan_missing_training') }}</span>
                        </span>
                    </div>
                    <div class="pw-item__actions">
                        <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="i === 0" :title="$t('admin.training.plan_move_up')" @click="move_workout(session, i, -1)"><i class="fa fa-arrow-up" aria-hidden="true"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="i === session.training_ids.length - 1" :title="$t('admin.training.plan_move_down')" @click="move_workout(session, i, 1)"><i class="fa fa-arrow-down" aria-hidden="true"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-danger" :title="$t('common.delete')" @click="session.training_ids.splice(i, 1)"><i class="fa fa-times" aria-hidden="true"></i></button>
                    </div>
                </li>
            </ol>
            <p v-else class="pw-card__none">{{ $t('admin.training.plan_no_workouts') }}</p>

            <!-- add a workout: type to search, click to add -->
            <div v-if="trainings.length" class="pw-add">
                <div class="input-group input-group-sm">
                    <span class="input-group-text"><i class="fa fa-plus" aria-hidden="true"></i></span>
                    <input
                        v-model="search[session.day_index]"
                        type="search"
                        class="form-control"
                        :placeholder="$t('admin.training.plan_add_workout')"
                        @focus="picker_day = session.day_index"
                        @blur="picker_day = null"
                        @keydown.enter.prevent="add_first(session)"
                    >
                    <select class="form-select pw-add__type" v-model="type_filter[session.day_index]" :title="$t('admin.training.type_label')">
                        <option value="">{{ $t('admin.training.plan_all_types') }}</option>
                        <option v-for="t in types" :key="t" :value="t">{{ $t('admin.training.type_' + t) }}</option>
                    </select>
                </div>
                <div class="form-check form-check-inline small mt-1">
                    <input :id="'pw-extra-' + session.day_index" v-model="show_extra" class="form-check-input" type="checkbox">
                    <label :for="'pw-extra-' + session.day_index" class="form-check-label text-muted">{{ $t('admin.warmup.show_extra_in_main') }}</label>
                </div>
                <ul v-if="picker_day === session.day_index" class="pw-add__results">
                    <li v-for="t in matches(session)" :key="t.id">
                        <button type="button" @mousedown.prevent="add_workout(session, t.id)">
                            <span>{{ t.name }}</span>
                            <span class="text-muted small">
                                {{ $t('admin.training.type_' + t.type) }}<template v-if="training_seconds(t.id)"> · {{ format_time(training_seconds(t.id)) }}</template>
                                <template v-if="session.training_ids.includes(t.id)"> · <i class="fa fa-check" aria-hidden="true"></i> {{ $t('admin.training.plan_already_added') }}</template>
                            </span>
                        </button>
                    </li>
                    <li v-if="!matches(session).length" class="pw-add__none">{{ $t('admin.training.plan_no_match') }}</li>
                </ul>
            </div>
        </div>
    </div>
</template>

<script>
import { is_extra, training_seconds } from '../../../../../services/training/warmup.js'

// Day labels default to the English weekday (the app's base language; existing plans use "Monday" …).
const EN_DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']

export default {
    name: 'TrainingPlanWeekEditor',
    props: {
        sessions: { type: Array, required: true },   // [{ day_index 0=Mon…6=Sun, day_label, training_ids[] }]
        trainings: { type: Array, default: () => [] },
        days_per_week: { type: Number, default: 3 },
        weeks: { type: Number, default: 0 },
    },
    emits: ['update:days_per_week', 'update:weeks', 'go-warmup'],
    data() {
        return {
            open_day: null,
            picker_day: null,
            search: {},
            type_filter: {},
            show_extra: false,   // offer warm-up / cool-down-only trainings as main workouts too
            types: ['fingerboard', 'campus', 'flexibility', 'strength', 'endurance'],
        }
    },
    computed: {
        sorted() {
            return [...this.sessions].sort((a, b) => a.day_index - b.day_index)
        },
        free_days() {
            return [0, 1, 2, 3, 4, 5, 6].filter(d => !this.session_at(d))
        },
        by_id() {
            const map = {}
            this.trainings.forEach(t => { map[t.id] = t })
            return map
        },
        total_workouts() {
            return this.sessions.reduce((n, s) => n + s.training_ids.length, 0)
        },
        week_seconds() {
            return this.sessions.reduce((n, s) => n + this.day_seconds(s), 0)
        },
    },
    watch: {
        // days per week = number of training days, once there is a schedule
        'sessions.length'(n) {
            if (n > 0 && n !== this.days_per_week) this.$emit('update:days_per_week', n)
        },
    },
    methods: {
        to_int(v) {
            const n = parseInt(v, 10)
            return isNaN(n) ? 0 : n
        },
        weekday(i, style = 'long') {
            // 1 Jan 2024 was a Monday
            const locale = this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB'
            return new Date(2024, 0, 1 + i).toLocaleDateString(locale, { weekday: style })
        },
        session_at(d) {
            return this.sessions.find(s => s.day_index === d)
        },
        training(id) {
            return this.by_id[id]
        },
        training_seconds(id) {
            return training_seconds(this.by_id[id])
        },
        is_extra,
        name_of(id) {
            const t = this.by_id[id]
            return t ? t.name : '#' + id
        },
        // whole day: warm-up + workouts + cool-down
        day_seconds(session) {
            return [...(session.warmup_ids || []), ...session.training_ids, ...(session.cooldown_ids || [])]
                .reduce((n, id) => n + this.training_seconds(id), 0)
        },
        format_time(sec) {
            const m = Math.round(sec / 60)
            if (m < 1) return sec + 's'
            if (m < 60) return m + ' ' + this.$t('admin.training.plan_min')
            return Math.floor(m / 60) + this.$t('admin.training.plan_h') + ' ' + (m % 60) + this.$t('admin.training.plan_m')
        },

        click_day(d) {
            if (!this.session_at(d)) this.sessions.push({ day_index: d, day_label: EN_DAYS[d], warmup_ids: [], training_ids: [], cooldown_ids: [] })
            this.open_day = d
            this.$nextTick(() => {
                const el = this.$refs['day_' + d]
                const card = Array.isArray(el) ? el[0] : el
                if (card) card.scrollIntoView({ behavior: 'smooth', block: 'nearest' })
            })
        },
        remove_day(session) {
            if (session.training_ids.length && !confirm(this.$t('admin.training.plan_confirm_rest', { day: this.weekday(session.day_index) }))) return
            const i = this.sessions.indexOf(session)
            if (i > -1) this.sessions.splice(i, 1)
            if (this.open_day === session.day_index) this.open_day = null
        },
        move_day(session, d) {
            if (d === session.day_index || this.session_at(d)) return
            // an untouched default label follows the day
            if (!session.day_label || session.day_label === EN_DAYS[session.day_index]) session.day_label = EN_DAYS[d]
            session.day_index = d
            this.open_day = d
        },
        copy_day(session, e) {
            const d = this.to_int(e.target.value)
            e.target.value = ''
            if (this.session_at(d)) return
            const own = session.day_label && session.day_label !== EN_DAYS[session.day_index]
            this.sessions.push({
                day_index: d, day_label: own ? session.day_label : EN_DAYS[d],
                warmup_ids: [...(session.warmup_ids || [])], training_ids: [...session.training_ids], cooldown_ids: [...(session.cooldown_ids || [])],
            })
            this.open_day = d
        },
        fill_label(session) {
            if (!session.day_label || !session.day_label.trim()) session.day_label = EN_DAYS[session.day_index]
        },

        matches(session) {
            const q = (this.search[session.day_index] || '').trim().toLowerCase()
            const type = this.type_filter[session.day_index] || ''
            return this.trainings
                .filter(t => (!type || t.type === type) && (!q || String(t.name).toLowerCase().includes(q)) && (this.show_extra || !is_extra(t)))
                .slice(0, 12)
        },
        add_workout(session, id) {
            session.training_ids.push(id)
            this.search[session.day_index] = ''
        },
        add_first(session) {
            const first = this.matches(session)[0]
            if (first) this.add_workout(session, first.id)
        },
        move_workout(session, i, dir) {
            const j = i + dir
            if (j < 0 || j >= session.training_ids.length) return
            const list = session.training_ids
            ;[list[i], list[j]] = [list[j], list[i]]
        },
    },
}
</script>

<style scoped>
.pw-meta { display: flex; flex-wrap: wrap; gap: 1rem 2rem; margin-bottom: 1rem; }
.pw-meta__item { min-width: 200px; max-width: 280px; display: flex; flex-direction: column; }
.pw-meta__value { font-size: 1.5rem; font-weight: 700; line-height: 38px; color: var(--bs-emphasis-color); }

.pw-week { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: .4rem; margin-bottom: .5rem; }
.pw-day {
    display: flex; flex-direction: column; align-items: center; gap: .1rem;
    padding: .55rem .25rem; border-radius: var(--bs-border-radius-lg);
    border: 1px dashed var(--bs-border-color); background: var(--bs-tertiary-bg);
    color: var(--bs-secondary-color); cursor: pointer; transition: border-color .15s, background .15s;
}
.pw-day:hover { border-color: var(--cg-accent); }
.pw-day__name { font-weight: 700; text-transform: capitalize; color: var(--bs-body-color); }
.pw-day__count { font-size: 1.25rem; font-weight: 700; line-height: 1.1; }
.pw-day__sub { font-size: .72rem; }
.pw-day__plus { font-size: 1rem; line-height: 1.4; opacity: .6; }
.pw-day.is-training { border: 1px solid var(--cg-accent); background: var(--cg-accent); color: #fff; }
.pw-day.is-training .pw-day__name { color: #fff; }
.pw-day.is-open { box-shadow: 0 0 0 3px var(--bs-border-color); }

.pw-summary { font-size: .9rem; color: var(--bs-secondary-color); margin-bottom: 1rem; }
.pw-summary .fa { color: var(--cg-accent); }
.pw-empty { padding: 1.5rem; text-align: center; color: var(--bs-secondary-color); border: 1px dashed var(--bs-border-color); border-radius: var(--bs-border-radius-lg); }

.pw-card {
    border: 1px solid var(--bs-border-color); border-left: 4px solid var(--cg-accent);
    border-radius: var(--bs-border-radius-lg); background: var(--bs-body-bg);
    padding: .85rem 1rem; margin-bottom: .85rem;
}
.pw-card.is-open { box-shadow: 0 .25rem .75rem rgba(0, 0, 0, .06); }
.pw-card__head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .5rem; margin-bottom: .6rem; }
.pw-card__title { display: flex; align-items: baseline; gap: .6rem; }
.pw-card__weekday { font-size: 1.1rem; font-weight: 700; text-transform: capitalize; }
.pw-card__actions { display: flex; flex-wrap: wrap; gap: .4rem; }
.pw-card__actions .form-select { width: auto; }
.pw-card__label { max-width: 420px; margin-bottom: .75rem; display: flex; flex-direction: column; }
.pw-card__none { color: var(--bs-secondary-color); font-size: .9rem; margin-bottom: .6rem; }

.pw-extra { display: flex; flex-wrap: wrap; align-items: center; gap: .3rem 1rem; font-size: .85rem; padding: .45rem .65rem; margin-bottom: .6rem; border-radius: var(--bs-border-radius); background: var(--bs-tertiary-bg); }
.pw-extra__item.is-warmup .fa { color: #e8902a; }
.pw-extra__item.is-cooldown .fa { color: #3a7bd5; }
.pw-block-title { font-size: .78rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--bs-secondary-color); margin-bottom: .2rem; }
.pw-list { list-style: none; padding: 0; margin: 0 0 .6rem; }
.pw-item { display: flex; align-items: center; gap: .65rem; padding: .45rem 0; border-top: 1px solid var(--bs-border-color-translucent); }
.pw-item:first-child { border-top: 0; }
.pw-item__num {
    flex: 0 0 1.75rem; height: 1.75rem; border-radius: 50%;
    display: inline-flex; align-items: center; justify-content: center;
    background: var(--bs-tertiary-bg); font-weight: 700; font-size: .85rem;
}
.pw-item__body { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.pw-item__name { font-weight: 600; overflow-wrap: anywhere; }
.pw-item__meta { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; font-size: .8rem; color: var(--bs-secondary-color); }
.pw-item__actions { display: flex; gap: .25rem; }

.pw-add { position: relative; max-width: 520px; }
.pw-add__type { max-width: 150px; }
.pw-add__results {
    position: absolute; z-index: 5; left: 0; right: 0; top: 100%; margin: .2rem 0 0; padding: .25rem 0;
    list-style: none; max-height: 280px; overflow-y: auto;
    background: var(--bs-body-bg); border: 1px solid var(--bs-border-color); border-radius: var(--bs-border-radius);
    box-shadow: 0 .5rem 1rem rgba(0, 0, 0, .1);
}
.pw-add__results button {
    width: 100%; display: flex; flex-direction: column; align-items: flex-start;
    padding: .4rem .75rem; border: 0; background: none; text-align: left;
}
.pw-add__results button:hover { background: var(--bs-tertiary-bg); }
.pw-add__none { padding: .4rem .75rem; color: var(--bs-secondary-color); font-size: .875rem; }

@media (max-width: 575.98px) {
    .pw-week { gap: .2rem; }
    .pw-day { padding: .4rem .1rem; }
    .pw-day__sub { display: none; }
}
</style>
