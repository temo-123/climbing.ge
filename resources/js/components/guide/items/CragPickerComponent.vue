<template>
    <!-- "Crag for today": pick a day (today + 4, or "best in 5 days"), grade
         band, sun or shade and family friendliness, get the three best outdoor
         areas for that day's forecast with the reasons and a 5-day row. Data: get_outdoor/get_area_profiles
         (per-area summary) + get_outdoor/get_area_forecast (rain-first weather
         score + hourly rain strip, CragForecastService) + get_article/get_locale_articles/outdoor
         (names, links, photos). docs/FUNCTIONS_DOCS/guide/crag_forecast.md -->
    <section class="cg-picker d-print-none" :aria-label="$t('guide.crag_picker.title')">
        <button type="button" class="cg-picker__toggle" @click="toggle" :aria-expanded="open">
            <span class="cg-picker__icon"><i class="fa fa-magic" aria-hidden="true"></i></span>
            <span class="cg-picker__head">
                <strong>{{ $t('guide.crag_picker.title') }}</strong>
                <small>{{ $t('guide.crag_picker.lead') }}</small>
            </span>
            <i class="fa ms-auto" :class="open ? 'fa-chevron-up' : 'fa-chevron-down'" aria-hidden="true"></i>
        </button>

        <div v-if="open" class="cg-picker__body">
            <div v-if="forecast_days.length" class="cg-picker__row">
                <span class="cg-picker__label">{{ $t('guide.crag_picker.day') }}</span>
                <div class="cg-picker__chips">
                    <button v-for="(d, i) in forecast_days" :key="d" type="button" class="cg-chip" :class="{ 'is-active': day === i }" :aria-pressed="day === i" @click="day = i">{{ day_label(d, i) }}</button>
                    <button type="button" class="cg-chip" :class="{ 'is-active': day === 'best' }" :aria-pressed="day === 'best'" @click="day = 'best'">
                        <i class="fa fa-star" aria-hidden="true"></i> {{ $t('guide.crag_picker.best') }}
                    </button>
                </div>
            </div>
            <div class="cg-picker__row">
                <span class="cg-picker__label">{{ $t('guide.crag_picker.grade') }}</span>
                <div class="cg-picker__chips">
                    <button v-for="b in bands" :key="b.key" type="button" class="cg-chip" :class="{ 'is-active': grade === b.key }" :aria-pressed="grade === b.key" @click="grade = b.key">{{ b.label }}</button>
                </div>
            </div>
            <div class="cg-picker__row">
                <span class="cg-picker__label">{{ $t('guide.crag_picker.sun') }}</span>
                <div class="cg-picker__chips">
                    <button v-for="o in sun_options" :key="o" type="button" class="cg-chip" :class="{ 'is-active': sun === o }" :aria-pressed="sun === o" @click="sun = o">
                        <i class="fa" :class="sun_icon(o)" aria-hidden="true"></i> {{ $t('guide.crag_picker.sun_' + o) }}
                    </button>
                </div>
            </div>
            <label class="cg-picker__family">
                <input type="checkbox" class="form-check-input" v-model="family" /> {{ $t('guide.crag_picker.family') }}
            </label>
            <p v-if="loaded && !forecast_on" class="cg-picker__hint"><i class="fa fa-info-circle" aria-hidden="true"></i> {{ $t('guide.crag_picker.forecast_off') }}</p>
            <p v-if="loaded && !forecast_on && season_hint" class="cg-picker__hint"><i class="fa fa-lightbulb-o" aria-hidden="true"></i> {{ season_hint }}</p>
            <p v-if="forecast_on && day !== 'best' && day >= 3" class="cg-picker__hint"><i class="fa fa-info-circle" aria-hidden="true"></i> {{ $t('guide.crag_picker.conf_low') }}</p>
            <p v-if="all_poor" class="cg-picker__hint is-warn"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> {{ $t('guide.crag_picker.all_poor') }}</p>

            <div v-if="loading" class="cg-picker__results">
                <div v-for="n in 3" :key="n" class="cg-picker__card is-skeleton"></div>
            </div>
            <p v-else-if="!results.length" class="cg-picker__none">{{ $t('guide.crag_picker.none') }}</p>
            <div v-else class="cg-picker__results">
                <router-link v-for="(r, i) in results" :key="r.article_id" :to="r.link" class="cg-picker__card">
                    <span class="cg-picker__rank">{{ i + 1 }}</span>
                    <span class="cg-picker__img" :style="r.image ? { backgroundImage: 'url(' + r.image + ')' } : null"></span>
                    <span class="cg-picker__text">
                        <strong>{{ r.title }}</strong>
                        <span v-if="day === 'best' && r.weather" class="cg-picker__best"><i class="fa fa-star" aria-hidden="true"></i> {{ $t('guide.crag_picker.best_on', { day: day_label(r.weather.date, forecast_days.indexOf(r.weather.date)) }) }}</span>
                        <span v-if="r.weather" class="cg-picker__wx" :class="'is-' + r.weather.label" :title="$t('guide.crag_picker.cond_' + r.weather.label)">
                            <i class="fa" :class="wx_icon(r.weather.icon)" aria-hidden="true"></i>
                            <b>{{ r.weather.t_min }}…{{ r.weather.t_max }}°</b>
                            <span v-if="r.weather.rain_mm > 0">{{ r.weather.rain_mm }} mm</span>
                            <span v-if="r.weather.rain_prob >= 20"><i class="fa fa-tint" aria-hidden="true"></i> {{ r.weather.rain_prob }}%</span>
                            <span class="cg-picker__score">{{ $t('guide.crag_picker.cond_' + r.weather.label) }} · {{ r.weather.score }}</span>
                        </span>
                        <!-- rain analysis, 09–19: one segment per hour -->
                        <span v-if="r.weather && r.weather.hours" class="cg-picker__hours" :aria-label="$t('guide.crag_picker.w_climb_hours', { n: r.weather.climb_hours })">
                            <span class="cg-picker__bar" aria-hidden="true">
                                <i v-for="h in r.weather.hours" :key="h.h" :class="'is-' + h.s" :title="h.h + ':00 · ' + $t('guide.crag_picker.hour_' + h.s)"></i>
                            </span>
                            <small>{{ $t('guide.crag_picker.w_climb_hours', { n: r.weather.climb_hours }) }}</small>
                        </span>
                        <!-- 5-day outlook: the chosen day is outlined -->
                        <span v-if="r.days && r.days.length" class="cg-picker__week" aria-hidden="true">
                            <span v-for="d in r.days" :key="d.date" class="cg-picker__wday" :class="['is-' + d.label, { 'is-on': r.weather && d.date === r.weather.date }]" :title="day_label(d.date, forecast_days.indexOf(d.date)) + ' · ' + $t('guide.crag_picker.cond_' + d.label) + ' · ' + d.score">
                                <small>{{ day_short(d.date, forecast_days.indexOf(d.date)) }}</small>
                                <i class="fa" :class="wx_icon(d.icon)"></i>
                                <b>{{ d.score }}</b>
                            </span>
                        </span>
                        <span class="cg-picker__why">
                            <span>{{ r.count }} {{ grade === 'any' ? $t('guide.crag_picker.routes') : $t('guide.crag_picker.routes_in', { band: band_label }) }}</span>
                            <span v-for="w in r.why" :key="w">{{ w }}</span>
                        </span>
                    </span>
                </router-link>
            </div>
            <p v-if="forecast_on && results.length" class="cg-picker__credit">{{ $t('guide.crag_picker.updated') }}</p>
        </div>
    </section>
</template>

<script>
    import { GRADE_BANDS } from '../../../services/guide/routeFilters.js'

    export default {
        name: 'CragPicker',
        data() {
            const month = new Date().getMonth(); // 0 = January
            return {
                open: false,
                loading: false,
                loaded: false,
                profiles: [],
                areas: {},
                forecast: null, // { available, days: ['Y-m-d' ×5], areas: { id: [day…] }, outlook: { id: {…} } }
                day: 0, // index into forecast_days, or 'best'
                grade: 'mid',
                // the forecast score already weighs sun / shade against the
                // temperature; without it: summer → shade, winter → sun
                sun: 'any',
                season_sun: [5, 6, 7].includes(month) ? 'shade' : ([11, 0, 1].includes(month) ? 'sun' : 'any'),
                family: false,
                sun_options: ['any', 'sun', 'shade', 'morning_shade', 'afternoon_shade'],
            };
        },
        computed: {
            bands() { return [{ key: 'any', label: this.$t('guide.crag_picker.any') }].concat(GRADE_BANDS.map(b => ({ key: b.key, label: b.label }))); },
            band_label() { const b = GRADE_BANDS.find(x => x.key === this.grade); return b ? b.label : ''; },
            season_hint() {
                const month = new Date().getMonth();
                if ([5, 6, 7].includes(month)) return this.$t('guide.crag_picker.hint_summer');
                if ([11, 0, 1].includes(month)) return this.$t('guide.crag_picker.hint_winter');
                return '';
            },
            forecast_on() { return !!(this.forecast && this.forecast.available); },
            forecast_days() { return this.forecast_on ? (this.forecast.days || []) : []; },
            // weather of the chosen day (or of the area's best day), or null
            weather_of() {
                return (article_id) => {
                    if (!this.forecast_on) return null;
                    const days = (this.forecast.areas || {})[article_id] || [];
                    const date = this.day === 'best'
                        ? ((this.forecast.outlook || {})[article_id] || {}).best_date
                        : this.forecast_days[this.day];
                    return days.find(d => d.date === date) || null;
                };
            },
            results() {
                const rows = this.profiles
                    .filter(p => this.areas[p.article_id])
                    .filter(p => this.sun === 'any' || p[this.sun])
                    .filter(p => !this.family || p.family)
                    .map(p => {
                        const count = this.grade === 'any' ? p.routes : (p.bands[this.grade] || 0);
                        const weather = this.weather_of(p.article_id);
                        const days = this.forecast_on ? ((this.forecast.areas || {})[p.article_id] || []) : [];
                        const outlook = this.forecast_on ? ((this.forecast.outlook || {})[p.article_id] || null) : null;
                        const why = [];
                        if (this.day === 'best' && outlook && outlook.streak) {
                            why.push(this.$t('guide.crag_picker.w_streak', { n: outlook.streak.days, from: this.day_short(outlook.streak.from, this.forecast_days.indexOf(outlook.streak.from)), to: this.day_short(outlook.streak.to, this.forecast_days.indexOf(outlook.streak.to)) }));
                        }
                        // rain reasons come first from the API; climb hours has its own bar
                        if (weather) weather.reasons.filter(r => r.key !== 'climb_hours').slice(0, 3).forEach(r => why.push(this.$t('guide.crag_picker.w_' + r.key, { n: r.n })));
                        if (this.sun !== 'any') why.push(this.$t('guide.crag_picker.sun_' + this.sun));
                        if (p.family) why.push(this.$t('guide.crag_picker.family_short'));
                        if (p.max_walk) why.push(this.$t('guide.crag_picker.walk', { n: p.max_walk }));
                        return Object.assign({ count, why, weather, days, outlook }, this.areas[p.article_id], { article_id: p.article_id });
                    })
                    .filter(r => r.count > 0);

                // conditions decide (70 %), route choice in the band breaks
                // ties (30 %, relative to the area with the most routes)
                const max = Math.max(1, ...rows.map(r => r.count));
                rows.forEach(r => {
                    const fit = r.count / max * 100;
                    // best mode: a far-off day is less certain, so it ranks a little lower
                    const unsure = this.day === 'best' && r.weather ? ({ medium: 3, low: 6 }[r.weather.confidence] || 0) : 0;
                    r.rank = r.weather ? (r.weather.score - unsure) * 0.7 + fit * 0.3 : fit;
                });
                return rows.sort((a, b) => b.rank - a.rank).slice(0, 3);
            },
            all_poor() {
                return this.forecast_on && this.results.length > 0 && this.results.every(r => r.weather && r.weather.label === 'poor');
            },
        },
        methods: {
            wx_icon(icon) {
                return { sun: 'fa-sun-o', partly: 'fa-cloud', cloud: 'fa-cloud', rain: 'fa-umbrella', snow: 'fa-snowflake-o', storm: 'fa-bolt' }[icon] || 'fa-cloud';
            },
            day_short(date, i) {
                if (i === 0) return this.$t('guide.crag_picker.today');
                const lang = localStorage.getItem('lang') === 'ka' ? 'ka-GE' : 'en-GB';
                return new Date(date + 'T12:00:00').toLocaleDateString(lang, { weekday: 'short' });
            },
            day_label(date, i) {
                if (i === 0) return this.$t('guide.crag_picker.today');
                if (i === 1) return this.$t('guide.crag_picker.tomorrow');
                const lang = localStorage.getItem('lang') === 'ka' ? 'ka-GE' : 'en-GB';
                return new Date(date + 'T12:00:00').toLocaleDateString(lang, { weekday: 'long' });
            },
            sun_icon(o) {
                return { any: 'fa-adjust', sun: 'fa-sun-o', shade: 'fa-tree', morning_shade: 'fa-moon-o', afternoon_shade: 'fa-cloud' }[o];
            },
            toggle() {
                this.open = !this.open;
                if (this.open && !this.loaded) this.load();
            },
            load() {
                this.loading = true;
                const lang = localStorage.getItem('lang') || 'us';
                const loc = this.$route.params.locale;
                Promise.all([
                    axios.get('/get_outdoor/get_area_profiles'),
                    axios.get('/get_article/get_locale_articles/outdoor/' + lang),
                    // optional: the picker still works (routes only) without it
                    axios.get('/get_outdoor/get_area_forecast').then(r => r.data).catch(() => null),
                ]).then(([profiles, articles, forecast]) => {
                    this.profiles = profiles.data || [];
                    this.forecast = forecast;
                    if (!this.forecast_on) this.sun = this.season_sun;
                    const areas = {};
                    (articles.data || []).forEach(a => {
                        if (!a || !a.global_data || !a.locale_data) return;
                        areas[a.global_data.id] = {
                            title: a.locale_data.title,
                            link: (loc ? '/' + loc : '') + '/outdoor/' + a.global_data.url_title,
                            image: a.global_data.image ? '/public/images/outdoor_img/' + encodeURIComponent(a.global_data.image) : null,
                        };
                    });
                    this.areas = areas;
                    this.loaded = true;
                }).catch(() => {}).finally(() => { this.loading = false; });
            },
        },
    };
</script>

<style scoped>
    .cg-picker { margin: 0 0 1.5rem; background: #fff; border: 1px solid var(--cg-line); border-radius: var(--cg-r-lg); box-shadow: var(--cg-shadow-sm); overflow: hidden; }
    .cg-picker__toggle { display: flex; align-items: center; gap: .85rem; width: 100%; padding: .9rem 1.1rem; border: 0; background: none; text-align: left; color: var(--cg-ink); }
    .cg-picker__toggle:focus-visible { outline: 3px solid rgba(var(--cg-accent-rgb), .45); outline-offset: -3px; }
    .cg-picker__icon { flex: 0 0 2.6rem; height: 2.6rem; display: flex; align-items: center; justify-content: center; border-radius: 50%; background: var(--cg-hold); font-size: 1.15rem; }
    .cg-picker__head { display: flex; flex-direction: column; line-height: 1.25; }
    .cg-picker__head strong { font-family: var(--cg-font-display); font-size: 1.3rem; }
    .cg-picker__head small { color: var(--cg-stone); font-weight: 600; }
    .cg-picker__body { padding: 0 1.1rem 1.1rem; border-top: 1px dashed var(--cg-line); }
    .cg-picker__row { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem 1rem; margin-top: .85rem; }
    .cg-picker__label { flex: 0 0 6.5rem; font-weight: 800; font-size: .85rem; color: var(--cg-ink-2); }
    .cg-picker__chips { display: flex; flex-wrap: wrap; gap: .4rem; }
    .cg-picker__chips .cg-chip { cursor: pointer; }
    .cg-picker__chips .cg-chip.is-active { background: var(--cg-accent); border-color: var(--cg-accent); color: #fff; }
    .cg-picker__family { display: flex; align-items: center; gap: .5rem; margin-top: .85rem; font-weight: 700; font-size: .9rem; cursor: pointer; }
    .cg-picker__hint { margin: .75rem 0 0; font-size: .85rem; color: var(--cg-stone); font-weight: 600; }
    .cg-picker__hint .fa { color: #e0a800; }
    .cg-picker__hint.is-warn { color: var(--cg-ink-2); }
    .cg-picker__wx { display: flex; flex-wrap: wrap; align-items: center; gap: .15rem .45rem; font-size: .78rem; font-weight: 700; color: var(--cg-ink-2); }
    .cg-picker__wx .fa { font-size: .95rem; }
    .cg-picker__score { padding: .05rem .45rem; border-radius: 1rem; font-size: .7rem; color: #fff; background: var(--cg-stone); }
    .cg-picker__wx.is-great .cg-picker__score { background: var(--bs-success); }
    .cg-picker__wx.is-good .cg-picker__score { background: var(--cg-accent); }
    .cg-picker__wx.is-fair .cg-picker__score { background: var(--bs-warning); color: var(--cg-ink); }
    .cg-picker__wx.is-poor .cg-picker__score { background: var(--bs-danger); }
    .cg-picker__wx.is-great .fa, .cg-picker__wx.is-good .fa { color: #e0a800; }
    .cg-picker__hours { display: flex; align-items: center; gap: .45rem; }
    .cg-picker__hours small { font-size: .7rem; font-weight: 700; color: var(--cg-stone); white-space: nowrap; }
    .cg-picker__bar { display: flex; gap: 2px; flex: 1 1 auto; max-width: 8rem; }
    .cg-picker__bar i { flex: 1 1 0; height: .45rem; border-radius: 2px; background: var(--bs-success); }
    .cg-picker__bar i.is-risk { background: var(--bs-warning); }
    .cg-picker__bar i.is-wet { background: var(--cg-stone); }
    .cg-picker__bar i.is-rain { background: var(--bs-primary); }
    .cg-picker__bar i.is-damp { background: var(--bs-info); }
    .cg-picker__bar i.is-snow { background: var(--cg-line); outline: 1px solid var(--cg-stone); outline-offset: -1px; }
    .cg-picker__best { font-size: .74rem; font-weight: 800; color: var(--cg-accent-dark); }
    .cg-picker__best .fa { color: #e0a800; }
    .cg-picker__week { display: flex; gap: 3px; }
    .cg-picker__wday { flex: 1 1 0; display: flex; flex-direction: column; align-items: center; gap: 1px; padding: .15rem 0; border-radius: .35rem; border: 1px solid transparent; background: var(--cg-chalk-2); line-height: 1.1; min-width: 0; }
    .cg-picker__wday small { font-size: .6rem; font-weight: 700; color: var(--cg-stone); max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .cg-picker__wday .fa { font-size: .75rem; color: var(--cg-ink-2); }
    .cg-picker__wday b { font-size: .68rem; }
    .cg-picker__wday.is-great b { color: var(--bs-success); }
    .cg-picker__wday.is-good b { color: var(--cg-accent-dark); }
    .cg-picker__wday.is-fair b { color: #a06d00; }
    .cg-picker__wday.is-poor b { color: var(--bs-danger); }
    .cg-picker__wday.is-on { border-color: var(--cg-ink); background: #fff; }
    .cg-picker__credit { margin: .6rem 0 0; font-size: .72rem; color: var(--cg-stone); text-align: right; }
    .cg-picker__none { margin: 1rem 0 0; font-weight: 700; color: var(--cg-stone); }
    .cg-picker__results { display: grid; gap: .75rem; margin-top: 1rem; }
    @media (min-width: 768px) { .cg-picker__results { grid-template-columns: repeat(3, 1fr); } }
    .cg-picker__card { position: relative; display: flex; gap: .7rem; align-items: center; min-height: 5rem; padding: .6rem; border: 1px solid var(--cg-line); border-radius: var(--cg-r); color: var(--cg-ink); text-decoration: none; transition: border-color .15s, transform .15s; }
    .cg-picker__card:hover { border-color: var(--cg-accent); transform: translateY(-2px); }
    .cg-picker__card.is-skeleton { background: linear-gradient(90deg, var(--cg-chalk-2) 25%, var(--cg-chalk) 50%, var(--cg-chalk-2) 75%); background-size: 200% 100%; animation: cg-shimmer 1.2s linear infinite; }
    @keyframes cg-shimmer { to { background-position: -200% 0; } }
    .cg-picker__rank { position: absolute; top: -.5rem; left: -.5rem; width: 1.6rem; height: 1.6rem; display: flex; align-items: center; justify-content: center; border-radius: 50%; background: var(--cg-ink); color: #fff; font-weight: 800; font-size: .8rem; }
    .cg-picker__img { flex: 0 0 4rem; height: 4rem; border-radius: calc(var(--cg-r) - 2px); background: var(--cg-chalk-2) center / cover no-repeat; }
    .cg-picker__text { display: flex; flex-direction: column; gap: .25rem; min-width: 0; }
    .cg-picker__text strong { font-size: .95rem; line-height: 1.2; }
    .cg-picker__why { display: flex; flex-wrap: wrap; gap: .25rem; }
    .cg-picker__why span { padding: .05rem .45rem; border-radius: 1rem; background: var(--cg-accent-soft); color: var(--cg-accent-dark); font-size: .72rem; font-weight: 700; }
    @media (prefers-reduced-motion: reduce) { .cg-picker__card { transition: none; } .cg-picker__card:hover { transform: none; } .cg-picker__card.is-skeleton { animation: none; } }
</style>
