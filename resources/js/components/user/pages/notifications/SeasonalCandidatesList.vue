<template>
    <!-- What a seasonal campaign can pick from, with photos. docs/FUNCTIONS_DOCS/user/seasonal_campaigns.md -->
    <div class="scc">
        <div v-if="loading" class="scc__muted"><i class="fa fa-spinner fa-spin" aria-hidden="true"></i> {{ $t('admin.seasonal.candidates_loading') }}</div>
        <div v-else-if="error" class="alert alert-warning mb-0">{{ $t('admin.seasonal.load_error') }}</div>
        <div v-else-if="!items.length" class="scc__empty">
            <i class="fa fa-inbox" aria-hidden="true"></i>
            {{ $t('admin.seasonal.candidates_empty') }}
        </div>

        <template v-else>
            <div class="scc__bar">
                <span class="scc__count">{{ $t('admin.seasonal.items_available', { n: items.length }) }}</span>
                <div class="scc__search" v-if="items.length > 8">
                    <i class="fa fa-search" aria-hidden="true"></i>
                    <input type="search" class="form-control form-control-sm" v-model="search" :placeholder="$t('admin.seasonal.candidates_search')">
                </div>
            </div>

            <div class="scc__grid" :class="{ 'scc__grid--compact': compact }">
                <a v-for="item in visible" :key="item.type + item.id" :href="item.url" target="_blank" rel="noopener" class="scc__card">
                    <div class="scc__img cg-wm">
                        <img v-if="item.image && !broken[item.type + item.id]" :src="item.image" alt="" loading="lazy" @error="mark_broken(item)">
                        <div v-else class="scc__img-empty"><i class="fa" :class="item.type === 'sector' ? 'fa-th-large' : 'fa-picture-o'" aria-hidden="true"></i></div>
                        <span v-if="item.sent" class="scc__sent" :title="$t('admin.seasonal.candidate_sent_title')">
                            <i class="fa fa-paper-plane" aria-hidden="true"></i> {{ item.sent }}
                        </span>
                    </div>
                    <div class="scc__body">
                        <div class="scc__title">{{ item.title }}</div>
                        <div v-if="!compact && item.text" class="scc__text">{{ item.text }}</div>
                        <div class="scc__meta">
                            <span v-if="item.type === 'sector'"><i class="fa fa-road" aria-hidden="true"></i> {{ $t('admin.seasonal.candidate_routes', { n: item.routes }) }}</span>
                            <span v-else><i class="fa fa-heart-o" aria-hidden="true"></i> {{ $t('admin.seasonal.candidate_popularity', { n: item.popularity }) }}</span>
                        </div>
                    </div>
                </a>
            </div>

            <div v-if="!visible.length" class="scc__empty">{{ $t('admin.seasonal.candidates_nothing_found') }}</div>
            <div v-if="filtered.length > limit" class="text-center mt-2">
                <button type="button" class="btn btn-link btn-sm" @click="limit += page">{{ $t('admin.seasonal.candidates_more', { n: filtered.length - limit }) }}</button>
            </div>
        </template>
    </div>
</template>

<script>
    export default {
        props: {
            // either a saved campaign id …
            campaignId: { type: Number, default: null },
            // … or unsaved form settings
            settings: { type: Object, default: null },
            compact: { type: Boolean, default: false },
        },
        data() {
            const page = this.compact ? 8 : 24
            return {
                items: [],
                loading: false,
                error: false,
                search: '',
                broken: {},
                page,
                limit: page,
                seq: 0,
            }
        },
        computed: {
            query() {
                if (this.campaignId) return { id: this.campaignId }
                if (!this.settings) return null
                return {
                    content_type: this.settings.content_type,
                    category: this.settings.category,
                    sun_filter: this.settings.content_type === 'sector' ? this.settings.sun_filter : 'any',
                }
            },
            query_key() {
                return JSON.stringify(this.query)
            },
            filtered() {
                const q = this.search.trim().toLowerCase()
                return q ? this.items.filter(i => (i.title + ' ' + (i.text || '')).toLowerCase().includes(q)) : this.items
            },
            visible() {
                return this.filtered.slice(0, this.limit)
            },
        },
        watch: {
            query_key: { immediate: true, handler() { this.load() } },
            search() { this.limit = this.page },
        },
        methods: {
            load() {
                if (!this.query) return
                const seq = ++this.seq
                this.loading = true
                this.error = false
                axios.get('set_seasonal_campaign/candidates', { params: this.query })
                    .then(res => {
                        if (seq !== this.seq) return
                        this.items = res.data.items || []
                        this.limit = this.page
                        this.$emit('loaded', this.items.length)
                    })
                    .catch(() => { if (seq === this.seq) this.error = true })
                    .finally(() => { if (seq === this.seq) this.loading = false })
            },
            mark_broken(item) {
                this.broken = { ...this.broken, [item.type + item.id]: true }
            },
        },
        emits: ['loaded'],
    }
</script>

<style scoped>
.scc__muted { font-size: .9rem; color: var(--cg-muted); }
.scc__empty {
    padding: 1rem;
    text-align: center;
    font-size: .9rem;
    color: var(--cg-muted);
    background: var(--cg-chalk);
    border-radius: var(--cg-r-sm);
}
.scc__bar {
    display: flex;
    flex-wrap: wrap;
    gap: .5rem;
    align-items: center;
    justify-content: space-between;
    margin-bottom: .75rem;
}
.scc__count { font-size: .85rem; font-weight: 600; color: var(--cg-ink-2); }
.scc__search { position: relative; flex: 0 1 240px; }
.scc__search .fa {
    position: absolute;
    top: 50%;
    left: .65rem;
    transform: translateY(-50%);
    font-size: .8rem;
    color: var(--cg-muted);
}
.scc__search .form-control { padding-left: 1.9rem; }

.scc__grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: .75rem;
}
.scc__grid--compact { grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: .5rem; }

.scc__card {
    display: flex;
    flex-direction: column;
    overflow: hidden;
    color: inherit;
    text-decoration: none;
    background: var(--cg-surface);
    border: 1px solid var(--cg-line);
    border-radius: var(--cg-r-sm);
    transition: box-shadow .15s var(--cg-ease), transform .15s var(--cg-ease), border-color .15s var(--cg-ease);
}
.scc__card:hover {
    border-color: rgba(var(--cg-accent-rgb), .45);
    box-shadow: var(--cg-shadow-sm);
    transform: translateY(-1px);
}
.scc__img {
    position: relative;
    aspect-ratio: 16 / 10;
    background: var(--cg-chalk);
}
.scc__img img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}
.scc__img-empty {
    display: flex;
    align-items: center;
    justify-content: center;
    height: 100%;
    font-size: 1.6rem;
    color: var(--cg-line);
}
.scc__sent {
    position: absolute;
    top: .4rem;
    right: .4rem;
    padding: .1rem .45rem;
    font-size: .72rem;
    font-weight: 600;
    color: #fff;
    background: rgba(21, 33, 43, .7);
    border-radius: 999px;
}
.scc__body { display: flex; flex-direction: column; gap: .2rem; padding: .55rem .7rem .65rem; flex: 1; }
.scc__title {
    font-weight: 600;
    font-size: .88rem;
    line-height: 1.3;
    color: var(--cg-ink);
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
.scc__text {
    font-size: .78rem;
    line-height: 1.35;
    color: var(--cg-muted);
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
.scc__meta { margin-top: auto; padding-top: .2rem; font-size: .75rem; color: var(--cg-muted); }
.scc__grid--compact .scc__title { font-size: .8rem; }
</style>
