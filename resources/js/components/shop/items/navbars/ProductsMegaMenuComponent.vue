<template>
    <!-- Shop header "Products" mega menu.
         Desktop (≥1200px): a full-width panel under the header — quick links on the
         left, every category with all its subcategories as cards on the right, and a
         "find a category" filter. Phone / tablet: the same content inside the burger
         menu, categories as an accordion. Data: get_category_menu (names, product
         counts, one cover photo per category). Empty categories / subcategories are
         hidden, so every link opens a non-empty catalog. -->
    <li ref="root" class="cg-mega" :class="{ 'is-open': open, show: open, active: is_catalog_page }">
        <a
            class="cg-mega__toggle"
            role="button"
            tabindex="0"
            aria-haspopup="true"
            aria-controls="cg-mega-panel"
            :aria-expanded="open ? 'true' : 'false'"
            @click.prevent="toggle()"
            @keydown.enter.prevent="toggle()"
            @keydown.space.prevent="toggle()"
        >
            <span>{{ $t('shop.menu.products') }}</span>
            <i class="fa fa-chevron-down cg-mega__caret" aria-hidden="true"></i>
        </a>

        <div v-if="open" class="cg-mega__backdrop" aria-hidden="true" @click="close()" @wheel.prevent @touchmove.prevent></div>

        <transition name="cg-mega">
            <div
                v-show="open"
                id="cg-mega-panel"
                class="cg-mega__panel"
                role="region"
                :aria-label="$t('shop.mega_menu.title')"
                @click="on_panel_click"
            >
                <div class="cg-mega__inner">

                    <!-- quick links -->
                    <aside class="cg-mega__aside">
                        <p class="cg-mega__eyebrow">{{ $t('shop.mega_menu.quick_title') }}</p>

                        <router-link class="cg-mega__quick" :class="{ active: is_all_products_active }" :to="{ name: 'catalog', params: { locale: $locale_param() } }">
                            <span class="cg-mega__quick-icon"><i class="fa fa-th-large" aria-hidden="true"></i></span>
                            <span class="cg-mega__quick-text">
                                <strong>{{ $t('shop.menu.all_products') }}</strong>
                                <small>{{ $t('shop.mega_menu.all_products_hint') }}</small>
                            </span>
                            <span v-if="total" class="cg-mega__pill">{{ total }}</span>
                        </router-link>

                        <router-link v-if="sale_count > 0" class="cg-mega__quick is-sale" :class="{ active: $route.name == 'sale_products' }" :to="{ name: 'sale_products', params: { locale: $locale_param() } }">
                            <span class="cg-mega__quick-icon"><i class="fa fa-tag" aria-hidden="true"></i></span>
                            <span class="cg-mega__quick-text">
                                <strong>{{ $t('shop.menu.sale_products') }}</strong>
                                <small>{{ $t('shop.mega_menu.sale_hint') }}</small>
                            </span>
                            <span class="cg-mega__pill">{{ sale_count }}</span>
                        </router-link>

                        <router-link v-if="outlet_count > 0" class="cg-mega__quick" :class="{ active: $route.name == 'outlet_products' }" :to="{ name: 'outlet_products', params: { locale: $locale_param() } }">
                            <span class="cg-mega__quick-icon"><i class="fa fa-percent" aria-hidden="true"></i></span>
                            <span class="cg-mega__quick-text">
                                <strong>{{ $t('shop.menu.outlet_products') }}</strong>
                                <small>{{ $t('shop.mega_menu.outlet_hint') }}</small>
                            </span>
                            <span class="cg-mega__pill">{{ outlet_count }}</span>
                        </router-link>

                        <router-link class="cg-mega__quick" :to="{ name: 'wall_price_colculator', params: { locale: $locale_param() } }">
                            <span class="cg-mega__quick-icon"><i class="fa fa-calculator" aria-hidden="true"></i></span>
                            <span class="cg-mega__quick-text">
                                <strong>{{ $t('shop.menu.climbing wall') }}</strong>
                                <small>{{ $t('shop.mega_menu.wall_hint') }}</small>
                            </span>
                        </router-link>
                    </aside>

                    <!-- categories -->
                    <section class="cg-mega__main">
                        <header class="cg-mega__head">
                            <div class="cg-mega__heading">
                                <h2 class="cg-mega__title">{{ $t('shop.mega_menu.title') }}</h2>
                                <p class="cg-mega__subtitle">{{ $t('shop.mega_menu.subtitle') }}</p>
                            </div>

                            <label class="cg-mega__search" v-if="categories.length > 4">
                                <i class="fa fa-search" aria-hidden="true"></i>
                                <input
                                    ref="search"
                                    v-model="q"
                                    type="search"
                                    autocomplete="off"
                                    :placeholder="$t('shop.mega_menu.find')"
                                    :aria-label="$t('shop.mega_menu.find')"
                                    @keydown.esc.stop="q ? (q = '') : close()"
                                />
                                <button v-if="q" type="button" class="cg-mega__search-clear" :aria-label="$t('shop.mega_menu.clear')" @click="q = ''">
                                    <i class="fa fa-times" aria-hidden="true"></i>
                                </button>
                            </label>

                            <button type="button" class="cg-mega__close" :aria-label="$t('shop.mega_menu.close')" @click="close()">
                                <i class="fa fa-times" aria-hidden="true"></i>
                            </button>
                        </header>

                        <!-- loading -->
                        <div v-if="loading" class="cg-mega__grid" :aria-label="$t('shop.mega_menu.loading')">
                            <div v-for="n in 6" :key="'sk' + n" class="cg-mega__cat is-skeleton">
                                <div class="cg-mega__cat-head">
                                    <span class="cg-mega__thumb"></span>
                                    <span class="cg-mega__sk-line" style="width: 60%"></span>
                                </div>
                                <span class="cg-mega__sk-line" v-for="m in (n % 3) + 2" :key="m"></span>
                            </div>
                        </div>

                        <p v-else-if="!categories.length" class="cg-mega__empty">{{ $t('shop.mega_menu.empty') }}</p>

                        <p v-else-if="!visible_categories.length" class="cg-mega__empty">
                            <i class="fa fa-search" aria-hidden="true"></i>
                            {{ $t('shop.mega_menu.nothing_found', { q: q.trim() }) }}
                        </p>

                        <div v-else class="cg-mega__grid">
                            <div
                                v-for="cat in visible_categories"
                                :key="cat.id"
                                class="cg-mega__cat"
                                :class="{ 'is-expanded': is_expanded(cat), 'is-active': is_category_active(cat) }"
                            >
                                <div class="cg-mega__cat-head">
                                    <router-link class="cg-mega__cat-link" :to="category_route(cat)">
                                        <span class="cg-mega__thumb">
                                            <img v-if="cat.image" :src="cover_url(cat.image)" alt="" loading="lazy" decoding="async" />
                                            <i v-else class="fa fa-cube" aria-hidden="true"></i>
                                        </span>
                                        <span class="cg-mega__cat-text">
                                            <strong v-html="highlight(name_of(cat))"></strong>
                                            <small>{{ $t('shop.mega_menu.products_n', { n: cat.count }) }}</small>
                                        </span>
                                    </router-link>
                                    <button
                                        v-if="cat.subs.length"
                                        type="button"
                                        class="cg-mega__expand"
                                        :aria-expanded="is_expanded(cat) ? 'true' : 'false'"
                                        :aria-label="name_of(cat)"
                                        @click.stop="toggle_category(cat.id)"
                                    >
                                        <i class="fa fa-chevron-down" aria-hidden="true"></i>
                                    </button>
                                </div>

                                <ul v-if="cat.subs.length" class="cg-mega__subs">
                                    <li v-for="sub in cat.subs" :key="sub.id">
                                        <router-link :class="{ active: is_subcategory_active(sub) }" :to="subcategory_route(sub)">
                                            <span v-html="highlight(name_of(sub))"></span>
                                            <span class="cg-mega__count">{{ sub.count }}</span>
                                        </router-link>
                                    </li>
                                    <li class="cg-mega__view-all">
                                        <router-link :to="category_route(cat)">
                                            {{ $t('shop.mega_menu.view_all') }} <i class="fa fa-long-arrow-right" aria-hidden="true"></i>
                                        </router-link>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </section>

                </div>
            </div>
        </transition>
    </li>
</template>

<script>
    export default {
        props: {
            sale_count: { type: Number, default: 0 },
            outlet_count: { type: Number, default: 0 },
        },
        data() {
            return {
                open: false,
                loading: true,
                total: 0,
                categories: [],
                q: '',
                expanded: {},
            };
        },
        computed: {
            ka() { return this.$i18n.locale === 'ka' },
            is_catalog_page() { return this.$route.name == 'catalog' },
            is_all_products_active() {
                return this.$route.name == 'catalog' && !this.$route.query.category_id && !this.$route.query.subcategory_id;
            },
            // non-empty categories, alphabetical, with only their non-empty subcategories.
            // A lone subcategory named like its category ("Climbing Shoes" › "Climbing Shoes")
            // adds nothing, so it's not listed.
            prepared_categories() {
                return this.categories
                    .filter(c => c.count > 0)
                    .map(c => {
                        let subs = (c.subcategories || []).filter(s => s.count > 0)
                        if (subs.length === 1 && this.norm(this.name_of(subs[0])) === this.norm(this.name_of(c))) subs = []
                        return { ...c, subs }
                    })
                    .sort((a, b) => this.name_of(a).localeCompare(this.name_of(b), this.ka ? 'ka' : 'en'))
            },
            // the filter searches both languages; a category match keeps all its
            // subcategories, otherwise only the matching subcategories are shown
            visible_categories() {
                const query = this.norm(this.q)
                if (!query) return this.prepared_categories
                const hit = item => this.norm(item.us_name).includes(query) || this.norm(item.ka_name).includes(query)
                return this.prepared_categories
                    .map(c => hit(c) ? c : { ...c, subs: c.subs.filter(hit), sub_hit: true })
                    .filter(c => !c.sub_hit || c.subs.length)
            },
        },
        watch: {
            '$route'() { this.close() },
        },
        mounted() {
            this.get_menu()
            document.addEventListener('keydown', this.on_keydown)
            document.addEventListener('click', this.on_document_click)
        },
        beforeUnmount() {
            document.removeEventListener('keydown', this.on_keydown)
            document.removeEventListener('click', this.on_document_click)
        },
        methods: {
            get_menu() {
                axios
                    .get('/get_product/get_product_category/get_category_menu')
                    .then(response => {
                        this.total = response.data.total || 0
                        this.categories = response.data.categories || []
                    })
                    .catch(() => {})
                    .finally(() => { this.loading = false })
            },
            toggle() { this.open ? this.close() : this.show() },
            show() {
                this.open = true
                // the current category starts unfolded in the phone accordion
                const id = Number(this.$route.query.category_id) || this.category_of_subcategory(Number(this.$route.query.subcategory_id))
                if (id) this.expanded = { ...this.expanded, [id]: true }
            },
            close() {
                this.open = false
                this.q = ''
            },
            on_keydown(e) {
                if (this.open && e.key === 'Escape') this.close()
            },
            on_document_click(e) {
                if (this.open && this.$refs.root && !this.$refs.root.contains(e.target)) this.close()
            },
            // clicking a link closes the panel even when it's the page we're already on
            on_panel_click(e) {
                if (e.target.closest('a')) this.close()
            },
            toggle_category(id) {
                this.expanded = { ...this.expanded, [id]: !this.expanded[id] }
            },
            is_expanded(cat) {
                return !!this.norm(this.q) || !!this.expanded[cat.id]
            },

            name_of(item) { return item ? ((this.ka && item.ka_name) || item.us_name || '') : '' },
            norm(text) { return (text || '').toString().trim().toLowerCase() },
            cover_url(file) { return '/public/images/product_option_img/' + encodeURIComponent(file) },
            escape(text) {
                return text.replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]))
            },
            // escaped name with the search match wrapped in <mark>
            highlight(text) {
                const query = this.norm(this.q)
                const at = query ? text.toLowerCase().indexOf(query) : -1
                if (at < 0) return this.escape(text)
                return this.escape(text.slice(0, at))
                    + '<mark>' + this.escape(text.slice(at, at + query.length)) + '</mark>'
                    + this.escape(text.slice(at + query.length))
            },

            category_of_subcategory(sub_id) {
                if (!sub_id) return null
                const cat = this.categories.find(c => (c.subcategories || []).some(s => s.id === sub_id))
                return cat ? cat.id : null
            },
            category_route(cat) {
                return { name: 'catalog', params: { locale: this.$locale_param() }, query: { category_id: cat.id } }
            },
            subcategory_route(sub) {
                return { name: 'catalog', params: { locale: this.$locale_param() }, query: { subcategory_id: sub.id } }
            },
            is_category_active(cat) {
                if (!this.is_catalog_page) return false
                return Number(this.$route.query.category_id) === cat.id
                    || this.category_of_subcategory(Number(this.$route.query.subcategory_id)) === cat.id
            },
            is_subcategory_active(sub) {
                return this.is_catalog_page && Number(this.$route.query.subcategory_id) === sub.id
            },
        },
    }
</script>

<style lang="scss">
// Not scoped: the panel lives inside the shared header styles (_navbar.scss) and
// everything is namespaced under .cg-mega.

.cg-mega__caret {
    font-size: .62rem;
    opacity: .75;
    transition: transform .25s var(--cg-ease);
}
.cg-mega.is-open .cg-mega__caret { transform: rotate(180deg); }

.cg-mega__panel {
    color: var(--cg-ink);
    text-align: left;
}

.cg-mega__eyebrow {
    margin: 0 0 .6rem;
    font-size: .68rem;
    font-weight: 800;
    letter-spacing: .16em;
    text-transform: uppercase;
    color: var(--cg-muted);
}

// ---- quick links --------------------------------------------------
.cg-mega__aside {
    display: flex;
    flex-direction: column;
    gap: .35rem;
}
.cg-mega__quick {
    display: flex;
    align-items: center;
    gap: .75rem;
    padding: .65rem .75rem;
    border-radius: var(--cg-r);
    border: 1px solid transparent;
    color: var(--cg-ink-2);
    text-decoration: none;
    transition: background-color .2s ease, border-color .2s ease, transform .2s var(--cg-ease);

    &:hover, &:focus-visible {
        background: var(--cg-surface);
        border-color: rgba(var(--cg-accent-rgb), .3);
        color: var(--cg-ink);
        transform: translateX(2px);
    }
    &.active {
        background: var(--cg-surface);
        border-color: var(--cg-accent);
        box-shadow: var(--cg-shadow-sm);
    }
}
.cg-mega__quick-icon {
    display: grid;
    place-items: center;
    flex-shrink: 0;
    width: 40px;
    height: 40px;
    border-radius: 12px;
    background: var(--cg-accent);
    color: #fff;
    font-size: 1rem;
    box-shadow: inset 0 -3px 0 rgba(0, 0, 0, .15);
}
.cg-mega__quick.is-sale .cg-mega__quick-icon { background: var(--cg-hold); }
.cg-mega__quick-text {
    display: flex;
    flex-direction: column;
    min-width: 0;
    flex: 1;
    line-height: 1.2;

    strong { font-size: .95rem; font-weight: 800; }
    small { margin-top: 2px; font-size: .75rem; color: var(--cg-muted); }
}
.cg-mega__pill {
    flex-shrink: 0;
    min-width: 2rem;
    padding: .15rem .55rem;
    border-radius: 2rem;
    background: var(--cg-accent-soft);
    color: var(--cg-accent-dark);
    font-size: .75rem;
    font-weight: 800;
    text-align: center;
}

// ---- head + search ------------------------------------------------
.cg-mega__head {
    display: flex;
    align-items: center;
    gap: 1rem;
    margin-bottom: 1.1rem;
}
.cg-mega__heading { flex: 1; min-width: 0; }
.cg-mega__title {
    margin: 0;
    font-family: var(--cg-font-display);
    font-size: 1.55rem;
    font-weight: 700;
    color: var(--cg-ink);
    line-height: 1.1;
}
.cg-mega__subtitle {
    margin: .2rem 0 0;
    font-size: .85rem;
    color: var(--cg-muted);
}
.cg-mega__search {
    position: relative;
    display: flex;
    align-items: center;
    width: 280px;
    margin: 0;

    > .fa-search {
        position: absolute;
        left: .9rem;
        color: var(--cg-muted);
        font-size: .85rem;
        pointer-events: none;
    }
    input {
        width: 100%;
        height: 42px;
        padding: 0 2.3rem 0 2.3rem;
        border: 1.5px solid var(--cg-line);
        border-radius: 2rem;
        background: var(--cg-surface);
        color: var(--cg-ink);
        font-size: .9rem;
        outline: none;
        transition: border-color .2s ease, box-shadow .2s ease;

        &::-webkit-search-cancel-button { display: none; }
        &:focus {
            border-color: var(--cg-accent);
            box-shadow: 0 0 0 3px rgba(var(--cg-accent-rgb), .18);
        }
    }
}
.cg-mega__search-clear {
    position: absolute;
    right: .4rem;
    display: grid;
    place-items: center;
    width: 30px;
    height: 30px;
    border: 0;
    border-radius: 50%;
    background: transparent;
    color: var(--cg-muted);
    cursor: pointer;

    &:hover { background: var(--cg-chalk-2); color: var(--cg-ink); }
}
.cg-mega__close {
    display: grid;
    place-items: center;
    flex-shrink: 0;
    width: 42px;
    height: 42px;
    border: 0;
    border-radius: 50%;
    background: var(--cg-chalk-2);
    color: var(--cg-ink-2);
    font-size: 1.05rem;
    cursor: pointer;
    transition: background-color .2s ease, transform .25s var(--cg-ease);

    &:hover { background: var(--cg-accent); color: #fff; transform: rotate(90deg); }
}

.cg-mega__empty {
    margin: 2rem 0;
    text-align: center;
    color: var(--cg-muted);
    font-weight: 600;

    .fa { margin-right: .35rem; }
}

// ---- category cards -----------------------------------------------
.cg-mega__grid {
    column-width: 235px;
    column-gap: 1rem;
}
.cg-mega__cat {
    display: inline-block;
    width: 100%;
    margin: 0 0 1rem;
    padding: .85rem;
    break-inside: avoid;
    border: 1px solid var(--cg-line);
    border-radius: var(--cg-r);
    background: var(--cg-surface);
    transition: border-color .2s ease, box-shadow .2s ease;

    &:hover { border-color: rgba(var(--cg-accent-rgb), .35); box-shadow: var(--cg-shadow-sm); }
    &.is-active { border-color: var(--cg-accent); box-shadow: 0 0 0 3px rgba(var(--cg-accent-rgb), .12); }

    mark {
        padding: 0 1px;
        border-radius: 3px;
        background: rgba(var(--cg-accent-rgb), .22);
        color: inherit;
    }
}
.cg-mega__cat-head {
    display: flex;
    align-items: center;
    gap: .5rem;
}
.cg-mega__cat-link {
    display: flex;
    align-items: center;
    gap: .7rem;
    flex: 1;
    min-width: 0;
    color: var(--cg-ink);
    text-decoration: none;

    &:hover strong, &:focus-visible strong { color: var(--cg-accent-dark); }
}
.cg-mega__thumb {
    display: grid;
    place-items: center;
    flex-shrink: 0;
    width: 52px;
    height: 52px;
    overflow: hidden;
    border-radius: 12px;
    background: var(--cg-chalk);
    color: var(--cg-accent);
    font-size: 1.2rem;

    img { width: 100%; height: 100%; object-fit: cover; display: block; transition: transform .35s var(--cg-ease); }
}
.cg-mega__cat-link:hover .cg-mega__thumb img { transform: scale(1.08); }
.cg-mega__cat-text {
    display: flex;
    flex-direction: column;
    min-width: 0;
    line-height: 1.2;

    strong { font-size: 1rem; font-weight: 800; transition: color .2s ease; overflow-wrap: anywhere; }
    small { margin-top: 3px; font-size: .75rem; color: var(--cg-muted); font-weight: 600; }
}
.cg-mega__expand { display: none; }

.cg-mega__subs {
    margin: .7rem 0 0;
    padding: .55rem 0 0;
    list-style: none;
    border-top: 1px dashed var(--cg-line);

    a {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .5rem;
        padding: .38rem .5rem;
        border-radius: var(--cg-r-sm);
        color: var(--cg-ink-2);
        font-size: .88rem;
        font-weight: 600;
        line-height: 1.25;
        text-decoration: none;
        transition: background-color .15s ease, color .15s ease, padding-left .2s var(--cg-ease);

        &:hover, &:focus-visible {
            background: var(--cg-accent-soft);
            color: var(--cg-accent-dark);
            padding-left: .7rem;
        }
        &.active {
            background: var(--cg-accent);
            color: #fff;

            .cg-mega__count { background: rgba(255, 255, 255, .25); color: #fff; }
        }
    }
}
.cg-mega__count {
    flex-shrink: 0;
    min-width: 1.6rem;
    padding: .05rem .4rem;
    border-radius: 2rem;
    background: var(--cg-chalk);
    color: var(--cg-muted);
    font-size: .7rem;
    font-weight: 800;
    text-align: center;
}
.cg-mega__view-all a {
    justify-content: flex-start;
    margin-top: .15rem;
    color: var(--cg-accent-dark);
    font-size: .8rem;
    font-weight: 800;

    .fa { transition: transform .2s var(--cg-ease); }
    &:hover .fa { transform: translateX(3px); }
}

// skeleton while loading
.cg-mega__cat.is-skeleton {
    pointer-events: none;

    .cg-mega__thumb, .cg-mega__sk-line {
        background: linear-gradient(90deg, var(--cg-chalk) 0%, var(--cg-chalk-2) 50%, var(--cg-chalk) 100%);
        background-size: 200% 100%;
        animation: cg-mega-shimmer 1.2s linear infinite;
    }
}
.cg-mega__sk-line {
    display: block;
    height: 11px;
    margin-top: .7rem;
    border-radius: 6px;
}
.cg-mega__cat-head .cg-mega__sk-line { margin-top: 0; }
@keyframes cg-mega-shimmer { to { background-position: -200% 0; } }

// ---- desktop: full-width panel under the header --------------------
@media (min-width: 1200px) {
    // .cg-nav has backdrop-filter, so it is the containing block of these fixed boxes
    .cg-mega__panel {
        position: fixed;
        top: var(--cg-nav-h);
        left: 0;
        right: 0;
        z-index: 2;
        max-height: calc(100dvh - var(--cg-nav-h));
        overflow-y: auto;
        overscroll-behavior: contain;
        background-color: var(--cg-chalk);
        background-image: var(--cg-topo-dark);
        background-size: 360px;
        box-shadow: 0 30px 60px -20px rgba(21, 33, 43, .45);
        cursor: default;
    }
    .cg-mega__backdrop {
        position: fixed;
        top: var(--cg-nav-h);
        left: 0;
        right: 0;
        height: 100dvh;
        z-index: 1;
        background: rgba(21, 33, 43, .45);
        backdrop-filter: blur(2px);
        -webkit-backdrop-filter: blur(2px);
        animation: cg-mega-fade .25s ease;
    }
    .cg-mega__inner {
        display: grid;
        grid-template-columns: 270px minmax(0, 1fr);
        gap: 2rem;
        max-width: 1440px;
        margin: 0 auto;
        padding: 1.75rem 1.5rem 2rem;
    }
    .cg-mega__aside {
        position: sticky;
        top: 0;
        align-self: start;
        padding-right: 1.5rem;
        border-right: 1px solid var(--cg-line);
    }

    .cg-mega-enter-active, .cg-mega-leave-active {
        transition: opacity .22s ease, transform .28s var(--cg-ease);
    }
    .cg-mega-enter-from, .cg-mega-leave-to {
        opacity: 0;
        transform: translateY(-10px);
    }
}
@keyframes cg-mega-fade { from { opacity: 0; } }

// ---- phone / tablet: inside the burger menu, accordion -------------
@media (max-width: 1199.98px) {
    .cg-mega__backdrop, .cg-mega__close, .cg-mega__heading { display: none; }
    .cg-mega__caret { margin-left: auto; }

    .cg-mega__panel {
        margin: .25rem 0 .5rem;
        padding: .75rem;
        border-radius: .9rem;
        background: rgba(255, 255, 255, .05);
        color: #fff;
    }
    .cg-mega__eyebrow { color: rgba(255, 255, 255, .5); }

    .cg-mega__aside {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .4rem;
        margin-bottom: 1rem;

        .cg-mega__eyebrow { grid-column: 1 / -1; margin-bottom: .1rem; }
    }
    .cg-mega__quick {
        gap: .55rem;
        padding: .55rem;
        background: rgba(255, 255, 255, .06);
        color: #fff;

        &:hover, &:focus-visible, &.active {
            background: rgba(255, 255, 255, .12);
            border-color: rgba(255, 255, 255, .18);
            color: #fff;
            transform: none;
        }
        &.active { border-color: var(--cg-accent); }
    }
    .cg-mega__quick-icon { width: 34px; height: 34px; border-radius: 10px; font-size: .9rem; }
    .cg-mega__quick-text {
        strong { font-size: .86rem; }
        small { display: none; }
    }
    .cg-mega__pill { background: rgba(255, 255, 255, .14); color: #fff; }

    .cg-mega__head { margin-bottom: .6rem; }
    .cg-mega__search {
        width: 100%;

        input {
            background: rgba(255, 255, 255, .08);
            border-color: rgba(255, 255, 255, .14);
            color: #fff;

            &::placeholder { color: rgba(255, 255, 255, .5); }
        }
        > .fa-search { color: rgba(255, 255, 255, .55); }
    }
    .cg-mega__search-clear { color: rgba(255, 255, 255, .7); &:hover { background: rgba(255, 255, 255, .1); color: #fff; } }
    .cg-mega__empty { color: rgba(255, 255, 255, .6); margin: 1rem 0; }

    .cg-mega__grid { column-width: auto; columns: 1; }
    .cg-mega__cat {
        display: block;
        margin: 0;
        padding: .5rem .25rem;
        border: 0;
        border-bottom: 1px solid rgba(255, 255, 255, .08);
        border-radius: 0;
        background: transparent;

        &:last-child { border-bottom: 0; }
        &:hover, &.is-active { box-shadow: none; }
        &.is-active .cg-mega__cat-text strong { color: #fff; }
        &.is-active .cg-mega__thumb { box-shadow: 0 0 0 2px var(--cg-accent); }
        mark { color: #fff; background: rgba(var(--cg-accent-rgb), .55); }
    }
    .cg-mega__cat-link {
        color: rgba(255, 255, 255, .92);
        &:hover strong { color: #fff; }
    }
    .cg-mega__thumb { width: 40px; height: 40px; border-radius: 10px; background: rgba(255, 255, 255, .08); }
    .cg-mega__cat-text {
        strong { font-size: .95rem; }
        small { color: rgba(255, 255, 255, .5); }
    }
    .cg-mega__expand {
        display: grid;
        place-items: center;
        flex-shrink: 0;
        width: 40px;
        height: 40px;
        border: 0;
        border-radius: 50%;
        background: rgba(255, 255, 255, .06);
        color: #fff;
        cursor: pointer;

        .fa { font-size: .75rem; transition: transform .25s var(--cg-ease); }
    }
    .cg-mega__cat.is-expanded .cg-mega__expand .fa { transform: rotate(180deg); }

    .cg-mega__subs {
        display: none;
        margin: .45rem 0 .2rem 3.1rem;
        padding: 0;
        border-top: 0;

        a {
            padding: .55rem .6rem;
            color: rgba(255, 255, 255, .78);
            font-size: .92rem;

            &:hover, &:focus-visible { background: rgba(255, 255, 255, .08); color: #fff; padding-left: .6rem; }
        }
    }
    .cg-mega__cat.is-expanded .cg-mega__subs { display: block; }
    .cg-mega__count { background: rgba(255, 255, 255, .1); color: rgba(255, 255, 255, .75); }
    .cg-mega__view-all a { color: #fff; }

    .cg-mega__cat.is-skeleton {
        .cg-mega__thumb, .cg-mega__sk-line {
            background: linear-gradient(90deg, rgba(255,255,255,.06) 0%, rgba(255,255,255,.14) 50%, rgba(255,255,255,.06) 100%);
            background-size: 200% 100%;
        }
    }
}

@media (prefers-reduced-motion: reduce) {
    .cg-mega__panel, .cg-mega__backdrop, .cg-mega__cat.is-skeleton * { animation: none !important; transition: none !important; }
}
</style>
