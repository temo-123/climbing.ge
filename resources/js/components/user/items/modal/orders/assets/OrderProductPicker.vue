<template>
    <!-- Product catalog of the custom-order modal: search (name / option / barcode),
         category chips, product cards with photos, option tiles. Emits `add` with
         (product, option); the parent owns the cart. -->
    <div class="opp">
        <div class="opp__toolbar">
            <div class="opp__search">
                <i class="fa fa-search opp__search-icon" aria-hidden="true"></i>
                <input
                    ref="search"
                    type="search"
                    class="form-control"
                    v-model="search"
                    :placeholder="$t('admin.orders.co.search_placeholder')"
                    :aria-label="$t('admin.orders.co.search_placeholder')"
                    autocomplete="off"
                    @keydown.enter.prevent="onEnter"
                    @keydown.esc="onEsc"
                >
                <span v-if="scanLoading" class="spinner-border spinner-border-sm opp__search-spin"></span>
            </div>
            <div v-if="message" class="small mt-1" :class="message.ok ? 'text-success' : 'text-danger'">
                <i class="fa" :class="message.ok ? 'fa-check-circle' : 'fa-exclamation-circle'"></i> {{ message.text }}
            </div>
            <div class="opp__filters">
                <button type="button" class="opp__chip" :class="{ 'is-active': !category }" @click="category = null">
                    {{ $t('admin.orders.co.all_categories') }} <span class="opp__chip-count">{{ products.length }}</span>
                </button>
                <button
                    v-for="c in categories" :key="c.id"
                    type="button" class="opp__chip" :class="{ 'is-active': category === c.id }"
                    @click="category = category === c.id ? null : c.id"
                >
                    {{ c.name }} <span class="opp__chip-count">{{ c.count }}</span>
                </button>
                <label class="opp__stock-toggle ms-auto">
                    <input type="checkbox" class="form-check-input" v-model="inStockOnly">
                    {{ $t('admin.orders.co.in_stock_only') }}
                </label>
            </div>
        </div>

        <!-- One product open: its options as tiles -->
        <div v-if="openProduct" class="opp__options">
            <div class="opp__options-head">
                <button type="button" class="btn btn-sm btn-light" @click="closeProduct">
                    <i class="fa fa-arrow-left"></i> {{ $t('admin.orders.co.all_products') }}
                </button>
                <div class="opp__options-title">
                    <strong>{{ title(openProduct) }}</strong>
                    <span class="text-muted small">{{ $t('admin.orders.co.options_count', { count: openProduct.options.length }) }}</span>
                </div>
            </div>
            <p class="text-muted small mb-2">{{ $t('admin.orders.co.click_option_hint') }}</p>
            <div class="opp__grid opp__grid--options">
                <button
                    v-for="o in openProduct.options" :key="o.id"
                    type="button"
                    class="opp__tile"
                    :class="{ 'is-out': o.quantity <= 0, 'is-match': optionMatches(o), 'is-in-cart': cartCounts[o.id] }"
                    :title="o.quantity > 0 ? $t('admin.orders.co.add_to_order') : $t('admin.orders.co.oos_tile_hint')"
                    @click="add(openProduct, o)"
                >
                    <span class="opp__img">
                        <img v-if="o.image" :src="img(o.image)" alt="" loading="lazy" decoding="async">
                        <i v-else class="fa fa-cube" aria-hidden="true"></i>
                        <span v-if="cartCounts[o.id]" class="opp__in-cart">×{{ cartCounts[o.id] }}</span>
                        <span v-if="o.discount > 0" class="opp__sale">−{{ +o.discount }}%</span>
                        <span class="opp__plus" aria-hidden="true"><i class="fa fa-plus"></i></span>
                    </span>
                    <span class="opp__tile-body">
                        <span class="opp__name">{{ o.name }}</span>
                        <span class="opp__price">
                            <s v-if="o.discount > 0" class="text-muted small">{{ money(o.list_price) }}</s>
                            {{ money(o.price) }}
                        </span>
                        <span class="opp__stock" :class="stockClass(o.quantity)">{{ stockText(o.quantity) }}</span>
                        <span v-if="o.barcode" class="opp__barcode"><i class="fa fa-barcode"></i> {{ o.barcode }}</span>
                    </span>
                </button>
            </div>
        </div>

        <!-- Product grid -->
        <div v-else>
            <div v-if="loading" class="text-center text-muted p-4">
                <span class="spinner-border spinner-border-sm"></span> {{ $t('admin.orders.co.loading_products') }}
            </div>
            <div v-else-if="!filtered.length" class="text-center text-muted p-4">
                <i class="fa fa-search"></i> {{ $t('admin.orders.co.nothing_found') }}
            </div>
            <div v-else class="opp__grid">
                <button
                    v-for="p in filtered" :key="p.id"
                    type="button"
                    class="opp__tile"
                    :class="{ 'is-out': stockOf(p) <= 0, 'is-in-cart': productCartCount(p) }"
                    @click="openOrAdd(p)"
                >
                    <span class="opp__img">
                        <img v-if="p.image" :src="img(p.image)" alt="" loading="lazy" decoding="async">
                        <i v-else class="fa fa-cube" aria-hidden="true"></i>
                        <span v-if="productCartCount(p)" class="opp__in-cart">×{{ productCartCount(p) }}</span>
                        <span v-if="maxDiscount(p) > 0" class="opp__sale">−{{ +maxDiscount(p) }}%</span>
                    </span>
                    <span class="opp__tile-body">
                        <span class="opp__name">{{ title(p) }}</span>
                        <span class="opp__price">{{ priceRange(p) }}</span>
                        <span class="opp__meta">
                            <span class="opp__stock" :class="stockClass(stockOf(p))">{{ stockText(stockOf(p)) }}</span>
                            <span v-if="p.options.length > 1" class="text-muted">· {{ $t('admin.orders.co.options_count', { count: p.options.length }) }}</span>
                        </span>
                    </span>
                </button>
            </div>
        </div>
    </div>
</template>

<script>
const norm = s => String(s || '').toLowerCase().trim();

export default {
    props: {
        products: { type: Array, default: () => [] },
        loading: { type: Boolean, default: false },
        // option id → quantity already in the order
        cartCounts: { type: Object, default: () => ({}) },
        scanLoading: { type: Boolean, default: false },
        message: { type: Object, default: null },   // { ok, text } from the parent (scan / add feedback)
    },
    emits: ['add', 'scan'],
    data() {
        return {
            search: '',
            category: null,
            inStockOnly: false,
            openProductId: null,
        };
    },
    computed: {
        isKa() { return this.$i18n.locale === 'ka'; },
        terms() { return norm(this.search).split(/\s+/).filter(Boolean); },
        categories() {
            const map = {};
            this.products.forEach(p => {
                if (!p.category) return;
                const c = map[p.category.id] || (map[p.category.id] = {
                    id: p.category.id,
                    name: (this.isKa ? p.category.ka_name : p.category.us_name) || p.category.us_name || p.category.ka_name,
                    count: 0,
                });
                c.count++;
            });
            return Object.values(map).sort((a, b) => a.name.localeCompare(b.name));
        },
        filtered() {
            return this.products.filter(p => {
                if (this.category && (!p.category || p.category.id !== this.category)) return false;
                if (this.inStockOnly && this.stockOf(p) <= 0) return false;
                return this.productMatches(p);
            });
        },
        openProduct() {
            return this.openProductId ? this.products.find(p => p.id === this.openProductId) || null : null;
        },
    },
    watch: {
        search() {
            // Typing again goes back to the full list (unless it still fits the open product).
            if (this.openProduct && !this.productMatches(this.openProduct)) this.openProductId = null;
        },
    },
    methods: {
        focus() { this.$nextTick(() => this.$refs.search && this.$refs.search.focus()); },
        // Opens a product's options (used by "add another option" on a cart line).
        openProductById(id) {
            this.openProductId = id;
            this.search = '';
            this.$el && this.$el.scrollIntoView && this.$el.scrollIntoView({ block: 'start', behavior: 'smooth' });
        },
        title(p) { return (this.isKa ? p.ka_title : p.title) || p.title || p.ka_title; },
        img(file) { return '/images/product_option_img/' + encodeURIComponent(file); },
        money(v) { return (parseFloat(v) || 0).toFixed(2) + ' ₾'; },
        stockOf(p) { return p.options.reduce((s, o) => s + Math.max(0, o.quantity || 0), 0); },
        maxDiscount(p) { return Math.max(0, ...p.options.map(o => parseFloat(o.discount) || 0)); },
        productCartCount(p) { return p.options.reduce((s, o) => s + (this.cartCounts[o.id] || 0), 0); },
        priceRange(p) {
            const prices = p.options.map(o => parseFloat(o.price) || 0);
            if (!prices.length) return '—';
            const min = Math.min(...prices), max = Math.max(...prices);
            return min === max ? this.money(min) : min.toFixed(2) + ' – ' + this.money(max);
        },
        stockClass(q) { return q <= 0 ? 'is-none' : (q <= 3 ? 'is-low' : 'is-ok'); },
        stockText(q) {
            return q <= 0 ? this.$t('admin.orders.co.out_of_stock') : this.$t('admin.orders.co.in_stock', { count: q });
        },
        // Out-of-stock options can be sold too (the line just reserves no stock).
        canAdd() { return true; },
        haystack(p) {
            return norm([p.title, p.ka_title, p.category && p.category.us_name, p.category && p.category.ka_name,
                ...p.options.map(o => o.name + ' ' + (o.barcode || ''))].join(' '));
        },
        productMatches(p) {
            if (!this.terms.length) return true;
            const h = this.haystack(p);
            return this.terms.every(t => h.includes(t));
        },
        optionMatches(o) {
            if (!this.terms.length) return false;
            const h = norm(o.name + ' ' + (o.barcode || ''));
            return this.terms.some(t => h.includes(t));
        },
        openOrAdd(p) {
            if (p.options.length === 1) return this.add(p, p.options[0]);
            this.openProductId = p.id;
        },
        closeProduct() {
            this.openProductId = null;
            this.focus();
        },
        add(p, o) {
            if (!this.canAdd(o)) return;
            this.$emit('add', p, o);
        },
        // Enter: exact barcode → add it; one product → open/add it; else ask the
        // server (barcode of an option not in this list).
        onEnter() {
            const q = this.search.trim();
            if (!q) return;
            for (const p of this.products) {
                const o = p.options.find(x => x.barcode && x.barcode === q);
                if (o) {
                    this.add(p, o);
                    this.search = '';
                    return;
                }
            }
            if (this.openProduct) {
                const matching = this.openProduct.options.filter(o => this.optionMatches(o) && this.canAdd(o));
                if (matching.length === 1) { this.add(this.openProduct, matching[0]); return; }
            }
            if (this.filtered.length === 1) { this.openOrAdd(this.filtered[0]); return; }
            if (!/\s/.test(q) && q.length >= 4 && !this.filtered.length) {
                this.$emit('scan', q);
                this.search = '';
            }
        },
        onEsc(e) {
            if (this.openProduct) { e.preventDefault(); e.stopPropagation(); this.closeProduct(); }
            else if (this.search) { e.preventDefault(); e.stopPropagation(); this.search = ''; }
        },
    },
};
</script>

<style scoped>
.opp__toolbar {
    position: sticky;
    top: 0;
    z-index: 3;
    background: var(--cg-surface, #fff);
    padding-bottom: .6rem;
    margin-bottom: .4rem;
    border-bottom: 1px solid var(--cg-line, #e3ded4);
}
.opp__search { position: relative; }
.opp__search .form-control { padding-left: 2.2rem; height: 44px; font-size: 1rem; }
.opp__search-icon { position: absolute; left: .85rem; top: 50%; transform: translateY(-50%); color: #9ca3af; }
.opp__search-spin { position: absolute; right: .85rem; top: 50%; margin-top: -.5rem; }
.opp__filters { display: flex; flex-wrap: wrap; gap: .35rem; margin-top: .6rem; align-items: center; }
.opp__chip {
    border: 1px solid var(--cg-line, #e3ded4);
    background: #fff;
    border-radius: 999px;
    padding: .2rem .7rem;
    font-size: .8rem;
    line-height: 1.5;
    cursor: pointer;
}
.opp__chip:hover { border-color: var(--cg-accent, #2d6a4f); }
.opp__chip.is-active { background: var(--cg-accent, #2d6a4f); border-color: var(--cg-accent, #2d6a4f); color: #fff; }
.opp__chip-count { opacity: .65; margin-left: .15rem; }
.opp__stock-toggle { display: inline-flex; align-items: center; gap: .35rem; font-size: .8rem; margin: 0; cursor: pointer; white-space: nowrap; }
.opp__stock-toggle .form-check-input { margin: 0; }

.opp__grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: .65rem;
}
.opp__tile {
    display: flex;
    flex-direction: column;
    text-align: left;
    border: 1px solid var(--cg-line, #e3ded4);
    border-radius: 10px;
    background: #fff;
    padding: 0;
    overflow: hidden;
    cursor: pointer;
    transition: border-color .12s, box-shadow .12s, transform .12s;
}
.opp__tile:hover:not(:disabled) {
    border-color: var(--cg-accent, #2d6a4f);
    box-shadow: 0 4px 14px rgba(0, 0, 0, .08);
    transform: translateY(-1px);
}
.opp__tile:focus-visible { outline: 2px solid var(--cg-accent, #2d6a4f); outline-offset: 2px; }
.opp__tile:disabled { cursor: not-allowed; opacity: .5; }
.opp__tile.is-out .opp__img img { filter: grayscale(.8); }
.opp__tile.is-match { border-color: var(--cg-accent, #2d6a4f); box-shadow: 0 0 0 2px rgba(var(--cg-accent-rgb, 45, 106, 79), .3); }
.opp__tile.is-in-cart { border-color: rgba(var(--cg-accent-rgb, 45, 106, 79), .55); }
.opp__img {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    aspect-ratio: 1 / 1;
    background: #f4f2ee;
    color: #b8b2a7;
    font-size: 2rem;
}
.opp__img img { width: 100%; height: 100%; object-fit: cover; }
.opp__in-cart {
    position: absolute; top: .4rem; left: .4rem;
    background: var(--cg-accent, #2d6a4f); color: #fff;
    font-size: .75rem; font-weight: 600; border-radius: 999px; padding: .05rem .5rem;
}
.opp__sale {
    position: absolute; top: .4rem; right: .4rem;
    background: #dc3545; color: #fff;
    font-size: .72rem; font-weight: 600; border-radius: 4px; padding: .05rem .35rem;
}
.opp__plus {
    position: absolute; right: .4rem; bottom: .4rem;
    width: 30px; height: 30px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    background: var(--cg-accent, #2d6a4f); color: #fff; font-size: .85rem;
    opacity: 0; transition: opacity .12s;
}
.opp__tile:hover:not(:disabled) .opp__plus { opacity: 1; }
.opp__tile-body { display: flex; flex-direction: column; gap: .15rem; padding: .5rem .6rem .6rem; }
.opp__name { font-weight: 600; font-size: .86rem; line-height: 1.25; color: #222; }
.opp__price { font-size: .85rem; font-weight: 600; color: var(--cg-accent, #2d6a4f); }
.opp__meta { font-size: .75rem; display: flex; flex-wrap: wrap; gap: .25rem; }
.opp__stock { font-size: .75rem; font-weight: 500; }
.opp__stock.is-ok { color: #198754; }
.opp__stock.is-low { color: #b7791f; }
.opp__stock.is-none { color: #dc3545; }
.opp__barcode { font-size: .7rem; color: #6b7280; word-break: break-all; }

.opp__options-head { display: flex; align-items: center; gap: .75rem; margin-bottom: .4rem; }
.opp__options-title { display: flex; flex-direction: column; line-height: 1.25; }
.opp__grid--options { grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); }
</style>
