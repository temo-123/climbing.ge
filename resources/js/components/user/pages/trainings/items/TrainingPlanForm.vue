<template>
    <!-- Plan add / edit as numbered steps: 1 Basics → 2 Week → 3 Warm-up & cool-down (optional)
         → 4 Georgian (optional) → 5 Review. Steps can be opened in any order; Save works from every step.
         Edits `form` in place. docs/FUNCTIONS_DOCS/training/admin_training_forms.md#plan-steps -->
    <div class="tpf">
        <!-- stepper -->
        <ol class="tpf-steps" role="tablist">
            <li v-for="st in steps" :key="st.num" class="tpf-step" :class="{ 'is-active': step === st.num, 'is-done': st.state === 'done', 'is-warn': st.state === 'warn' }">
                <button type="button" role="tab" :aria-selected="step === st.num" @click="go(st.num)">
                    <span class="tpf-step__num">
                        <i v-if="st.state === 'done' && step !== st.num" class="fa fa-check" aria-hidden="true"></i>
                        <i v-else-if="st.state === 'warn' && step !== st.num" class="fa fa-exclamation" aria-hidden="true"></i>
                        <template v-else>{{ st.num }}</template>
                    </span>
                    <span class="tpf-step__text">
                        <span class="tpf-step__title">{{ st.title }}</span>
                        <span class="tpf-step__sub">{{ st.sub }}</span>
                    </span>
                </button>
            </li>
        </ol>

        <div class="tpf-head">
            <h5 class="mb-1">{{ current.num }}. {{ current.title }}</h5>
            <p class="text-muted mb-0">{{ $t('admin.plan_steps.help_' + current.key) }}</p>
        </div>

        <!-- 1 · Basics -->
        <div v-show="step === 1" class="tpf-body">
            <div class="row g-3">
                <div class="col-md-8">
                    <label class="form-label">{{ $t('admin.training.name_label') }} <span class="text-danger">*</span></label>
                    <input type="text" v-model="form.name" maxlength="120" class="form-control" :class="{ 'is-invalid': errors.name }" :placeholder="$t('admin.plan_steps.name_ph')">
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ $t('admin.training.emoji_label') }}</label>
                    <div class="tpf-emoji">
                        <input type="text" v-model="form.emoji" maxlength="16" class="form-control">
                        <button v-for="e in emojis" :key="e" type="button" class="tpf-emoji__btn" :class="{ 'is-on': form.emoji === e }" @click="form.emoji = e">{{ e }}</button>
                    </div>
                </div>

                <div class="col-12">
                    <label class="form-label">{{ $t('admin.training.level_label') }} <span class="text-danger">*</span></label>
                    <div class="tpf-levels">
                        <button v-for="l in levels" :key="l" type="button" class="tpf-level" :class="{ 'is-on': form.level === l }" @click="form.level = l">
                            <span class="fw-bold">{{ $t('admin.training.level_' + l) }}</span>
                            <small class="text-muted">{{ $t('admin.plan_steps.level_hint_' + l) }}</small>
                        </button>
                    </div>
                </div>

                <div class="col-12">
                    <label class="form-label">{{ $t('admin.training.tagline_label') }}</label>
                    <input type="text" v-model="form.tagline" maxlength="200" class="form-control" :placeholder="$t('admin.plan_steps.tagline_ph')">
                    <small class="text-muted">{{ $t('admin.plan_steps.tagline_hint') }}</small>
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ $t('common.description') }}</label>
                    <textarea v-model="form.description" class="form-control" rows="4" :placeholder="$t('admin.plan_steps.description_ph')"></textarea>
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ $t('admin.training.coach_note_label') }}</label>
                    <textarea v-model="form.coach_note" class="form-control" rows="4" :placeholder="$t('admin.plan_steps.coach_note_ph')"></textarea>
                </div>

                <div class="col-md-4">
                    <label class="form-label">{{ $t('admin.common.publish') }}</label>
                    <select class="form-select" v-model="form.is_published">
                        <option :value="0">{{ $t('admin.common.not_public') }}</option>
                        <option :value="1">{{ $t('admin.common.public') }}</option>
                    </select>
                </div>
                <div class="col-md-8">
                    <label class="form-label">{{ $t('admin.training.category_group_label') }}</label>
                    <div class="cg-cat-checks">
                        <span v-if="!groups.length" class="text-muted small">{{ $t('admin.training.category_free') }}</span>
                        <div v-for="g in groups" :key="g.id" class="form-check form-check-inline">
                            <input :id="'pcg-' + g.id" v-model="form.category_group_ids" type="checkbox" class="form-check-input" :value="g.id">
                            <label :for="'pcg-' + g.id" class="form-check-label">
                                {{ g.us_name }} <span class="text-muted small">({{ $t('admin.training.tier', { tier: g.tier }) }}){{ g.is_published ? '' : ' — ' + $t('admin.common.not_public') }}</span>
                            </label>
                        </div>
                        <span class="badge" :class="form.category_group_ids.length ? 'text-bg-primary' : 'text-bg-secondary'">
                            {{ form.category_group_ids.length ? $t('admin.training.category_paid_in', { n: form.category_group_ids.length }) : $t('admin.training.category_free') }}
                        </span>
                    </div>
                    <small class="text-muted">{{ $t('admin.training.plan_category_group_hint') }}</small>
                </div>
            </div>
        </div>

        <!-- 2 · Week -->
        <div v-show="step === 2" class="tpf-body">
            <training_plan_week_editor
                :sessions="form.sessions"
                :trainings="trainings"
                v-model:days_per_week="form.days_per_week"
                v-model:weeks="form.weeks"
                @go-warmup="go(3)"
            />
        </div>

        <!-- 3 · Warm-up & cool-down (optional) -->
        <div v-show="step === 3" class="tpf-body">
            <training_plan_warmup_editor :sessions="form.sessions" :trainings="trainings" @go-week="go(2)" />
        </div>

        <!-- 4 · Georgian -->
        <div v-show="step === 4" class="tpf-body">
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label">{{ $t('admin.training.name_label') }} (KA)</label>
                    <input type="text" v-model="form.translations.ka.name" class="form-control" :placeholder="form.name">
                </div>
                <div class="col-12">
                    <label class="form-label">{{ $t('admin.training.tagline_label') }} (KA)</label>
                    <input type="text" v-model="form.translations.ka.tagline" class="form-control" :placeholder="form.tagline">
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ $t('common.description') }} (KA)</label>
                    <textarea v-model="form.translations.ka.description" class="form-control" rows="4"></textarea>
                    <small v-if="form.description" class="text-muted tpf-orig">EN: {{ form.description }}</small>
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ $t('admin.training.coach_note_label') }} (KA)</label>
                    <textarea v-model="form.translations.ka.coach_note" class="form-control" rows="4"></textarea>
                    <small v-if="form.coach_note" class="text-muted tpf-orig">EN: {{ form.coach_note }}</small>
                </div>
            </div>
        </div>

        <!-- 5 · Review -->
        <div v-show="step === 5" class="tpf-body">
            <div class="tpf-review__card">
                <div class="tpf-review__emoji">{{ form.emoji || '🧗' }}</div>
                <div>
                    <h5 class="mb-0">{{ form.name || $t('admin.plan_steps.no_name') }}</h5>
                    <div class="text-muted">{{ form.tagline }}</div>
                    <div class="tpf-review__facts">
                        <span class="badge text-bg-light">{{ $t('admin.training.level_' + form.level) }}</span>
                        <span class="badge text-bg-light">{{ $t('admin.plan_steps.days_week', { n: form.sessions.length || form.days_per_week }) }}</span>
                        <span class="badge text-bg-light">{{ form.weeks > 0 ? $t('admin.plan_steps.weeks_n', { n: form.weeks }) : $t('admin.training.plan_weeks_ongoing') }}</span>
                        <span class="badge" :class="form.is_published ? 'text-bg-success' : 'text-bg-secondary'">{{ form.is_published ? $t('admin.common.public') : $t('admin.common.not_public') }}</span>
                        <span class="badge" :class="form.category_group_ids.length ? 'text-bg-primary' : 'text-bg-light'">{{ form.category_group_ids.length ? $t('admin.training.category_paid_in', { n: form.category_group_ids.length }) : $t('admin.training.category_free') }}</span>
                    </div>
                </div>
            </div>

            <div v-if="checks.length" class="tpf-checks">
                <div v-for="(c, i) in checks" :key="i" class="tpf-check" :class="'is-' + c.level">
                    <i class="fa" :class="c.level === 'error' ? 'fa-times-circle' : 'fa-exclamation-triangle'" aria-hidden="true"></i>
                    <span>{{ c.text }}</span>
                    <button type="button" class="btn btn-sm btn-link p-0 ms-auto" @click="go(c.step)">{{ $t('admin.plan_steps.fix') }}</button>
                </div>
            </div>
            <p v-else class="tpf-ok"><i class="fa fa-check-circle" aria-hidden="true"></i> {{ $t('admin.plan_steps.all_good') }}</p>

            <div class="table-responsive">
                <table class="table table-sm align-middle tpf-review__table">
                    <thead>
                        <tr>
                            <th>{{ $t('admin.plan_steps.day') }}</th>
                            <th><i class="fa fa-sun-o text-warning" aria-hidden="true"></i> {{ $t('admin.warmup.block_warmup') }}</th>
                            <th>{{ $t('admin.warmup.block_main') }}</th>
                            <th><i class="fa fa-moon-o text-primary" aria-hidden="true"></i> {{ $t('admin.warmup.block_cooldown') }}</th>
                            <th class="text-end">{{ $t('admin.plan_steps.time') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="d in 7" :key="d">
                            <th class="text-capitalize">{{ weekday(d - 1) }}</th>
                            <template v-if="session_at(d - 1)">
                                <td>{{ names(session_at(d - 1).warmup_ids) || '—' }}</td>
                                <td class="fw-semibold">{{ names(session_at(d - 1).training_ids) || '—' }}</td>
                                <td>{{ names(session_at(d - 1).cooldown_ids) || '—' }}</td>
                                <td class="text-end text-nowrap">{{ fmt(day_seconds(session_at(d - 1))) }}</td>
                            </template>
                            <td v-else colspan="4" class="text-muted fst-italic">{{ $t('admin.training.plan_rest') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- step navigation -->
        <div class="tpf-nav">
            <button type="button" class="btn btn-outline-secondary" :disabled="step === 1" @click="go(step - 1)">
                <i class="fa fa-arrow-left" aria-hidden="true"></i> {{ $t('admin.plan_steps.prev') }}
            </button>
            <span class="text-muted small">{{ $t('admin.plan_steps.step_of', { n: step, total: steps.length }) }}</span>
            <button v-if="step < steps.length" type="button" class="btn btn-primary" @click="go(step + 1)">
                {{ $t('admin.plan_steps.next') }}: {{ steps[step].title }} <i class="fa fa-arrow-right" aria-hidden="true"></i>
            </button>
            <button v-else type="button" class="btn btn-success" :disabled="saving" @click="$emit('save')">
                <i class="fa fa-check" aria-hidden="true"></i> {{ $t('common.save') }}
            </button>
        </div>
    </div>
</template>

<script>
import training_plan_week_editor from './TrainingPlanWeekEditor.vue'
import training_plan_warmup_editor from './TrainingPlanWarmupEditor.vue'
import { training_seconds, is_extra, normalize_session } from '../../../../../services/training/warmup.js'

export default {
    name: 'TrainingPlanForm',
    components: { training_plan_week_editor, training_plan_warmup_editor },
    props: {
        form: { type: Object, required: true },
        trainings: { type: Array, default: () => [] },
        groups: { type: Array, default: () => [] },
        errors: { type: Object, default: () => ({}) },
        step: { type: Number, default: 1 },
        saving: { type: Boolean, default: false },
    },
    emits: ['update:step', 'save'],
    data() {
        return {
            levels: ['beginner', 'intermediate', 'expert', 'maintenance'],
            emojis: ['🧗', '💪', '🔥', '🧘', '🏔️', '⚡'],
        }
    },
    computed: {
        by_id() {
            const m = {}
            this.trainings.forEach(t => { m[t.id] = t })
            return m
        },
        days_with_extra() {
            return this.form.sessions.filter(s => (s.warmup_ids || []).length || (s.cooldown_ids || []).length).length
        },
        ka_filled() {
            const k = this.form.translations.ka || {}
            return !!(k.name || k.tagline || k.description || k.coach_note)
        },
        steps() {
            const f = this.form
            const n = f.sessions.length
            const workouts = f.sessions.reduce((a, s) => a + s.training_ids.length, 0)
            const step_errors = num => this.checks.some(c => c.step === num && c.level === 'error')
            return [
                { num: 1, key: 'basics', title: this.$t('admin.plan_steps.basics'), sub: f.name ? f.name : this.$t('admin.plan_steps.basics_sub'),
                    state: step_errors(1) ? 'warn' : (f.name ? 'done' : '') },
                { num: 2, key: 'week', title: this.$t('admin.plan_steps.week'), sub: n ? this.$t('admin.plan_steps.week_sub', { days: n, workouts }) : this.$t('admin.plan_steps.week_sub_empty'),
                    state: step_errors(2) ? 'warn' : (n && workouts ? 'done' : '') },
                { num: 3, key: 'warmup', title: this.$t('admin.plan_steps.warmup'), sub: this.days_with_extra ? this.$t('admin.plan_steps.warmup_sub', { n: this.days_with_extra }) : this.$t('admin.warmup.optional'),
                    state: this.days_with_extra ? 'done' : '' },
                { num: 4, key: 'georgian', title: this.$t('admin.plan_steps.georgian'), sub: this.ka_filled ? this.$t('admin.plan_steps.filled') : this.$t('admin.warmup.optional'),
                    state: this.ka_filled ? 'done' : '' },
                { num: 5, key: 'review', title: this.$t('admin.plan_steps.review'), sub: this.checks.length ? this.$t('admin.plan_steps.n_notes', { n: this.checks.length }) : this.$t('admin.plan_steps.ready'),
                    state: this.checks.some(c => c.level === 'error') ? 'warn' : '' },
            ]
        },
        current() {
            return this.steps[this.step - 1] || this.steps[0]
        },
        // what to look at before saving; errors block a sensible plan, warnings are hints
        checks() {
            const f = this.form
            const out = []
            const t = this.$t.bind(this)
            if (!f.name || !f.name.trim()) out.push({ level: 'error', step: 1, text: t('admin.plan_steps.check_name') })
            if (!f.sessions.length) out.push({ level: 'error', step: 2, text: t('admin.plan_steps.check_no_days') })
            f.sessions.forEach(s => {
                const day = this.weekday(s.day_index)
                if (!s.training_ids.length) out.push({ level: 'error', step: 2, text: t('admin.plan_steps.check_empty_day', { day }) })
                const all = [...(s.warmup_ids || []), ...s.training_ids, ...(s.cooldown_ids || [])]
                if (all.some(id => this.by_id[id] && !this.by_id[id].is_published)) out.push({ level: 'warn', step: 2, text: t('admin.plan_steps.check_unpublished', { day }) })
                if (all.some(id => this.trainings.length && !this.by_id[id])) out.push({ level: 'error', step: 2, text: t('admin.plan_steps.check_missing', { day }) })
                if (s.training_ids.some(id => is_extra(this.by_id[id]))) out.push({ level: 'warn', step: 2, text: t('admin.plan_steps.check_extra_main', { day }) })
            })
            if (f.is_published && f.name && !this.ka_filled) out.push({ level: 'warn', step: 4, text: t('admin.plan_steps.check_no_ka') })
            return out
        },
    },
    watch: {
        'form.sessions': { immediate: true, handler(list) { (list || []).forEach(normalize_session) } },
    },
    methods: {
        go(n) {
            if (n < 1 || n > this.steps.length) return
            this.$emit('update:step', n)
            this.$nextTick(() => { const el = this.$el; if (el && el.scrollIntoView) el.scrollIntoView({ behavior: 'smooth', block: 'start' }) })
        },
        weekday(i) {
            const locale = this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB'
            return new Date(2024, 0, 1 + i).toLocaleDateString(locale, { weekday: 'long' })
        },
        session_at(d) { return this.form.sessions.find(s => s.day_index === d) },
        names(ids) { return (ids || []).map(id => this.by_id[id] ? this.by_id[id].name : '#' + id).join(', ') },
        day_seconds(s) {
            return [...(s.warmup_ids || []), ...s.training_ids, ...(s.cooldown_ids || [])].reduce((n, id) => n + training_seconds(this.by_id[id]), 0)
        },
        fmt(sec) {
            if (!sec) return '—'
            const m = Math.round(sec / 60)
            return m < 1 ? sec + 's' : m + ' ' + this.$t('admin.training.plan_min')
        },
    },
}
</script>

<style scoped>
.tpf-steps { list-style: none; padding: 0; margin: 0 0 1rem; display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: .4rem; counter-reset: s; }
.tpf-step button {
    width: 100%; height: 100%; display: flex; align-items: center; gap: .55rem; text-align: left;
    padding: .55rem .65rem; border: 1px solid var(--bs-border-color); border-radius: var(--bs-border-radius-lg);
    background: var(--bs-body-bg); cursor: pointer; transition: border-color .15s, box-shadow .15s;
}
.tpf-step button:hover { border-color: var(--cg-accent); }
.tpf-step__num {
    flex: 0 0 1.9rem; height: 1.9rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
    font-weight: 700; background: var(--bs-tertiary-bg); color: var(--bs-body-color);
}
.tpf-step__text { min-width: 0; display: flex; flex-direction: column; }
.tpf-step__title { font-weight: 700; font-size: .9rem; }
.tpf-step__sub { font-size: .75rem; color: var(--bs-secondary-color); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.tpf-step.is-done .tpf-step__num { background: #2e9d5b; color: #fff; }
.tpf-step.is-warn .tpf-step__num { background: #e0a106; color: #fff; }
.tpf-step.is-active button { border-color: var(--cg-accent); box-shadow: 0 0 0 2px var(--cg-accent); }
.tpf-step.is-active .tpf-step__num { background: var(--cg-accent); color: #fff; }

.tpf-head { padding: .25rem 0 .75rem; border-bottom: 1px solid var(--bs-border-color-translucent); margin-bottom: 1rem; }
.tpf-body { min-height: 200px; }

.tpf-emoji { display: flex; flex-wrap: wrap; gap: .25rem; align-items: center; }
.tpf-emoji input { max-width: 80px; }
.tpf-emoji__btn { border: 1px solid transparent; background: none; font-size: 1.25rem; border-radius: var(--bs-border-radius); padding: 0 .25rem; }
.tpf-emoji__btn.is-on { border-color: var(--cg-accent); }
.tpf-levels { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: .5rem; }
.tpf-level { display: flex; flex-direction: column; align-items: flex-start; text-align: left; gap: .1rem; padding: .55rem .75rem; border: 1px solid var(--bs-border-color); border-radius: var(--bs-border-radius-lg); background: var(--bs-body-bg); }
.tpf-level.is-on { border-color: var(--cg-accent); box-shadow: 0 0 0 2px var(--cg-accent); }
.tpf-orig { display: block; white-space: pre-line; max-height: 4.5em; overflow: hidden; }

.tpf-review__card { display: flex; gap: 1rem; align-items: center; padding: 1rem; border-radius: var(--bs-border-radius-lg); background: var(--bs-tertiary-bg); margin-bottom: 1rem; }
.tpf-review__emoji { font-size: 2.5rem; line-height: 1; }
.tpf-review__facts { display: flex; flex-wrap: wrap; gap: .3rem; margin-top: .4rem; }
.tpf-checks { display: flex; flex-direction: column; gap: .35rem; margin-bottom: 1rem; }
.tpf-check { display: flex; align-items: center; gap: .5rem; padding: .45rem .7rem; border-radius: var(--bs-border-radius); font-size: .9rem; }
.tpf-check.is-error { background: #fbe4e4; color: #8a1f1f; }
.tpf-check.is-warn { background: #fdf3d8; color: #6d5106; }
.tpf-ok { color: #2e7d4f; font-weight: 600; }
.tpf-review__table td, .tpf-review__table th { font-size: .88rem; }

.tpf-nav { display: flex; justify-content: space-between; align-items: center; gap: .5rem; margin-top: 1.25rem; padding-top: .9rem; border-top: 1px solid var(--bs-border-color-translucent); }

@media (max-width: 991.98px) {
    .tpf-steps { grid-template-columns: repeat(5, minmax(0, 1fr)); }
    .tpf-step__text { display: none; }
    .tpf-step button { justify-content: center; }
}
</style>
