<template>
    <!-- Admin map editor for an article / region / mount / event: main pin + points / lines / areas,
         "Import from Google map". Saves on its own (set_map/*), separately from the form around it.
         docs/FUNCTIONS_DOCS/guide/map_geometry.md -->
    <div class="cg-mfe">
        <div class="cg-mfe__head">
            <strong><i class="fa fa-map-o" aria-hidden="true"></i> {{ $t('admin.map_editor.title') }}</strong>
            <div class="cg-mfe__head-actions">
                <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="busy" @click="run_import">
                    <i class="fa fa-download" aria-hidden="true"></i> {{ $t('admin.map_editor.import') }}
                </button>
                <button type="button" class="btn btn-sm btn-primary" :disabled="busy || !loaded" @click="save">
                    <i class="fa fa-floppy-o" aria-hidden="true"></i> {{ $t('admin.map_editor.save') }}
                </button>
            </div>
        </div>
        <p class="cg-mfe__help">{{ $t('admin.map_editor.help') }}</p>

        <div v-if="message" class="alert py-2" :class="'alert-' + message.type">
            {{ message.text }}
            <ul v-if="message.list && message.list.length" class="mb-0 mt-1"><li v-for="(w, i) in message.list" :key="i">{{ w }}</li></ul>
        </div>

        <!-- main pin -->
        <div class="cg-mfe__pin row g-2 align-items-end">
            <div class="col-6 col-md-3">
                <label class="form-label small mb-1">{{ $t('admin.map_editor.latitude') }}</label>
                <input type="number" step="0.0000001" min="-90" max="90" class="form-control form-control-sm" v-model.number="latitude" @keydown.enter.prevent>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small mb-1">{{ $t('admin.map_editor.longitude') }}</label>
                <input type="number" step="0.0000001" min="-180" max="180" class="form-control form-control-sm" v-model.number="longitude" @keydown.enter.prevent>
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label small mb-1">{{ $t('admin.map_editor.paste') }}</label>
                <input type="text" class="form-control form-control-sm" placeholder="42.2379, 43.3009" v-model="paste" @change="apply_paste" @keydown.enter.prevent="apply_paste">
            </div>
            <div class="col-12 col-md-2 d-flex gap-1">
                <button type="button" class="btn btn-sm w-100" :class="mode === 'pin' ? 'btn-success' : 'btn-outline-success'" @click="toggle_mode('pin')">
                    <i class="fa fa-map-marker" aria-hidden="true"></i> {{ $t('admin.map_editor.set_pin') }}
                </button>
                <button v-if="latitude !== '' && latitude !== null" type="button" class="btn btn-sm btn-outline-danger" :title="$t('admin.map_editor.clear_pin')" @click="latitude = null; longitude = null">
                    <i class="fa fa-times" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <!-- drawing tools -->
        <div class="cg-mfe__tools">
            <span class="small text-muted">{{ $t('admin.map_editor.add') }}:</span>
            <button v-for="k in ['point', 'line', 'area']" :key="k" type="button" class="btn btn-sm" :class="drawing && drawing.kind === k && drawing.is_new ? 'btn-warning' : 'btn-outline-secondary'" @click="start_new(k)">
                <i class="fa" :class="{ point: 'fa-dot-circle-o', line: 'fa-share-alt', area: 'fa-square-o' }[k]" aria-hidden="true"></i> {{ $t('admin.map_editor.kinds.' + k) }}
            </button>
            <template v-if="drawing">
                <span class="cg-mfe__hint">{{ $t('admin.map_editor.drawing_hint', { n: drawing.coords.length }) }}</span>
                <button type="button" class="btn btn-sm btn-success" :disabled="drawing.coords.length < min_points(drawing.kind)" @click="finish">{{ $t('admin.map_editor.finish') }}</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="!drawing.coords.length" @click="drawing.coords.pop()">{{ $t('admin.map_editor.undo') }}</button>
                <button type="button" class="btn btn-sm btn-outline-danger" @click="cancel">{{ $t('admin.map_editor.cancel') }}</button>
            </template>
            <span v-else-if="mode === 'pin'" class="cg-mfe__hint">{{ $t('admin.map_editor.pin_hint') }}</span>
        </div>

        <!-- map -->
        <div class="cg-mfe__map" :class="{ 'is-drawing': mode }">
            <l-map
                v-if="loaded"
                :zoom="8"
                :center="center"
                :use-global-leaflet="false"
                @ready="on_ready"
                @click="on_map_click"
            >
                <map-base-layers />
                <template v-for="(f, i) in features" :key="f._key">
                    <l-polygon v-if="f.kind === 'area' && f.coords.length >= 3 && f !== drawing" :lat-lngs="f.coords" :color="color(f)" :weight="selected === i ? 4 : 2" :fill-opacity="0.15" @click="select(i)" />
                    <l-polyline v-if="f.kind === 'line' && f.coords.length >= 2 && f !== drawing" :lat-lngs="f.coords" :color="color(f)" :weight="selected === i ? 6 : 4" @click="select(i)" />
                    <l-circle-marker v-if="f.kind === 'point' && f.coords.length && selected !== i" :lat-lng="f.coords[0]" :radius="8" :weight="2" color="#fff" :fill-color="color(f)" :fill-opacity="1" @click="select(i)">
                        <l-tooltip>{{ f.title || $t('admin.map_editor.kinds.point') }}</l-tooltip>
                    </l-circle-marker>
                    <!-- selected: every vertex can be dragged -->
                    <template v-if="selected === i && f !== drawing">
                        <l-marker v-for="(c, j) in f.coords" :key="f._key + '-' + j" :lat-lng="c" :draggable="true" @update:lat-lng="ll => move_vertex(f, j, ll)" />
                    </template>
                </template>
                <!-- the shape being drawn -->
                <template v-if="drawing">
                    <l-polyline v-if="drawing.kind !== 'point' && drawing.coords.length >= 2" :lat-lngs="drawing.kind === 'area' ? drawing.coords.concat([drawing.coords[0]]) : drawing.coords" color="#ff6a3d" :weight="3" :dash-array="'6 6'" />
                    <l-circle-marker v-for="(c, j) in drawing.coords" :key="'d' + j" :lat-lng="c" :radius="5" color="#ff6a3d" :fill-opacity="1" />
                </template>
                <!-- main pin -->
                <l-marker v-if="has_pin" :lat-lng="[latitude, longitude]" :draggable="true" @update:lat-lng="ll => { latitude = round(ll.lat); longitude = round(ll.lng) }">
                    <l-tooltip :options="{ permanent: false }">{{ $t('admin.map_editor.main_pin') }}</l-tooltip>
                </l-marker>
            </l-map>
        </div>

        <!-- features -->
        <div v-if="features.length" class="cg-mfe__list">
            <div v-for="(f, i) in features" :key="f._key" class="cg-mfe__row" :class="{ 'is-selected': selected === i }" @click="select(i)">
                <div class="cg-mfe__row-head">
                    <span class="cg-mfe__swatch" :style="{ background: color(f) }"></span>
                    <strong>{{ i + 1 }}. {{ $t('admin.map_editor.kinds.' + f.kind) }}</strong>
                    <span class="badge" :class="f.source === 'manual' ? 'bg-success' : 'bg-secondary'">{{ f.source === 'manual' ? $t('admin.map_editor.manual') : $t('admin.map_editor.imported') }}</span>
                    <span class="small text-muted">{{ f.coords.length }} {{ $t('admin.map_editor.points') }}</span>
                    <span class="ms-auto d-flex gap-1">
                        <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="i === 0" :title="$t('admin.map_editor.up')" @click.stop="move(i, -1)"><i class="fa fa-arrow-up" aria-hidden="true"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="i === features.length - 1" :title="$t('admin.map_editor.down')" @click.stop="move(i, 1)"><i class="fa fa-arrow-down" aria-hidden="true"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" :title="$t('admin.map_editor.redraw')" @click.stop="redraw(i)"><i class="fa fa-pencil" aria-hidden="true"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-danger" :title="$t('admin.map_editor.delete')" @click.stop="remove(i)"><i class="fa fa-trash" aria-hidden="true"></i></button>
                    </span>
                </div>
                <div class="row g-2">
                    <div class="col-md-3">
                        <select class="form-select form-select-sm" v-model="f.type">
                            <option :value="null">— {{ $t('admin.map_editor.type') }} —</option>
                            <option v-for="t in types" :key="t" :value="t">{{ $t('global.map.types.' + t) }}</option>
                        </select>
                    </div>
                    <div class="col-md-3"><input type="text" class="form-control form-control-sm" maxlength="255" v-model="f.title" @keydown.enter.prevent :placeholder="$t('admin.map_editor.title_en')"></div>
                    <div class="col-md-3"><input type="text" class="form-control form-control-sm" maxlength="255" v-model="f.ka_title" @keydown.enter.prevent :placeholder="$t('admin.map_editor.title_ka')"></div>
                    <div class="col-md-3 d-flex gap-1">
                        <input type="color" class="form-control form-control-sm form-control-color" :value="f.color || default_color(f)" @input="f.color = $event.target.value" :title="$t('admin.map_editor.color')">
                        <button v-if="f.color" type="button" class="btn btn-sm btn-outline-secondary" :title="$t('admin.map_editor.color_reset')" @click.stop="f.color = null"><i class="fa fa-undo" aria-hidden="true"></i></button>
                    </div>
                    <div class="col-md-6">
                        <select class="form-select form-select-sm" v-model="f.link_article_id">
                            <option :value="null">— {{ $t('admin.map_editor.link') }} —</option>
                            <option v-for="a in articles" :key="a.id" :value="a.id">[{{ a.category }}] {{ a.title }}</option>
                        </select>
                    </div>
                    <div class="col-md-6"><textarea class="form-control form-control-sm" rows="1" v-model="f.note" :placeholder="$t('admin.map_editor.note')"></textarea></div>
                </div>
            </div>
        </div>
        <p v-else-if="loaded" class="small text-muted mt-2">{{ $t('admin.map_editor.empty') }}</p>
    </div>
</template>

<script>
    import { LMap, LMarker, LCircleMarker, LPolyline, LPolygon, LTooltip } from '@vue-leaflet/vue-leaflet'
    import 'leaflet/dist/leaflet.css'
    import L from 'leaflet'
    import MapBaseLayers from '../../../global_components/maps/MapBaseLayersComponent.vue'
    import { TYPE_COLORS, all_coords } from '../../../../services/guide/mapLinks'

    // webpack breaks Leaflet's default marker image URLs
    delete L.Icon.Default.prototype._getIconUrl
    L.Icon.Default.mergeOptions({
        iconRetinaUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-icon-2x.png',
        iconUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-icon.png',
        shadowUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-shadow.png',
    })

    let key_seq = 0

    export default {
        name: 'MapFeaturesEditorComponent',
        components: { LMap, LMarker, LCircleMarker, LPolyline, LPolygon, LTooltip, MapBaseLayers },
        props: {
            // article | region | mount | event
            model: { type: String, required: true },
            id: { type: [Number, String], required: true },
        },
        data() {
            return {
                loaded: false,
                busy: false,
                latitude: null,
                longitude: null,
                paste: '',
                features: [],
                articles: [],
                types: [],
                selected: null,
                // null | 'pin' | 'draw'
                mode: null,
                // the feature being drawn (new, or an existing one being redrawn)
                drawing: null,
                message: null,
                map: null,
            }
        },
        computed: {
            has_pin() {
                return this.latitude !== null && this.latitude !== '' && this.longitude !== null && this.longitude !== ''
                    && !isNaN(Number(this.latitude)) && !isNaN(Number(this.longitude))
            },
            center() {
                if (this.has_pin) return [Number(this.latitude), Number(this.longitude)]
                const c = all_coords(this.features)
                return c[0] || [42.2, 43.6]
            },
        },
        mounted() {
            this.load()
        },
        methods: {
            url(action) { return '/set_map/' + action + '/' + this.model + '/' + this.id },
            round(v) { return Math.round(Number(v) * 1e7) / 1e7 },
            min_points(kind) { return { point: 1, line: 2, area: 3 }[kind] },
            default_color(f) { return TYPE_COLORS[f.type] || TYPE_COLORS.other },
            color(f) { return f.color || this.default_color(f) },

            apply(data) {
                this.latitude = data.latitude
                this.longitude = data.longitude
                this.features = (data.features || []).map(f => ({ ...f, _key: ++key_seq }))
                this.articles = data.articles || this.articles
                this.types = data.types || this.types
                this.selected = null
                this.drawing = null
                this.mode = null
            },
            load() {
                axios.get(this.url('features'))
                    .then(r => { this.apply(r.data); this.loaded = true; this.$nextTick(() => this.fit()) })
                    .catch(() => { this.message = { type: 'danger', text: this.$t('admin.map_editor.load_error') } })
            },
            payload() {
                return {
                    latitude: this.has_pin ? Number(this.latitude) : null,
                    longitude: this.has_pin ? Number(this.longitude) : null,
                    features: this.features.map(f => ({
                        id: f.id || null, kind: f.kind, type: f.type || null,
                        title: f.title || null, ka_title: f.ka_title || null, note: f.note || null,
                        coords: f.coords, color: f.color || null, link_article_id: f.link_article_id || null,
                    })),
                }
            },
            save() {
                if (this.drawing) this.finish()
                this.busy = true
                axios.post(this.url('features'), this.payload())
                    .then(r => {
                        this.apply(r.data)
                        const w = r.data.warnings || []
                        this.message = { type: w.length ? 'warning' : 'success', text: this.$t('admin.map_editor.saved'), list: w }
                    })
                    .catch(e => {
                        const v = e.response && e.response.data && e.response.data.validation
                        this.message = { type: 'danger', text: this.$t('admin.map_editor.save_error'), list: v ? Object.values(v).flat() : [] }
                    })
                    .finally(() => { this.busy = false })
            },
            run_import() {
                if (!confirm(this.$t('admin.map_editor.import_confirm'))) return
                this.busy = true
                axios.post(this.url('import'))
                    .then(r => {
                        this.apply(r.data)
                        const i = r.data.import || {}
                        this.message = i.error
                            ? { type: 'danger', text: this.$t('admin.map_editor.import_error', { error: i.error }) }
                            : { type: i.warnings && i.warnings.length ? 'warning' : 'success', text: this.$t('admin.map_editor.import_done', { found: i.found, linked: i.linked }), list: i.warnings }
                        this.$nextTick(() => this.fit())
                    })
                    .catch(() => { this.message = { type: 'danger', text: this.$t('admin.map_editor.save_error') } })
                    .finally(() => { this.busy = false })
            },

            on_ready(map) {
                this.map = map
                this.fit()
                setTimeout(() => { if (this.map) this.map.invalidateSize() }, 300)
            },
            fit() {
                if (!this.map) return
                const c = all_coords(this.features, this.has_pin ? [[Number(this.latitude), Number(this.longitude)]] : [])
                if (c.length > 1) this.map.fitBounds(c, { padding: [30, 30], maxZoom: 15 })
                else if (c.length === 1) this.map.setView(c[0], 14)
            },
            // "42.2379, 43.3009" (Google's "copy coordinates") → main pin
            apply_paste() {
                const m = String(this.paste).match(/(-?\d+(?:\.\d+)?)\s*[,;\s]\s*(-?\d+(?:\.\d+)?)/)
                if (!m) return
                this.latitude = this.round(m[1])
                this.longitude = this.round(m[2])
                this.paste = ''
                if (this.map) this.map.setView([this.latitude, this.longitude], Math.max(this.map.getZoom(), 13))
            },
            toggle_mode(mode) {
                if (this.drawing) this.cancel()
                this.mode = this.mode === mode ? null : mode
            },
            on_map_click(e) {
                if (!e || !e.latlng) return
                const c = [this.round(e.latlng.lat), this.round(e.latlng.lng)]
                if (this.mode === 'pin') {
                    this.latitude = c[0]
                    this.longitude = c[1]
                    this.mode = null
                } else if (this.mode === 'draw' && this.drawing) {
                    this.drawing.coords.push(c)
                    if (this.drawing.kind === 'point') this.finish()
                }
            },
            start_new(kind) {
                if (this.drawing) this.cancel()
                this.drawing = { _key: ++key_seq, id: null, kind, type: null, title: null, ka_title: null, note: null, coords: [], color: null, link_article_id: null, source: 'manual', is_new: true }
                this.mode = 'draw'
                this.selected = null
            },
            redraw(i) {
                if (this.drawing) this.cancel()
                const f = this.features[i]
                this.drawing = f
                f._backup = f.coords
                f.coords = []
                this.mode = 'draw'
                this.selected = i
            },
            finish() {
                const d = this.drawing
                if (!d) return
                if (d.coords.length < this.min_points(d.kind)) return this.cancel()
                if (d.is_new) {
                    delete d.is_new
                    this.features.push(d)
                    this.selected = this.features.length - 1
                } else {
                    delete d._backup
                }
                this.drawing = null
                this.mode = null
            },
            cancel() {
                const d = this.drawing
                if (d && !d.is_new && d._backup) { d.coords = d._backup; delete d._backup }
                this.drawing = null
                this.mode = null
            },
            select(i) {
                if (this.mode) return
                this.selected = this.selected === i ? null : i
            },
            move_vertex(f, j, ll) {
                f.coords.splice(j, 1, [this.round(ll.lat), this.round(ll.lng)])
            },
            move(i, dir) {
                const list = this.features
                const [f] = list.splice(i, 1)
                list.splice(i + dir, 0, f)
                this.selected = i + dir
            },
            remove(i) {
                if (!confirm(this.$t('admin.map_editor.delete_confirm'))) return
                this.features.splice(i, 1)
                this.selected = null
            },
        },
    }
</script>

<style scoped>
.cg-mfe { border: 1px solid var(--cg-line); border-radius: var(--cg-r); padding: 14px; background: var(--cg-surface); }
.cg-mfe__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; }
.cg-mfe__head-actions { display: flex; gap: 6px; }
.cg-mfe__help { font-size: .82rem; color: var(--cg-muted); margin: 6px 0 10px; }
.cg-mfe__pin { margin-bottom: 10px; }
.cg-mfe__tools { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-bottom: 8px; }
.cg-mfe__hint { font-size: .8rem; color: var(--cg-accent-dark); }
.cg-mfe__map { position: relative; height: 440px; border-radius: var(--cg-r-sm); overflow: hidden; z-index: 0; }
.cg-mfe__map.is-drawing :deep(.leaflet-container) { cursor: crosshair; }
.cg-mfe__list { display: flex; flex-direction: column; gap: 8px; margin-top: 12px; max-height: 520px; overflow: auto; }
.cg-mfe__row { border: 1px solid var(--cg-line); border-radius: var(--cg-r-sm); padding: 8px 10px; cursor: pointer; }
.cg-mfe__row.is-selected { border-color: var(--cg-accent); box-shadow: 0 0 0 2px var(--cg-accent-soft); }
.cg-mfe__row-head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 6px; }
.cg-mfe__swatch { width: 14px; height: 14px; border-radius: 50%; border: 2px solid #fff; box-shadow: 0 0 0 1px var(--cg-line); }
</style>
