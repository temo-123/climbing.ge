<template>
    <div v-if="visible.length" class="cg-sale-banners" :class="{ 'is-compact': compact }">
        <component
            :is="link_of(b) ? 'router-link' : 'div'"
            v-for="b in visible" :key="b.id"
            :to="link_of(b) || undefined"
            class="cg-sale-banner"
            :class="{ 'is-upcoming': !is_running(b), 'no-vue-link': !!link_of(b) }"
            :style="{ '--sale-c': b.color || 'var(--cg-accent)' }"
        >
            <div class="cg-sale-banner__pct" v-if="b.max_discount">
                <small>{{ $t('shop.sale_banner.up_to') }}</small>
                <span>−{{ b.max_discount }}%</span>
            </div>
            <div class="cg-sale-banner__text">
                <span class="cg-sale-banner__kicker">
                    <i class="fa" :class="is_running(b) ? 'fa-bolt' : 'fa-clock-o'" aria-hidden="true"></i>
                    {{ is_running(b) ? $t('shop.sale_banner.now_on') : $t('shop.sale_banner.coming', { date: fmt_date(b.start_at) }) }}
                </span>
                <strong class="cg-sale-banner__title">{{ b.title }}</strong>
                <span v-if="b.description && !compact" class="cg-sale-banner__desc">{{ b.description }}</span>
            </div>
            <div class="cg-sale-banner__timer" :aria-label="timer_label(b)">
                <small>{{ is_running(b) ? $t('shop.sale_banner.ends_in') : $t('shop.sale_banner.starts_in') }}</small>
                <div class="cg-sale-banner__clock">
                    <template v-for="(part, i) in countdown(b)" :key="i">
                        <span class="cg-sale-banner__unit"><b>{{ part.v }}</b><small>{{ part.l }}</small></span>
                    </template>
                </div>
            </div>
            <span v-if="linkable && is_running(b)" class="cg-sale-banner__cta">
                {{ $t('shop.sale_banner.shop_now') }} <i class="fa fa-arrow-right" aria-hidden="true"></i>
            </span>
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
                if (!d) parts.push({ v: pad(s), l: this.$t('shop.sale_banner.s') })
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
    .cg-sale-banners { display: grid; gap: .75rem; margin: 1rem 0 1.25rem; }
    .cg-sale-banner {
        position: relative; overflow: hidden;
        display: flex; align-items: center; gap: 1.25rem; flex-wrap: wrap;
        padding: 1rem 1.4rem; border-radius: 1rem;
        background: var(--sale-c);
        background-image: linear-gradient(120deg, rgba(255,255,255,.14) 0%, rgba(255,255,255,0) 45%),
                          repeating-linear-gradient(135deg, rgba(255,255,255,.06) 0 12px, transparent 12px 24px);
        color: #fff; text-decoration: none;
        box-shadow: 0 6px 20px rgba(0,0,0,.12);
        transition: transform .15s ease, box-shadow .15s ease;
        &:hover { color: #fff; transform: translateY(-1px); box-shadow: 0 10px 26px rgba(0,0,0,.16); }
        &.is-upcoming { background-color: var(--sale-c); filter: saturate(.85); }
    }
    .cg-sale-banner__pct {
        display: flex; flex-direction: column; line-height: 1; padding-right: 1.25rem;
        border-right: 1px solid rgba(255,255,255,.35);
        small { font-size: .7rem; text-transform: uppercase; letter-spacing: .08em; opacity: .85; margin-bottom: .2rem; }
        span { font-size: 2.4rem; font-weight: 800; letter-spacing: -.02em; }
    }
    .cg-sale-banner__text { display: flex; flex-direction: column; flex: 1 1 220px; min-width: 0; }
    .cg-sale-banner__kicker { font-size: .75rem; text-transform: uppercase; letter-spacing: .08em; opacity: .9; }
    .cg-sale-banner__title { font-size: 1.35rem; line-height: 1.2; }
    .cg-sale-banner__desc { font-size: .9rem; opacity: .92; margin-top: .15rem; }
    .cg-sale-banner__timer { display: flex; flex-direction: column; align-items: flex-start; }
    .cg-sale-banner__timer > small { font-size: .7rem; text-transform: uppercase; letter-spacing: .08em; opacity: .85; margin-bottom: .2rem; }
    .cg-sale-banner__clock { display: flex; gap: .35rem; }
    .cg-sale-banner__unit {
        display: flex; flex-direction: column; align-items: center; min-width: 2.6rem;
        background: rgba(0,0,0,.18); border-radius: .5rem; padding: .25rem .35rem;
        b { font-size: 1.15rem; font-variant-numeric: tabular-nums; line-height: 1.1; }
        small { font-size: .62rem; opacity: .85; }
    }
    .cg-sale-banner__cta {
        background: #fff; color: var(--sale-c); font-weight: 700; border-radius: 2rem;
        padding: .45rem 1rem; white-space: nowrap; font-size: .9rem;
    }
    .is-compact .cg-sale-banner { padding: .7rem 1rem; }
    .is-compact .cg-sale-banner__pct span { font-size: 1.8rem; }
    .is-compact .cg-sale-banner__title { font-size: 1.1rem; }
    @media (max-width: 576px) {
        .cg-sale-banner { gap: .75rem; padding: .9rem 1rem; }
        .cg-sale-banner__pct { border-right: 0; padding-right: 0; }
        .cg-sale-banner__cta { width: 100%; text-align: center; }
    }
    @media (prefers-reduced-motion: reduce) {
        .cg-sale-banner { transition: none; &:hover { transform: none; } }
    }
</style>
