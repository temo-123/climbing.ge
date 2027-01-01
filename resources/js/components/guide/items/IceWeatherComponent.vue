<template>
    <!-- Ice climbing pages: weather of the last weeks + the next days, totals beside last year and
         the average, and how the ice has probably changed. Visitors choose what is shown.
         Own data (article_weather_days), no call to the weather service.
         Hidden without data and while it never freezes (summer).
         docs/FUNCTIONS_DOCS/guide/ice_weather.md -->
    <div v-if="show" class="cg-section">
        <h2 id="ice_weather">{{ $t('guide.ice_weather.title') }}</h2>

        <section class="cg-icew" :aria-label="$t('guide.ice_weather.title')">
            <div v-if="trend" class="cg-icew__trend">
                <i class="fa" :class="trend_icon" aria-hidden="true"></i>
                <div>
                    <strong>{{ $t('guide.ice_weather.now_' + trend.now) }}</strong>
                    <span v-if="trend.next">{{ $t('guide.ice_weather.next_' + trend.next) }}</span>
                </div>
            </div>

            <ul v-if="on('notes') && notes.length" class="cg-icew__notes">
                <li v-for="note in notes" :key="note.key"><i class="fa fa-info-circle" aria-hidden="true"></i> {{ note_text(note) }}</li>
            </ul>

            <div class="cg-icew__ranges d-print-none" role="group" :aria-label="$t('guide.ice_weather.period')">
                <button v-for="n in ranges" :key="n" type="button" class="cg-icew__range" :class="{ 'is-active': past === n }" :aria-pressed="past === n" @click="past = n; active = null; save()">{{ $t('guide.ice_weather.last_days', { n }) }}</button>
            </div>

            <!-- what to show: kept in the browser for the next visit -->
            <details class="cg-icew__options d-print-none">
                <summary><i class="fa fa-sliders" aria-hidden="true"></i> {{ $t('guide.ice_weather.options') }}</summary>
                <div>
                    <label v-for="o in options" :key="o"><input type="checkbox" class="form-check-input" :checked="on(o)" @change="toggle(o)" /> {{ $t('guide.ice_weather.option_' + o) }}</label>
                </div>
            </details>

            <!-- statistics of the finished days of the period, beside last year and the average -->
            <template v-if="on('statistics') && stats && stats.now">
                <p v-if="compare_text" class="cg-icew__compare">{{ compare_text }}</p>
                <div class="cg-icew__stats">
                    <table>
                        <thead><tr>
                            <th scope="col"><span class="visually-hidden">{{ $t('guide.ice_weather.option_statistics') }}</span></th>
                            <th v-for="c in columns" :key="c.key" scope="col">{{ c.label }}<small v-if="c.small">{{ c.small }}</small></th>
                        </tr></thead>
                        <tbody>
                            <tr v-for="r in stat_rows" :key="r.key">
                                <th scope="row">{{ r.label }}<small v-if="r.unit">, {{ r.unit }}</small></th>
                                <td v-for="c in columns" :key="c.key">{{ r.temp ? signed(stats[c.key][r.key]) : num(stats[c.key][r.key]) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>

            <template v-if="on('chart')">
            <div class="cg-icew__legend" aria-hidden="true">
                <span><i class="is-cold"></i>{{ $t('guide.ice_weather.below_zero') }}</span>
                <span><i class="is-warm"></i>{{ $t('guide.ice_weather.above_zero') }}</span>
                <span v-if="lines.last_year"><i class="is-last"></i>{{ $t('guide.ice_weather.last_year') }}</span>
                <span v-if="lines.average"><i class="is-average"></i>{{ $t('guide.ice_weather.average') }}</span>
                <span v-if="on('forecast')"><i class="is-future"></i>{{ $t('guide.ice_weather.forecast') }}</span>
            </div>

            <!-- the day under the pointer; today until then -->
            <p class="cg-icew__readout" aria-live="polite">
                <template v-if="shown_day">
                    <strong>{{ day_label(shown_day.date, true) }}</strong>
                    <span>{{ degrees(shown_day.t_min) }} … {{ degrees(shown_day.t_max) }} °C</span>
                    <span v-if="on('snow')">{{ $t('guide.ice_weather.snow') }} {{ num(shown_day.snow_cm) }} {{ $t('guide.ice_weather.cm') }}</span>
                    <span v-if="on('rain')">{{ $t('guide.ice_weather.rain') }} {{ num(shown_day.rain_mm) }} {{ $t('guide.ice_weather.mm') }}</span>
                    <span v-if="lines.last_year && has(shown_day.last_year)">{{ $t('guide.ice_weather.last_year') }} {{ signed(shown_day.last_year) }} °C</span>
                    <span v-if="lines.average && has(shown_day.average)">{{ $t('guide.ice_weather.average') }} {{ signed(shown_day.average) }} °C</span>
                </template>
            </p>

            <div ref="plot" class="cg-icew__plot">
                <svg v-if="width" :width="width" :height="H" role="img" :aria-label="$t('guide.ice_weather.chart_label')" tabindex="0"
                    @pointermove="point" @pointerdown="point" @pointerleave="leave" @keydown.left.prevent="move(-1)" @keydown.right.prevent="move(1)" @blur="active = null">
                    <rect v-if="future_x !== null" class="future" :x="future_x" y="0" :width="width - future_x" :height="H - AXIS" />
                    <rect v-if="active !== null && bars[active]" class="hover" :x="bars[active].slot" y="0" :width="slot" :height="H - AXIS" />

                    <g v-for="t in scale.ticks" :key="t">
                        <line class="grid" :class="{ 'is-zero': t === 0 }" :x1="LEFT" :x2="width" :y1="ty(t)" :y2="ty(t)" />
                        <text :x="LEFT - 6" :y="ty(t) + 4" text-anchor="end">{{ degrees(t) }}°</text>
                    </g>
                    <line v-if="on('snow')" class="grid" :x1="LEFT" :x2="width" :y1="SNOW_BASE" :y2="SNOW_BASE" />
                    <line v-if="on('rain')" class="grid" :x1="LEFT" :x2="width" :y1="RAIN_BASE" :y2="RAIN_BASE" />

                    <g v-for="b in bars" :key="b.date">
                        <rect v-if="b.warm" class="warm" :x="b.x" :y="b.warm.y" :width="bar" :height="b.warm.h" :rx="radius" />
                        <rect v-if="b.cold" class="cold" :x="b.x" :y="b.cold.y" :width="bar" :height="b.cold.h" :rx="radius" />
                        <rect v-if="on('snow') && b.snow" class="snow" :x="b.x" :y="SNOW_BASE - b.snow" :width="bar" :height="b.snow" />
                        <rect v-if="on('rain') && b.rain" class="rain" :x="b.x" :y="RAIN_BASE - b.rain" :width="bar" :height="b.rain" />
                        <text v-if="b.label" :x="b.slot + slot / 2" :y="H - 5" :text-anchor="b.anchor">{{ b.label }}</text>
                    </g>
                    <!-- daily means; the white line under each keeps it readable over the bars -->
                    <g v-for="(path, name) in lines" :key="name">
                        <path class="halo" :d="path" />
                        <path class="line" :class="'is-' + name" :d="path" />
                    </g>
                    <text v-if="on('snow')" :x="LEFT + 4" :y="SNOW_BASE - ROW + 4" class="row">{{ $t('guide.ice_weather.snow') }} ({{ $t('guide.ice_weather.max') }} {{ num(max_snow) }} {{ $t('guide.ice_weather.cm') }})</text>
                    <text v-if="on('rain')" :x="LEFT + 4" :y="RAIN_BASE - ROW + 4" class="row">{{ $t('guide.ice_weather.rain') }} ({{ $t('guide.ice_weather.max') }} {{ num(max_rain) }} {{ $t('guide.ice_weather.mm') }})</text>
                </svg>
            </div>

            </template>

            <details v-if="on('table')" class="cg-icew__table">
                <summary>{{ $t('guide.ice_weather.table') }}</summary>
                <div>
                    <table>
                        <thead><tr>
                            <th scope="col">{{ $t('guide.ice_weather.day') }}</th>
                            <th scope="col">{{ $t('guide.ice_weather.min_max') }}</th>
                            <th v-if="lines.last_year" scope="col">{{ $t('guide.ice_weather.last_year') }}, °C</th>
                            <th v-if="lines.average" scope="col">{{ $t('guide.ice_weather.average') }}, °C</th>
                            <th v-if="on('snow')" scope="col">{{ $t('guide.ice_weather.snow') }}, {{ $t('guide.ice_weather.cm') }}</th>
                            <th v-if="on('rain')" scope="col">{{ $t('guide.ice_weather.rain') }}, {{ $t('guide.ice_weather.mm') }}</th>
                        </tr></thead>
                        <tbody>
                            <tr v-for="d in newest_first" :key="d.date">
                                <th scope="row">{{ day_label(d.date, true) }}</th>
                                <td>{{ degrees(d.t_min) }} … {{ degrees(d.t_max) }}</td>
                                <td v-if="lines.last_year">{{ has(d.last_year) ? signed(d.last_year) : '–' }}</td>
                                <td v-if="lines.average">{{ has(d.average) ? signed(d.average) : '–' }}</td>
                                <td v-if="on('snow')">{{ num(d.snow_cm) }}</td>
                                <td v-if="on('rain')">{{ num(d.rain_mm) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </details>

            <p class="cg-icew__warning"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> {{ $t('guide.ice_weather.disclaimer') }}</p>
            <p class="cg-icew__source">
                {{ $t('guide.ice_weather.updated', { time: updated }) }} ·
                <a href="https://open-meteo.com/" target="_blank" rel="noopener">{{ $t('guide.ice_weather.source') }}</a>
            </p>
        </section>
    </div>
</template>

<script>
    import { days_in_range, temp_scale, degrees, line_path, OPTIONS, load_view, save_view } from '../../../services/guide/iceWeather.js'

    export default {
        name: 'IceWeather',
        props: {
            article_id: { type: [Number, String], required: true },
            // options (services/guide/iceWeather.js OPTIONS) this place never shows, e.g. ['table', 'rain']
            without: { type: Array, default: () => [] },
        },
        data() {
            return {
                weather: null,
                past: 30,
                hidden: [],        // options the visitor switched off
                ranges: [14, 30, 90],
                active: null,      // index of the day under the pointer
                width: 0,
                observer: null,
                // chart geometry: temperature panel, snow row, rain row, dates
                LEFT: 38, TEMP: 170, ROW: 46, AXIS: 22,
            };
        },
        computed: {
            show() { return !!(this.weather && this.weather.available && this.weather.days.some(d => d.t_min < 0)); },
            chart_shown() { return this.show && this.on('chart'); },
            trend() { return this.weather.trend; },
            notes() { return this.weather.notes || []; },
            trend_icon() { return { growing: 'fa-snowflake-o', melting: 'fa-tint', stable: 'fa-arrows-h', little: 'fa-sun-o' }[this.trend.now]; },
            lang() { return this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB'; },
            options() {
                return OPTIONS.filter(o => !this.without.includes(o)
                    && (!['last_year', 'average'].includes(o) || this.ranges.some(n => this.weather.statistics?.[n]?.[o])));
            },
            days() {
                const days = days_in_range(this.weather.days, this.weather.today, this.past);
                return this.on('forecast') ? days : days.filter(d => d.date <= this.weather.today);
            },
            newest_first() { return [...this.days].reverse(); },
            stats() { return this.weather.statistics?.[this.past]; },
            columns() {
                const t = (k) => this.$t('guide.ice_weather.' + k);
                const list = [{ key: 'now', label: t('this_period') }];
                if (this.on('last_year') && this.stats.last_year) list.push({ key: 'last_year', label: t('last_year') });
                if (this.on('average') && this.stats.average) list.push({ key: 'average', label: t('average'), small: this.stats.years.join('–') });
                return list;
            },
            stat_rows() {
                const t = (k) => this.$t('guide.ice_weather.' + k);
                return [
                    { key: 't_mean', label: t('mean'), unit: '°C', temp: true },
                    { key: 'frost', label: t('frost_days'), unit: '' },
                    { key: 'thaw', label: t('thaw_days'), unit: '' },
                    { key: 't_min', label: t('coldest'), unit: '°C', temp: true },
                    { key: 't_max', label: t('warmest'), unit: '°C', temp: true },
                    ...(this.on('snow') ? [{ key: 'snow', label: t('snow'), unit: t('cm') }] : []),
                    ...(this.on('rain') ? [{ key: 'rain', label: t('rain'), unit: t('mm') }] : []),
                ];
            },
            // "3.1° warmer than average, 1.2° colder than last year"
            compare_text() {
                return this.columns.slice(1).reverse().map(c => {
                    const diff = Math.round((this.stats.now.t_mean - this.stats[c.key].t_mean) * 10) / 10;
                    const how = Math.abs(diff) < 0.5 ? 'same' : (diff > 0 ? 'warmer' : 'colder');
                    return this.$t('guide.ice_weather.' + how + '_' + c.key, { n: this.num(Math.abs(diff)) });
                }).join(' · ');
            },
            // {last_year: path, average: path}: only the lines that are on and have data
            lines() {
                const lines = {};
                ['last_year', 'average'].forEach(k => {
                    if (!this.options.includes(k) || !this.on(k) || !this.days.some(d => this.has(d[k]))) return;
                    lines[k] = line_path(this.days.map((d, i) => this.has(d[k]) ? [this.LEFT + (i + 0.5) * this.slot, this.ty(d[k])] : null));
                });
                return lines;
            },
            shown_day() { return this.active !== null ? this.days[this.active] : this.days.find(d => d.date === this.weather.today); },
            updated() {
                // Georgian time, like the days themselves
                const [date, time] = new Date(this.weather.updated_at).toLocaleString('sv-SE', { timeZone: 'Asia/Tbilisi' }).split(' ');
                return this.day_label(date) + ', ' + time.slice(0, 5);
            },

            SNOW_BASE() { return this.TEMP + (this.on('snow') ? 14 + this.ROW : 0); },
            RAIN_BASE() { return this.SNOW_BASE + (this.on('rain') ? 16 + this.ROW : 0); },
            H() { return this.RAIN_BASE + this.AXIS; },
            scale() { return temp_scale(this.days); },
            slot() { return (this.width - this.LEFT) / Math.max(1, this.days.length); },
            bar() { return Math.max(1, Math.min(24, this.slot - 2)); },
            radius() { return Math.min(2, this.bar / 2); },
            max_snow() { return Math.max(0, ...this.days.map(d => d.snow_cm)); },
            max_rain() { return Math.max(0, ...this.days.map(d => d.rain_mm)); },
            future_x() {
                const i = this.days.findIndex(d => d.date > this.weather.today);
                return i === -1 ? null : this.LEFT + i * this.slot;
            },
            bars() {
                const room = this.ROW - 14;   // the row's name sits above its bars
                const every = Math.max(1, Math.ceil(56 / this.slot));
                const today = this.days.findIndex(d => d.date === this.weather.today);
                return this.days.map((d, i) => {
                    const slot = this.LEFT + i * this.slot;
                    const part = (from, to) => to > from ? { y: this.ty(to), h: Math.max(1, this.ty(from) - this.ty(to)) } : null;
                    const row = (v, max) => v > 0 ? Math.max(2, v / Math.max(max, 1) * room) : 0;
                    const x = slot + this.slot / 2;
                    return {
                        date: d.date, slot, x: x - this.bar / 2,
                        warm: part(Math.max(0, d.t_min), d.t_max),
                        cold: part(d.t_min, Math.min(0, d.t_max)),
                        snow: row(d.snow_cm, this.max_snow),
                        rain: row(d.rain_mm, this.max_rain),
                        // counted from today, so "today" always has its label
                        label: (i - today) % every ? '' : (i === today ? this.$t('guide.ice_weather.today') : this.day_label(d.date)),
                        anchor: x > this.width - 24 ? 'end' : (x < this.LEFT + 16 ? 'start' : 'middle'),
                    };
                });
            },
        },
        watch: {
            article_id() { this.load(); },
            // the chart can be switched off and on again: measure its new box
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
            degrees,
            has(v) { return v !== null && v !== undefined; },
            on(option) { return !this.without.includes(option) && !this.hidden.includes(option); },
            toggle(option) {
                this.hidden = this.hidden.includes(option) ? this.hidden.filter(o => o !== option) : [...this.hidden, option];
                this.active = null;
                this.save();
            },
            save() { save_view({ past: this.past, hidden: this.hidden }); },
            signed(t) { return (t > 0 ? '+' : (t < 0 ? '−' : '')) + this.num(Math.abs(t)); },
            load() {
                this.weather = null;
                const id = this.article_id;
                axios.get('/get_ice_weather/' + id)
                    .then(r => { if (id === this.article_id) this.weather = r.data; })
                    .catch(() => {});   // an extra block: the page works without it
            },
            watch_width() {
                if (this.observer) this.observer.disconnect();
                if (!this.$refs.plot) return;
                this.width = this.$refs.plot.clientWidth;
                this.observer = new ResizeObserver(e => { this.width = Math.floor(e[0].contentRect.width); });
                this.observer.observe(this.$refs.plot);
            },
            ty(t) {
                const { min, max } = this.scale;
                return 8 + (max - t) / (max - min) * (this.TEMP - 16);
            },
            point(e) {
                const x = e.clientX - e.currentTarget.getBoundingClientRect().left - this.LEFT;
                this.active = Math.max(0, Math.min(this.days.length - 1, Math.floor(x / this.slot)));
            },
            leave(e) { if (e.pointerType === 'mouse') this.active = null; },   // a tapped day stays
            move(step) {
                const from = this.active !== null ? this.active : this.days.findIndex(d => d.date === this.weather.today);
                this.active = Math.max(0, Math.min(this.days.length - 1, from + step));
            },
            day_label(date, weekday = false) {
                // own names: Chrome has no Georgian dates, 'ka-GE' comes out in English there
                const d = new Date(date + 'T12:00:00');
                const name = (key, i) => this.$t('guide.ice_weather.' + key).split(',')[i];
                return (weekday ? name('weekdays', d.getDay()) + ' ' : '') + d.getDate() + ' ' + name('months', d.getMonth());
            },
            num(n) { return Number(n).toLocaleString(this.lang, { maximumFractionDigits: 1 }); },
            note_text(note) {
                return this.$t('guide.ice_weather.note_' + note.key, { n: note.n !== undefined ? this.num(note.n) : '', date: note.date ? this.day_label(note.date, true) : '' });
            },
        },
    };
</script>

<style scoped>
    .cg-icew { --cold: #2a78b8; --warm: #d9652b; --last: #7a3fb0; margin: .25rem 0 1.5rem; padding: 1.1rem; background: var(--cg-surface); border: 1px solid var(--cg-line); border-radius: var(--cg-r-lg); box-shadow: var(--cg-shadow-sm); }
    .cg-icew__trend { display: flex; align-items: center; gap: .85rem; margin-bottom: .75rem; }
    .cg-icew__trend > .fa { flex: none; display: grid; place-items: center; width: 2.6rem; height: 2.6rem; border-radius: 50%; background: var(--cg-accent-soft); color: var(--cg-accent-dark); font-size: 1.2rem; }
    .cg-icew__trend strong { display: block; color: var(--cg-ink); font-size: 1.1rem; line-height: 1.3; }
    .cg-icew__trend span { color: var(--cg-stone); font-size: .92rem; }
    .cg-icew__notes { margin: 0 0 1rem; padding: 0; list-style: none; color: var(--cg-ink-2); font-size: .92rem; }
    .cg-icew__notes li { padding: .15rem 0; }
    .cg-icew__notes .fa { margin-right: .3rem; color: var(--cg-muted); }
    .cg-icew__ranges { display: flex; flex-wrap: wrap; gap: .4rem; margin-bottom: .9rem; }
    .cg-icew__range { min-height: 2.25rem; padding: .3rem .85rem; border: 1px solid var(--cg-line); border-radius: 2rem; background: var(--cg-surface); color: var(--cg-ink-2); font-size: .85rem; font-weight: 600; }
    .cg-icew__range.is-active { border-color: var(--cg-accent); background: var(--cg-accent-soft); color: var(--cg-accent-dark); }
    .cg-icew__options { margin-bottom: .9rem; font-size: .88rem; }
    .cg-icew__options summary { color: var(--cg-accent-dark); font-weight: 600; cursor: pointer; }
    .cg-icew__options > div { display: flex; flex-wrap: wrap; gap: .1rem 1.1rem; margin-top: .4rem; padding: .5rem .8rem; border-radius: var(--cg-r-sm); background: var(--cg-chalk); }
    .cg-icew__options label { display: inline-flex; align-items: center; gap: .4rem; min-height: 2.2rem; cursor: pointer; }
    .cg-icew__options input { margin: 0; }
    .cg-icew__compare { margin: 0 0 .5rem; color: var(--cg-ink); font-weight: 600; }
    .cg-icew__stats { margin-bottom: 1rem; overflow-x: auto; }
    .cg-icew__stats table { width: 100%; }
    .cg-icew__stats th, .cg-icew__stats td { padding: .4rem .5rem; border-bottom: 1px solid var(--cg-line); text-align: right; vertical-align: bottom; }
    .cg-icew__stats th { color: var(--cg-stone); font-size: .82rem; font-weight: 600; }
    .cg-icew__stats tbody th { padding-left: 0; text-align: left; vertical-align: middle; }
    .cg-icew__stats td { color: var(--cg-ink-2); font-variant-numeric: tabular-nums; white-space: nowrap; }
    .cg-icew__stats td:nth-child(2) { color: var(--cg-ink); font-size: 1.05rem; font-weight: 700; }
    .cg-icew__stats small { color: var(--cg-stone); font-size: .76rem; font-weight: 500; }
    .cg-icew__stats thead small { display: block; white-space: nowrap; }
    @media (max-width: 575.98px) {
        .cg-icew__stats th, .cg-icew__stats td { padding: .4rem .25rem; }
        .cg-icew__stats th { font-size: .74rem; }
        .cg-icew__stats small { font-size: .7rem; }
        .cg-icew__stats td { font-size: .92rem; }
    }
    .cg-icew__legend { display: flex; flex-wrap: wrap; gap: .3rem 1rem; color: var(--cg-stone); font-size: .8rem; }
    .cg-icew__legend i { display: inline-block; width: .75rem; height: .75rem; margin-right: .35rem; border-radius: 3px; vertical-align: -1px; }
    .cg-icew__legend .is-cold { background: var(--cold); }
    .cg-icew__legend .is-warm { background: var(--warm); }
    .cg-icew__legend .is-last, .cg-icew__legend .is-average { width: 1.3rem; height: 0; border-top: 2px solid var(--cg-ink); border-radius: 0; vertical-align: 4px; }
    .cg-icew__legend .is-last { border-top: 2px dashed var(--last); }
    .cg-icew__legend .is-future { background: var(--cg-chalk-2); border: 1px solid var(--cg-line); }
    .cg-icew__readout { display: flex; flex-wrap: wrap; gap: 0 .9rem; min-height: 1.5em; margin: .4rem 0; color: var(--cg-ink-2); font-size: .88rem; }
    .cg-icew__plot svg { display: block; touch-action: pan-y; }
    .cg-icew__plot svg:focus-visible { outline: 2px solid var(--cg-accent); outline-offset: 3px; }
    .cg-icew__plot text { fill: var(--cg-stone); font-size: 11px; }
    .cg-icew__plot .grid { stroke: var(--cg-line); stroke-width: 1; }
    .cg-icew__plot .grid.is-zero { stroke: var(--cg-stone); }
    .cg-icew__plot .future { fill: var(--cg-chalk-2); opacity: .6; }
    .cg-icew__plot path { fill: none; stroke-linejoin: round; stroke-linecap: round; }
    .cg-icew__plot .halo { stroke: var(--cg-surface); stroke-width: 5; opacity: .85; }
    .cg-icew__plot .line { stroke: var(--cg-ink); stroke-width: 2; }
    .cg-icew__plot .line.is-last_year { stroke: var(--last); stroke-dasharray: 5 4; }
    .cg-icew__plot .hover { fill: var(--cg-ink); opacity: .07; }
    .cg-icew__plot .cold, .cg-icew__plot .rain { fill: var(--cold); }
    .cg-icew__plot .warm { fill: var(--warm); }
    .cg-icew__plot .snow { fill: var(--cg-muted); }
    .cg-icew__table { margin-top: .9rem; font-size: .88rem; }
    .cg-icew__table summary { color: var(--cg-accent-dark); font-weight: 600; cursor: pointer; }
    .cg-icew__table > div { max-height: 20rem; margin-top: .5rem; overflow: auto; }
    .cg-icew__table table { width: 100%; font-variant-numeric: tabular-nums; }
    .cg-icew__table th, .cg-icew__table td { padding: .3rem .5rem; border-bottom: 1px solid var(--cg-line); font-weight: 400; text-align: right; }
    .cg-icew__table thead th { font-weight: 600; }
    .cg-icew__table th:first-child { text-align: left; }
    .cg-icew__warning { margin: 1rem 0 .4rem; padding: .6rem .8rem; border-radius: var(--cg-r-sm); background: #fff6e5; color: #6b4a00; font-size: .85rem; }
    .cg-icew__source { margin: 0; color: var(--cg-stone); font-size: .76rem; }
</style>
