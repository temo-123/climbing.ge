<template>
    <!-- Comfortable navigation around any <l-map> (put the l-map in the default slot and call
         attach(map) from its @ready). docs/FUNCTIONS_DOCS/guide/map_geometry.md#navigation
         - wheel: zooms after a click on the map (until the mouse leaves) or with Ctrl / ⌘;
           otherwise the page scrolls and a hint says how
         - touch: two fingers move / zoom the map, one finger scrolls the page (hint)
         - full screen: everything free (one-finger drag, wheel), Esc / × to leave
         - my location, show all, optional spot search (#search slot) -->
    <div ref="frame" class="cg-mapframe" :class="{ 'is-full': full, 'is-active': active }" :style="full ? null : (height ? { height } : null)">
        <slot></slot>

        <!-- top-left, under Leaflet's zoom buttons -->
        <div class="cg-mapframe__tools">
            <button type="button" class="cg-mapframe__btn" :title="full ? $t('global.map.exit_fullscreen') : $t('global.map.fullscreen')" :aria-label="full ? $t('global.map.exit_fullscreen') : $t('global.map.fullscreen')" @click="toggle_full">
                <i class="fa" :class="full ? 'fa-compress' : 'fa-expand'" aria-hidden="true"></i>
            </button>
            <button v-if="can_locate" type="button" class="cg-mapframe__btn" :class="{ 'is-busy': locating }" :title="$t('global.map.locate')" :aria-label="$t('global.map.locate')" @click="locate">
                <i class="fa" :class="locating ? 'fa-spinner fa-spin' : 'fa-crosshairs'" aria-hidden="true"></i>
            </button>
            <button v-if="fit" type="button" class="cg-mapframe__btn" :title="$t('global.map.show_all')" :aria-label="$t('global.map.show_all')" @click="fit()">
                <i class="fa fa-arrows-alt" aria-hidden="true"></i>
            </button>
        </div>

        <!-- spot search (top centre) -->
        <div v-if="$slots.search" class="cg-mapframe__search"><slot name="search"></slot></div>

        <transition name="cg-mapframe-fade">
            <div v-if="hint" class="cg-mapframe__hint" aria-live="polite"><span>{{ hint }}</span></div>
        </transition>
    </div>
</template>

<script>
    import L from 'leaflet'

    const is_mac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent)

    export default {
        name: 'MapFrameComponent',
        props: {
            height: { type: String, default: null },
            // () => void — fits every pin ("Show all" button)
            fit: { type: Function, default: null },
        },
        emits: ['fullscreen'],
        data() {
            return {
                full: false,
                active: false,
                hint: '',
                locating: false,
                // browsers allow geolocation only on secure pages (https / localhost) — hidden elsewhere
                can_locate: typeof navigator !== 'undefined' && !!navigator.geolocation && (typeof window === 'undefined' || window.isSecureContext !== false),
            }
        },
        created() {
            // not reactive: Leaflet objects
            this.map = null
            this.me = null
            this.hint_timer = null
            this.touch = typeof window !== 'undefined' && ('ontouchstart' in window || navigator.maxTouchPoints > 0)
        },
        beforeUnmount() {
            this.set_full(false)
            const c = this.map && this.map.getContainer()
            if (c) {
                c.removeEventListener('wheel', this.on_wheel)
                c.removeEventListener('pointerdown', this.on_pointer, { capture: true })
                c.removeEventListener('pointermove', this.on_pointer, { capture: true })
                c.removeEventListener('touchmove', this.on_touch_move)
            }
            document.removeEventListener('keydown', this.on_key)
            document.removeEventListener('fullscreenchange', this.on_fullscreen_change)
            document.removeEventListener('webkitfullscreenchange', this.on_fullscreen_change)
            clearTimeout(this.hint_timer)
        },
        methods: {
            attach(map) {
                this.map = map
                const c = map.getContainer()
                map.scrollWheelZoom.disable()
                c.addEventListener('wheel', this.on_wheel, { passive: false })
                map.on('click', () => this.activate())
                c.addEventListener('mouseleave', () => this.deactivate())
                if (this.touch) {
                    // one finger scrolls the page: the browser picks scroll vs. map when the finger
                    // goes down (Leaflet's touch-action), so one-finger drag is off beforehand.
                    // Two fingers still move + zoom the map (Leaflet's pinch also pans).
                    // A mouse / pen (touch-screen laptops) gets normal dragging back.
                    map.dragging.disable()
                    c.addEventListener('pointerdown', this.on_pointer, { capture: true, passive: true })
                    c.addEventListener('pointermove', this.on_pointer, { capture: true, passive: true })
                    c.addEventListener('touchmove', this.on_touch_move, { passive: true })
                }
                document.addEventListener('fullscreenchange', this.on_fullscreen_change)
                document.addEventListener('webkitfullscreenchange', this.on_fullscreen_change)
                setTimeout(() => map.invalidateSize(), 300)
            },

            /* ── wheel ── */
            activate() {
                if (!this.map || this.touch) return
                this.active = true
                this.map.scrollWheelZoom.enable()
            },
            deactivate() {
                if (!this.map || this.full) return
                this.active = false
                this.map.scrollWheelZoom.disable()
            },
            on_wheel(e) {
                if (this.full || this.active) return
                if (e.ctrlKey || e.metaKey) {
                    // pinch on a trackpad also arrives as ctrl + wheel
                    e.preventDefault()
                    const step = e.deltaY < 0 ? 1 : -1
                    this.map.setZoomAround(this.map.mouseEventToContainerPoint(e), this.map.getZoom() + step)
                    return
                }
                this.show_hint(this.$t('global.map.hint_wheel', { key: is_mac ? '⌘' : 'Ctrl' }))
            },

            /* ── touch: two fingers move the map, one scrolls the page ── */
            on_pointer(e) {
                if (this.full || !this.map) return
                const mouse = e.pointerType === 'mouse' || e.pointerType === 'pen'
                if (mouse && !this.map.dragging.enabled()) this.map.dragging.enable()
                // back to page-scroll for the next touch
                else if (e.type === 'pointerdown' && e.pointerType === 'touch' && this.map.dragging.enabled()) this.map.dragging.disable()
            },
            on_touch_move(e) {
                if (this.full || !this.map) return
                if (e.touches.length === 1 && !this.map.dragging.enabled()) this.show_hint(this.$t('global.map.hint_touch'))
            },

            show_hint(text, ms = 1600) {
                this.hint = text
                clearTimeout(this.hint_timer)
                this.hint_timer = setTimeout(() => { this.hint = '' }, ms)
            },

            /* ── full screen: the browser's Fullscreen API (also inside modals), else a fixed layer (iPhone) ── */
            toggle_full() {
                const el = this.$refs.frame
                const api_full = document.fullscreenElement || document.webkitFullscreenElement
                if (!this.full) {
                    const req = el && (el.requestFullscreen || el.webkitRequestFullscreen)
                    if (req) {
                        Promise.resolve(req.call(el)).catch(() => this.set_full(true))
                        return
                    }
                    this.set_full(true)
                } else if (api_full) {
                    (document.exitFullscreen || document.webkitExitFullscreen).call(document)
                } else {
                    this.set_full(false)
                }
            },
            on_fullscreen_change() {
                const el = document.fullscreenElement || document.webkitFullscreenElement
                this.set_full(!!el && el === this.$refs.frame)
            },
            set_full(on) {
                if (this.full === on) return
                this.full = on
                document.documentElement.classList.toggle('cg-map-fullscreen', on)
                if (on) document.addEventListener('keydown', this.on_key)
                else document.removeEventListener('keydown', this.on_key)
                if (this.map) {
                    if (on) { this.map.dragging.enable(); this.map.scrollWheelZoom.enable(); this.active = true }
                    else {
                        this.active = false
                        this.map.scrollWheelZoom.disable()
                        if (this.touch) this.map.dragging.disable()
                    }
                    this.$nextTick(() => setTimeout(() => this.map && this.map.invalidateSize(), 50))
                }
                this.hint = ''
                this.$emit('fullscreen', on)
            },
            on_key(e) {
                // the Fullscreen API handles Esc itself
                if (e.key === 'Escape' && !(document.fullscreenElement || document.webkitFullscreenElement)) this.set_full(false)
            },

            /* ── my location ── */
            locate() {
                if (!this.map || this.locating) return
                this.locating = true
                navigator.geolocation.getCurrentPosition(pos => {
                    this.locating = false
                    const here = [pos.coords.latitude, pos.coords.longitude]
                    if (this.me) this.me.remove()
                    this.me = L.layerGroup([
                        L.circle(here, { radius: Math.min(pos.coords.accuracy || 50, 2000), color: '#1a73e8', weight: 1, fillOpacity: .12 }),
                        L.circleMarker(here, { radius: 7, color: '#fff', weight: 3, fillColor: '#1a73e8', fillOpacity: 1 }).bindTooltip(this.$t('global.map.you_are_here')),
                    ]).addTo(this.map)
                    this.map.flyTo(here, Math.max(this.map.getZoom(), 12), { duration: .8 })
                }, err => {
                    this.locating = false
                    // 1 = denied, 2 = unavailable, 3 = timeout
                    const key = { 1: 'locate_denied', 2: 'locate_unavailable', 3: 'locate_timeout' }[err && err.code] || 'locate_error'
                    this.show_hint(this.$t('global.map.' + key), 3500)
                }, { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 })
            },
        },
    }
</script>

<style scoped>
.cg-mapframe {
    position: relative;
    width: 100%;
    height: 420px;
    border-radius: var(--cg-r-lg);
    overflow: hidden;
    /* keep Leaflet's panes (z-index 400+) under the sticky navbar */
    z-index: 0;
    transition: box-shadow .2s var(--cg-ease);
}
.cg-mapframe.is-active { box-shadow: 0 0 0 2px var(--cg-accent); }
@media (max-width: 575.98px) {
    .cg-mapframe { height: 340px; }
}
.cg-mapframe:fullscreen { width: 100%; height: 100%; border-radius: 0; }
.cg-mapframe.is-full {
    position: fixed;
    inset: 0;
    z-index: 3000;
    height: 100vh;
    height: 100dvh;
    border-radius: 0;
}

.cg-mapframe__tools {
    position: absolute;
    left: 10px;
    top: 84px;
    z-index: 800;
    display: flex;
    flex-direction: column;
    border-radius: 6px;
    box-shadow: 0 1px 5px rgba(0, 0, 0, .3);
    overflow: hidden;
}
.cg-mapframe__btn {
    width: 34px;
    height: 34px;
    border: 0;
    border-bottom: 1px solid #ddd;
    background: #fff;
    color: var(--cg-ink);
    font-size: 15px;
    line-height: 34px;
    text-align: center;
}
.cg-mapframe__btn:last-child { border-bottom: 0; }
.cg-mapframe__btn:hover { background: #f4f4f4; color: var(--cg-accent); }
.cg-mapframe__btn:focus-visible { outline: 2px solid var(--cg-accent); outline-offset: -2px; }

.cg-mapframe__search {
    position: absolute;
    top: 10px;
    left: 56px;
    right: 56px;
    z-index: 800;
    display: flex;
    justify-content: center;
    pointer-events: none;
}
.cg-mapframe__search > * { pointer-events: auto; }

.cg-mapframe__hint {
    position: absolute;
    inset: 0;
    z-index: 900;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(21, 33, 43, .45);
    pointer-events: none;
}
.cg-mapframe__hint span {
    max-width: 80%;
    padding: .6rem 1rem;
    border-radius: 2rem;
    background: rgba(21, 33, 43, .85);
    color: #fff;
    font-size: .95rem;
    font-weight: 600;
    text-align: center;
}
.cg-mapframe-fade-enter-active, .cg-mapframe-fade-leave-active { transition: opacity .25s; }
.cg-mapframe-fade-enter-from, .cg-mapframe-fade-leave-to { opacity: 0; }

/* bigger touch targets for Leaflet's own controls */
.cg-mapframe :deep(.leaflet-control-zoom a) { width: 34px; height: 34px; line-height: 34px; font-size: 18px; }
.cg-mapframe :deep(.leaflet-control-layers-toggle) { width: 36px; height: 36px; }
</style>

<style>
/* page behind a full-screen map doesn't scroll */
html.cg-map-fullscreen, html.cg-map-fullscreen body { overflow: hidden !important; }
</style>
