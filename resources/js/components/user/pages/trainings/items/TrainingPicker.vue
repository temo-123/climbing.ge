<template>
    <!-- Pick a training for a plan block. For warm-up / cool-down it lists matching warm-ups first
         (role + the day's categories); "Any workout" opens every training, so a normal workout can be
         used as a warm-up too. docs/FUNCTIONS_DOCS/training/warmup_cooldown.md -->
    <div class="tp">
        <div class="tp-bar">
            <div class="input-group input-group-sm tp-search">
                <span class="input-group-text"><i class="fa fa-search" aria-hidden="true"></i></span>
                <input ref="q" v-model="q" type="search" class="form-control" :placeholder="$t('admin.warmup.picker_search')" @keydown.enter.prevent="pick_first" @keydown.esc="$emit('close')">
            </div>
            <div class="btn-group btn-group-sm" role="group">
                <button type="button" class="btn" :class="mode === 'match' ? 'btn-primary' : 'btn-outline-secondary'" @click="mode = 'match'">
                    {{ $t('admin.warmup.picker_only_' + block) }}
                </button>
                <button type="button" class="btn" :class="mode === 'all' ? 'btn-primary' : 'btn-outline-secondary'" @click="mode = 'all'">
                    {{ $t('admin.warmup.picker_any') }}
                </button>
            </div>
            <button type="button" class="btn btn-sm btn-link text-secondary ms-auto" @click="$emit('close')">{{ $t('common.close') }}</button>
        </div>

        <p v-if="focus.length && mode === 'match'" class="tp-focus">
            <i class="fa fa-filter" aria-hidden="true"></i>
            {{ $t('admin.warmup.picker_focus') }}
            <span v-for="c in focus" :key="c" class="badge text-bg-light">{{ $t('admin.warmup.suit_' + c) }}</span>
        </p>

        <ul class="tp-list">
            <li v-for="t in results" :key="t.id">
                <button type="button" class="tp-item" :disabled="selected.includes(t.id)" @click="$emit('pick', t.id)">
                    <span class="tp-item__name">
                        {{ t.name }}
                        <span v-if="role(t) !== 'workout'" class="tp-role" :class="'is-' + role(t)">{{ $t('admin.warmup.role_' + role(t)) }}</span>
                    </span>
                    <span class="tp-item__meta">
                        {{ $t('admin.training.type_' + t.type) }}
                        <template v-if="seconds(t)"> · {{ fmt(seconds(t)) }}</template>
                        <template v-if="Array.isArray(t.suits) && t.suits.length"> · {{ t.suits.map(c => $t('admin.warmup.suit_' + c)).join(', ') }}</template>
                        <template v-else-if="role(t) !== 'workout'"> · {{ $t('admin.warmup.suits_general') }}</template>
                        <template v-if="!t.is_published"> · <span class="text-warning">{{ $t('admin.common.not_public') }}</span></template>
                        <template v-if="selected.includes(t.id)"> · <i class="fa fa-check" aria-hidden="true"></i> {{ $t('admin.training.plan_already_added') }}</template>
                    </span>
                </button>
            </li>
            <li v-if="!results.length" class="tp-none">
                {{ mode === 'match' ? $t('admin.warmup.picker_none_match') : $t('admin.training.plan_no_match') }}
                <button v-if="mode === 'match'" type="button" class="btn btn-link btn-sm p-0" @click="mode = 'all'">{{ $t('admin.warmup.picker_any') }}</button>
            </li>
        </ul>
    </div>
</template>

<script>
import { role_of, fits_block, training_seconds } from '../../../../../services/training/warmup.js'

export default {
    name: 'TrainingPicker',
    props: {
        trainings: { type: Array, default: () => [] },
        block: { type: String, default: 'warmup' },      // warmup | cooldown
        focus: { type: Array, default: () => [] },       // the day's categories (types of its main workouts)
        selected: { type: Array, default: () => [] },
    },
    emits: ['pick', 'close'],
    data() { return { q: '', mode: 'match' } },
    computed: {
        results() {
            const q = this.q.trim().toLowerCase()
            let list = this.trainings.filter(t => !q || String(t.name).toLowerCase().includes(q))
            if (this.mode === 'match') {
                list = list.filter(t => fits_block(t, this.block))
                // the day's own categories first, then general ones, then the rest
                const rank = t => {
                    const s = Array.isArray(t.suits) ? t.suits : []
                    if (s.length && this.focus.some(c => s.includes(c))) return 0
                    if (!s.length) return 1
                    return 2
                }
                list = [...list].sort((a, b) => rank(a) - rank(b) || String(a.name).localeCompare(String(b.name)))
            } else {
                // matching warm-ups still on top
                list = [...list].sort((a, b) => (fits_block(b, this.block) ? 1 : 0) - (fits_block(a, this.block) ? 1 : 0) || String(a.name).localeCompare(String(b.name)))
            }
            return list.slice(0, 30)
        },
    },
    mounted() { this.$nextTick(() => this.$refs.q && this.$refs.q.focus()) },
    methods: {
        role: role_of,
        seconds: training_seconds,
        fmt(sec) {
            const m = Math.round(sec / 60)
            return m < 1 ? sec + 's' : m + ' ' + this.$t('admin.training.plan_min')
        },
        pick_first() {
            const t = this.results.find(x => !this.selected.includes(x.id))
            if (t) this.$emit('pick', t.id)
        },
    },
}
</script>

<style scoped>
.tp { border: 1px solid var(--bs-border-color); border-radius: var(--bs-border-radius-lg); background: var(--bs-body-bg); padding: .6rem; box-shadow: 0 .5rem 1rem rgba(0, 0, 0, .08); }
.tp-bar { display: flex; flex-wrap: wrap; gap: .4rem; align-items: center; }
.tp-search { max-width: 280px; }
.tp-focus { font-size: .8rem; color: var(--bs-secondary-color); margin: .45rem 0 0; display: flex; flex-wrap: wrap; gap: .3rem; align-items: center; }
.tp-list { list-style: none; padding: 0; margin: .45rem 0 0; max-height: 300px; overflow-y: auto; }
.tp-item { width: 100%; display: flex; flex-direction: column; align-items: flex-start; text-align: left; padding: .4rem .5rem; border: 0; border-radius: var(--bs-border-radius); background: none; }
.tp-item:hover:not(:disabled) { background: var(--bs-tertiary-bg); }
.tp-item:disabled { opacity: .55; }
.tp-item__name { font-weight: 600; }
.tp-item__meta { font-size: .78rem; color: var(--bs-secondary-color); }
.tp-role { font-size: .7rem; font-weight: 600; padding: .05rem .4rem; border-radius: 999px; margin-left: .3rem; background: var(--bs-tertiary-bg); }
.tp-role.is-warmup { background: #fdf0e0; color: #9a5a10; }
.tp-role.is-cooldown { background: #e3edfb; color: #1f4f96; }
.tp-role.is-both { background: #ece6f7; color: #5a3d8f; }
.tp-none { padding: .5rem; font-size: .875rem; color: var(--bs-secondary-color); }
</style>
