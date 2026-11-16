<template>
    <div>
        <p class="text-muted">{{ $t('admin.training.feedback_hint') }}</p>

        <div v-if="loading" class="text-muted">{{ $t('common.loading') }}</div>
        <div v-else-if="!stats || !stats.total" class="alert alert-info">{{ $t('admin.training.feedback_none') }}</div>
        <template v-else>
            <div class="row g-2 mb-3">
                <div class="col-6 col-md-3" v-for="c in cards" :key="c.label">
                    <div class="fb-card" :class="c.warn ? 'fb-card--warn' : ''">
                        <div class="fb-card__value">{{ c.value }}</div>
                        <div class="fb-card__label">{{ $t('admin.training.' + c.label) }}</div>
                    </div>
                </div>
            </div>

            <div class="mb-3" v-if="Object.keys(stats.pain_areas || {}).length">
                <strong>{{ $t('admin.training.fb_pain_areas') }}:</strong>
                <span v-for="(n, area) in stats.pain_areas" :key="area" class="badge bg-secondary ms-1">
                    {{ $t('admin.training.stress_area_' + area) }} · {{ n }}
                </span>
            </div>

            <template v-if="stats.recent_pain && stats.recent_pain.length">
                <h6>{{ $t('admin.training.fb_recent_pain') }}</h6>
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>{{ $t('admin.training.fb_col_date') }}</th>
                                <th>{{ $t('admin.training.fb_col_level') }}</th>
                                <th>{{ $t('admin.training.fb_pain_areas') }}</th>
                                <th>RPE</th>
                                <th>{{ $t('admin.training.fb_col_note') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(r, i) in stats.recent_pain" :key="i">
                                <td>{{ r.date }}</td>
                                <td>{{ r.pain_level === 'sharp' ? $t('admin.training.fb_pain_sharp') : $t('admin.training.fb_pain_mild') }}</td>
                                <td>{{ (r.pain_areas || []).map(a => $t('admin.training.stress_area_' + a)).join(', ') || '—' }}</td>
                                <td>{{ r.rpe }}</td>
                                <td>{{ r.note || '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </template>
    </div>
</template>

<script>
// Read-only feedback stats for one training (Edit form tab) — helps authors spot mis-tuned trainings.
export default {
    name: 'TrainingFeedbackTab',
    props: {
        trainingId: { type: [String, Number], required: true },
    },
    data() {
        return { stats: null, loading: true }
    },
    computed: {
        cards() {
            const s = this.stats
            return [
                { label: 'fb_total', value: s.total },
                { label: 'fb_last_30', value: s.last_30_days },
                { label: 'fb_users', value: s.users },
                { label: 'fb_avg_rpe', value: s.avg_rpe ?? '—', warn: s.avg_rpe >= 8.5 },
                { label: 'fb_too_hard', value: s.too_hard_pct + ' %', warn: s.too_hard_pct >= 40 },
                { label: 'fb_just_right', value: s.just_right_pct + ' %' },
                { label: 'fb_too_easy', value: s.too_easy_pct + ' %', warn: s.too_easy_pct >= 40 },
                { label: 'fb_avg_enjoyment', value: s.avg_enjoyment ?? '—' },
                { label: 'fb_stopped', value: s.stopped },
                { label: 'fb_pain_mild', value: s.pain_mild, warn: s.pain_mild > 0 },
                { label: 'fb_pain_sharp', value: s.pain_sharp, warn: s.pain_sharp > 0 },
            ]
        },
    },
    mounted() {
        axios.get('/set_training/get_training_feedback/' + this.trainingId)
            .then(r => { this.stats = r.data })
            .catch(() => { this.stats = null })
            .finally(() => { this.loading = false })
    },
}
</script>

<style scoped>
.fb-card { border: 1px solid var(--bs-border-color); border-radius: 8px; padding: .6rem .75rem; height: 100%; }
.fb-card--warn { border-color: var(--bs-warning); background: var(--bs-warning-bg-subtle); }
.fb-card__value { font-size: 1.25rem; font-weight: 700; }
.fb-card__label { font-size: .8rem; color: var(--bs-secondary-color); }
</style>
