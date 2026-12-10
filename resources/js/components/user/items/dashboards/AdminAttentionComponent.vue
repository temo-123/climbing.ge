<template>
    <!-- User panel home, admins only: what needs attention now + 30-day
         activity (get_dashboard/get_admin_overview). Each block appears only
         with the permission for its numbers; tiles with work waiting are
         highlighted. A tile links to its page only when this user may open
         it (otherwise it's just the number). -->
    <section v-if="items.length" class="aa">
        <div class="aa__head">
            <h2 class="cg-section-title cg-section-title--left cg-dashboard__title mb-0">{{ title || $t('admin.overview.title') }}</h2>
            <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="loading" @click="load" :title="$t('common.refresh')">
                <i class="fa fa-refresh" :class="{ 'fa-spin': loading }" aria-hidden="true"></i>
            </button>
        </div>

        <!-- one card per category; cards with work waiting first -->
        <div class="aa__groups" :class="{ 'is-single': groups.length === 1 }">
            <section v-for="g in groups" :key="g.block" class="aa-group" :class="{ 'is-hot': g.hot }">
                <header class="aa-group__head">
                    <span class="aa-group__icon"><i class="fa" :class="g.icon" aria-hidden="true"></i></span>
                    <h3>{{ $t('admin.overview.groups.' + g.block) }}</h3>
                    <span v-if="g.hot" class="aa-group__badge">{{ $t('admin.overview.to_handle', { n: g.hot }) }}</span>
                    <span v-else class="aa-group__ok"><i class="fa fa-check" aria-hidden="true"></i> {{ $t('admin.overview.all_clear') }}</span>
                </header>
                <div class="aa__tiles">
                    <component
                        :is="t.link ? 'router-link' : (t.self ? 'button' : 'div')"
                        v-for="t in g.items" :key="t.key"
                        :to="t.link ? t.to : undefined"
                        :type="t.self ? 'button' : undefined"
                        class="aa-tile" :class="{ 'is-hot': t.hot, 'is-static': !t.link && !t.self }"
                        @click="t.self && $emit('tile', t.key)"
                    >
                        <span class="aa-tile__icon"><i class="fa" :class="t.icon" aria-hidden="true"></i></span>
                        <span class="aa-tile__text">
                            <strong>{{ t.value }}</strong>
                            <span>{{ $t('admin.overview.items.' + t.key) }}</span>
                        </span>
                        <i v-if="t.link || t.self" class="fa fa-angle-right aa-tile__go" aria-hidden="true"></i>
                    </component>
                </div>
            </section>
        </div>

        <div v-if="sparks.length" class="aa__sparks">
            <div v-for="s in sparks" :key="s.key" class="aa-spark">
                <div class="aa-spark__head">
                    <span>{{ $t('admin.overview.series.' + s.key) }}</span>
                    <strong>{{ s.total }}</strong>
                </div>
                <svg viewBox="0 0 120 32" preserveAspectRatio="none" role="img" :aria-label="$t('admin.overview.series.' + s.key) + ': ' + s.total">
                    <polyline :points="s.area" class="aa-spark__area" />
                    <polyline :points="s.line" class="aa-spark__line" />
                </svg>
                <small>{{ $t('admin.overview.last_30') }}</small>
            </div>
        </div>
    </section>
</template>

<script>
    import { can_open_route } from '../../../../services/ability/canOpen.js'
    import { attention_defs } from '../../../../services/adminAttention.js'

    export default {
        name: 'AdminAttention',
        props: {
            // limit to some blocks (e.g. ['shop'] on the shop dashboard); empty = all allowed
            blocks: { type: Array, default: () => [] },
            title: { type: String, default: '' },
            // the page handles clicks on tiles that point at itself (@tile="key"), e.g. switch a tab;
            // without it such tiles just show the number
            self_click: { type: Boolean, default: false },
        },
        // loaded: the overview data, for pages that show a number from it elsewhere (e.g. a tab badge)
        emits: ['tile', 'loaded'],
        data() {
            return { data: null, loading: false };
        },
        computed: {
            // tile definitions: services/adminAttention.js (shared with the left-menu badges)
            items() {
                if (!this.data) return [];
                const b = this.data.blocks || {};
                const defs = attention_defs(this.data);
                return defs
                    .filter(([block]) => !this.blocks.length || this.blocks.includes(block))
                    .filter(([block, key]) => b[block] && b[block][key] !== undefined)
                    .map(([block, key, icon, routes, urgent]) => {
                        const to = routes.find(r => can_open_route(this.$router, this.$ability, r)) || null;
                        // a tile that links to the page it is shown on doesn't reload it
                        const here = !!to && to.name === this.$route.name;
                        return {
                        block, key, icon, to,
                        link: !!to && !here,
                        self: here && this.self_click,
                        value: this.format(block, key, b),
                        // only work this user can open counts as "to handle"
                        hot: urgent && b[block][key] > 0 && !!to,
                        };
                    })
                    // work waiting first
                    .sort((x, y) => (y.hot ? 1 : 0) - (x.hot ? 1 : 0));
            },
            // tiles by category: [block, icon], order = default order when nothing is waiting
            groups() {
                const meta = [
                    ['moderation', 'fa-shield'],
                    ['shop', 'fa-shopping-bag'],
                    ['tours', 'fa-compass'],
                    ['rentals', 'fa-suitcase'],
                    ['training', 'fa-heartbeat'],
                    ['guide', 'fa-book'],
                    ['users', 'fa-users'],
                ];
                return meta
                    .map(([block, icon], order) => {
                        const items = this.items.filter(t => t.block === block);
                        return { block, icon, order, items, hot: items.filter(t => t.hot).reduce((n, t) => n + Number(t.value || 0), 0) };
                    })
                    .filter(g => g.items.length)
                    .sort((a, b) => ((b.hot > 0) - (a.hot > 0)) || a.order - b.order);
            },
            sparks() {
                if (!this.data) return [];
                // series key → block it belongs to
                const owner = { users: 'users', ascents: 'guide', comments: 'moderation', orders: 'shop', reservations: 'tours', training_payments: 'training', rentals: 'rentals' };
                return Object.entries(this.data.series || {}).filter(([key]) => !this.blocks.length || this.blocks.includes(owner[key])).map(([key, values]) => {
                    const max = Math.max(1, ...values);
                    const pts = values.map((v, i) => [(i * 120 / (values.length - 1)).toFixed(1), (30 - v * 28 / max).toFixed(1)]);
                    const line = pts.map(p => p.join(',')).join(' ');
                    return { key, total: values.reduce((s, v) => s + v, 0), line, area: '0,32 ' + line + ' 120,32' };
                });
            },
        },
        mounted() { this.load(); },
        methods: {
            format(block, key, b) {
                const v = b[block][key];
                if (key.includes('revenue')) return (Number(v) || 0).toFixed(2) + ' ₾';
                // pieces of gear out of all pieces in the rental warehouses
                if (key === 'rental_pieces_out' && b[block].rental_pieces_total !== undefined) return v + ' / ' + b[block].rental_pieces_total;
                return v;
            },
            load() {
                this.loading = true;
                // only the cards this instance shows (the admin home asks for all)
                const params = this.blocks.length ? { blocks: this.blocks.join(',') } : {};
                axios.get('/get_dashboard/get_admin_overview', { params })
                    .then(r => { this.data = r.data; this.$emit('loaded', r.data); })
                    .catch(() => {})
                    .finally(() => { this.loading = false; });
            },
        },
    };
</script>

<style scoped>
    .aa { margin-bottom: 1.5rem; }
    .aa__head { display: flex; align-items: center; justify-content: space-between; gap: .75rem; margin-bottom: .75rem; }
    .aa__groups { display: grid; grid-template-columns: repeat(auto-fill, minmax(22rem, 1fr)); gap: .9rem; }
    .aa__groups.is-single { grid-template-columns: 1fr; }
    .aa-group { padding: .85rem .9rem .9rem; background: var(--cg-chalk); border: 1px solid var(--cg-line); border-radius: var(--cg-r-lg); }
    .aa-group.is-hot { border-color: #f1b48f; background: #fffaf6; }
    .aa-group__head { display: flex; align-items: center; gap: .55rem; margin-bottom: .65rem; }
    .aa-group__head h3 { margin: 0; font-size: .82rem; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: var(--cg-ink-2); }
    .aa-group__icon { display: grid; place-items: center; width: 1.8rem; height: 1.8rem; border-radius: 50%; background: var(--cg-ink-2); color: #fff; font-size: .85rem; }
    .aa-group.is-hot .aa-group__icon { background: #e0632a; }
    .aa-group__badge { margin-left: auto; padding: .1rem .6rem; border-radius: 999px; background: #e0632a; color: #fff; font-size: .75rem; font-weight: 800; white-space: nowrap; }
    .aa-group__ok { margin-left: auto; font-size: .75rem; font-weight: 700; color: #2fa36b; white-space: nowrap; }
    .aa__tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(10.5rem, 1fr)); gap: .5rem; }
    @media (max-width: 575.98px) { .aa__groups { grid-template-columns: 1fr; } }
    .aa-tile { display: flex; align-items: center; gap: .7rem; padding: .7rem .8rem; background: #fff; border: 1px solid var(--cg-line); border-radius: var(--cg-r); color: var(--cg-ink-2); text-decoration: none; transition: border-color .15s; }
    .aa-tile:hover { border-color: var(--cg-accent); color: var(--cg-ink-2); }
    .aa-tile.is-static:hover { border-color: var(--cg-line); }
    button.aa-tile { width: 100%; text-align: left; cursor: pointer; font: inherit; }
    .aa-tile__icon { flex: 0 0 2.4rem; height: 2.4rem; display: flex; align-items: center; justify-content: center; border-radius: 50%; background: var(--cg-accent-soft); color: var(--cg-accent-dark); }
    .aa-tile__text { display: flex; flex-direction: column; min-width: 0; line-height: 1.2; }
    .aa-tile__text strong { font-family: var(--cg-font-display); font-size: 1.5rem; color: var(--cg-ink); }
    .aa-tile__text span { font-size: .82rem; font-weight: 700; }
    .aa-tile__go { margin-left: auto; color: var(--cg-muted); }
    .aa-tile.is-hot { border-color: #e0632a; background: #fff6f0; }
    .aa-tile.is-hot .aa-tile__icon { background: #e0632a; color: #fff; }
    .aa__sparks { display: grid; grid-template-columns: repeat(auto-fill, minmax(12rem, 1fr)); gap: .6rem; margin-top: .75rem; }
    .aa-spark { padding: .7rem .85rem; background: #fff; border: 1px solid var(--cg-line); border-radius: var(--cg-r); }
    .aa-spark__head { display: flex; justify-content: space-between; align-items: baseline; font-weight: 700; font-size: .85rem; }
    .aa-spark__head strong { font-family: var(--cg-font-display); font-size: 1.3rem; color: var(--cg-ink); }
    .aa-spark svg { display: block; width: 100%; height: 2.2rem; margin: .25rem 0; }
    .aa-spark__line { fill: none; stroke: var(--cg-accent); stroke-width: 1.6; stroke-linejoin: round; vector-effect: non-scaling-stroke; }
    .aa-spark__area { fill: rgba(var(--cg-accent-rgb), .12); stroke: none; }
    .aa-spark small { color: var(--cg-muted); font-weight: 600; }
</style>
