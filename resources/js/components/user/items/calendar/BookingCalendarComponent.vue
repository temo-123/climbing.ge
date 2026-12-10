<template>
    <!-- The one booking calendar of the user panel (docs/FRONTEND/FRONTEND.md#booking-calendar):
         a month grid, Monday first; every day of every trip as a bar (green confirmed, yellow
         waiting), today as a pill, days off striped, group size per day. A bar → @open(id).
           mode="view"   just look (reservations dashboard — admin page and Guide page)
           mode="day"    pick a day → @select(date) (Trip tools sheet, reservations calendar modal)
           mode="range"  pick from → to → @range({ from, to }) (Trip tools days off)
         events: [{ id, name, start: 'YYYY-MM-DD', days, persons, confirmed, guide? }]
                 = get_*_reservation_stats().calendar, or map your rows to that shape.
                 Optional per event: tone (ok | warn | danger | info | muted — else from
                 `confirmed`), count (instead of persons), title (tooltip), kind (any tag you
                 get back in @open(id, event)).
         legend: [{ tone, label }] replaces the confirmed / waiting legend; count_icon: the
                 day's count icon (fa-user = guests, fa-cube = gear pieces…)
         offs:   [{ date_from, date_to, note }]
         day_list: view mode → a click on a day picks it and the day's bookings are listed
                 under the grid (each opens @open); starts on today. Pages that show their own
                 day (Trip tools sheet) use mode="day" instead.
         filter: { field: 'guide_id', label: 'guide', all: 'All guides', title } → a select
                 built from the events (hidden with < 2 options); @filter(value) when changed
         slots:  #title (left of the month switcher), #tools (right) -->
    <section class="tc">
        <header class="tc__head">
            <slot name="title" />
            <div class="tc__nav">
                <button type="button" class="btn btn-sm btn-outline-secondary" :aria-label="$t('shop.tour.schedule.prev')" @click="shift(-1)"><i class="fa fa-chevron-left" aria-hidden="true"></i></button>
                <strong>{{ month_title }}</strong>
                <button type="button" class="btn btn-sm btn-outline-secondary" :aria-label="$t('shop.tour.schedule.next')" @click="shift(1)"><i class="fa fa-chevron-right" aria-hidden="true"></i></button>
                <button type="button" class="btn btn-sm btn-link" @click="go_today">{{ $t('admin.tour_dashboard.today') }}</button>
            </div>
            <div class="tc__tools">
                <select v-if="filter && filter_options.length > 1" v-model="filter_value" class="form-select form-select-sm tc__filter" :aria-label="filter.title || filter.all">
                    <option value="">{{ filter.all }}</option>
                    <option v-for="o in filter_options" :key="o.value" :value="o.value">{{ o.label }}</option>
                </select>
                <slot name="tools" />
            </div>
        </header>

        <p v-if="mode === 'range'" class="tc__prompt" aria-live="polite">
            <i class="fa fa-hand-pointer-o" aria-hidden="true"></i>
            <template v-if="!from">{{ $t('admin.tour_trip_tools.cal_pick_from') }}</template>
            <template v-else-if="!to">{{ $t('admin.tour_trip_tools.cal_pick_to', { day: nice(from) }) }}</template>
            <template v-else>{{ $t('admin.tour_trip_tools.cal_picked', { from: nice(from), to: nice(to) }) }} <button type="button" class="btn btn-link btn-sm p-0 ms-1" @click="clear">{{ $t('admin.tour_trip_tools.cal_clear') }}</button></template>
        </p>

        <div class="tc__wd"><span v-for="w in weekday_heads" :key="w">{{ w }}</span></div>
        <div class="tc__days" :class="{ 'is-loading': loading }">
            <div
                v-for="cell in cells"
                :key="cell.key"
                class="tc__day"
                :class="{
                    'is-other': !cell.in_month,
                    'is-today': cell.today,
                    'is-selected': (mode === 'day' && cell.key === selected) || (day_list && mode === 'view' && cell.key === picked),
                    'is-range': in_range(cell.key),
                    'is-edge': cell.key === from || cell.key === to,
                    'is-off': !!cell.off,
                    'is-disabled': cell.disabled,
                    'has-trips': cell.events.length,
                    'is-static': static_days,
                }"
                :role="static_days ? null : 'button'"
                :tabindex="static_days || cell.disabled ? -1 : 0"
                :aria-label="cell_label(cell)"
                :aria-pressed="(mode === 'day' && cell.key === selected) || (day_list && cell.key === picked) || cell.key === from || cell.key === to ? 'true' : 'false'"
                @click="pick(cell)"
                @keydown.enter.prevent="pick(cell)"
                @keydown.space.prevent="pick(cell)"
            >
                <span class="tc__top">
                    <span class="tc__num">{{ cell.day }}</span>
                    <span v-if="cell.persons" class="tc__persons"><i class="fa" :class="count_icon" aria-hidden="true"></i> {{ cell.persons }}</span>
                </span>
                <span v-if="cell.off" class="tc__off" :title="cell.off.note || ''"><i class="fa fa-moon-o" aria-hidden="true"></i> {{ $t('admin.tour_trip_tools.cal_day_off') }}</span>
                <button
                    v-for="ev in cell.events.slice(0, max_bars)"
                    :key="(ev.kind || '') + ev.id"
                    type="button"
                    class="tc__ev"
                    :class="['is-' + tone(ev), { 'is-cont': !ev.first }]"
                    :title="ev_title(ev)"
                    @click.stop="$emit('open', ev.id, ev)"
                >
                    <template v-if="ev.first">{{ ev.name || ('#' + ev.id) }}<template v-if="amount(ev)"> · {{ amount(ev) }}</template></template>
                    <template v-else>&nbsp;</template>
                </button>
                <span v-if="cell.events.length > max_bars" class="tc__more">+{{ cell.events.length - max_bars }}</span>
            </div>
        </div>

        <!-- the picked day's bookings (day_list) -->
        <div v-if="day_list && mode === 'view' && picked" class="tc__daylist" aria-live="polite">
            <div class="tc__daylist-head">
                <strong>{{ long_day(picked) }}</strong>
                <span v-if="picked_events.length" class="tc__daylist-n">
                    {{ $t('admin.calendar.day_count', { n: picked_events.length }) }}<template v-if="picked_total"> · <i class="fa" :class="count_icon" aria-hidden="true"></i> {{ picked_total }}</template>
                </span>
            </div>
            <p v-if="!picked_events.length" class="tc__daylist-none">{{ $t('admin.calendar.day_none') }}</p>
            <ul v-else class="tc__daylist-list">
                <li v-for="ev in picked_events" :key="(ev.kind || '') + ev.id">
                    <button type="button" class="tc__item" :class="'is-' + tone(ev)" @click="$emit('open', ev.id, ev)">
                        <span class="tc__item-main">
                            <strong>{{ ev.name || ('#' + ev.id) }}</strong>
                            <small v-if="ev.tour">{{ ev.tour }}</small>
                        </span>
                        <span class="tc__item-meta">
                            <span v-if="amount(ev)"><i class="fa" :class="ev.kind === 'rental' ? 'fa-cube' : count_icon" aria-hidden="true"></i> {{ amount(ev) }}</span>
                            <span v-if="ev.days > 1">{{ $t('admin.tour_trip_tools.day_n', { n: ev.day_n, of: ev.days }) }}</span>
                            <span v-if="ev.guide"><i class="fa fa-compass" aria-hidden="true"></i> {{ ev.guide }}</span>
                            <span class="tc__item-state">{{ tone_label(ev) }}</span>
                        </span>
                        <i class="fa fa-chevron-right tc__item-go" aria-hidden="true"></i>
                    </button>
                </li>
            </ul>
        </div>

        <footer class="tc__legend">
            <template v-if="legend">
                <span v-for="l in legend" :key="l.tone + l.label"><i :class="'is-' + l.tone"></i> {{ l.label }}</span>
            </template>
            <template v-else>
                <span><i class="is-ok"></i> {{ $t('admin.tour_dashboard.confirmed') }}</span>
                <span><i class="is-warn"></i> {{ $t('admin.tour_dashboard.waiting') }}</span>
            </template>
            <span v-if="mode === 'day' || (day_list && mode === 'view')"><i class="is-sel"></i> {{ $t('admin.tour_trip_tools.cal_selected') }}</span>
            <span v-if="offs.length"><i class="is-off"></i> {{ $t('admin.tour_trip_tools.cal_day_off') }}</span>
            <span class="tc__hint">{{ hint || (mode === 'day' ? $t('admin.tour_trip_tools.cal_hint_day') : mode === 'range' ? $t('admin.tour_trip_tools.cal_hint_range') : day_list ? $t('admin.calendar.hint_day_list') : '') }}</span>
        </footer>
    </section>
</template>

<script>
const pad = n => String(n).padStart(2, '0')
const ymd = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
const parse = s => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(s || '')); return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null }

export default {
    name: 'BookingCalendarComponent',
    props: {
        mode: { type: String, default: 'view' },         // view | day | range
        events: { type: Array, default: () => [] },
        offs: { type: Array, default: () => [] },
        selected: { type: String, default: '' },          // day mode: YYYY-MM-DD
        from: { type: String, default: '' },              // range mode
        to: { type: String, default: '' },
        min: { type: String, default: '' },               // days before it can't be picked
        loading: { type: Boolean, default: false },
        hint: { type: String, default: '' },              // replaces the legend's hint
        legend: { type: Array, default: null },           // [{ tone, label }]
        count_icon: { type: String, default: 'fa-user' },
        day_list: { type: Boolean, default: false },      // view mode: list the picked day's bookings
        filter: { type: Object, default: null },          // { field, label, all, title }
    },
    emits: ['select', 'open', 'range', 'filter'],
    data() {
        const start = parse(this.selected) || parse(this.from) || new Date()
        return { view: new Date(start.getFullYear(), start.getMonth(), 1), max_bars: 3, picked: ymd(new Date()), filter_value: '' }
    },
    computed: {
        static_days() { return this.mode === 'view' && !this.day_list },
        // the select's options: every distinct value of filter.field in the events
        filter_options() {
            if (!this.filter) return []
            const seen = {}
            this.events.forEach(e => {
                const v = e[this.filter.field]
                if (v !== null && v !== undefined && v !== '' && !seen[v]) seen[v] = { value: String(v), label: e[this.filter.label || this.filter.field] || ('#' + v) }
            })
            return Object.values(seen).sort((a, b) => String(a.label).localeCompare(String(b.label)))
        },
        shown_events() {
            if (!this.filter || !this.filter_value) return this.events
            return this.events.filter(e => String(e[this.filter.field]) === this.filter_value)
        },
        picked_events() { return this.by_day[this.picked] || [] },
        picked_total() { return this.picked_events.reduce((s, e) => s + (e.kind === 'rental' ? 0 : (Number(this.amount(e)) || 0)), 0) },
        locale() { return this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB' },
        month_title() { return this.view.toLocaleDateString(this.locale, { month: 'long', year: 'numeric' }) },
        weekday_heads() { return [1, 2, 3, 4, 5, 6, 0].map(d => new Date(2024, 0, 7 + d).toLocaleDateString(this.locale, { weekday: 'short' })) },
        // every day of every trip → { 'YYYY-MM-DD': [event…] } (same as the dashboard)
        by_day() {
            const map = {}
            this.shown_events.forEach(r => {
                const start = parse(r.start)
                if (!start) return
                for (let i = 0; i < Math.max(1, r.days || 1); i++) {
                    const d = new Date(start.getFullYear(), start.getMonth(), start.getDate() + i)
                    ;(map[ymd(d)] = map[ymd(d)] || []).push({ ...r, first: i === 0 || d.getDay() === 1, day_n: i + 1 })
                }
            })
            Object.values(map).forEach(list => list.sort((a, b) => a.start < b.start ? -1 : a.start > b.start ? 1 : a.id - b.id))
            return map
        },
        off_by_day() {
            const map = {}
            this.offs.forEach(o => {
                const a = parse(o.date_from), b = parse(o.date_to) || a
                if (!a) return
                for (let d = new Date(a); d <= b; d.setDate(d.getDate() + 1)) map[ymd(d)] = o
            })
            return map
        },
        cells() {
            const first = this.view
            const start = new Date(first.getFullYear(), first.getMonth(), 1 - ((first.getDay() + 6) % 7))
            const today = ymd(new Date())
            return Array.from({ length: 42 }, (_, i) => {
                const d = new Date(start.getFullYear(), start.getMonth(), start.getDate() + i)
                const key = ymd(d)
                const events = this.by_day[key] || []
                return {
                    key, date: d, day: d.getDate(),
                    in_month: d.getMonth() === first.getMonth(),
                    today: key === today,
                    events,
                    persons: events.reduce((s, e) => s + (Number(this.amount(e)) || 0), 0),
                    off: this.off_by_day[key] || null,
                    disabled: !!(this.min && key < this.min),
                }
            })
        },
    },
    watch: {
        // the page changed the day (◀ ▶, Today) → show its month
        selected(v) { this.show_month(v) },
        filter_value(v) { this.$emit('filter', v) },
        from(v) { if (v && !this.to) this.show_month(v) },
    },
    methods: {
        show_month(v) {
            const d = parse(v)
            if (d && (d.getMonth() !== this.view.getMonth() || d.getFullYear() !== this.view.getFullYear())) this.view = new Date(d.getFullYear(), d.getMonth(), 1)
        },
        shift(n) { this.view = new Date(this.view.getFullYear(), this.view.getMonth() + n, 1) },
        go_today() {
            const t = new Date()
            this.view = new Date(t.getFullYear(), t.getMonth(), 1)
            if (this.mode === 'day') this.$emit('select', ymd(t))
            if (this.day_list) this.picked = ymd(t)
        },
        pick(cell) {
            if (cell.disabled || this.static_days) return
            if (this.mode === 'view') {
                this.picked = cell.key
                if (!cell.in_month) this.show_month(cell.key)
                return
            }
            if (this.mode === 'day') {
                this.$emit('select', cell.key)
                if (!cell.in_month) this.show_month(cell.key)
                return
            }
            // range: from → to (a day before "from" starts again)
            if (!this.from || this.to || cell.key < this.from) this.$emit('range', { from: cell.key, to: '' })
            else this.$emit('range', { from: this.from, to: cell.key })
        },
        clear() { this.$emit('range', { from: '', to: '' }) },
        in_range(key) { return this.mode === 'range' && this.from && this.to && key >= this.from && key <= this.to },
        nice(s) { const d = parse(s); return d ? d.toLocaleDateString(this.locale, { weekday: 'short', day: 'numeric', month: 'short' }) : s },
        tone(ev) { return ev.tone || (ev.confirmed ? 'ok' : 'warn') },
        // the legend's word for an event's colour (confirmed / waiting / overdue…)
        tone_label(ev) {
            const t = this.tone(ev)
            const l = (this.legend || []).find(x => x.tone === t)
            if (l) return l.label
            return t === 'ok' ? this.$t('admin.tour_dashboard.confirmed') : t === 'warn' ? this.$t('admin.tour_dashboard.waiting') : ''
        },
        long_day(s) { const d = parse(s); return d ? d.toLocaleDateString(this.locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) : s },
        amount(ev) { return ev.count !== undefined ? ev.count : ev.persons },
        ev_title(ev) {
            if (ev.title) return ev.title
            return (ev.name || '#' + ev.id) + ' · ' + this.$t('admin.tour_trip_tools.persons_n', { n: ev.persons })
                + ' · ' + this.$t('admin.tour_trip_tools.day_n', { n: ev.day_n, of: ev.days })
                + (ev.guide ? ' · ' + ev.guide : '') + ' · ' + (ev.confirmed ? this.$t('admin.tour_dashboard.confirmed') : this.$t('admin.tour_dashboard.waiting'))
        },
        cell_label(cell) {
            let s = cell.date.toLocaleDateString(this.locale, { weekday: 'long', day: 'numeric', month: 'long' })
            if (cell.events.length) s += ' · ' + this.$t('admin.tour_trip_tools.card_bookings', { n: cell.events.length })
            if (cell.off) s += ' · ' + this.$t('admin.tour_trip_tools.cal_day_off')
            return s
        },
    },
}
</script>

<style scoped>
/* the reservations dashboard calendar (ReservationsDashboardComponent), clickable days */
.tc__head :deep(h3) { display: flex; align-items: center; gap: .45rem; margin: 0; font-size: .82rem; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; color: var(--cg-stone); }
.tc__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; margin-bottom: .5rem; }
.tc__nav { display: flex; align-items: center; gap: .4rem; }
.tc__nav strong { min-width: 9.5rem; text-align: center; text-transform: capitalize; color: var(--cg-ink); font-size: 1.05rem; }
.tc__tools { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; }
.tc__prompt { margin: 0 0 .5rem; padding: .45rem .7rem; border-radius: 8px; background: var(--cg-accent-soft, #e6f4ee); color: var(--cg-ink); font-size: .88rem; font-weight: 600; }
.tc__prompt .fa { color: var(--cg-accent-dark, var(--cg-accent)); margin-right: .25rem; }

.tc__wd, .tc__days { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); }
.tc__wd span { padding: .25rem; font-size: .72rem; font-weight: 800; text-align: center; text-transform: uppercase; color: var(--cg-muted); }
.tc__days { border-top: 1px solid var(--cg-line); border-left: 1px solid var(--cg-line); border-radius: 4px; transition: opacity .15s; }
.tc__days.is-loading { opacity: .5; }
.tc__day {
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-height: 92px;
    padding: .25rem 0 .3rem;
    border-right: 1px solid var(--cg-line);
    border-bottom: 1px solid var(--cg-line);
    background: #fff;
    overflow: hidden;
    cursor: pointer;
    transition: background .12s, box-shadow .12s;
}
.tc__day:hover { background: var(--cg-accent-soft, #f0f8f4); }
.tc__day:focus-visible { outline: 2px solid var(--cg-accent); outline-offset: -2px; z-index: 1; }
.tc__day.is-other { background: var(--cg-chalk); }
.tc__day.is-other .tc__num { color: #b9c0c6; }
.tc__day.is-static { cursor: default; }
.tc__day.is-static:hover { background: #fff; }
.tc__day.is-static.is-other:hover { background: var(--cg-chalk); }
.tc__day.is-static.is-off:hover { background: repeating-linear-gradient(135deg, #f1f2f7, #f1f2f7 6px, #e7e9f2 6px, #e7e9f2 12px); }
.tc__day.is-disabled { cursor: not-allowed; opacity: .45; }
.tc__day.is-disabled:hover { background: var(--cg-chalk); }
/* my days off: soft stripes */
.tc__day.is-off { background: repeating-linear-gradient(135deg, #f1f2f7, #f1f2f7 6px, #e7e9f2 6px, #e7e9f2 12px); }
/* the picked day / range */
.tc__day.is-selected { box-shadow: inset 0 0 0 2px var(--cg-accent); background: var(--cg-accent-soft, #e6f4ee); z-index: 1; }
.tc__day.is-range { background: var(--cg-accent-soft, #e6f4ee); }
.tc__day.is-edge { box-shadow: inset 0 0 0 2px var(--cg-accent); z-index: 1; }

.tc__top { display: flex; justify-content: space-between; align-items: center; padding: 0 .3rem 0 0; }
.tc__num { padding: 0 .35rem; font-size: .8rem; font-weight: 700; color: var(--cg-stone); }
.tc__day.is-today .tc__num { margin-left: .2rem; padding: 0 .45rem; border-radius: 999px; background: var(--cg-accent); color: #fff; }
.tc__day.is-selected .tc__num, .tc__day.is-edge .tc__num { color: var(--cg-accent-dark, var(--cg-accent)); font-weight: 800; }
.tc__day.is-today.is-selected .tc__num { color: #fff; }
.tc__persons { font-size: .68rem; font-weight: 800; color: var(--cg-muted); }
.tc__off { padding: 0 .35rem; font-size: .68rem; font-weight: 800; color: #4a5272; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

.tc__ev {
    display: block;
    width: 100%;
    min-height: 1.15rem;
    padding: 0 .35rem;
    border: 0;
    font-size: .72rem;
    font-weight: 700;
    line-height: 1.15rem;
    text-align: left;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    cursor: pointer;
}
.tc__ev.is-ok { background: #d8f0e3; color: #1f7a4d; box-shadow: inset 3px 0 0 #2fa36b; }
.tc__ev.is-warn { background: #fff0c7; color: #8a6100; box-shadow: inset 3px 0 0 #e0a100; }
.tc__ev.is-danger { background: #fde2e2; color: #b42828; box-shadow: inset 3px 0 0 #d64545; }
.tc__ev.is-info { background: #e3ecfb; color: #1e4fa8; box-shadow: inset 3px 0 0 #3b73d9; }
.tc__ev.is-muted { background: #eef0f2; color: #6b757d; box-shadow: inset 3px 0 0 #aab3ba; }
.tc__ev.is-cont { box-shadow: none; }
.tc__ev:hover { filter: brightness(.95); }
.tc__more { padding: 0 .35rem; font-size: .7rem; font-weight: 700; color: var(--cg-muted); }

.tc__legend { display: flex; flex-wrap: wrap; gap: .4rem 1rem; margin-top: .6rem; font-size: .78rem; color: var(--cg-muted); }
.tc__legend i { display: inline-block; width: .8rem; height: .8rem; margin-right: .25rem; border-radius: .2rem; vertical-align: -1px; }
.tc__legend .is-ok { background: #2fa36b; }
.tc__legend .is-warn { background: #e0a100; }
.tc__legend .is-danger { background: #d64545; }
.tc__legend .is-info { background: #3b73d9; }
.tc__legend .is-muted { background: #aab3ba; }
.tc__legend .is-off { background: repeating-linear-gradient(135deg, #dfe2ee, #dfe2ee 3px, #c9cde0 3px, #c9cde0 6px); }
.tc__legend .is-sel { background: #fff; box-shadow: inset 0 0 0 2px var(--cg-accent); }
.tc__hint { margin-left: auto; }
.tc__filter { width: auto; max-width: 14rem; }

/* the picked day's list (day_list) */
.tc__daylist { margin-top: .75rem; padding: .7rem .8rem; border: 1px solid var(--cg-line); border-radius: var(--cg-r, 10px); background: var(--cg-surface-2, #fafaf8); }
.tc__daylist-head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: .4rem; margin-bottom: .5rem; }
.tc__daylist-head strong { color: var(--cg-ink); text-transform: capitalize; }
.tc__daylist-n { font-size: .82rem; font-weight: 700; color: var(--cg-muted); }
.tc__daylist-none { margin: 0; font-size: .88rem; color: var(--cg-muted); }
.tc__daylist-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: .45rem; margin: 0; padding: 0; list-style: none; }
.tc__item { display: flex; align-items: center; gap: .6rem; width: 100%; padding: .5rem .65rem; border: 1px solid var(--cg-line); border-left-width: 4px; border-radius: 8px; background: #fff; text-align: left; cursor: pointer; transition: box-shadow .12s, transform .12s; }
.tc__item:hover { box-shadow: 0 2px 8px rgba(0,0,0,.07); transform: translateY(-1px); }
.tc__item.is-ok { border-left-color: #2fa36b; }
.tc__item.is-warn { border-left-color: #e0a100; }
.tc__item.is-danger { border-left-color: #d64545; }
.tc__item.is-info { border-left-color: #3b73d9; }
.tc__item.is-muted { border-left-color: #aab3ba; }
.tc__item-main { display: flex; flex-direction: column; min-width: 0; flex: 1 1 auto; }
.tc__item-main strong { color: var(--cg-ink); font-size: .92rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.tc__item-main small { color: var(--cg-stone); font-size: .78rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.tc__item-meta { display: flex; flex-direction: column; align-items: flex-end; gap: .05rem; flex: 0 0 auto; font-size: .74rem; color: var(--cg-muted); white-space: nowrap; }
.tc__item-state { font-weight: 800; color: var(--cg-stone); }
.tc__item-go { color: var(--cg-muted); font-size: .75rem; }

/* phones: bars become dots, the day number + count stay readable */
@media (max-width: 640px) {
    .tc__day { min-height: 58px; }
    .tc__ev { min-height: .4rem; line-height: .4rem; font-size: 0; margin: 0 .2rem; width: auto; border-radius: 2px; }
    .tc__off { font-size: 0; }
    .tc__off .fa { font-size: .7rem; }
    .tc__hint { margin-left: 0; }
}
</style>
