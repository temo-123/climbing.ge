<template>
    <div class="acc">
        <p class="text-muted small mb-2">{{ $t('admin.training_category.matrix_hint') }}</p>

        <div class="acc__bar">
            <input v-model.trim="q" type="search" class="form-control form-control-sm acc__search" :placeholder="$t('admin.training_category.matrix_search')">
            <!-- one list at a time: plans or workouts -->
            <div class="btn-group btn-group-sm" role="group">
                <button v-for="k in kinds" :key="k.key" type="button" class="btn" :class="kind === k.key ? 'btn-primary' : 'btn-outline-secondary'" @click="kind = k.key">
                    <i :class="'fa ' + k.icon" aria-hidden="true"></i> {{ k.label }} <span class="badge text-bg-light ms-1">{{ k.total }}</span>
                </button>
            </div>
            <div class="btn-group btn-group-sm" role="group">
                <button v-for="f in filters" :key="f.key" type="button" class="btn" :class="filter === f.key ? 'btn-secondary' : 'btn-outline-secondary'" @click="filter = f.key">
                    {{ f.label }}
                </button>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" :disabled="loading" @click="load" :title="$t('common.refresh')">
                <i class="fa fa-refresh" :class="{ 'fa-spin': loading }" aria-hidden="true"></i>
            </button>
        </div>

        <div v-if="error" class="alert alert-danger py-2">{{ error }}</div>
        <div v-if="!groups.length && !loading" class="alert alert-info py-2">{{ $t('admin.training_category.matrix_no_groups') }}</div>

        <!-- multi-selection: put every ticked row in one column at once -->
        <div v-if="can_edit && selected.length" class="acc__bulk">
            <strong>{{ $t('admin.training_category.matrix_selected', { n: selected.length }) }}</strong>
            <!-- add to / remove from a category keeps the others; Make free drops them all -->
            <div v-for="c in paid_columns" :key="'b' + c.key" class="btn-group btn-group-sm" role="group" :aria-label="c.label">
                <button type="button" class="btn btn-outline-primary" :disabled="bulk_saving" @click="bulk('add', [c.id])" :title="$t('admin.training_category.matrix_add_to', { name: c.label })">
                    <i class="fa fa-plus" aria-hidden="true"></i> {{ c.label }}
                </button>
                <button type="button" class="btn btn-outline-secondary" :disabled="bulk_saving" @click="bulk('remove', [c.id])" :title="$t('admin.training_category.matrix_remove_from', { name: c.label })">
                    <i class="fa fa-minus" aria-hidden="true"></i><span class="visually-hidden">{{ $t('admin.training_category.matrix_remove_from', { name: c.label }) }}</span>
                </button>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="bulk_saving" @click="bulk('set', [])">
                <i class="fa fa-unlock" aria-hidden="true"></i> {{ $t('admin.training_category.matrix_make_free') }}
            </button>
            <button v-if="selected.length < rows.length" type="button" class="btn btn-sm btn-link" @click="select_all_filtered">
                {{ $t('admin.training_category.matrix_select_all', { n: rows.length }) }}
            </button>
            <button type="button" class="btn btn-sm btn-link text-muted ms-auto" @click="selected = []">{{ $t('admin.training_category.matrix_clear') }}</button>
        </div>

        <div class="table-responsive acc__wrap">
            <table class="table table-sm align-middle mb-0 acc__table">
                <thead>
                    <tr>
                        <th v-if="can_edit" class="acc__check-col">
                            <input type="checkbox" class="form-check-input" :checked="page_all_checked" :indeterminate.prop="page_some_checked" :disabled="!page_rows.length" @change="toggle_page($event.target.checked)" :aria-label="$t('admin.training_category.matrix_select_page')">
                        </th>
                        <th class="acc__name-col">{{ $t('common.name') }}</th>
                        <th v-for="c in columns" :key="c.key" class="text-center acc__choice-col">
                            <span class="acc__col-dot" :style="{ background: c.color }" aria-hidden="true"></span>
                            {{ c.label }}
                            <div class="acc__col-sub">{{ c.sub }}</div>
                            <div class="acc__col-count">{{ $t('admin.training_category.matrix_col_count', { plans: count(c.id, 'plan'), workouts: count(c.id, 'training') }) }}</div>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="!page_rows.length">
                        <td :colspan="(can_edit ? 2 : 1) + columns.length" class="text-muted small">{{ $t('admin.training_category.matrix_empty') }}</td>
                    </tr>
                    <tr v-for="row in page_rows" :key="kind + row.id" :class="{ 'is-paid': row.category_group_ids.length, 'is-saving': saving[kind + row.id], 'is-selected': selected.includes(row.id) }">
                        <td v-if="can_edit" class="acc__check-col">
                            <input type="checkbox" class="form-check-input" :checked="selected.includes(row.id)" @change="toggle(row.id)" :aria-label="row.label">
                        </td>
                        <td class="acc__name">
                            <span class="fw-semibold">{{ row.label }}</span>
                            <span class="text-muted small ms-1">#{{ row.id }}</span>
                            <span v-if="!row.is_published" class="badge text-bg-secondary ms-1">{{ $t('admin.common.not_public') }}</span>
                            <span v-if="row.meta" class="acc__meta">{{ row.meta }}</span>
                        </td>
                        <td v-for="c in columns" :key="c.key" class="text-center">
                            <!-- Free = no category (ticking it drops them all); a category column
                                 adds / removes just that one, so a row can be in Pro AND Gold -->
                            <label class="acc__cell" :class="{ 'is-on': is_on(row, c.id) }" :title="c.label">
                                <input
                                    type="checkbox"
                                    class="form-check-input"
                                    :checked="is_on(row, c.id)"
                                    :disabled="!can_edit || saving[kind + row.id] || (c.id === null && !row.category_group_ids.length)"
                                    @change="toggle_cell(kind, row, c.id, $event.target.checked)"
                                >
                                <span class="visually-hidden">{{ row.label }} → {{ c.label }}</span>
                            </label>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="pages > 1" class="acc__pager">
            <span class="small text-muted">{{ $t('admin.training_category.matrix_showing', { from: page * per_page + 1, to: Math.min((page + 1) * per_page, rows.length), total: rows.length }) }}</span>
            <div class="btn-group btn-group-sm">
                <button type="button" class="btn btn-outline-secondary" :disabled="page === 0" @click="page--" :aria-label="$t('shop.tour.schedule.prev')"><i class="fa fa-chevron-left" aria-hidden="true"></i></button>
                <button v-for="n in page_numbers" :key="n" type="button" class="btn" :class="n === page ? 'btn-primary' : 'btn-outline-secondary'" @click="page = n">{{ n + 1 }}</button>
                <button type="button" class="btn btn-outline-secondary" :disabled="page >= pages - 1" @click="page++" :aria-label="$t('shop.tour.schedule.next')"><i class="fa fa-chevron-right" aria-hidden="true"></i></button>
            </div>
        </div>
    </div>
</template>

<script>
    // One table, plans or workouts (toggle), 25 rows a page; columns = Free + every paid
    // category. The radio at a crossing puts that plan / workout in that category (saved at
    // once; a row can tick several categories). docs/FUNCTIONS_DOCS/training/paid_categories.md#admin
    export default {
        name: 'TrainingAccessMatrix',
        props: {
            groups: { type: Array, default: () => [] },   // training_category_groups rows from the page
        },
        emits: ['changed'],
        data() {
            return { plans: [], trainings: [], loading: false, error: null, q: '', filter: 'all', kind: 'plan', page: 0, per_page: 25, saving: {}, selected: [], bulk_saving: false }
        },
        computed: {
            can_edit() { return this.$can('edit', 'training_category') },
            columns() {
                return [
                    { key: 'free', id: null, label: this.$t('admin.training_category.free'), sub: this.$t('admin.training_category.matrix_free_sub'), color: 'var(--bs-secondary-bg)' },
                    ...this.groups.map(g => ({
                        key: 'g' + g.id, id: g.id, label: g.us_name, color: g.color || 'var(--cg-accent)',
                        sub: this.$t('admin.training.tier', { tier: g.tier }) + (g.is_published ? '' : ' · ' + this.$t('admin.common.not_public')),
                    })),
                ]
            },
            paid_columns() { return this.columns.filter(c => c.id !== null) },
            kinds() {
                return [
                    { key: 'plan', icon: 'fa-calendar', label: this.$t('admin.training_category.all_plans'), total: this.plans.length },
                    { key: 'training', icon: 'fa-heartbeat', label: this.$t('admin.training_category.all_trainings'), total: this.trainings.length },
                ]
            },
            filters() {
                return [
                    { key: 'all', label: this.$t('admin.training_category.matrix_filter_all') },
                    { key: 'free', label: this.$t('admin.training_category.free') },
                    { key: 'paid', label: this.$t('admin.training_category.matrix_filter_paid') },
                ]
            },
            rows() {
                const q = this.q.toLowerCase()
                return (this.kind === 'plan' ? this.plans : this.trainings).filter(r =>
                    (!q || r.label.toLowerCase().includes(q) || String(r.id) === q.replace('#', ''))
                    && (this.filter !== 'free' || !r.category_group_ids.length)
                    && (this.filter !== 'paid' || r.category_group_ids.length > 0))
            },
            page_all_checked() { return this.page_rows.length > 0 && this.page_rows.every(r => this.selected.includes(r.id)) },
            page_some_checked() { return !this.page_all_checked && this.page_rows.some(r => this.selected.includes(r.id)) },
            pages() { return Math.max(1, Math.ceil(this.rows.length / this.per_page)) },
            page_rows() { return this.rows.slice(this.page * this.per_page, (this.page + 1) * this.per_page) },
            // at most 7 page buttons around the current one
            page_numbers() {
                const start = Math.max(0, Math.min(this.page - 3, this.pages - 7))
                return Array.from({ length: Math.min(7, this.pages) }, (_, i) => start + i)
            },
        },
        watch: {
            // a new list or filter starts at page 1
            // ids are per list (a plan #3 isn't workout #3)
            kind() { this.page = 0; this.selected = [] },
            filter() { this.page = 0 },
            q() { this.page = 0 },
            // a row leaving the Free / Paid filter can empty the last page
            pages(n) { if (this.page > n - 1) this.page = n - 1 },
        },
        mounted() { this.load() },
        methods: {
            load() {
                this.loading = true
                this.error = null
                Promise.all([
                    axios.get('/set_training_category/get_plans_access'),
                    axios.get('/set_training_category/get_trainings_access'),
                ])
                    .then(([p, t]) => {
                        const ids = r => Array.isArray(r.category_group_ids) ? r.category_group_ids : (r.category_group_id ? [r.category_group_id] : [])
                        this.plans = (p.data || []).map(r => ({
                            ...r,
                            category_group_ids: ids(r),
                            label: ((r.emoji || '') + ' ' + r.name).trim(),
                            meta: [r.level ? this.$t('admin.training.level_' + r.level) : null,
                                this.$t('admin.training_category.matrix_plan_meta', { days: r.days_per_week, sessions: r.sessions_count })].filter(Boolean).join(' · '),
                        }))
                        this.trainings = (t.data || []).map(r => ({
                            ...r,
                            category_group_ids: ids(r),
                            label: r.name,
                            meta: [r.type ? this.$t('admin.training.type_' + r.type) : null, r.difficulty ? this.$t('admin.training.difficulty_' + r.difficulty) : null].filter(Boolean).join(' · '),
                        }))
                    })
                    .catch(() => { this.error = this.$t('common.error') })
                    .finally(() => { this.loading = false })
            },
            is_on(row, group_id) {
                return group_id === null ? !row.category_group_ids.length : row.category_group_ids.includes(group_id)
            },
            count(group_id, kind) {
                return (kind === 'plan' ? this.plans : this.trainings).filter(r => this.is_on(r, group_id)).length
            },
            url(kind) {
                return kind === 'plan' ? '/set_training_category/set_plans_access' : '/set_training_category/set_trainings_access'
            },
            // the server answers with each row's categories after the change
            apply_groups(list, groups) {
                list.forEach(r => { if (groups && groups[r.id]) r.category_group_ids = groups[r.id] })
            },
            toggle_cell(kind, row, group_id, on) {
                const key = kind + row.id
                const before = [...row.category_group_ids]
                const body = group_id === null
                    ? { ids: [row.id], mode: 'set', category_group_ids: [] }
                    : { ids: [row.id], mode: on ? 'add' : 'remove', category_group_ids: [group_id] }
                // optimistic; reverted if the save fails
                row.category_group_ids = group_id === null ? [] : (on ? [...before, group_id].sort((a, b) => a - b) : before.filter(g => g !== group_id))
                this.saving = { ...this.saving, [key]: true }
                this.error = null
                axios.post(this.url(kind), body)
                    .then(r => { this.apply_groups([row], r.data && r.data.groups); this.$emit('changed') })
                    .catch(() => {
                        row.category_group_ids = before
                        this.error = this.$t('admin.training_category.matrix_save_failed', { name: row.label })
                    })
                    .finally(() => { const s = { ...this.saving }; delete s[key]; this.saving = s })
            },
            toggle(id) {
                this.selected = this.selected.includes(id) ? this.selected.filter(x => x !== id) : [...this.selected, id]
            },
            toggle_page(on) {
                const ids = this.page_rows.map(r => r.id)
                this.selected = on ? [...new Set([...this.selected, ...ids])] : this.selected.filter(x => !ids.includes(x))
            },
            select_all_filtered() { this.selected = this.rows.map(r => r.id) },
            // one request for every ticked row: add to / remove from a category, or make free
            bulk(mode, group_ids) {
                const list = this.kind === 'plan' ? this.plans : this.trainings
                this.bulk_saving = true
                this.error = null
                axios.post(this.url(this.kind), { ids: [...this.selected], mode, category_group_ids: group_ids })
                    .then(r => {
                        this.apply_groups(list, r.data && r.data.groups)
                        this.selected = []
                        this.$emit('changed')
                    })
                    .catch(() => { this.error = this.$t('admin.training_category.matrix_bulk_failed') })
                    .finally(() => { this.bulk_saving = false })
            },
        },
    }
</script>

<style scoped>
.acc__bar { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-bottom: .75rem; }
.acc__search { max-width: 18rem; }
.acc__wrap { border: 1px solid var(--bs-border-color); border-radius: var(--bs-border-radius); max-height: 70vh; overflow: auto; }
.acc__table thead th {
    position: sticky; top: 0; z-index: 2;
    background: var(--bs-body-bg);
    font-size: .78rem; vertical-align: bottom;
    border-bottom: 2px solid var(--bs-border-color);
}
.acc__name-col { min-width: 14rem; }
.acc__choice-col { min-width: 7rem; white-space: nowrap; }
.acc__col-dot { display: inline-block; width: .6rem; height: .6rem; border-radius: 50%; margin-right: .25rem; border: 1px solid var(--bs-border-color); }
.acc__col-sub, .acc__col-count { font-weight: 400; color: var(--bs-secondary-color); font-size: .72rem; }
.acc__name { line-height: 1.25; }
.acc__meta { display: block; font-size: .75rem; color: var(--bs-secondary-color); }
.acc__table tbody td { padding-top: .2rem; padding-bottom: .2rem; }
.acc__check-col { width: 2.2rem; text-align: center; }
.acc__bulk {
    position: sticky; top: 0; z-index: 3;
    display: flex; flex-wrap: wrap; align-items: center; gap: .4rem;
    padding: .5rem .75rem; margin-bottom: .6rem;
    background: var(--bs-body-bg); border: 1px solid var(--cg-accent); border-radius: var(--bs-border-radius);
}
.acc__table tbody tr.is-selected td { background: var(--bs-tertiary-bg); }
.acc__pager { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; margin-top: .6rem; }
.acc__table tbody tr.is-paid td:first-child { box-shadow: inset 3px 0 0 var(--cg-accent); }
.acc__table tbody tr.is-saving { opacity: .55; }
.acc__cell {
    display: inline-flex; align-items: center; justify-content: center;
    width: 2.2rem; height: 1.8rem; border-radius: var(--bs-border-radius);
    cursor: pointer; margin: 0;
}
.acc__cell:hover { background: var(--bs-tertiary-bg); }
.acc__cell.is-on { background: var(--cg-accent-soft, rgba(13, 110, 253, .12)); }
.acc__cell .form-check-input { margin: 0; width: 1.15rem; height: 1.15rem; cursor: pointer; }
</style>
