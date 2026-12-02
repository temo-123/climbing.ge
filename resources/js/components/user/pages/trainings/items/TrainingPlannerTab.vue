<template>
    <div>
        <p class="text-muted">{{ $t('admin.training.planner_hint') }}</p>

        <div class="form-group">
            <label>{{ $t('admin.training.category_group_label') }}</label>
            <!-- several allowed: any one of them opens the workout; none = free -->
            <div class="cg-cat-checks">
                <span v-if="!groups.length" class="text-muted small">{{ $t('admin.training.category_free') }}</span>
                <div v-for="g in groups" :key="g.id" class="form-check form-check-inline">
                    <input :id="'cg-' + uid + '-' + g.id" v-model="form.category_group_ids" type="checkbox" class="form-check-input" :value="g.id">
                    <label :for="'cg-' + uid + '-' + g.id" class="form-check-label">
                        {{ g.us_name }} <span class="text-muted small">({{ $t('admin.training.tier', { tier: g.tier }) }}){{ g.is_published ? '' : ' — ' + $t('admin.common.not_public') }}</span>
                    </label>
                </div>
                <span class="badge" :class="form.category_group_ids.length ? 'text-bg-primary' : 'text-bg-secondary'">
                    {{ form.category_group_ids.length ? $t('admin.training.category_paid_in', { n: form.category_group_ids.length }) : $t('admin.training.category_free') }}
                </span>
            </div>
            <small class="text-muted">{{ $t('admin.training.category_group_hint') }}</small>
        </div>

        <div class="row">
            <div class="form-group col-md-4">
                <label>{{ $t('admin.training.intensity_label') }}</label>
                <input type="number" min="1" max="5" class="form-control" v-model.number="form.intensity"
                       :placeholder="$t('admin.training.default_value', { value: defaults.intensity })">
            </div>
            <div class="form-group col-md-4">
                <label>{{ $t('admin.training.min_rest_hours_label') }}</label>
                <input type="number" min="0" class="form-control" v-model.number="form.min_rest_hours"
                       :placeholder="$t('admin.training.default_value', { value: defaults.rest + ' / ' + defaults.rest_hard })">
                <small class="text-muted">{{ $t('admin.training.min_rest_hours_hint') }}</small>
            </div>
            <div class="form-group col-md-4">
                <label>{{ $t('admin.training.min_experience_label') }}</label>
                <input type="number" min="0" step="0.5" class="form-control" v-model.number="form.min_experience_years"
                       :placeholder="$t('admin.training.default_value', { value: defaults.min_exp })">
            </div>
        </div>

        <div class="form-group">
            <label>{{ $t('admin.training.stress_areas_label') }}</label>
            <div class="d-flex flex-wrap gap-3">
                <label v-for="area in areas" :key="area" class="form-check-label d-flex align-items-center gap-1">
                    <input type="checkbox" class="form-check-input mt-0" :value="area" v-model="form.stress_areas">
                    {{ $t('admin.training.stress_area_' + area) }}
                </label>
            </div>
            <small class="text-muted">
                {{ $t('admin.training.default_value', { value: defaults.stress.length ? defaults.stress.map(a => $t('admin.training.stress_area_' + a)).join(', ') : '—' }) }}
            </small>
        </div>

        <h6 class="mt-3">{{ $t('admin.training.caps_title') }}</h6>
        <div class="row">
            <div class="form-group col-md-3" v-for="cap in caps" :key="cap.key">
                <label>{{ $t('admin.training.' + cap.label) }}</label>
                <input type="number" min="0" class="form-control" v-model.number="form.progression[cap.key]" :placeholder="cap.placeholder">
            </div>
        </div>
    </div>
</template>

<script>
// Mirrors NextSessionPlanner::TYPE_DEFAULTS / caps() — placeholders only, the server applies the real defaults.
const TYPE_DEFAULTS = {
    fingerboard: { intensity: 4, stress: ['fingers', 'wrist', 'elbow'], rest_hard: 48, rest: 36, min_exp: 1 },
    campus:      { intensity: 5, stress: ['fingers', 'elbow', 'shoulder'], rest_hard: 72, rest: 48, min_exp: 2 },
    strength:    { intensity: 3, stress: ['shoulder', 'elbow', 'back'], rest_hard: 48, rest: 24, min_exp: 0 },
    endurance:   { intensity: 3, stress: ['fingers', 'elbow'], rest_hard: 24, rest: 12, min_exp: 0 },
    flexibility: { intensity: 1, stress: [], rest_hard: 0, rest: 0, min_exp: 0 },
}
const DIFFICULTY_INTENSITY = { easy: 2, medium: 3, hard: 4 }

// Planner metadata + paid category of a training (Add / Edit form tab).
// docs/FUNCTIONS_DOCS/training/adaptive_planner.md
export default {
    name: 'TrainingPlannerTab',
    props: {
        form: { type: Object, required: true },
    },
    data() {
        return {
            groups: [],
            uid: Math.random().toString(36).slice(2, 8),
            areas: ['fingers', 'wrist', 'elbow', 'shoulder', 'back', 'skin'],
        }
    },
    computed: {
        defaults() {
            const d = TYPE_DEFAULTS[this.form.type] || TYPE_DEFAULTS.strength
            return { ...d, intensity: DIFFICULTY_INTENSITY[this.form.difficulty] || d.intensity }
        },
        caps() {
            const f = this.form
            let hang = (f.hang_time || 0) + 5
            if (f.type === 'fingerboard') hang = Math.max(f.hang_time || 0, Math.min(hang, 15))
            const d = v => this.$t('admin.training.default_value', { value: v })
            return [
                { key: 'maxHangTime', label: 'cap_max_hang', placeholder: d(hang) },
                { key: 'maxReps', label: 'cap_max_reps', placeholder: d((f.reps || 0) + 4) },
                { key: 'maxSets', label: 'cap_max_sets', placeholder: d((f.sets || 0) + 3) },
                { key: 'minRestTime', label: 'cap_min_rest', placeholder: d(2) },
            ]
        },
    },
    mounted() {
        axios.get('/set_training/get_category_groups')
            .then(r => { this.groups = Array.isArray(r.data) ? r.data : [] })
            .catch(() => {})
    },
}

/** Planner fields of a training row → form values (Edit). */
export function planner_form_from(data) {
    const p = data.progression || {}
    return {
        intensity: data.intensity ?? null,
        stress_areas: Array.isArray(data.stress_areas) ? [...data.stress_areas] : [],
        min_rest_hours: data.min_rest_hours ?? null,
        min_experience_years: data.min_experience_years != null ? Number(data.min_experience_years) : null,
        progression: { maxHangTime: p.maxHangTime ?? null, maxReps: p.maxReps ?? null, maxSets: p.maxSets ?? null, minRestTime: p.minRestTime ?? null },
        // linked paid categories (several allowed); older rows only had the single id
        category_group_ids: Array.isArray(data.category_groups) ? data.category_groups.map(g => g.id)
            : (data.category_group_id ? [data.category_group_id] : []),
    }
}

export function empty_planner_form() {
    return planner_form_from({})
}

/** Appends the planner fields; every key is always sent ('' = default) so clearing works. */
export function append_planner_fields(formData, form) {
    const val = v => (v === null || v === undefined || v === '' ? '' : v)
    formData.append('intensity', val(form.intensity))
    formData.append('min_rest_hours', val(form.min_rest_hours))
    formData.append('min_experience_years', val(form.min_experience_years))
    // empty list can't travel in FormData: '' = free
    if (form.category_group_ids && form.category_group_ids.length) {
        form.category_group_ids.forEach(id => formData.append('category_group_ids[]', id))
    } else {
        formData.append('category_group_ids', '')
    }
    if (form.stress_areas && form.stress_areas.length) {
        form.stress_areas.forEach(a => formData.append('stress_areas[]', a))
    } else {
        formData.append('stress_areas', '')
    }
    Object.keys(form.progression || {}).forEach(k => formData.append(`progression[${k}]`, val(form.progression[k])))
}
</script>
