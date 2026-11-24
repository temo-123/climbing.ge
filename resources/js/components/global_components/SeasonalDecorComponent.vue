<template>
    <!-- Lasting holiday decoration (services/fun/seasonal.js → decor_season).
         Unlike SeasonalSceneComponent it never ends: it hangs on every page load
         for the whole season. To keep idle pages at ~0 % CPU the only motion is
         an opacity twinkle on three whole layers (one per bulb group), which the
         browser runs on the compositor — no repaints. Decoration only:
         aria-hidden, pointer-events:none, under the navbar's dropdowns. -->
    <div v-if="season === 'new_year'" class="cgd-garland" :class="{ 'is-still': !motion.enabled }" aria-hidden="true">
        <svg class="cgd-svg" :viewBox="'0 0 ' + width + ' 44'" :width="width" height="44" focusable="false">
            <defs>
                <radialGradient v-for="(c, k) in colors" :key="'g' + k" :id="'cgd-glow-' + k">
                    <stop offset="0" :stop-color="c" stop-opacity=".75"/>
                    <stop offset="1" :stop-color="c" stop-opacity="0"/>
                </radialGradient>
            </defs>
            <!-- climbing rope: orange sheath + white tracer -->
            <path :d="rope" fill="none" stroke="#c4532a" stroke-width="3.2" stroke-linecap="round"/>
            <path :d="rope" fill="none" stroke="#e8743f" stroke-width="2.2" stroke-linecap="round"/>
            <path :d="rope" fill="none" stroke="#fff" stroke-width="1" stroke-dasharray="2 5" opacity=".75"/>
            <!-- carabiners at the clip points -->
            <g v-for="x in clips" :key="'c' + x" :transform="'translate(' + x + ' 0)'">
                <rect x="-3.6" y="-4" width="7.2" height="13" rx="3.6" fill="none" stroke="#7d8996" stroke-width="1.9"/>
                <path d="M3.6 0V5" stroke="#b8c2cc" stroke-width="1.1"/>
            </g>
            <!-- unlit bulbs (what you see between twinkles) -->
            <g v-for="(b, i) in bulbs" :key="'b' + i" :transform="'translate(' + b.x + ' ' + b.y + ')'">
                <rect x="-1.9" y="-.5" width="3.8" height="3.6" rx=".6" fill="#4f5964"/>
                <ellipse cx="0" cy="7.4" rx="3.2" ry="4.4" :fill="colors[b.c]" opacity=".55"/>
            </g>
        </svg>
        <!-- lit bulbs, one layer per twinkle group -->
        <svg v-for="k in 3" :key="'l' + k" class="cgd-svg cgd-lit" :class="'cgd-lit--' + k" :viewBox="'0 0 ' + width + ' 44'" :width="width" height="44" focusable="false">
            <g v-for="(b, i) in group(k - 1)" :key="i" :transform="'translate(' + b.x + ' ' + b.y + ')'">
                <circle cx="0" cy="7.4" r="10" :fill="'url(#cgd-glow-' + b.c + ')'"/>
                <ellipse cx="0" cy="7.4" rx="3.2" ry="4.4" :fill="colors[b.c]"/>
                <ellipse cx="-1.1" cy="5.6" rx=".9" ry="1.6" fill="#fff" opacity=".7"/>
            </g>
        </svg>
    </div>
</template>

<script>
    import { motion } from '../../services/motion.js';

    const SWAG = 160;                      // one rope swag between two carabiners
    const T = [0.2, 0.4, 0.6, 0.8];        // bulb positions along a swag

    export default {
        name: 'SeasonalDecor',
        props: {
            season: { type: String, required: true },
        },
        data() {
            // wide enough for the widest the window can get (maximise / rotate)
            const w = Math.max(window.innerWidth || 0, (window.screen && window.screen.width) || 0, 1024);
            const swags = Math.ceil(w / SWAG) + 1;
            const bulbs = [];
            let rope = '';
            for (let n = 0; n < swags; n++) {
                const x0 = n * SWAG;
                rope += 'M' + x0 + ' 4Q' + (x0 + SWAG / 2) + ' 36 ' + (x0 + SWAG) + ' 4';
                // point on the quadratic curve: y = 4 + 64·t·(1−t)
                T.forEach((t, i) => bulbs.push({ x: x0 + SWAG * t, y: 4 + 64 * t * (1 - t), c: (n + i) % 4 }));
            }
            return {
                motion,
                width: swags * SWAG,
                rope,
                clips: Array.from({ length: swags + 1 }, (_, n) => n * SWAG),
                bulbs,
                colors: ['#ff5a5f', '#ffd166', '#06d6a0', '#4cc9f0'],
            };
        },
        methods: {
            // twinkle group k: every third bulb, so neighbours never blink together
            group(k) { return this.bulbs.filter((_, i) => i % 3 === k); },
        },
    };
</script>

<style scoped>
    .cgd-garland {
        position: fixed;
        top: var(--cg-nav-h, 64px);
        left: -6px;
        z-index: 1029;            /* under the navbar (1030) and its dropdowns / mobile menu */
        height: 44px;
        width: calc(100vw + 12px);
        overflow: hidden;
        pointer-events: none;
        contain: layout paint;
        animation: cgd-drop 1.1s cubic-bezier(.3, 1.4, .5, 1) both;
    }
    .cgd-svg { position: absolute; top: 0; left: 0; display: block; overflow: visible; }

    /* each lit layer is its own compositor layer; only its opacity changes */
    .cgd-lit { will-change: opacity; animation: cgd-twinkle 2.6s ease-in-out infinite alternate; }
    .cgd-lit--1 { animation-delay: 0s; }
    .cgd-lit--2 { animation-delay: -.87s; animation-duration: 2.9s; }
    .cgd-lit--3 { animation-delay: -1.74s; animation-duration: 2.3s; }

    /* animation switch off / OS reduced motion: lit, but still */
    .cgd-garland.is-still,
    .cgd-garland.is-still .cgd-lit { animation: none; }
    .cgd-garland.is-still .cgd-lit { will-change: auto; }

    @keyframes cgd-drop    { from { transform: translateY(-50px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
    @keyframes cgd-twinkle { 0%, 15% { opacity: 1; } 100% { opacity: .08; } }

    @media (prefers-reduced-motion: reduce) {
        .cgd-garland, .cgd-lit { animation: none !important; }
    }
    @media print {
        .cgd-garland { display: none; }
    }
</style>
