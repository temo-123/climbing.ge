<template>
    <!-- One simple column chart: columns grow up from zero, or down below it. Used three times by
         IceWeatherComponent (temperature, snow, rain), which owns the day under the pointer.
         docs/FUNCTIONS_DOCS/guide/ice_weather.md -->
    <svg class="cg-cols" :width="width" :height="height" role="img" :aria-label="label" tabindex="0"
        @pointermove="point" @pointerdown="point" @pointerleave="leave" @keydown.left.prevent="move(-1)" @keydown.right.prevent="move(1)" @blur="$emit('update:active', null)">
        <rect v-if="future >= 0" class="future" :x="x(future)" y="0" :width="width - x(future)" :height="height - AXIS" />
        <rect v-if="active !== null && active < values.length" class="hover" :x="x(active)" y="0" :width="slot_w" :height="height - AXIS" />

        <g v-for="t in scale.ticks" :key="t">
            <line class="grid" :class="{ 'is-zero': t === 0 }" :x1="LEFT" :x2="width" :y1="y(t)" :y2="y(t)" />
            <text :x="LEFT - 6" :y="y(t) + 4" text-anchor="end">{{ format(t) }}</text>
        </g>

        <rect v-for="(c, i) in columns" :key="i" :class="[c.up ? 'up' : 'down', { 'is-future': future >= 0 && i >= future }]" :x="c.x" :y="c.y" :width="bar" :height="c.h" :rx="Math.min(2, bar / 3)" />

        <!-- the white line under each keeps it readable over the columns -->
        <g v-for="l in lines" :key="l.key">
            <path class="halo" :d="path(l.values)" />
            <path class="line" :class="'is-' + l.key" :d="path(l.values)" />
        </g>

        <text v-if="up_text" class="hint" :x="LEFT + 6" y="14">{{ up_text }}</text>
        <text v-if="down_text" class="hint" :x="LEFT + 6" :y="height - AXIS - 8">{{ down_text }}</text>
        <text v-if="future >= 0 && future_text && width - x(future) > 60" class="hint" :x="width - 4" y="14" text-anchor="end">{{ future_text }}</text>

        <text v-for="d in date_labels" :key="d.i" :x="d.x" :y="height - 5" :text-anchor="d.anchor">{{ d.text }}</text>
    </svg>
</template>

<script>
    import { column_scale, line_path } from '../../../services/guide/iceWeather.js'

    export default {
        name: 'WeatherColumnsChart',
        props: {
            width: { type: Number, required: true },
            height: { type: Number, default: 200 },
            values: { type: Array, required: true },
            dates: { type: Array, required: true },            // text under each column
            anchor: { type: Number, default: 0 },              // this column always has its date (today)
            lines: { type: Array, default: () => [] },         // [{key, values}]
            min_top: { type: Number, default: 5 },             // smallest scale, so 0.2 mm doesn't look like a flood
            future: { type: Number, default: -1 },             // first forecast column, -1 = none
            active: { type: Number, default: null },
            label: { type: String, required: true },
            format: { type: Function, default: v => String(v) },
            up_text: { type: String, default: '' },
            down_text: { type: String, default: '' },
            future_text: { type: String, default: '' },
        },
        emits: ['update:active'],
        data() { return { LEFT: 40, AXIS: 22 }; },
        computed: {
            slot_w() { return (this.width - this.LEFT) / Math.max(1, this.values.length); },
            bar() { return Math.max(1, Math.min(24, this.slot_w - 2)); },
            scale() { return column_scale([...this.values, ...this.lines.flatMap(l => l.values)], this.min_top); },
            columns() {
                const zero = this.y(0);
                return this.values.map((v, i) => {
                    const h = v ? Math.max(2, Math.abs(this.y(v) - zero)) : 0;
                    return { up: v > 0, h, x: this.x(i) + (this.slot_w - this.bar) / 2, y: v > 0 ? zero - h : zero };
                });
            },
            date_labels() {
                const every = Math.max(1, Math.ceil(64 / this.slot_w));
                return this.dates.map((text, i) => ({ text, i })).filter(d => (d.i - this.anchor) % every === 0).map(d => {
                    const x = this.x(d.i) + this.slot_w / 2;
                    return { ...d, x: x > this.width - 24 ? this.width : x, anchor: x > this.width - 24 ? 'end' : 'middle' };
                });
            },
        },
        methods: {
            x(i) { return this.LEFT + i * this.slot_w; },
            y(v) {
                const { min, max } = this.scale;
                return 8 + (max - v) / (max - min) * (this.height - this.AXIS - 14);
            },
            path(values) { return line_path(values.map((v, i) => v === null ? null : [this.x(i) + this.slot_w / 2, this.y(v)])); },
            set(i) { this.$emit('update:active', Math.max(0, Math.min(this.values.length - 1, i))); },
            point(e) { this.set(Math.floor((e.clientX - e.currentTarget.getBoundingClientRect().left - this.LEFT) / this.slot_w)); },
            leave(e) { if (e.pointerType === 'mouse') this.$emit('update:active', null); },   // a tapped day stays
            move(step) { this.set((this.active !== null ? this.active : this.anchor) + step); },
        },
    };
</script>

<style scoped>
    .cg-cols { --up: #d9652b; --down: #2a78b8; display: block; touch-action: pan-y; }
    .cg-cols:focus-visible { outline: 2px solid var(--cg-accent); outline-offset: 3px; }
    text { fill: var(--cg-stone); font-size: 11px; }
    .hint { fill: var(--cg-ink-2); font-size: 12px; font-weight: 600; paint-order: stroke; stroke: var(--cg-surface); stroke-width: 4px; stroke-linejoin: round; }
    .grid { stroke: var(--cg-line); stroke-width: 1; }
    .grid.is-zero { stroke: var(--cg-stone); }
    .future { fill: var(--cg-chalk-2); opacity: .6; }
    .hover { fill: var(--cg-ink); opacity: .08; }
    .up { fill: var(--up); }
    .down { fill: var(--down); }
    .is-future.up, .is-future.down { opacity: .55; }
    path { fill: none; stroke-linejoin: round; stroke-linecap: round; }
    .halo { stroke: var(--cg-surface); stroke-width: 5; opacity: .85; }
    .line { stroke: var(--cg-ink); stroke-width: 2; }
    .line.is-last_year { stroke: #7a3fb0; stroke-dasharray: 5 4; }
</style>
