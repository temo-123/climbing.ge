<template>
    <!-- Training add/edit → "Use as": normal workout / warm-up / cool-down / both, and which kinds of
         training a warm-up or cool-down suits. docs/FUNCTIONS_DOCS/training/warmup_cooldown.md -->
    <div class="trf">
        <label class="form-label fw-semibold mb-1">{{ $t('admin.warmup.use_as') }}</label>
        <div class="trf-roles" role="radiogroup" :aria-label="$t('admin.warmup.use_as')">
            <button
                v-for="r in roles" :key="r.key" type="button" role="radio"
                class="trf-role" :class="['is-' + r.key, { 'is-on': role === r.key }]" :aria-checked="role === r.key"
                @click="$emit('update:role', r.key)"
            >
                <i class="fa" :class="r.icon" aria-hidden="true"></i>
                <span class="trf-role__name">{{ $t('admin.warmup.role_' + r.key) }}</span>
                <span class="trf-role__hint">{{ $t('admin.warmup.role_' + r.key + '_hint') }}</span>
            </button>
        </div>

        <div v-if="role !== 'workout'" class="trf-suits">
            <label class="form-label small fw-semibold mb-1">{{ $t('admin.warmup.suits_label') }}</label>
            <div class="trf-chips">
                <button type="button" class="trf-chip" :class="{ 'is-on': !suits.length }" @click="$emit('update:suits', [])">
                    <i class="fa fa-globe" aria-hidden="true"></i> {{ $t('admin.warmup.suits_general') }}
                </button>
                <button
                    v-for="c in all_suits" :key="c" type="button" class="trf-chip"
                    :class="{ 'is-on': suits.includes(c) }" :aria-pressed="suits.includes(c)" @click="toggle(c)"
                >{{ $t('admin.warmup.suit_' + c) }}</button>
            </div>
            <small class="text-muted">{{ $t('admin.warmup.suits_hint') }}</small>
        </div>
    </div>
</template>

<script>
import { SUITS } from '../../../../../services/training/warmup.js'

export default {
    name: 'TrainingRoleField',
    props: {
        role: { type: String, default: 'workout' },
        suits: { type: Array, default: () => [] },
    },
    emits: ['update:role', 'update:suits'],
    data() {
        return {
            all_suits: SUITS,
            roles: [
                { key: 'workout', icon: 'fa-bolt' },
                { key: 'warmup', icon: 'fa-sun-o' },
                { key: 'cooldown', icon: 'fa-moon-o' },
                { key: 'both', icon: 'fa-refresh' },
            ],
        }
    },
    methods: {
        toggle(c) {
            const list = this.suits.includes(c) ? this.suits.filter(x => x !== c) : [...this.suits, c]
            this.$emit('update:suits', list)
        },
    },
}
</script>

<style scoped>
.trf { margin-bottom: 1rem; }
.trf-roles { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: .5rem; }
.trf-role {
    display: flex; flex-direction: column; align-items: flex-start; gap: .15rem; text-align: left;
    padding: .6rem .75rem; border: 1px solid var(--bs-border-color); border-radius: var(--bs-border-radius-lg);
    background: var(--bs-body-bg); cursor: pointer; transition: border-color .15s, box-shadow .15s;
}
.trf-role .fa { font-size: 1.1rem; color: var(--bs-secondary-color); }
.trf-role__name { font-weight: 700; }
.trf-role__hint { font-size: .78rem; color: var(--bs-secondary-color); line-height: 1.3; }
.trf-role:hover { border-color: var(--cg-accent); }
.trf-role.is-on { border-color: var(--cg-accent); box-shadow: 0 0 0 2px var(--cg-accent); }
.trf-role.is-on .fa { color: var(--cg-accent); }
.trf-role.is-warmup.is-on .fa { color: #e8902a; }
.trf-role.is-cooldown.is-on .fa { color: #3a7bd5; }
.trf-suits { margin-top: .75rem; display: flex; flex-direction: column; }
.trf-chips { display: flex; flex-wrap: wrap; gap: .35rem; margin-bottom: .25rem; }
.trf-chip {
    padding: .25rem .7rem; border-radius: 999px; border: 1px solid var(--bs-border-color);
    background: var(--bs-body-bg); font-size: .85rem; cursor: pointer;
}
.trf-chip.is-on { background: var(--cg-accent); border-color: var(--cg-accent); color: #fff; }
</style>
