<template>
    <!-- Plan add/edit → step "Warm-up & cool-down". Optional for every training day: a day can have
         a warm-up, a cool-down, both or neither. Any training can be used (warm-ups / cool-downs that
         fit the day are offered first). Edits sessions[].warmup_ids / cooldown_ids in place.
         docs/FUNCTIONS_DOCS/training/warmup_cooldown.md -->
    <div class="pwu">
        <div class="pwu-intro">
            <i class="fa fa-info-circle" aria-hidden="true"></i>
            <div>
                <strong>{{ $t('admin.warmup.step_intro_title') }}</strong>
                <p class="mb-0">{{ $t('admin.warmup.step_intro') }}</p>
            </div>
        </div>

        <p v-if="!sessions.length" class="pwu-empty">{{ $t('admin.warmup.no_days') }}</p>

        <template v-else>
            <!-- same warm-up / cool-down for every day -->
            <div class="pwu-all">
                <div class="pwu-all__head">
                    <h6 class="mb-0"><i class="fa fa-clone" aria-hidden="true"></i> {{ $t('admin.warmup.all_days_title') }}</h6>
                    <small class="text-muted">{{ $t('admin.warmup.all_days_hint') }}</small>
                </div>
                <div class="pwu-all__grid">
                    <div v-for="block in ['warmup', 'cooldown']" :key="block" class="pwu-all__col">
                        <div class="pwu-label" :class="'is-' + block">
                            <i class="fa" :class="block === 'warmup' ? 'fa-sun-o' : 'fa-moon-o'" aria-hidden="true"></i>
                            {{ $t('admin.warmup.block_' + block) }}
                        </div>
                        <div class="pwu-chips">
                            <span v-for="(id, i) in all[block]" :key="id + '-' + i" class="pwu-chip" :class="'is-' + block">
                                {{ name(id) }}
                                <button type="button" :aria-label="$t('common.delete')" @click="all[block].splice(i, 1)">&times;</button>
                            </span>
                            <button v-if="all[block].length < 5" type="button" class="btn btn-sm btn-outline-secondary pwu-add" @click="toggle_picker('all', block)">
                                <i class="fa fa-plus" aria-hidden="true"></i> {{ $t('admin.warmup.add_' + block) }}
                            </button>
                        </div>
                        <training-picker
                            v-if="picker.day === 'all' && picker.block === block"
                            class="mt-2" :trainings="trainings" :block="block" :focus="plan_focus" :selected="all[block]"
                            @pick="id => all[block].push(id)" @close="close_picker"
                        />
                    </div>
                </div>
                <div class="pwu-all__actions">
                    <button type="button" class="btn btn-sm btn-primary" :disabled="!all.warmup.length && !all.cooldown.length" @click="apply_all(false)">
                        <i class="fa fa-check" aria-hidden="true"></i> {{ $t('admin.warmup.apply_empty') }}
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-primary" :disabled="!all.warmup.length && !all.cooldown.length" @click="apply_all(true)">
                        {{ $t('admin.warmup.apply_replace') }}
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-danger ms-auto" :disabled="!has_any" @click="clear_all">
                        <i class="fa fa-eraser" aria-hidden="true"></i> {{ $t('admin.warmup.clear_all') }}
                    </button>
                </div>
            </div>

            <!-- every training day: warm-up → main → cool-down -->
            <div v-for="s in sorted" :key="s.day_index" class="pwu-day">
                <div class="pwu-day__head">
                    <div>
                        <span class="pwu-day__name">{{ weekday(s.day_index) }}</span>
                        <span v-if="s.day_label" class="text-muted small"> · {{ s.day_label }}</span>
                    </div>
                    <div class="pwu-day__meta">
                        <span v-for="c in focus_of(s)" :key="c" class="badge text-bg-light">{{ $t('admin.warmup.suit_' + c) }}</span>
                        <span v-if="day_seconds(s)" class="text-muted small">~{{ fmt(day_seconds(s)) }}</span>
                    </div>
                </div>

                <ol class="pwu-flow">
                    <li v-for="block in ['warmup', 'main', 'cooldown']" :key="block" class="pwu-flow__step" :class="'is-' + block">
                        <div class="pwu-label" :class="'is-' + block">
                            <span class="pwu-flow__num">{{ block === 'warmup' ? 1 : (block === 'main' ? 2 : 3) }}</span>
                            {{ $t('admin.warmup.block_' + block) }}
                            <span v-if="block !== 'main'" class="pwu-optional">{{ $t('admin.warmup.optional') }}</span>
                        </div>

                        <!-- main workouts are edited in the "Week" step; shown here for context -->
                        <div v-if="block === 'main'" class="pwu-chips">
                            <span v-for="(id, i) in s.training_ids" :key="id + '-' + i" class="pwu-chip is-main">{{ name(id) }}</span>
                            <span v-if="!s.training_ids.length" class="text-danger small">{{ $t('admin.warmup.no_main') }}</span>
                            <button type="button" class="btn btn-sm btn-link p-0" @click="$emit('go-week')">{{ $t('admin.warmup.edit_in_week') }}</button>
                        </div>

                        <div v-else class="pwu-chips">
                            <span v-for="(id, i) in list(s, block)" :key="id + '-' + i" class="pwu-chip" :class="'is-' + block">
                                <span class="pwu-chip__order" v-if="list(s, block).length > 1">{{ i + 1 }}.</span>
                                {{ name(id) }}
                                <small v-if="seconds(id)" class="text-muted">{{ fmt(seconds(id)) }}</small>
                                <i v-if="!fits(id, block)" class="fa fa-info-circle text-muted" :title="$t('admin.warmup.general_used')" aria-hidden="true"></i>
                                <button v-if="i > 0" type="button" :aria-label="$t('admin.training.plan_move_up')" @click="move(s, block, i, -1)">&uarr;</button>
                                <button type="button" :aria-label="$t('common.delete')" @click="list(s, block).splice(i, 1)">&times;</button>
                            </span>
                            <span v-if="!list(s, block).length" class="pwu-none">{{ $t('admin.warmup.none_' + block) }}</span>
                            <button v-if="list(s, block).length < 5" type="button" class="btn btn-sm btn-outline-secondary pwu-add" @click="toggle_picker(s.day_index, block)">
                                <i class="fa fa-plus" aria-hidden="true"></i> {{ $t('admin.warmup.add_' + block) }}
                            </button>
                            <select v-if="copy_sources(s, block).length" class="form-select form-select-sm pwu-copy" @change="copy_from(s, block, $event)">
                                <option value="">{{ $t('admin.warmup.copy_from') }}</option>
                                <option v-for="o in copy_sources(s, block)" :key="o.day_index" :value="o.day_index">{{ weekday(o.day_index) }}</option>
                            </select>
                        </div>
                        <training-picker
                            v-if="block !== 'main' && picker.day === s.day_index && picker.block === block"
                            class="mt-2" :trainings="trainings" :block="block" :focus="focus_of(s)" :selected="list(s, block)"
                            @pick="id => add(s, block, id)" @close="close_picker"
                        />
                    </li>
                </ol>
            </div>
        </template>
    </div>
</template>

<script>
import TrainingPicker from './TrainingPicker.vue'
import { fits_block, training_seconds, normalize_session, SUITS } from '../../../../../services/training/warmup.js'

export default {
    name: 'TrainingPlanWarmupEditor',
    components: { 'training-picker': TrainingPicker },
    props: {
        sessions: { type: Array, required: true },
        trainings: { type: Array, default: () => [] },
    },
    emits: ['go-week'],
    data() {
        return {
            picker: { day: null, block: null },
            all: { warmup: [], cooldown: [] },
        }
    },
    computed: {
        sorted() {
            return [...this.sessions].sort((a, b) => a.day_index - b.day_index)
        },
        by_id() {
            const m = {}
            this.trainings.forEach(t => { m[t.id] = t })
            return m
        },
        plan_focus() {
            const set = new Set()
            this.sessions.forEach(s => this.focus_of(s).forEach(c => set.add(c)))
            return [...set]
        },
        has_any() {
            return this.sessions.some(s => (s.warmup_ids || []).length || (s.cooldown_ids || []).length)
        },
    },
    watch: {
        // old plans / new days may lack the lists — add them before anything edits them
        sessions: { immediate: true, handler(list) { list.forEach(normalize_session) } },
        'sessions.length'() { this.sessions.forEach(normalize_session) },
    },
    methods: {
        weekday(i) {
            const locale = this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB'
            return new Date(2024, 0, 1 + i).toLocaleDateString(locale, { weekday: 'long' })
        },
        name(id) {
            const t = this.by_id[id]
            return t ? t.name : '#' + id
        },
        seconds(id) { return training_seconds(this.by_id[id]) },
        fits(id, block) { return fits_block(this.by_id[id], block) },
        fmt(sec) {
            const m = Math.round(sec / 60)
            return m < 1 ? sec + 's' : m + ' ' + this.$t('admin.training.plan_min')
        },
        list(s, block) { return block === 'warmup' ? s.warmup_ids : s.cooldown_ids },
        // the day's categories = types of its main workouts (they all exist in SUITS)
        focus_of(s) {
            const set = new Set()
            ;(s.training_ids || []).forEach(id => { const t = this.by_id[id]; if (t && SUITS.includes(t.type)) set.add(t.type) })
            return [...set]
        },
        day_seconds(s) {
            return [...s.warmup_ids, ...s.training_ids, ...s.cooldown_ids].reduce((n, id) => n + this.seconds(id), 0)
        },
        toggle_picker(day, block) {
            this.picker = (this.picker.day === day && this.picker.block === block) ? { day: null, block: null } : { day, block }
        },
        close_picker() { this.picker = { day: null, block: null } },
        add(s, block, id) {
            const l = this.list(s, block)
            if (!l.includes(id) && l.length < 5) l.push(id)
            if (l.length >= 5) this.close_picker()
        },
        move(s, block, i, dir) {
            const l = this.list(s, block); const j = i + dir
            if (j < 0 || j >= l.length) return
            ;[l[i], l[j]] = [l[j], l[i]]
        },
        copy_sources(s, block) {
            return this.sorted.filter(o => o !== s && this.list(o, block).length)
        },
        copy_from(s, block, e) {
            const src = this.sessions.find(o => o.day_index === parseInt(e.target.value, 10))
            e.target.value = ''
            if (!src) return
            const l = this.list(s, block)
            l.splice(0, l.length, ...this.list(src, block))
        },
        apply_all(replace) {
            this.sessions.forEach(s => {
                normalize_session(s)
                ;['warmup', 'cooldown'].forEach(block => {
                    if (!this.all[block].length) return
                    const l = this.list(s, block)
                    if (replace || !l.length) l.splice(0, l.length, ...this.all[block])
                })
            })
            this.close_picker()
        },
        clear_all() {
            if (!confirm(this.$t('admin.warmup.clear_all_confirm'))) return
            this.sessions.forEach(s => { normalize_session(s); s.warmup_ids.splice(0); s.cooldown_ids.splice(0) })
        },
    },
}
</script>

<style scoped>
.pwu-intro { display: flex; gap: .75rem; padding: .75rem 1rem; border-radius: var(--bs-border-radius-lg); background: var(--bs-tertiary-bg); margin-bottom: 1rem; font-size: .9rem; }
.pwu-intro > .fa { color: var(--cg-accent); font-size: 1.2rem; margin-top: .1rem; }
.pwu-empty { padding: 1.5rem; text-align: center; color: var(--bs-secondary-color); border: 1px dashed var(--bs-border-color); border-radius: var(--bs-border-radius-lg); }

.pwu-all { border: 1px dashed var(--cg-accent); border-radius: var(--bs-border-radius-lg); padding: .85rem 1rem; margin-bottom: 1.25rem; }
.pwu-all__head { display: flex; flex-direction: column; margin-bottom: .6rem; }
.pwu-all__head h6 .fa { color: var(--cg-accent); }
.pwu-all__grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: .75rem 1.5rem; }
.pwu-all__actions { display: flex; flex-wrap: wrap; gap: .4rem; margin-top: .75rem; }

.pwu-label { display: flex; align-items: center; gap: .4rem; font-weight: 700; font-size: .9rem; margin-bottom: .35rem; }
.pwu-label.is-warmup .fa { color: #e8902a; }
.pwu-label.is-cooldown .fa { color: #3a7bd5; }
.pwu-optional { font-weight: 400; font-size: .72rem; color: var(--bs-secondary-color); border: 1px solid var(--bs-border-color); border-radius: 999px; padding: 0 .45rem; }

.pwu-chips { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; }
.pwu-chip { display: inline-flex; align-items: center; gap: .3rem; padding: .2rem .35rem .2rem .65rem; border-radius: 999px; font-size: .85rem; font-weight: 600; background: var(--bs-tertiary-bg); }
.pwu-chip.is-main { padding-right: .65rem; font-weight: 500; }
.pwu-chip.is-warmup { background: #fdf0e0; color: #7a4708; }
.pwu-chip.is-cooldown { background: #e3edfb; color: #1a437f; }
.pwu-chip button { border: 0; background: none; padding: 0 .2rem; line-height: 1; color: inherit; opacity: .65; font-size: 1rem; }
.pwu-chip button:hover { opacity: 1; }
.pwu-chip__order { opacity: .7; }
.pwu-none { font-size: .85rem; color: var(--bs-secondary-color); font-style: italic; }
.pwu-add { border-style: dashed; border-radius: 999px; }
.pwu-copy { width: auto; max-width: 190px; }

.pwu-day { border: 1px solid var(--bs-border-color); border-left: 4px solid var(--cg-accent); border-radius: var(--bs-border-radius-lg); padding: .8rem 1rem; margin-bottom: .85rem; }
.pwu-day__head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: baseline; gap: .5rem; margin-bottom: .5rem; }
.pwu-day__name { font-size: 1.05rem; font-weight: 700; text-transform: capitalize; }
.pwu-day__meta { display: flex; flex-wrap: wrap; gap: .3rem; align-items: center; }

.pwu-flow { list-style: none; margin: 0; padding: 0 0 0 .2rem; }
.pwu-flow__step { position: relative; padding: .4rem 0 .6rem 1.9rem; }
.pwu-flow__step::before { content: ''; position: absolute; left: .7rem; top: 1.7rem; bottom: -.2rem; border-left: 2px dotted var(--bs-border-color); }
.pwu-flow__step:last-child::before { display: none; }
.pwu-flow__num { position: absolute; left: 0; top: .35rem; width: 1.45rem; height: 1.45rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: .75rem; font-weight: 700; color: #fff; background: var(--cg-accent); }
.pwu-flow__step.is-warmup .pwu-flow__num { background: #e8902a; }
.pwu-flow__step.is-cooldown .pwu-flow__num { background: #3a7bd5; }
</style>
