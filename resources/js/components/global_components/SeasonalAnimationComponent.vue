<template>
    <!-- Holiday animation host (services/fun/seasonal.js). Rendered next to the
         root component by app.js. The scene itself is a lazy chunk, only
         downloaded when a holiday (or testing mode) needs it. -->
    <!-- lasting part (garland): every page load, all season -->
    <seasonal-decor v-if="decor" :key="'d' + decor" :season="decor" />
    <!-- one-off part (snow etc.): once per session, then thins out and unmounts -->
    <seasonal-scene v-if="playing" :key="key" :season="playing" @done="on_done" />

    <div v-if="seasonal.test" class="cg-season-test" role="region" :aria-label="$t('global.seasonal.test_title')">
        <span class="cg-season-test__title">
            <i class="fa fa-flask" aria-hidden="true"></i> {{ $t('global.seasonal.test_title') }}
        </span>
        <select class="form-select form-select-sm" :value="select_value" @change="pick($event.target.value)" :aria-label="$t('global.seasonal.test_title')">
            <option v-for="s in seasons" :key="s" :value="s">{{ $t('global.seasonal.' + s) }}</option>
            <option v-if="is_date" :value="seasonal.test">{{ seasonal.test }}</option>
        </select>
        <span v-if="is_date" class="cg-season-test__date">
            → {{ forced ? $t('global.seasonal.' + forced) : $t('global.seasonal.none') }}
        </span>
        <button type="button" class="btn btn-sm btn-outline-light" @click="replay" :title="$t('global.seasonal.replay')">
            <i class="fa fa-repeat" aria-hidden="true"></i>
        </button>
        <button type="button" class="btn btn-sm btn-outline-light" @click="exit" :title="$t('global.seasonal.exit')">
            <i class="fa fa-times" aria-hidden="true"></i>
        </button>
    </div>
</template>

<script>
    import { defineAsyncComponent } from 'vue';
    import { seasonal, SEASONS, season_to_play, decor_season, test_season, mark_seen, set_season_test, replay_season } from '../../services/fun/seasonal.js';
    import { when_idle } from '../../services/idle.js';

    export default {
        name: 'SeasonalAnimation',
        components: {
            'seasonal-scene': defineAsyncComponent(() => import(/* webpackChunkName: "seasonal-scene" */ './SeasonalSceneComponent.vue')),
            // same chunk name → both land in one lazy file
            'seasonal-decor': defineAsyncComponent(() => import(/* webpackChunkName: "seasonal-scene" */ './SeasonalDecorComponent.vue')),
        },
        data() {
            return { seasonal, seasons: SEASONS, playing: null, key: 0, ready: false };
        },
        computed: {
            is_date() { return !!this.seasonal.test && !SEASONS.includes(this.seasonal.test); },
            forced() { return test_season(); },
            // seasons that have a lasting decoration (only New Year for now)
            decor() {
                if (!this.ready) return null;
                const s = decor_season();
                return s === 'new_year' ? s : null;
            },
            select_value() { return this.seasonal.test; },
        },
        watch: {
            'seasonal.run'() { if (this.ready) this.start(); },
        },
        mounted() {
            // after the first paint and the first route's data
            when_idle(() => { this.ready = true; this.start(); });
        },
        methods: {
            start() {
                const s = season_to_play();
                this.playing = null;
                if (!s) return;
                // opened in a background tab: wait until it's actually seen
                if (document.hidden) {
                    document.addEventListener('visibilitychange', () => this.start(), { once: true });
                    return;
                }
                this.$nextTick(() => {
                    this.key++;
                    this.playing = s;
                    mark_seen(s);
                });
            },
            on_done() { this.playing = null; },
            pick(v) { set_season_test(v); },
            replay() { replay_season(); },
            exit() { set_season_test(null); this.playing = null; },
        },
    };
</script>

<style scoped>
    .cg-season-test {
        position: fixed;
        left: 12px;
        bottom: 12px;
        z-index: 1085;
        display: flex;
        align-items: center;
        gap: 6px;
        max-width: calc(100vw - 24px);
        flex-wrap: wrap;
        padding: 6px 8px;
        border-radius: 10px;
        background: rgba(20, 24, 31, .88);
        color: #fff;
        font-size: 12px;
        box-shadow: 0 4px 16px rgba(0, 0, 0, .25);
    }
    .cg-season-test__title { font-weight: 600; white-space: nowrap; }
    .cg-season-test__date { opacity: .8; white-space: nowrap; }
    .cg-season-test .form-select { width: auto; font-size: 12px; padding-top: 2px; padding-bottom: 2px; }
    .cg-season-test .btn { padding: 1px 7px; font-size: 12px; }
</style>
