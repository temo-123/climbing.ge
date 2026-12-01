<template>
    <div v-if="visible.length" class="cg-sale-banners" :class="{ 'is-compact': compact }">
        <component
            :is="link_of(b) ? 'router-link' : 'div'"
            v-for="b in visible" :key="b.id"
            :to="link_of(b) || undefined"
            class="cg-sb"
            :class="{ 'is-upcoming': !is_running(b), 'is-link': !!link_of(b), 'no-vue-link': !!link_of(b) }"
            :style="{ '--sale-c': b.color || 'var(--cg-accent)' }"
        >
            <!-- decoration (purely visual) -->
            <span class="cg-sb__glow" aria-hidden="true"></span>
            <span class="cg-sb__shine" aria-hidden="true"></span>
            <svg class="cg-sb__ridge" viewBox="0 0 1200 120" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                <path class="cg-sb__ridge-back" d="M0 120 L0 78 L90 52 L170 70 L260 30 L340 62 L430 40 L520 72 L610 22 L700 58 L800 36 L880 66 L980 28 L1070 60 L1140 44 L1200 58 L1200 120 Z" />
                <path class="cg-sb__ridge-front" d="M0 120 L0 96 L120 74 L210 92 L320 64 L420 90 L540 70 L650 94 L760 66 L870 88 L990 72 L1100 92 L1200 80 L1200 120 Z" />
            </svg>
            <!-- hand-drawn sale sketch, same pencil style as the page heads ($cg-sketches.sale) -->
            <span class="cg-sb__sketch" aria-hidden="true"></span>
            <span class="cg-sb__spark is-1" aria-hidden="true">✦</span>
            <span class="cg-sb__spark is-2" aria-hidden="true">✦</span>
            <span class="cg-sb__spark is-3" aria-hidden="true">✦</span>

            <!-- price tag -->
            <div v-if="b.max_discount" class="cg-sb__tag">
                <span class="cg-sb__tag-hole" aria-hidden="true"></span>
                <small>{{ $t('shop.sale_banner.up_to') }}</small>
                <strong>−{{ b.max_discount }}<span>%</span></strong>
            </div>

            <div class="cg-sb__text">
                <span class="cg-sb__kicker">
                    <span v-if="is_running(b)" class="cg-sb__live" aria-hidden="true"></span>
                    <i v-else class="fa fa-clock-o" aria-hidden="true"></i>
                    {{ is_running(b) ? $t('shop.sale_banner.now_on') : $t('shop.sale_banner.coming', { date: fmt_date(b.start_at) }) }}
                </span>
                <strong class="cg-sb__title">{{ b.title }}</strong>
                <span v-if="b.description && !compact" class="cg-sb__desc">{{ b.description }}</span>
            </div>

            <div class="cg-sb__side">
                <div class="cg-sb__timer" role="timer" :aria-label="timer_label(b)">
                    <small class="cg-sb__timer-label">{{ is_running(b) ? $t('shop.sale_banner.ends_in') : $t('shop.sale_banner.starts_in') }}</small>
                    <div class="cg-sb__clock" aria-hidden="true">
                        <template v-for="(part, i) in countdown(b)" :key="i">
                            <span v-if="i" class="cg-sb__colon">:</span>
                            <span class="cg-sb__unit" :class="{ 'is-sec': part.sec }">
                                <b>{{ part.v }}</b><small>{{ part.l }}</small>
                            </span>
                        </template>
                    </div>
                </div>
                <span v-if="link_of(b)" class="cg-sb__cta">
                    {{ $t('shop.sale_banner.shop_now') }}
                    <i class="fa fa-arrow-right" aria-hidden="true"></i>
                </span>
            </div>
        </component>
    </div>
</template>

<script>
    /**
     * Big-sale banners (running sales with a countdown to the end, and sales starting
     * within a week). Docs: docs/FUNCTIONS_DOCS/shop/sale_campaigns.md
     * props: only = show one campaign (sale page ?campaign=), linkable = the banner opens the sale page
     */
    export default {
        props: {
            only: { type: [Number, String], default: null },
            compact: { type: Boolean, default: false },
            linkable: { type: Boolean, default: true },
        },
        emits: ['loaded'],
        data() {
            return { banners: [], now: Date.now(), timer: null }
        },
        computed: {
            visible() {
                return this.banners.filter(b =>
                    new Date(b.end_at).getTime() > this.now &&
                    (!this.only || Number(b.id) === Number(this.only)))
            },
        },
        mounted() {
            this.load()
            this.timer = setInterval(() => { this.now = Date.now() }, 1000)
        },
        beforeUnmount() {
            clearInterval(this.timer)
        },
        methods: {
            load() {
                axios.get('/get_sale_campaign/banners/' + (localStorage.getItem('lang') || 'en'))
                    .then(r => {
                        this.banners = r.data || []
                        this.$emit('loaded', this.banners)
                    })
                    .catch(() => {})
            },
            is_running(b) { return new Date(b.start_at).getTime() <= this.now },
            // a running sale opens its products; a coming one has nothing to show yet
            link_of(b) {
                return this.linkable && this.is_running(b)
                    ? { name: 'sale_products', params: { locale: this.$locale_param() }, query: { campaign: b.id } }
                    : null
            },
            countdown(b) {
                const target = new Date(this.is_running(b) ? b.end_at : b.start_at).getTime()
                let s = Math.max(0, Math.floor((target - this.now) / 1000))
                const d = Math.floor(s / 86400); s -= d * 86400
                const h = Math.floor(s / 3600); s -= h * 3600
                const m = Math.floor(s / 60); s -= m * 60
                const pad = n => String(n).padStart(2, '0')
                const parts = []
                if (d) parts.push({ v: d, l: this.$t('shop.sale_banner.d') })
                parts.push({ v: pad(h), l: this.$t('shop.sale_banner.h') })
                parts.push({ v: pad(m), l: this.$t('shop.sale_banner.m') })
                if (!d) parts.push({ v: pad(s), l: this.$t('shop.sale_banner.s'), sec: true })
                return parts
            },
            timer_label(b) {
                return (this.is_running(b) ? this.$t('shop.sale_banner.ends_in') : this.$t('shop.sale_banner.starts_in')) + ' ' +
                    this.countdown(b).map(p => p.v + ' ' + p.l).join(' ')
            },
            fmt_date(d) {
                return new Date(d).toLocaleDateString(this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB', { day: 'numeric', month: 'long' })
            },
        },
    }
</script>

<style lang="scss" scoped>
    // Big-sale banner. --sale-c = the sale's colour (admin) or the service accent.
    // color-mix() darkens / lightens it; browsers without it fall back to the flat colour.
    .cg-sale-banners { display: grid; gap: 1rem; margin: 1.25rem 0 1.5rem; }

    .cg-sb {
        --sale-dark: color-mix(in srgb, var(--sale-c) 62%, #000);
        --sale-light: color-mix(in srgb, var(--sale-c) 70%, #fff);
        position: relative; isolation: isolate; overflow: hidden;
        display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: 1.5rem;
        min-height: 9.5rem; padding: 1.4rem 1.8rem 1.9rem;
        border-radius: 1.25rem;
        color: #fff; text-decoration: none;
        background: var(--sale-c);
        background: linear-gradient(115deg, var(--sale-dark) 0%, var(--sale-c) 48%, var(--sale-light) 120%);
        box-shadow: 0 14px 34px -12px color-mix(in srgb, var(--sale-c) 70%, transparent), 0 2px 6px rgba(0,0,0,.08);
        transition: transform .2s ease, box-shadow .2s ease;

        &.is-link:hover, &.is-link:focus-visible {
            color: #fff; transform: translateY(-2px);
            box-shadow: 0 20px 40px -12px color-mix(in srgb, var(--sale-c) 80%, transparent), 0 3px 8px rgba(0,0,0,.1);
        }
        &.is-link:focus-visible { outline: 3px solid #fff; outline-offset: 3px; }
        &.is-upcoming {
            background: linear-gradient(115deg, #1f2937 0%, var(--sale-dark) 75%, var(--sale-c) 130%);
        }
    }

    // ── decoration ──
    .cg-sb__glow {
        position: absolute; z-index: -1; inset: -40% auto auto -10%; width: 55%; aspect-ratio: 1;
        background: radial-gradient(circle, rgba(255,255,255,.28) 0%, rgba(255,255,255,0) 65%);
        pointer-events: none;
    }
    .cg-sb__shine {
        position: absolute; z-index: -1; top: 0; bottom: 0; left: -40%; width: 30%;
        background: linear-gradient(100deg, transparent, rgba(255,255,255,.22), transparent);
        transform: skewX(-18deg);
        animation: cg-sb-shine 6s ease-in-out infinite;
        pointer-events: none;
    }
    .cg-sb__ridge {
        position: absolute; z-index: -1; left: 0; right: 0; bottom: 0; width: 100%; height: 46%;
        pointer-events: none;
    }
    .cg-sb__ridge-back { fill: rgba(255,255,255,.08); }
    .cg-sb__ridge-front { fill: rgba(0,0,0,.14); }
    // the sketch sits behind the countdown, swaying like gear on a sling (as on the page heads)
    .cg-sb__sketch {
        position: absolute; z-index: -1; top: 50%; right: clamp(9rem, 22%, 17rem);
        height: 118%; aspect-ratio: 300 / 180;
        opacity: .9;
        transform-origin: 45% 10%;
        animation: cg-sb-sway 7s ease-in-out infinite;
        pointer-events: none;
    }
    .cg-sb.is-link:hover .cg-sb__sketch { animation-duration: 2.6s; }
    .cg-sb__spark {
        position: absolute; z-index: -1; color: rgba(255,255,255,.75); line-height: 1; pointer-events: none;
        animation: cg-sb-twinkle 3.2s ease-in-out infinite;
        &.is-1 { top: 14%; left: 34%; font-size: .8rem; }
        &.is-2 { top: 24%; right: 30%; font-size: 1.1rem; animation-delay: 1.1s; }
        &.is-3 { bottom: 34%; left: 52%; font-size: .65rem; animation-delay: 2.1s; }
    }

    // ── price tag ──
    .cg-sb__tag {
        position: relative;
        display: flex; flex-direction: column; align-items: center; justify-content: center;
        min-width: 7.4rem; padding: 1rem 1.1rem .85rem 1.6rem;
        background: #fff; color: var(--sale-dark);
        clip-path: polygon(14% 0, 100% 0, 100% 100%, 14% 100%, 0 50%);
        border-radius: .5rem;
        transform: rotate(-6deg);
        filter: drop-shadow(0 8px 14px rgba(0,0,0,.22));
        transition: transform .25s ease;
        small { font-size: .62rem; font-weight: 800; letter-spacing: .14em; text-transform: uppercase; opacity: .7; }
        strong { font-size: 2.7rem; font-weight: 900; line-height: .95; letter-spacing: -.04em; }
        strong span { font-size: 1.4rem; margin-left: .05rem; }
    }
    .cg-sb__tag-hole {
        position: absolute; left: 11%; top: 50%; width: .55rem; height: .55rem; margin-top: -.275rem;
        border-radius: 50%; background: var(--sale-dark); box-shadow: inset 0 1px 2px rgba(0,0,0,.4);
    }
    .cg-sb.is-link:hover .cg-sb__tag { transform: rotate(-2deg) scale(1.04); }

    // ── text ──
    .cg-sb__text { display: flex; flex-direction: column; gap: .2rem; min-width: 0; }
    .cg-sb__kicker {
        display: inline-flex; align-items: center; gap: .45rem; align-self: flex-start;
        padding: .2rem .65rem; border-radius: 2rem;
        background: rgba(255,255,255,.18); border: 1px solid rgba(255,255,255,.28);
        font-size: .7rem; font-weight: 800; letter-spacing: .1em; text-transform: uppercase;
    }
    .cg-sb__live {
        position: relative; width: .5rem; height: .5rem; border-radius: 50%; background: #4ade80;
        &::after {
            content: ""; position: absolute; inset: 0; border-radius: 50%; background: #4ade80;
            animation: cg-sb-pulse 1.6s ease-out infinite;
        }
    }
    .cg-sb__title {
        font-size: clamp(1.4rem, 2.6vw, 2.1rem); font-weight: 900; line-height: 1.1; letter-spacing: -.01em;
        text-shadow: 0 2px 10px rgba(0,0,0,.18);
        overflow-wrap: anywhere;
    }
    .cg-sb__desc { font-size: .95rem; opacity: .93; max-width: 42rem; }

    // ── countdown + CTA ──
    .cg-sb__side { display: flex; flex-direction: column; align-items: flex-end; gap: .75rem; }
    .cg-sb__timer { display: flex; flex-direction: column; align-items: flex-end; gap: .3rem; }
    .cg-sb__timer-label { font-size: .66rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; opacity: .85; }
    .cg-sb__clock { display: flex; align-items: center; gap: .25rem; }
    .cg-sb__colon { font-weight: 800; opacity: .6; margin-top: -.9rem; }
    .cg-sb__unit {
        display: flex; flex-direction: column; align-items: center; min-width: 3.1rem; padding: .4rem .35rem .3rem;
        border-radius: .65rem;
        background: rgba(255,255,255,.16); border: 1px solid rgba(255,255,255,.25);
        backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px);
        box-shadow: inset 0 1px 0 rgba(255,255,255,.25);
        b { font-size: 1.45rem; font-weight: 800; line-height: 1; font-variant-numeric: tabular-nums; }
        small { font-size: .58rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; opacity: .8; margin-top: .15rem; }
        &.is-sec b { animation: cg-sb-tick 1s steps(1) infinite; }
    }
    .cg-sb__cta {
        display: inline-flex; align-items: center; gap: .5rem;
        padding: .6rem 1.25rem; border-radius: 2rem;
        background: #fff; color: var(--sale-dark);
        font-weight: 800; font-size: .92rem; white-space: nowrap;
        box-shadow: 0 6px 16px rgba(0,0,0,.18);
        transition: gap .2s ease, box-shadow .2s ease;
        i { transition: transform .2s ease; }
    }
    .cg-sb.is-link:hover .cg-sb__cta { gap: .75rem; box-shadow: 0 8px 20px rgba(0,0,0,.24); }
    .cg-sb.is-link:hover .cg-sb__cta i { transform: translateX(2px); }

    // ── compact (catalog) ──
    .is-compact {
        .cg-sb { min-height: 0; padding: .9rem 1.3rem 1.1rem; gap: 1.1rem; }
        .cg-sb__tag { min-width: 5.6rem; padding: .6rem .8rem .5rem 1.25rem; strong { font-size: 1.9rem; } strong span { font-size: 1rem; } }
        .cg-sb__title { font-size: clamp(1.1rem, 2vw, 1.45rem); }
        .cg-sb__side { flex-direction: row; align-items: center; gap: 1rem; }
        .cg-sb__unit { min-width: 2.5rem; padding: .3rem .3rem .2rem; b { font-size: 1.1rem; } }
        .cg-sb__ridge { height: 38%; }
        .cg-sb__spark { display: none; }
        .cg-sb__sketch { height: 130%; right: clamp(14rem, 30%, 22rem); opacity: .75; }
    }

    // ── phones ──
    @media (max-width: 767.98px) {
        .cg-sb, .is-compact .cg-sb {
            grid-template-columns: auto minmax(0, 1fr); gap: 1rem; padding: 1.1rem 1.1rem 1.4rem;
        }
        .cg-sb__side, .is-compact .cg-sb__side {
            grid-column: 1 / -1; flex-direction: row; flex-wrap: wrap; align-items: center; justify-content: space-between;
        }
        .cg-sb__timer { align-items: flex-start; }
        .cg-sb__cta { flex: 1 1 auto; justify-content: center; }
        .cg-sb__tag { min-width: 5.8rem; padding: .7rem .8rem .55rem 1.3rem; strong { font-size: 2rem; } }
        .cg-sb__desc { font-size: .88rem; }
        .cg-sb__sketch, .is-compact .cg-sb__sketch { top: 32%; right: -2.5rem; height: 70%; opacity: .4; }
    }

    @keyframes cg-sb-sway {
        0%, 100% { transform: translateY(-50%) rotate(-3deg); }
        50%      { transform: translateY(-53%) rotate(-1deg); }
    }
    @keyframes cg-sb-shine { 0%, 55% { left: -40%; } 100% { left: 130%; } }
    @keyframes cg-sb-twinkle { 0%, 100% { opacity: .2; transform: scale(.8); } 50% { opacity: 1; transform: scale(1.15); } }
    @keyframes cg-sb-pulse { 0% { transform: scale(1); opacity: .8; } 100% { transform: scale(2.8); opacity: 0; } }
    @keyframes cg-sb-tick { 0% { opacity: 1; } 50% { opacity: .85; } }

    @media (prefers-reduced-motion: reduce) {
        .cg-sb, .cg-sb__tag, .cg-sb__cta, .cg-sb__cta i { transition: none; }
        .cg-sb__shine, .cg-sb__spark, .cg-sb__sketch, .cg-sb__live::after, .cg-sb__unit.is-sec b { animation: none; }
        .cg-sb.is-link:hover { transform: none; }
    }
</style>
