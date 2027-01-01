<template>
    <!-- Ice climbing pages: how the ice has probably changed, a safety note, and the weather behind
         it: totals beside last year and a usual year, simple charts, own period. Visitors choose
         what is shown. Own data (article_weather_days), no call to the weather service.
         Hidden without data and while it never freezes (summer).
         docs/FUNCTIONS_DOCS/guide/ice_weather.md -->
    <div v-if="show" class="cg-section">
        <h2 id="ice_weather">{{ $t('guide.ice_weather.title') }}</h2>

        <section class="cg-icew" :aria-label="$t('guide.ice_weather.title')">
            <!-- 1. the answer first -->
            <div v-if="trend" class="cg-icew__answer">
                <div class="cg-icew__card" :class="'is-' + trend.now">
                    <i class="fa" :class="trend_icon(trend.now)" aria-hidden="true"></i>
                    <div><small>{{ $t('guide.ice_weather.ice_now') }}</small><strong>{{ $t('guide.ice_weather.now_' + trend.now) }}</strong></div>
                </div>
                <div v-if="trend.next" class="cg-icew__card" :class="'is-' + trend.next">
                    <i class="fa" :class="trend_icon(trend.next)" aria-hidden="true"></i>
                    <div><small>{{ $t('guide.ice_weather.ice_next') }}</small><strong>{{ $t('guide.ice_weather.next_' + trend.next) }}</strong></div>
                </div>
            </div>

            <!-- 2. always visible -->
            <p class="cg-icew__safety" role="note">
                <i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
                <span><strong>{{ $t('guide.ice_weather.safety_title') }}</strong> {{ $t('guide.ice_weather.safety_text') }}</span>
            </p>

            <template v-if="on('notes') && notes.length">
                <h3>{{ $t('guide.ice_weather.good_to_know') }}</h3>
                <ul class="cg-icew__notes">
                    <li v-for="note in notes" :key="note.key"><i class="fa" :class="note_icon(note.key)" aria-hidden="true"></i> {{ note_text(note) }}</li>
                </ul>
            </template>

            <!-- 3. the weather of a period -->
            <h3>{{ $t('guide.ice_weather.period') }}</h3>
            <div class="cg-icew__ranges d-print-none" role="group" :aria-label="$t('guide.ice_weather.period')">
                <button v-for="n in ranges" :key="n" type="button" class="cg-icew__range" :class="{ 'is-active': past === n }" :aria-pressed="past === n" @click="choose(n)">{{ $t('guide.ice_weather.last_days', { n }) }}</button>
                <button type="button" class="cg-icew__range" :class="{ 'is-active': past === 'own' }" :aria-pressed="past === 'own'" @click="choose('own')"><i class="fa fa-calendar" aria-hidden="true"></i> {{ $t('guide.ice_weather.own_dates') }}</button>
            </div>
            <form v-if="past === 'own'" class="cg-icew__own d-print-none" @submit.prevent="load_own">
                <label>{{ $t('guide.ice_weather.from') }} <input type="date" class="form-control" v-model="own.from" :min="weather.first_day" :max="yesterday" required /></label>
                <label>{{ $t('guide.ice_weather.to') }} <input type="date" class="form-control" v-model="own.to" :min="own.from || weather.first_day" :max="last_day" required /></label>
                <button type="submit" class="btn btn-primary" :disabled="own_loading">{{ $t('guide.ice_weather.show') }}</button>
                <p v-if="own_error" class="cg-icew__error" role="alert">{{ $t('guide.ice_weather.' + own_error) }}</p>
            </form>

            <p class="cg-icew__dates">
                <strong>{{ period_text }}</strong>
                <span v-if="compare_text">{{ compare_text }}</span>
            </p>

            <dl v-if="on('statistics') && stats && stats.now" class="cg-icew__stats">
                <div v-for="r in stat_rows" :key="r.key">
                    <dt>{{ r.label }}</dt>
                    <dd class="is-now">{{ show_stat(r, stats.now) }} <small>{{ r.unit }}</small></dd>
                    <dd v-if="on('last_year') && stats.last_year"><span>{{ $t('guide.ice_weather.last_year') }}</span> {{ show_stat(r, stats.last_year) }}</dd>
                    <dd v-if="on('average') && stats.average"><span>{{ $t('guide.ice_weather.average') }}</span> {{ show_stat(r, stats.average) }}</dd>
                </div>
            </dl>
            <p v-if="on('statistics') && stats && stats.now" class="cg-icew__small">{{ $t('guide.ice_weather.days_explained') }}</p>
            <p v-if="on('statistics') && on('average') && stats && stats.average" class="cg-icew__small">{{ $t('guide.ice_weather.average_years', { years: stats.years.join('–') }) }}</p>

            <!-- 4. simple charts: one question each -->
            <div v-show="on('chart')" ref="plot">
                <template v-if="on('chart') && width && columns.length">
                    <!-- the column under the pointer; today until then -->
                    <p class="cg-icew__readout" aria-live="polite">
                        <strong>{{ column_dates(shown) }}</strong>
                        <span>{{ $t('guide.ice_weather.mean_short') }} {{ signed(shown.t_mean) }}°</span>
                        <span>{{ $t('guide.ice_weather.coldest') }} {{ signed(shown.t_min) }}°</span>
                        <span>{{ $t('guide.ice_weather.warmest') }} {{ signed(shown.t_max) }}°</span>
                        <span v-if="on('snow')">{{ $t('guide.ice_weather.snow') }} {{ num(shown.snow) }} {{ $t('guide.ice_weather.cm') }}</span>
                        <span v-if="on('rain')">{{ $t('guide.ice_weather.rain') }} {{ num(shown.rain) }} {{ $t('guide.ice_weather.mm') }}</span>
                        <span v-for="l in lines" :key="l.key">{{ $t('guide.ice_weather.' + l.key) }} {{ shown[l.key] === null ? '–' : signed(shown[l.key]) + '°' }}</span>
                    </p>

                    <h3>{{ $t('guide.ice_weather.chart_temp') }}</h3>
                    <p class="cg-icew__small">{{ $t(weekly ? 'guide.ice_weather.each_week' : 'guide.ice_weather.each_day') }} {{ $t('guide.ice_weather.tap') }}</p>
                    <div v-if="line_keys.length" class="cg-icew__legend d-print-none">
                        {{ $t('guide.ice_weather.compare_with') }}
                        <button v-for="k in line_keys" :key="k" type="button" :class="{ 'is-active': !hidden.includes('line_' + k) }" :aria-pressed="!hidden.includes('line_' + k)" @click="toggle('line_' + k)"><i :class="'is-' + k"></i>{{ $t('guide.ice_weather.' + k) }}</button>
                    </div>
                    <columnsChart v-bind="chart" :height="230" :values="columns.map(c => c.t_mean)" :lines="lines" :format="v => signed(v) + '°'" v-model:active="active"
                        :label="$t('guide.ice_weather.chart_temp') + '. ' + $t('guide.ice_weather.see_table')"
                        :up_text="$t('guide.ice_weather.thaw_side')" :down_text="$t('guide.ice_weather.frost_side')" />

                    <template v-if="on('snow')">
                        <h3>{{ $t('guide.ice_weather.chart_snow') }}</h3>
                        <p v-if="!columns.some(c => c.snow)" class="cg-icew__small">{{ $t('guide.ice_weather.no_snow') }}</p>
                        <columnsChart v-else class="is-snow" v-bind="chart" :height="120" :values="columns.map(c => c.snow)" :format="v => num(v)" v-model:active="active" :label="$t('guide.ice_weather.chart_snow') + '. ' + $t('guide.ice_weather.see_table')" />
                    </template>
                    <template v-if="on('rain')">
                        <h3>{{ $t('guide.ice_weather.chart_rain') }}</h3>
                        <p v-if="!columns.some(c => c.rain)" class="cg-icew__small">{{ $t('guide.ice_weather.no_rain') }}</p>
                        <columnsChart v-else class="is-rain" v-bind="chart" :height="120" :values="columns.map(c => c.rain)" :format="v => num(v)" v-model:active="active" :label="$t('guide.ice_weather.chart_rain') + '. ' + $t('guide.ice_weather.see_table')" />
                    </template>
                </template>
            </div>

            <details v-if="on('table')" class="cg-icew__more">
                <summary>{{ $t('guide.ice_weather.table') }}</summary>
                <div class="cg-icew__table">
                    <table>
                        <thead><tr>
                            <th scope="col">{{ $t('guide.ice_weather.day') }}</th>
                            <th scope="col">{{ $t('guide.ice_weather.mean_short') }}, °C</th>
                            <th scope="col">{{ $t('guide.ice_weather.min_max') }}</th>
                            <th v-if="on('snow')" scope="col">{{ $t('guide.ice_weather.snow') }}, {{ $t('guide.ice_weather.cm') }}</th>
                            <th v-if="on('rain')" scope="col">{{ $t('guide.ice_weather.rain') }}, {{ $t('guide.ice_weather.mm') }}</th>
                            <th v-if="line_keys.includes('last_year')" scope="col">{{ $t('guide.ice_weather.last_year') }}, °C</th>
                            <th v-if="line_keys.includes('average')" scope="col">{{ $t('guide.ice_weather.average') }}, °C</th>
                        </tr></thead>
                        <tbody>
                            <tr v-for="d in newest_first" :key="d.date">
                                <th scope="row">{{ day_label(d.date, true) }}<small v-if="d.date > weather.today"> · {{ $t('guide.ice_weather.forecast') }}</small></th>
                                <td>{{ signed(d.t_mean) }}</td>
                                <td>{{ signed(d.t_min) }} … {{ signed(d.t_max) }}</td>
                                <td v-if="on('snow')">{{ num(d.snow_cm) }}</td>
                                <td v-if="on('rain')">{{ num(d.rain_mm) }}</td>
                                <td v-if="line_keys.includes('last_year')">{{ d.last_year === null ? '–' : signed(d.last_year) }}</td>
                                <td v-if="line_keys.includes('average')">{{ d.average === null ? '–' : signed(d.average) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </details>

            <!-- what to show: kept in the browser for the next visit -->
            <details class="cg-icew__more d-print-none">
                <summary>{{ $t('guide.ice_weather.options') }}</summary>
                <div class="cg-icew__options">
                    <label v-for="o in options" :key="o"><input type="checkbox" class="form-check-input" :checked="on(o)" @change="toggle(o)" /> {{ $t('guide.ice_weather.option_' + o) }}</label>
                </div>
            </details>

            <p class="cg-icew__source">
                {{ $t('guide.ice_weather.updated', { time: updated }) }} ·
                <a href="https://open-meteo.com/" target="_blank" rel="noopener">{{ $t('guide.ice_weather.source') }}</a>
            </p>
        </section>
    </div>
</template>

<script>
    import columnsChart from './WeatherColumnsChart.vue'
    import { days_in_range, group_days, add_days, OPTIONS, load_view, save_view } from '../../../services/guide/iceWeather.js'

    const MAX_PERIOD = 366;   // IceWeatherService::MAX_PERIOD

    export default {
        name: 'IceWeather',
        components: { columnsChart },
        props: {
            article_id: { type: [Number, String], required: true },
            // options (services/guide/iceWeather.js OPTIONS) this place never shows, e.g. ['table', 'rain']
            without: { type: Array, default: () => [] },
        },
        data() {
            return {
                weather: null,
                past: 30,             // finished days shown, or 'own'
                ranges: [14, 30, 90],
                own: { from: '', to: '' },
                own_data: null,       // {from, to, days, statistics} of the chosen dates
                own_loading: false,
                own_error: '',
                hidden: [],           // what the visitor switched off
                active: null,         // chart column under the pointer
                width: 0,
                observer: null,
            };
        },
        computed: {
            show() { return !!(this.weather && this.weather.available && this.weather.days.some(d => d.t_min < 0)); },
            trend() { return this.weather.trend; },
            notes() { return this.weather.notes || []; },
            lang() { return this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB'; },
            yesterday() { return add_days(this.weather.today, -1); },
            last_day() { return this.weather.days[this.weather.days.length - 1].date; },

            // chosen dates replace the last days only once they are loaded
            own_on() { return this.past === 'own' && !!this.own_data; },
            days() {
                const days = this.own_on ? this.own_data.days : days_in_range(this.weather.days, this.weather.today, this.past === 'own' ? 30 : this.past);
                return this.on('forecast') ? days : days.filter(d => d.date <= this.weather.today);
            },
            newest_first() { return [...this.days].reverse(); },
            stats() { return this.own_on ? this.own_data.statistics : this.weather.statistics?.[this.past === 'own' ? 30 : this.past]; },
            finished() { return this.days.filter(d => d.date < this.weather.today); },
            period_text() {
                if (!this.finished.length) return '';
                const [a, b] = [this.finished[0].date, this.finished[this.finished.length - 1].date];
                const year = (d) => ' ' + d.slice(0, 4);
                return this.day_label(a) + (a.slice(0, 4) !== b.slice(0, 4) ? year(a) : '') + ' – ' + this.day_label(b) + year(b);
            },
            // "4.4° warmer than usual, 5.6° warmer than last year"
            compare_text() {
                if (!this.stats || !this.stats.now) return '';
                return ['average', 'last_year'].filter(k => this.on(k) && this.stats[k]).map(k => {
                    const diff = Math.round((this.stats.now.t_mean - this.stats[k].t_mean) * 10) / 10;
                    const how = Math.abs(diff) < 0.5 ? 'same' : (diff > 0 ? 'warmer' : 'colder');
                    return this.$t('guide.ice_weather.' + how + '_' + k, { n: this.num(Math.abs(diff)) });
                }).join(' · ');
            },
            stat_rows() {
                const t = (k, p) => this.$t('guide.ice_weather.' + k, p);
                const of = t('of_days', { n: this.stats.now.days });
                return [
                    { key: 'frost', label: t('frost_days'), unit: of },
                    { key: 'thaw', label: t('thaw_days'), unit: of },
                    { key: 't_mean', label: t('mean'), unit: '°C', temp: true },
                    { key: 't_min', label: t('coldest'), unit: '°C', temp: true },
                    { key: 't_max', label: t('warmest'), unit: '°C', temp: true },
                    ...(this.on('snow') ? [{ key: 'snow', label: t('snow'), unit: t('cm') }] : []),
                    ...(this.on('rain') ? [{ key: 'rain', label: t('rain'), unit: t('mm') }] : []),
                ];
            },

            options() {
                const any = (k) => [this.stats, ...Object.values(this.weather.statistics || {})].some(s => s && s[k]);
                return OPTIONS.filter(o => !this.without.includes(o) && (!['last_year', 'average'].includes(o) || any(o)));
            },

            // ---- charts ----
            chart_shown() { return this.show && this.on('chart'); },
            weekly() { return (this.width - 40) / Math.max(1, this.days.length) < 5; },
            columns() { return group_days(this.days, this.weather.today, this.weekly); },
            today_column() {
                const i = this.columns.findIndex(c => c.from <= this.weather.today && c.to >= this.weather.today);
                return i === -1 ? this.columns.length - 1 : i;
            },
            shown() { return this.columns[this.active !== null && this.active < this.columns.length ? this.active : this.today_column]; },
            line_keys() { return ['average', 'last_year'].filter(k => this.on(k) && this.columns.some(c => c[k] !== null)); },
            lines() { return this.line_keys.filter(k => !this.hidden.includes('line_' + k)).map(k => ({ key: k, values: this.columns.map(c => c[k]) })); },
            // the same for all three charts
            chart() {
                return {
                    width: this.width,
                    dates: this.columns.map((c, i) => i === this.today_column && !this.weekly && c.to === this.weather.today ? this.$t('guide.ice_weather.today') : this.day_label(c.from)),
                    anchor: this.today_column,
                    future: this.columns.findIndex(c => c.future),
                    future_text: this.$t('guide.ice_weather.forecast'),
                };
            },
            updated() {
                // Georgian time, like the days themselves
                const [date, time] = new Date(this.weather.updated_at).toLocaleString('sv-SE', { timeZone: 'Asia/Tbilisi' }).split(' ');
                return this.day_label(date) + ', ' + time.slice(0, 5);
            },
        },
        watch: {
            article_id() { this.load(); },
            // the chart can be switched off and on again: measure its box
            chart_shown(on) { if (on) this.$nextTick(this.watch_width); },
        },
        mounted() {
            const view = load_view();
            this.hidden = view.hidden;
            this.past = this.ranges.includes(view.past) ? view.past : (window.innerWidth < 600 ? 14 : 30);
            this.load();
        },
        beforeUnmount() { if (this.observer) this.observer.disconnect(); },
        methods: {
            load() {
                this.weather = null;
                this.own_data = null;
                if (this.past === 'own') this.past = 30;
                const id = this.article_id;
                axios.get('/get_ice_weather/' + id)
                    .then(r => { if (id === this.article_id) this.weather = r.data; })
                    .catch(() => {});   // an extra block: the page works without it
            },
            choose(past) {
                if (past === 'own' && !this.own.from) {
                    this.own = { from: add_days(this.weather.today, -30), to: this.yesterday };
                }
                this.past = past;
                this.active = null;
                this.own_error = '';
                if (past !== 'own') this.save();
            },
            load_own() {
                const { from, to } = this.own;
                const length = (new Date(to) - new Date(from)) / 86400000 + 1;
                this.own_error = !(length >= 2) ? 'error_order' : (length > MAX_PERIOD ? 'error_long' : '');
                if (this.own_error) return;

                const id = this.article_id;
                this.own_loading = true;
                axios.get('/get_ice_weather/' + id, { params: { from, to } })
                    .then(r => {
                        if (id !== this.article_id) return;
                        this.active = null;
                        if (r.data.available) this.own_data = r.data;
                        else this.own_error = 'error_empty';
                    })
                    .catch(() => { this.own_error = 'error_load'; })
                    .finally(() => { this.own_loading = false; });
            },
            watch_width() {
                if (this.observer) this.observer.disconnect();
                if (!this.$refs.plot) return;
                this.width = this.$refs.plot.clientWidth;
                this.observer = new ResizeObserver(e => { this.width = Math.floor(e[0].contentRect.width); });
                this.observer.observe(this.$refs.plot);
            },
            on(option) { return !this.without.includes(option) && !this.hidden.includes(option); },
            toggle(option) {
                this.hidden = this.hidden.includes(option) ? this.hidden.filter(o => o !== option) : [...this.hidden, option];
                this.active = null;
                this.save();
            },
            save() { save_view({ past: this.past === 'own' ? null : this.past, hidden: this.hidden }); },

            trend_icon(name) { return { growing: 'fa-snowflake-o', melting: 'fa-tint', stable: 'fa-arrows-h', little: 'fa-sun-o' }[name]; },
            note_icon(key) { return { thaw: 'fa-tint', rain: 'fa-umbrella', snow: 'fa-snowflake-o', brittle: 'fa-bolt', thaw_coming: 'fa-sun-o' }[key] || 'fa-info-circle'; },
            note_text(note) {
                return this.$t('guide.ice_weather.note_' + note.key, { n: note.n !== undefined ? this.num(note.n) : '', date: note.date ? this.day_label(note.date, true) : '' });
            },
            show_stat(row, totals) { return row.temp ? this.signed(totals[row.key]) : this.num(totals[row.key]); },
            column_dates(c) { return c.from === c.to ? this.day_label(c.from, true) : this.day_label(c.from) + ' – ' + this.day_label(c.to); },
            day_label(date, weekday = false) {
                // own names: Chrome has no Georgian dates, 'ka-GE' comes out in English there
                const d = new Date(date + 'T12:00:00');
                const name = (key, i) => this.$t('guide.ice_weather.' + key).split(',')[i];
                return (weekday ? name('weekdays', d.getDay()) + (this.$i18n.locale === 'ka' ? ', ' : ' ') : '') + d.getDate() + ' ' + name('months', d.getMonth());
            },
            num(n) { return Number(n).toLocaleString(this.lang, { maximumFractionDigits: 1 }); },
            signed(t) { return (t > 0 ? '+' : (t < 0 ? '−' : '')) + this.num(Math.abs(t)); },
        },
    };
</script>

<style scoped>
    .cg-icew { margin: .25rem 0 1.5rem; padding: 1.1rem; background: var(--cg-surface); border: 1px solid var(--cg-line); border-radius: var(--cg-r-lg); box-shadow: var(--cg-shadow-sm); }
    .cg-icew h3 { margin: 1.4rem 0 .5rem; color: var(--cg-ink); font-size: 1.02rem; font-weight: 700; }
    .cg-icew__answer { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: .7rem; }
    .cg-icew__card { display: flex; align-items: center; gap: .8rem; padding: .85rem 1rem; border-radius: var(--cg-r); background: var(--cg-chalk); }
    .cg-icew__card .fa { flex: none; display: grid; place-items: center; width: 2.6rem; height: 2.6rem; border-radius: 50%; background: #66737e; color: #fff; font-size: 1.2rem; }
    .cg-icew__card.is-growing { background: #e6f1f9; }
    .cg-icew__card.is-growing .fa { background: #2a78b8; }
    .cg-icew__card.is-melting, .cg-icew__card.is-little { background: #fcece4; }
    .cg-icew__card.is-melting .fa, .cg-icew__card.is-little .fa { background: #c4541d; }
    .cg-icew__card small { display: block; color: var(--cg-ink-2); font-size: .8rem; }
    .cg-icew__card strong { display: block; color: var(--cg-ink); font-size: 1.05rem; line-height: 1.3; }
    .cg-icew__safety { display: flex; gap: .6rem; margin: .8rem 0 0; padding: .75rem .9rem; border: 1px solid #f0c36d; border-radius: var(--cg-r-sm); background: #fff6e5; color: #5c4000; font-size: .92rem; line-height: 1.45; }
    .cg-icew__safety .fa { margin-top: .2rem; }
    .cg-icew__notes { margin: 0; padding: 0; list-style: none; color: var(--cg-ink-2); font-size: .94rem; }
    .cg-icew__notes li { display: flex; gap: .5rem; padding: .2rem 0; }
    .cg-icew__notes .fa { flex: none; width: 1.1rem; margin-top: .25rem; color: var(--cg-accent-dark); text-align: center; }
    .cg-icew__ranges { display: flex; flex-wrap: wrap; gap: .4rem; }
    .cg-icew__range { min-height: 2.5rem; padding: .3rem .9rem; border: 1px solid var(--cg-line); border-radius: 2rem; background: var(--cg-surface); color: var(--cg-ink-2); font-size: .88rem; font-weight: 600; }
    .cg-icew__range.is-active { border-color: var(--cg-accent); background: var(--cg-accent-soft); color: var(--cg-accent-dark); }
    .cg-icew__own { display: flex; flex-wrap: wrap; align-items: flex-end; gap: .6rem; margin-top: .7rem; padding: .8rem; border-radius: var(--cg-r-sm); background: var(--cg-chalk); }
    .cg-icew__own label { flex: 1 1 9rem; color: var(--cg-ink-2); font-size: .82rem; font-weight: 600; }
    .cg-icew__own .btn { min-height: 2.4rem; }
    .cg-icew__error { flex-basis: 100%; margin: 0; color: #a32b17; font-size: .88rem; font-weight: 600; }
    .cg-icew__dates { margin: .9rem 0 .6rem; color: var(--cg-ink-2); }
    .cg-icew__dates strong { display: block; color: var(--cg-ink); }
    .cg-icew__stats { display: grid; grid-template-columns: repeat(auto-fill, minmax(8.6rem, 1fr)); gap: .5rem; margin: 0; }
    .cg-icew__stats > div { padding: .65rem .75rem; border-radius: var(--cg-r-sm); background: var(--cg-chalk); }
    .cg-icew__stats dt { color: var(--cg-ink-2); font-size: .8rem; font-weight: 600; }
    .cg-icew__stats dd { display: flex; justify-content: space-between; gap: .4rem; margin: 0; color: var(--cg-ink-2); font-size: .8rem; font-variant-numeric: tabular-nums; }
    .cg-icew__stats dd.is-now { display: block; margin-bottom: .25rem; color: var(--cg-ink); font-size: 1.35rem; font-weight: 700; }
    .cg-icew__stats dd.is-now small { color: var(--cg-stone); font-size: .78rem; font-weight: 500; }
    .cg-icew__stats dd span { white-space: nowrap; }
    @media (max-width: 575.98px) { .cg-icew__stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } .cg-icew__stats > div { padding: .6rem .45rem; } .cg-icew__stats dd:not(.is-now) { flex-wrap: wrap; gap: 0 .2rem; font-size: .74rem; } }
    .cg-icew__small { margin: .4rem 0; color: var(--cg-stone); font-size: .84rem; }
    .cg-icew__readout { position: sticky; top: calc(var(--cg-nav-h) + .4rem); z-index: 2; display: flex; flex-wrap: wrap; gap: 0 .9rem; margin: 1.2rem 0 0; padding: .5rem .75rem; border: 1px solid var(--cg-line); border-radius: var(--cg-r-sm); background: var(--cg-surface); color: var(--cg-ink-2); font-size: .86rem; }
    .cg-icew__readout strong { color: var(--cg-ink); }
    .cg-icew__legend { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; margin-bottom: .5rem; color: var(--cg-stone); font-size: .84rem; }
    .cg-icew__legend button { display: inline-flex; align-items: center; gap: .45rem; min-height: 2.1rem; padding: .15rem .7rem; border: 1px solid var(--cg-line); border-radius: 2rem; background: var(--cg-surface); color: var(--cg-stone); }
    .cg-icew__legend button.is-active { border-color: var(--cg-ink-2); color: var(--cg-ink); font-weight: 600; }
    .cg-icew__legend i { width: 1.3rem; border-top: 2px solid var(--cg-ink); }
    .cg-icew__legend i.is-last_year { border-top: 2px dashed #7a3fb0; }
    .cg-cols.is-snow { --up: #66737e; }
    .cg-cols.is-rain { --up: #1f8a8a; }
    .cg-icew__more { margin-top: 1rem; font-size: .9rem; }
    .cg-icew__more summary { min-height: 1.8rem; color: var(--cg-accent-dark); font-weight: 600; cursor: pointer; }
    .cg-icew__options { display: flex; flex-wrap: wrap; gap: .1rem 1.1rem; margin-top: .3rem; padding: .5rem .8rem; border-radius: var(--cg-r-sm); background: var(--cg-chalk); }
    .cg-icew__options label { display: inline-flex; align-items: center; gap: .4rem; min-height: 2.2rem; cursor: pointer; }
    .cg-icew__options input { margin: 0; }
    .cg-icew__table { max-height: 20rem; margin-top: .4rem; overflow: auto; font-size: .84rem; }
    .cg-icew__table table { width: 100%; font-variant-numeric: tabular-nums; }
    .cg-icew__table th, .cg-icew__table td { padding: .3rem .5rem; border-bottom: 1px solid var(--cg-line); font-weight: 400; text-align: right; white-space: nowrap; }
    .cg-icew__table thead th { font-weight: 600; white-space: normal; vertical-align: bottom; }
    .cg-icew__table th:first-child { text-align: left; }
    .cg-icew__source { margin: 1rem 0 0; color: var(--cg-stone); font-size: .76rem; }
</style>
