<template>
    <!-- "Recently viewed" strip: the guidebook pages this browser opened last
         (services/guide/recentlyViewed.js). Optional `category` limits it to
         one list (outdoor, ice, indoor, mount_route). -->
    <section v-if="items.length" class="cg-recent d-print-none" :aria-label="$t('guide.recently_viewed.title')">
        <div class="cg-recent__head">
            <h2 class="cg-recent__title"><i class="fa fa-history" aria-hidden="true"></i> {{ $t('guide.recently_viewed.title') }}</h2>
            <button type="button" class="btn btn-link btn-sm p-0" @click="clear">{{ $t('guide.recently_viewed.clear') }}</button>
        </div>
        <ul class="cg-recent__list">
            <li v-for="item in items" :key="key(item)">
                <router-link :to="link(item)" class="cg-recent__card">
                    <span class="cg-recent__img">
                        <img v-if="item.image && !broken[key(item)]" :src="img(item)" :alt="item.title" loading="lazy" decoding="async" width="58" height="58" @error="mark_broken(item)">
                        <i v-else :class="'fa ' + icon(item)" aria-hidden="true"></i>
                    </span>
                    <span class="cg-recent__text">
                        <strong>{{ item.title }}</strong>
                        <small>{{ $t('guide.recently_viewed.categories.' + item.category) }}<template v-if="item.at"> · {{ $timeAgo(new Date(item.at).toISOString()) }}</template></small>
                    </span>
                </router-link>
            </li>
        </ul>
    </section>
</template>

<script>
    import { read_viewed, forget_viewed, update_viewed, drop_viewed, CATEGORY_PATHS, MAX } from '../../../services/guide/recentlyViewed.js'

    const ICONS = { outdoor: 'fa-picture-o', ice: 'fa-snowflake-o', indoor: 'fa-building-o', mount_route: 'fa-flag' };

    export default {
        name: 'RecentlyViewed',
        props: {
            category: { type: String, default: null },
            limit: { type: Number, default: MAX },
        },
        data() {
            return { all: read_viewed(), broken: {} };
        },
        computed: {
            items() {
                return this.all
                    .filter(i => i && CATEGORY_PATHS[i.category] && i.url_title && i.title && (!this.category || i.category === this.category))
                    .slice(0, this.limit);
            },
        },
        mounted() {
            this.fill_missing_images();
        },
        methods: {
            key(item) { return item.category + '/' + item.url_title; },
            link(item) {
                const loc = this.$route && this.$route.params.locale;
                const prefix = loc ? '/' + loc : '';
                return prefix + CATEGORY_PATHS[item.category][0] + item.url_title;
            },
            img(item) { return CATEGORY_PATHS[item.category][1] + encodeURIComponent(item.image); },
            icon(item) { return ICONS[item.category] || 'fa-picture-o'; },
            mark_broken(item) { this.broken = { ...this.broken, [this.key(item)]: true }; },
            // entries saved before the image fix have image: null — look each up once
            // (image_checked stops re-asking for articles that really have no photo);
            // a 404 means the article is gone, so it leaves the list
            fill_missing_images() {
                const lang = localStorage.getItem('lang') || 'en';
                this.items
                    .filter(i => !i.image && !i.image_checked)
                    .forEach(item => {
                        axios
                            .get('/get_article/get_locale_article_on_page/' + item.category + '/' + lang + '/' + encodeURIComponent(item.url_title))
                            .then(response => {
                                const g = response.data && response.data.global_data;
                                this.all = update_viewed(item.category, item.url_title, { image: (g && g.image) || null, image_checked: true });
                            })
                            .catch(error => {
                                if (error.response && error.response.status === 404) {
                                    this.all = drop_viewed(item.category, item.url_title);
                                }
                            });
                    });
            },
            clear() { forget_viewed(); this.all = []; },
        },
    };
</script>

<style scoped>
    .cg-recent { margin: 0 0 1.5rem; }
    .cg-recent__head { display: flex; align-items: baseline; justify-content: space-between; gap: 1rem; margin-bottom: .5rem; }
    .cg-recent__title { margin: 0 !important; font-size: 1.15rem !important; color: var(--cg-ink); }
    .cg-recent__title .fa { color: var(--cg-accent); }
    .cg-recent__list {
        display: flex;
        gap: .75rem;
        margin: 0;
        padding: .15rem .15rem .6rem;
        list-style: none;
        overflow-x: auto;
        scroll-snap-type: x proximity;
        scrollbar-width: thin;
    }
    .cg-recent__list li { flex: 0 0 15.5rem; scroll-snap-align: start; }
    .cg-recent__card {
        display: flex;
        align-items: center;
        gap: .7rem;
        height: 100%;
        padding: .5rem;
        border: 1px solid var(--cg-line);
        border-radius: var(--cg-r);
        background: #fff;
        color: var(--cg-ink);
        text-decoration: none;
        transition: border-color .15s, transform .15s;
    }
    .cg-recent__card:hover { border-color: var(--cg-accent); transform: translateY(-2px); }
    .cg-recent__card:focus-visible { outline: 3px solid rgba(var(--cg-accent-rgb), .45); outline-offset: 2px; }
    .cg-recent__img {
        flex: 0 0 3.6rem;
        height: 3.6rem;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: calc(var(--cg-r) - 2px);
        overflow: hidden;
        background: var(--cg-chalk-2);
        color: var(--cg-muted);
        font-size: 1.25rem;
    }
    .cg-recent__img img { width: 100%; height: 100%; object-fit: cover; }
    .cg-recent__text { display: flex; flex-direction: column; min-width: 0; line-height: 1.25; }
    .cg-recent__text strong { overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; font-size: .92rem; }
    .cg-recent__text small { margin-top: .2rem; color: var(--cg-muted); font-weight: 600; font-size: .75rem; }
    @media (prefers-reduced-motion: reduce) { .cg-recent__card { transition: none; } .cg-recent__card:hover { transform: none; } }
</style>
