<template>
    <!-- One holiday scene (services/fun/seasonal.js). Decoration only: fixed,
         aria-hidden, pointer-events:none, transform/opacity CSS animations.
         Full for FULL_S, then winds down: each particle finishes its current
         fall and isn't replaced, at a different moment up to TAPER_S, so the
         snow thins out slowly instead of switching off. When the last one is
         gone it emits "done" and is unmounted. The New Year garland isn't
         here — it stays all season (SeasonalDecorComponent). -->
    <div class="cgs" :class="['cgs--' + season, { 'is-leaving': leaving }]" aria-hidden="true">
        <svg class="cgs-defs" width="0" height="0" focusable="false">
            <defs>
                <symbol id="cgs-flake" viewBox="-11 -11 22 22">
                    <g fill="none" stroke-linecap="round">
                        <path stroke="#fff" stroke-width="3.4" d="M0-9V9M-7.8-4.5 7.8 4.5M-7.8 4.5 7.8-4.5M-2.6-7 0-4.6 2.6-7M-2.6 7 0 4.6 2.6 7"/>
                        <path stroke="#7fb8e2" stroke-width="1.6" d="M0-9V9M-7.8-4.5 7.8 4.5M-7.8 4.5 7.8-4.5M-2.6-7 0-4.6 2.6-7M-2.6 7 0 4.6 2.6 7"/>
                    </g>
                </symbol>
                <symbol id="cgs-dot" viewBox="-5 -5 10 10">
                    <circle r="3.6" fill="#fff" stroke="#a9cfe9" stroke-width="1.2"/>
                </symbol>
                <symbol id="cgs-leaf" viewBox="-10 -10 20 20">
                    <path fill="currentColor" d="M0-9C5-6 7-1 5 4 3 7 1 8 0 9-1 8-3 7-5 4-7-1-5-6 0-9Z"/>
                    <path fill="none" stroke="rgba(0,0,0,.28)" stroke-width="1" stroke-linecap="round" d="M0-6V9M0-1 3-4M0 3-3 0"/>
                </symbol>
                <symbol id="cgs-petal" viewBox="-6 -9 12 18">
                    <path fill="currentColor" stroke="rgba(255,255,255,.8)" stroke-width=".8" d="M0-8C4-6 5 0 0 8-5 0-4-6 0-8Z"/>
                </symbol>
                <symbol id="cgs-egg" viewBox="-9 -11 18 22">
                    <path fill="currentColor" stroke="rgba(0,0,0,.18)" stroke-width=".8" d="M0-10C5-10 8-2 8 3 8 7 4 10 0 10-4 10-8 7-8 3-8-2-5-10 0-10Z"/>
                    <ellipse cx="-3" cy="-3" rx="1.6" ry="3" fill="#fff" opacity=".4"/>
                </symbol>
                <symbol id="cgs-egg-band" viewBox="-9 -11 18 22">
                    <path fill="currentColor" stroke="rgba(0,0,0,.18)" stroke-width=".8" d="M0-10C5-10 8-2 8 3 8 7 4 10 0 10-4 10-8 7-8 3-8-2-5-10 0-10Z"/>
                    <path fill="none" stroke="#fff3c4" stroke-width="1.4" stroke-linejoin="round" d="M-7.6 1-5 -1-2.5 1 0-1 2.5 1 5-1 7.6 1"/>
                    <path fill="none" stroke="#fff3c4" stroke-width="1" d="M-7.9 4H7.9"/>
                    <ellipse cx="-3" cy="-4" rx="1.4" ry="2.6" fill="#fff" opacity=".4"/>
                </symbol>
            </defs>
        </svg>

        <!-- falling snow / leaves / petals and eggs -->
        <span
            v-for="(p, i) in particles"
            :key="'p' + i"
            class="cgs-p"
            :style="{
                left: p.x + '%',
                width: p.s + 'px',
                height: p.s + 'px',
                color: p.c,
                '--dx': p.dx + 'px',
                '--y': p.y + 'vh',
                animationDuration: p.dur + 's',
                animationDelay: p.delay + 's',
                animationIterationCount: p.n,
            }"
        >
            <svg class="cgs-p__in" :class="'cgs-p__in--' + p.spin" :style="{ animationDuration: p.spin_dur + 's', '--rot': p.rot + 'deg' }" width="100%" height="100%">
                <use :href="'#cgs-' + p.kind"/>
            </svg>
        </span>

        <!-- Halloween: bats crossing the screen -->
        <template v-if="season === 'halloween'">
            <span
                v-for="(b, i) in bats"
                :key="'b' + i"
                class="cgs-bat"
                :class="{ 'is-rtl': b.rtl }"
                :style="{ top: b.top + 'vh', animationDuration: b.dur + 's', animationDelay: b.delay + 's', '--dy': b.dy + 'vh', width: b.s + 'px' }"
            >
                <span class="cgs-bat__bob">
                    <svg class="cgs-bat__flap" viewBox="-20 -10 40 20" width="100%">
                        <path fill="#2b2233" d="M0-4C2-4 3-2 3 0 6-5 12-7 19-4 15-2 14 1 15 4 11 2 7 3 5 6 3 4 1 5 0 6-1 5-3 4-5 6-7 3-11 2-15 4-14 1-15-2-19-4-12-7-6-5-3 0-3-2-2-4 0-4Z"/>
                        <path fill="#2b2233" d="M-2-4-2.6-7-.8-4.6M2-4 2.6-7 .8-4.6"/>
                        <circle cx="-1.1" cy="-1.6" r=".6" fill="#ffd166"/>
                        <circle cx="1.1" cy="-1.6" r=".6" fill="#ffd166"/>
                    </svg>
                </span>
            </span>

            <!-- …and a spider in a yellow helmet rappelling down its thread -->
            <span class="cgs-spider">
                <span class="cgs-spider__drop">
                    <span class="cgs-spider__thread"></span>
                    <svg class="cgs-spider__body" viewBox="-16 -12 32 26" width="34">
                        <g class="cgs-spider__legs" fill="none" stroke="#2b2233" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M-4 0-10-5-14 0M-4 2-11-1-15 5M-4 4-10 4-13 10M-3 5-7 8-9 13"/>
                            <path d="M4 0 10-5 14 0M4 2 11-1 15 5M4 4 10 4 13 10M3 5 7 8 9 13"/>
                        </g>
                        <ellipse cx="0" cy="5" rx="5.5" ry="6" fill="#2b2233"/>
                        <circle cx="0" cy="-1" r="4" fill="#2b2233"/>
                        <path d="M-4.6-1.8C-4.6-6.6 4.6-6.6 4.6-1.8Z" fill="#ffc83d" stroke="#d99a00" stroke-width=".7"/>
                        <circle cx="-1.5" cy="0" r=".9" fill="#fff"/>
                        <circle cx="1.5" cy="0" r=".9" fill="#fff"/>
                    </svg>
                </span>
            </span>
        </template>
    </div>
</template>

<script>
    // Falling particles run at full density until FULL_S, then each one stops
    // after the fall it's in (fill-mode keeps it below the screen), at a random
    // moment between FULL_S and TAPER_S — the snow gets thinner and thinner and
    // the last flakes drift out, rather than everything vanishing at once.
    const FULL_S = 8;
    const TAPER_S = 22;
    const STILL_MS = 12000;     // OS reduced motion (testing mode only): a still frame, then fade
    const FADE_MS = 1800;

    const rand = (a, b) => a + Math.random() * (b - a);
    const pick = (arr) => arr[Math.floor(Math.random() * arr.length)];

    export default {
        name: 'SeasonalScene',
        props: {
            season: { type: String, required: true },
        },
        emits: ['done'],
        data() {
            return { leaving: false, particles: [], bats: [] };
        },
        created() {
            const w = window.innerWidth || 1024;
            const base = Math.round(Math.min(28, Math.max(12, w / 50)));

            if (this.season === 'new_year') {
                this.particles = Array.from({ length: base }, () => {
                    const flake = Math.random() < 0.6;
                    return this.particle(flake ? 'flake' : 'dot', flake ? rand(11, 22) : rand(5, 9), null, rand(8, 13), flake ? 'sway' : 'none');
                });
            }
            else if (this.season === 'halloween') {
                const colors = ['#d9622b', '#e8a33d', '#b5452a', '#8c5a2b', '#c97b1e'];
                this.particles = Array.from({ length: Math.round(base * 0.6) }, () => this.particle('leaf', rand(14, 24), pick(colors), rand(8, 12), 'spin'));
                this.bats = Array.from({ length: w < 576 ? 3 : 5 }, (_, i) => ({
                    top: rand(12, 55),
                    dy: rand(-12, 12),
                    dur: rand(6, 9),
                    delay: i * rand(1.6, 2.4),
                    s: rand(34, 56),
                    rtl: Math.random() < 0.4,
                }));
            }
            else if (this.season === 'easter') {
                const petals = ['#f4a6bd', '#f9c9d6', '#e98aa8', '#fff1b8'];
                const eggs = ['#c8262b', '#c8262b', '#c8262b', '#2a9d8f', '#e9b52d', '#7b5ea7'];
                this.particles = Array.from({ length: base }, () => {
                    if (Math.random() < 0.28) {
                        const c = pick(eggs);
                        return this.particle(c === '#c8262b' && Math.random() < 0.6 ? 'egg' : 'egg-band', rand(16, 24), c, rand(7, 10), 'tumble');
                    }
                    return this.particle('petal', rand(10, 16), pick(petals), rand(8, 12), 'spin');
                });
            }
        },
        mounted() {
            const still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            let total = STILL_MS;
            if (!still) {
                // until the last particle / bat / spider is off screen
                const ends = this.particles.map(p => p.delay + p.n * p.dur)
                    .concat(this.bats.map(b => b.delay + b.dur));
                if (this.season === 'halloween') ends.push(1.2 + 14);   // .cgs-spider__drop
                total = (Math.max(FULL_S, ...ends) + 0.4) * 1000;
            }
            this.t_leave = setTimeout(() => { this.leaving = true; }, total - FADE_MS);
            this.t_done = setTimeout(() => this.$emit('done'), total);
        },
        beforeUnmount() {
            clearTimeout(this.t_leave);
            clearTimeout(this.t_done);
        },
        methods: {
            particle(kind, s, c, base_dur, spin) {
                const delay = rand(0, 5.5);
                // the moment this one lands for the last time, spread evenly over
                // the wind-down (FULL_S … TAPER_S) so the density drops smoothly;
                // the fall speed is nudged so n whole falls end exactly there
                const end = Math.max(rand(FULL_S, TAPER_S), delay + base_dur * 0.85);
                const n = Math.max(1, Math.round((end - delay) / base_dur));
                const dur = (end - delay) / n;
                return {
                    kind, s, c, dur, spin, delay, n,
                    x: rand(0, 98),
                    y: rand(8, 92),           // still position for reduced motion
                    dx: rand(-70, 70),
                    rot: rand(15, 40),
                    spin_dur: rand(2.6, 5.5),
                };
            },
        },
    };
</script>

<style scoped>
    .cgs {
        position: fixed;
        inset: 0;
        z-index: 1040;            /* over the navbar (1030), under modals / toasts */
        pointer-events: none;
        overflow: hidden;
        contain: strict;
        animation: cgs-in .6s ease-out both;
        transition: opacity 1.8s ease;
    }
    .cgs.is-leaving { opacity: 0; }
    .cgs-defs { position: absolute; width: 0; height: 0; overflow: hidden; }

    /* falling particles: the span falls, the svg sways / spins */
    .cgs-p {
        position: absolute;
        top: 0;
        will-change: transform;
        transform: translate3d(0, -12vh, 0);
        animation-name: cgs-fall;
        animation-timing-function: linear;
        animation-fill-mode: both;  /* iteration count is per particle (inline) */
    }
    .cgs-p__in { display: block; overflow: visible; }
    .cgs-p__in--sway   { animation: cgs-sway ease-in-out infinite alternate; }
    .cgs-p__in--spin   { animation: cgs-spin linear infinite; }
    .cgs-p__in--tumble { animation: cgs-sway ease-in-out infinite alternate; }

    /* Halloween bats */
    .cgs-bat {
        position: absolute;
        left: 0;
        will-change: transform;
        animation-name: cgs-fly;
        animation-timing-function: linear;
        animation-iteration-count: 1;
        animation-fill-mode: both;
    }
    .cgs-bat.is-rtl { animation-name: cgs-fly-rtl; }
    .cgs-bat__bob { display: block; animation: cgs-bob 1.1s ease-in-out infinite alternate; }
    .cgs-bat__flap { display: block; overflow: visible; transform-origin: 50% 40%; animation: cgs-flap .22s ease-in-out infinite alternate; }

    /* Halloween spider: rappels down, bounces on the thread, climbs back up */
    .cgs-spider { position: absolute; top: 0; right: 14%; }
    .cgs-spider__drop {
        display: block;
        position: relative;
        will-change: transform;
        animation: cgs-rappel 14s ease-in-out 1.2s both;
    }
    .cgs-spider__thread {
        position: absolute;
        left: 50%;
        bottom: 80%;
        width: 1px;
        height: 110vh;
        background: rgba(43, 34, 51, .55);
    }
    .cgs-spider__body { display: block; overflow: visible; }
    .cgs-spider__legs { transform-box: fill-box; transform-origin: 50% 30%; animation: cgs-legs .5s ease-in-out infinite alternate; }

    @keyframes cgs-in     { from { opacity: 0; } to { opacity: 1; } }
    @keyframes cgs-fall   { from { transform: translate3d(0, -12vh, 0); } to { transform: translate3d(var(--dx), 112vh, 0); } }
    @keyframes cgs-sway   { from { transform: rotate(calc(var(--rot) * -1)); } to { transform: rotate(var(--rot)); } }
    @keyframes cgs-spin   { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
    @keyframes cgs-fly     { from { transform: translate3d(-15vw, 0, 0); } to { transform: translate3d(112vw, var(--dy), 0); } }
    @keyframes cgs-fly-rtl { from { transform: translate3d(112vw, 0, 0) scaleX(-1); } to { transform: translate3d(-15vw, var(--dy), 0) scaleX(-1); } }
    @keyframes cgs-bob    { from { transform: translateY(-8px); } to { transform: translateY(8px); } }
    @keyframes cgs-flap   { from { transform: scaleY(1); } to { transform: scaleY(.45); } }
    @keyframes cgs-legs   { from { transform: rotate(-4deg); } to { transform: rotate(4deg); } }
    @keyframes cgs-rappel {
        0%   { transform: translateY(-40px); }
        26%  { transform: translateY(36vh); }
        31%  { transform: translateY(31vh); }
        36%  { transform: translateY(35vh); }
        40%  { transform: translateY(33.5vh); }
        72%  { transform: translateY(34vh); }
        100% { transform: translateY(-60px); }
    }

    /* OS "reduce motion" (only reachable in testing mode): a still frame */
    @media (prefers-reduced-motion: reduce) {
        .cgs, .cgs *, .cgs-p, .cgs-bat, .cgs-spider__drop { animation: none !important; }
        .cgs-p { transform: translate3d(0, var(--y), 0); }
        .cgs-bat { display: none; }
        .cgs-spider__drop { transform: translateY(30vh); }
    }
</style>
