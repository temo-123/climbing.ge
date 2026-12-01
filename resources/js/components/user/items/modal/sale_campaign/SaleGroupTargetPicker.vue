<template>
    <div class="sgp">
        <!-- all products -->
        <p v-if="type === 'all'" class="sgp__all mb-0">
            <i class="fa fa-globe" aria-hidden="true"></i>
            {{ $t('admin.sale_campaign.target_all_hint', { count: picker.products.length }) }}
        </p>

        <template v-else>
            <div class="sgp__bar">
                <div class="input-group input-group-sm sgp__search">
                    <span class="input-group-text"><i class="fa fa-search" aria-hidden="true"></i></span>
                    <input v-model.trim="q" type="search" class="form-control" :placeholder="$t('admin.sale_campaign.search')" :aria-label="$t('admin.sale_campaign.search')">
                </div>
                <select v-if="type === 'products' || type === 'options'" v-model.number="category_filter" class="form-select form-select-sm sgp__cat" :aria-label="$t('admin.sale_campaign.t_category')">
                    <option :value="0">{{ $t('admin.sale_campaign.all_categories') }}</option>
                    <option v-for="c in picker.categories" :key="c.id" :value="c.id">{{ c.us_name }}</option>
                </select>
                <span class="sgp__count">{{ $t('admin.sale_campaign.selected_n', { count: selected.length }) }}</span>
                <button v-if="selected.length" type="button" class="btn btn-link btn-sm p-0" @click="emit_ids([])">{{ $t('admin.sale_campaign.clear') }}</button>
            </div>

            <!-- categories / subcategories / brands: chips -->
            <div v-if="type === 'category' || type === 'subcategory' || type === 'brand'" class="sgp__chips">
                <button
                    v-for="item in simple_items" :key="item.id" type="button"
                    class="sgp__chip" :class="{ 'is-on': is_on(item.id) }"
                    :aria-pressed="is_on(item.id)"
                    @click="toggle(item.id)"
                >
                    <i class="fa" :class="is_on(item.id) ? 'fa-check' : 'fa-plus'" aria-hidden="true"></i>
                    {{ item.label }}
                    <small v-if="item.sub" class="sgp__chip-sub">{{ item.sub }}</small>
                    <span class="sgp__chip-n">{{ item.count }}</span>
                </button>
                <p v-if="!simple_items.length" class="text-muted small mb-0">{{ $t('admin.sale_campaign.nothing_found') }}</p>
            </div>

            <!-- products / options: list -->
            <div v-else class="sgp__list">
                <div class="sgp__list-head" v-if="type === 'products' && filtered_products.length">
                    <button type="button" class="btn btn-link btn-sm p-0" @click="select_all_visible">{{ $t('admin.sale_campaign.select_visible', { count: filtered_products.length }) }}</button>
                </div>
                <div v-for="p in filtered_products" :key="p.id" class="sgp__row">
                    <label class="sgp__product">
                        <input
                            v-if="type === 'products'" type="checkbox" class="form-check-input"
                            :checked="is_on(p.id)" @change="toggle(p.id)"
                        >
                        <input
                            v-else type="checkbox" class="form-check-input"
                            :checked="product_state(p) === 'all'"
                            :indeterminate.prop="product_state(p) === 'some'"
                            :disabled="!p.variants.length"
                            @change="toggle_product_variants(p)"
                        >
                        <span class="sgp__title">{{ p.title }}</span>
                        <span v-if="!p.published" class="badge text-bg-secondary">{{ $t('admin.sale_campaign.unpublished') }}</span>
                        <span class="sgp__price">{{ price_range(p) }}</span>
                        <button
                            v-if="type === 'options' && p.variants.length" type="button"
                            class="btn btn-sm btn-link sgp__expand" :aria-expanded="!!open[p.id]"
                            @click.prevent="open[p.id] = !open[p.id]"
                        >
                            {{ $t('admin.sale_campaign.variants_n', { count: p.variants.length }, p.variants.length) }}
                            <i class="fa" :class="open[p.id] ? 'fa-chevron-up' : 'fa-chevron-down'" aria-hidden="true"></i>
                        </button>
                    </label>
                    <div v-if="type === 'options' && (open[p.id] || q_matches_variant(p))" class="sgp__variants">
                        <label v-for="v in p.variants" :key="v.id" class="sgp__variant">
                            <input type="checkbox" class="form-check-input" :checked="is_on(v.id)" @change="toggle(v.id)">
                            <span>{{ v.name || ('#' + v.id) }}</span>
                            <span v-if="v.is_combination" class="badge text-bg-info">{{ $t('admin.sale_campaign.combination') }}</span>
                            <span class="sgp__price">{{ v.price }} {{ v.currency }}<template v-if="v.discount > 0"> · −{{ v.discount }}%</template></span>
                        </label>
                    </div>
                </div>
                <p v-if="!filtered_products.length" class="text-muted small mb-0 p-2">{{ $t('admin.sale_campaign.nothing_found') }}</p>
            </div>
        </template>
    </div>
</template>

<script>
    /**
     * Picks what one big-sale group covers. v-model = target_ids.
     * type: all | category | subcategory | brand | products | options
     * options ids are strings: "12" = product option, "c5" = option combination.
     */
    export default {
        props: {
            type: { type: String, required: true },
            modelValue: { type: Array, default: () => [] },
            picker: { type: Object, required: true },
        },
        emits: ['update:modelValue'],
        data() {
            return { q: '', category_filter: 0, open: {} }
        },
        computed: {
            selected() { return (this.modelValue || []).map(String) },
            selected_set() { return new Set(this.selected) },
            sub_to_cat() {
                const m = {}
                for (const s of this.picker.subcategories) m[s.id] = s.category_id
                return m
            },
            simple_items() {
                const q = this.q.toLowerCase()
                const count_by = field => {
                    const m = {}
                    for (const p of this.picker.products) {
                        const v = field === 'category_id' ? this.sub_to_cat[p.subcategory_id] : p[field]
                        if (v) m[v] = (m[v] || 0) + 1
                    }
                    return m
                }
                let items = []
                if (this.type === 'category') {
                    const n = count_by('category_id')
                    items = this.picker.categories.map(c => ({ id: c.id, label: c.us_name, count: n[c.id] || 0 }))
                } else if (this.type === 'subcategory') {
                    const n = count_by('subcategory_id')
                    const cat = {}
                    for (const c of this.picker.categories) cat[c.id] = c.us_name
                    items = this.picker.subcategories.map(s => ({ id: s.id, label: s.us_name, sub: cat[s.category_id] || '', count: n[s.id] || 0 }))
                } else if (this.type === 'brand') {
                    const n = count_by('brand_id')
                    items = this.picker.brands.map(b => ({ id: b.id, label: b.title, count: n[b.id] || 0 }))
                }
                return items.filter(i => !q || (i.label || '').toLowerCase().includes(q) || (i.sub || '').toLowerCase().includes(q))
            },
            filtered_products() {
                const q = this.q.toLowerCase()
                return this.picker.products.filter(p => {
                    if (this.category_filter && this.sub_to_cat[p.subcategory_id] !== this.category_filter) return false
                    if (!q) return true
                    if ((p.title || '').toLowerCase().includes(q) || String(p.id) === q) return true
                    return this.type === 'options' && p.variants.some(v => (v.name || '').toLowerCase().includes(q))
                })
            },
        },
        methods: {
            emit_ids(ids) { this.$emit('update:modelValue', ids) },
            is_on(id) { return this.selected_set.has(String(id)) },
            toggle(id) {
                const key = String(id)
                const next = this.is_on(key) ? this.selected.filter(x => x !== key) : [...this.selected, key]
                this.emit_ids(next)
            },
            select_all_visible() {
                const set = new Set(this.selected)
                for (const p of this.filtered_products) set.add(String(p.id))
                this.emit_ids([...set])
            },
            product_state(p) {
                const on = p.variants.filter(v => this.is_on(v.id)).length
                return on === 0 ? 'none' : (on === p.variants.length ? 'all' : 'some')
            },
            toggle_product_variants(p) {
                const ids = p.variants.map(v => String(v.id))
                const all = this.product_state(p) === 'all'
                const set = new Set(this.selected)
                ids.forEach(id => all ? set.delete(id) : set.add(id))
                this.emit_ids([...set])
            },
            q_matches_variant(p) {
                const q = this.q.toLowerCase()
                return !!q && p.variants.some(v => (v.name || '').toLowerCase().includes(q))
            },
            price_range(p) {
                if (!p.variants.length) return '—'
                const prices = p.variants.map(v => v.price)
                const min = Math.min(...prices), max = Math.max(...prices)
                const cur = p.variants[0].currency || '₾'
                return min === max ? `${min} ${cur}` : `${min}–${max} ${cur}`
            },
        },
    }
</script>

<style scoped>
    .sgp__all { color: var(--cg-muted); font-size: .9rem; }
    .sgp__bar { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-bottom: .5rem; }
    .sgp__search { max-width: 260px; }
    .sgp__cat { max-width: 200px; }
    .sgp__count { font-size: .8rem; color: var(--cg-muted); margin-left: auto; }
    .sgp__chips { display: flex; flex-wrap: wrap; gap: .4rem; max-height: 220px; overflow-y: auto; }
    .sgp__chip {
        display: inline-flex; align-items: center; gap: .35rem;
        border: 1px solid var(--cg-border, #dee2e6); background: var(--cg-surface, #fff);
        border-radius: 999px; padding: .25rem .7rem; font-size: .85rem; cursor: pointer;
    }
    .sgp__chip.is-on { border-color: var(--cg-accent); background: var(--cg-accent); color: #fff; }
    .sgp__chip-sub { opacity: .7; }
    .sgp__chip-n { font-size: .7rem; opacity: .75; border-left: 1px solid currentColor; padding-left: .35rem; }
    .sgp__list { max-height: 300px; overflow-y: auto; border: 1px solid var(--cg-border, #dee2e6); border-radius: .5rem; }
    .sgp__list-head { padding: .3rem .6rem; border-bottom: 1px solid var(--cg-border, #dee2e6); }
    .sgp__row + .sgp__row { border-top: 1px solid var(--cg-border, #eee); }
    .sgp__product, .sgp__variant { display: flex; align-items: center; gap: .5rem; padding: .35rem .6rem; margin: 0; cursor: pointer; }
    .sgp__product .form-check-input, .sgp__variant .form-check-input { margin: 0; flex: none; }
    .sgp__title { font-weight: 500; flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sgp__price { font-size: .8rem; color: var(--cg-muted); white-space: nowrap; }
    .sgp__expand { font-size: .8rem; white-space: nowrap; }
    .sgp__variants { padding: 0 0 .3rem 1.8rem; }
    .sgp__variant { font-size: .88rem; padding-top: .2rem; padding-bottom: .2rem; }
    .sgp__variant span:first-of-type { flex: 1 1 auto; }
</style>
