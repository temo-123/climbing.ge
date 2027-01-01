<template>
<StackModal
        v-model="is_show_mtp_modal"
        :title="$t('guide.route.mtp_title')"
        :size="'xxl'"
        :saveButton="{ visible: false }"
        :cancelButton="{ visible: false }"
        @close="close_mtp_modal"
    >

        <div class="model-body">
            <div class="container">
                <!-- Loading -->
                <div v-if="loading" class="text-center py-4">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p class="mt-2 text-muted">{{ $t('guide.route.loading_mtp_details') }}</p>
                </div>

                <div v-else>
                    <!-- MTP overview -->
                    <div class="modal-section overview">
                        <h2 class="section-title">{{ $t('guide.route.mtp_details') }}</h2>
                        <p class="route-detail">{{ $t("common.name") }} — {{ mtpName }}</p>
                        <p class="route-detail" v-if="mtp_detals.mtp && mtp_detals.mtp.height">{{ $t("common.height") }} — {{ mtp_detals.mtp.height }}</p>
                        <div v-if="mtpText" class="mtp-description mt-2" v-html="mtpText"></div>
                        <div class="mt-3" v-if="mtp_detals.reviews_count > 0 || mtp_detals.ascents_count > 0">
                            <starsReiting
                                :reviews_count_prop="mtp_detals.reviews_count"
                                :reviews_stars_prop="mtp_detals.reviews_stars"
                                :ascents_count_prop="mtp_detals.ascents_count || 0"
                            />
                        </div>
                    </div>

                    <!-- Pitches section -->
                    <div class="modal-section pitches">
                        <h3 class="section-title">{{ $t('guide.route.pitches') }}</h3>

                        <div v-if="!hasPitches" class="text-center py-3 text-muted">
                            <p>{{ $t('guide.route.no_pitch_info') }}</p>
                        </div>

                        <div v-else>
                            <!-- ── Single canvas: sector image + ALL pitch lines ── -->
                            <div v-if="pitchImageSrc" class="pitch-canvas-block mb-2">
                                <canvas-json-show
                                    :json_items="allPitchJsonItems"
                                    :image_src="pitchImageSrc"
                                    :composite_src="pitchCompositeSrc"
                                    :selected_id="selected_pitch_id"
                                    :show_all="true"
                                    :interactive="true"
                                    :extra_item="extraDrawing"
                                    @item-click="e => selectPitch(e.id)"
                                />
                            </div>

                            <!-- Selection hint -->
                            <div class="select-hint mb-2" v-if="pitchImageSrc">
                                <template v-if="selected_pitch_id && selectedPitch">
                                    <span class="green-tag">&#9679; {{ $t('guide.sector_view.pitch_highlighted', { num: selectedPitch.num, name: selectedPitch.name }) }}</span>
                                    <span class="text-muted small ms-2">{{ $t('guide.sector_view.pitch_deselect') }}</span>
                                </template>
                                <template v-else>
                                    <span class="text-muted small">{{ $t('guide.sector_view.pitch_click_hint') }}</span>
                                </template>
                            </div>

                            <!-- Pitch table (clickable) -->
                            <div class="table-responsive mb-3">
                                <table class="table table-hover pitch-table cg-route-table">
                                    <thead>
                                        <tr>
                                            <th>N</th>
                                            <th>{{ $t("common.name") }}</th>
                                            <th>{{ $t("common.height") }}</th>
                                            <th>{{ $t("guide.route.bolts") }}</th>
                                            <th>{{ any_rock_grade(mtp_detals.mtp_pitchs) ? $t("guide.route.grade fr") : $t("guide.route.grade") }}</th>
                                            <th class="display-none-720px" v-if="any_rock_grade(mtp_detals.mtp_pitchs)">{{ $t("guide.route.grade yds") }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-for="pitch in mtp_detals.mtp_pitchs"
                                            :key="pitch.id"
                                            :ref="'pitch-row-' + pitch.id"
                                            class="pitch-row"
                                            :class="{ 'pitch-active': selected_pitch_id == pitch.id }"
                                            @click="selectPitch(pitch.id)"
                                        >
                                            <td>{{ pitch.num }}</td>
                                            <td>{{ pitch.name || '—' }}</td>
                                            <td>{{ pitch.height || '—' }}</td>

                                            <td v-if="pitch.category === 'tred'">{{ $t('guide.sector_view.trad') }}</td>
                                            <td v-else-if="pitch.category === 'sport climbing'">{{ pitch.bolts || '?' }}</td>
                                            <td v-else>—</td>

                                            <td v-if="pitch.or_grade">{{ pitch.grade || '—' }} / {{ pitch.or_grade }}</td>
                                            <td v-else>{{ pitch.grade || '—' }}</td>

                                            <template v-if="any_rock_grade(mtp_detals.mtp_pitchs)">
                                                <td class="display-none-720px" v-if="!has_rock_grade(pitch)">—</td>
                                                <td class="display-none-720px" v-else-if="pitch.or_grade">{{ lead_grade_chart(pitch.grade || '') }} / {{ lead_grade_chart(pitch.or_grade) }}</td>
                                                <td class="display-none-720px" v-else>{{ lead_grade_chart(pitch.grade || '') }}</td>
                                            </template>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Pitch text descriptions (no per-pitch canvas — all on single canvas above) -->
                            <div
                                v-for="pitch in pitchesWithText"
                                :key="'text-' + pitch.id"
                                class="pitch-text-block p-2 mb-2"
                                :class="{ 'pitch-text-selected': selected_pitch_id == pitch.id }"
                            >
                                <strong>{{ $t('guide.route.pitches') }} {{ pitch.num }}: {{ pitch.name }}</strong>
                                <div v-html="pitchText(pitch)" class="mt-1"></div>
                            </div>
                        </div>
                    </div>

                    <div class="flex-row mt-3 w-100">
                        <button class="btn btn-success" @click="open_review_modal">
                            {{ $t('guide.route.make_review') }}
                        </button>
                        <button
                            class="btn btn-primary float-end"
                            v-if="mtp_detals.reviews_count > 0"
                            @click="open_all_reviews_modal"
                        >
                            {{ $t('guide.route.show_feedbacks') }}
                        </button>
                    </div>

                    <div class="flex-row mt-3 w-100">
                        <button class="btn btn-success" @click="open_ascent_modal">
                            <i class="fa fa-flag-checkered"></i> {{ $t('guide.mtp_ascent.record_btn') }}
                        </button>
                        <button
                            class="btn btn-primary float-end"
                            v-if="mtp_detals.ascents_count > 0"
                            @click="open_ascents_list_modal"
                        >
                            {{ $t('guide.mtp_ascent.show_ascents_btn', { count: mtp_detals.ascents_count }) }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </StackModal>
</template>

<script>
import grade_chart from '../../../../../../mixins/grade_chart_mixin.js'
import starsReiting from '../../../../../global_components/StarReitingShowComponent.vue'

export default {
    mixins: [grade_chart],
    components: { starsReiting },
    props: [],
    watch: {
        pitchSectorImageId(sectorImageId) {
            this.fetchExtraDrawing(sectorImageId);
        },
    },
    data() {
        return {
            is_show_mtp_modal: false,
            mtp_detals: {},
            loading: false,
            selected_pitch_id: null,
            // The general-purpose "extra info" annotation for this MTP's
            // sector image (approach notes, hazards, landmarks) — shared with
            // routes drawn on the SAME sector image (SectorImageExtraDrawing,
            // keyed only by sector_image_id), not tied to any one pitch.
            // Missing here entirely used to mean an admin's saved extra
            // drawing never showed in the public MTP viewer at all, even
            // though the exact same drawing showed fine on the sector page's
            // own modal (SectorCanvasModalComponent.vue) and in the admin
            // editor — a real bug, fixed September 2026.
            extraDrawing: null,
        };
    },
    computed: {
        currentLocale() {
            return localStorage.getItem('locale') || 'us';
        },
        mtpName() {
            return this.mtp_detals.mtp ? this.mtp_detals.mtp.name : '';
        },
        mtpText() {
            if (!this.mtp_detals || !this.mtp_detals.mtp) return '';
            const m = this.mtp_detals.mtp;
            if (this.currentLocale === 'ka') return m.text_ka || m.text_us || '';
            return m.text_us || m.text_ka || '';
        },
        hasPitches() {
            return this.mtp_detals.mtp_pitchs && this.mtp_detals.mtp_pitchs.length > 0;
        },
        // Build json_items array for canvas-json-show — all pitches with drawings.
        // Must include canvas_width/canvas_height/bg_* alongside the json itself —
        // CanvasJsonDataShowComponent's per-item _itemScale/_itemOffset read these
        // to place each pitch's strokes correctly on the current background image;
        // without them every pitch silently fell back to a 1:1/no-offset guess,
        // which is what made the overlay land at the wrong size/position.
        allPitchJsonItems() {
            if (!this.mtp_detals.mtp_pitchs) return [];
            return this.mtp_detals.mtp_pitchs
                .map(p => ({
                    id: p.id,
                    json: this.parsePitchJson(p),
                    canvas_width: p.json ? p.json.canvas_width : null,
                    canvas_height: p.json ? p.json.canvas_height : null,
                    bg_left: p.json ? p.json.bg_left : null,
                    bg_top: p.json ? p.json.bg_top : null,
                    bg_width: p.json ? p.json.bg_width : null,
                    bg_height: p.json ? p.json.bg_height : null,
                }))
                .filter(item => item.json !== null);
        },
        // Sector image src — from the first pitch that has a drawing
        pitchImageSrc() {
            if (!this.mtp_detals.mtp_pitchs) return null;
            const p = this.mtp_detals.mtp_pitchs.find(p => p.json && p.json.sector_image_filename);
            if (!p) return null;
            return p.json.has_original
                ? '/public/images/sector_img/origin_img/' + p.json.sector_image_filename
                : '/public/images/sector_img/' + p.json.sector_image_filename;
        },
        pitchCompositeSrc() {
            if (!this.mtp_detals.mtp_pitchs) return null;
            const p = this.mtp_detals.mtp_pitchs.find(p => p.json && p.json.sector_image_filename && p.json.has_original);
            return p ? '/public/images/sector_img/' + p.json.sector_image_filename : null;
        },
        // Same pitch pitchImageSrc/pitchCompositeSrc key off — its sector_image_id
        // is what SectorImageExtraDrawing (and every route's own drawing on this
        // same photo) is keyed by too.
        pitchSectorImageId() {
            if (!this.mtp_detals.mtp_pitchs) return null;
            const p = this.mtp_detals.mtp_pitchs.find(p => p.json && p.json.sector_image_id);
            return p ? p.json.sector_image_id : null;
        },
        selectedPitch() {
            if (!this.selected_pitch_id || !this.mtp_detals.mtp_pitchs) return null;
            return this.mtp_detals.mtp_pitchs.find(p => p.id == this.selected_pitch_id) || null;
        },
        pitchesWithText() {
            if (!this.mtp_detals.mtp_pitchs) return [];
            return this.mtp_detals.mtp_pitchs.filter(p => p.text_us || p.text_ka);
        },
    },
    methods: {
        pitchText(pitch) {
            if (this.currentLocale === 'ka') return pitch.text_ka || pitch.text_us || '';
            return pitch.text_us || pitch.text_ka || '';
        },
        // Double-parse: DB stores JSON.stringify(paper.exportJSON()) → double-encoded
        parsePitchJson(pitch) {
            if (!pitch.json || !pitch.json.json) return null;
            let j = pitch.json.json;
            try {
                if (typeof j === 'string') j = JSON.parse(j);
                if (typeof j === 'string') j = JSON.parse(j);
            } catch(_) { return null; }
            return j;
        },
        // Mirrors SectorCanvasModalComponent.vue's identical method — fetches
        // the current sector image's general "extra info" annotation
        // (approach notes, hazards, landmarks), separate from pitch drawings,
        // never selectable/hoverable, drawn as its own layer on the canvas.
        async fetchExtraDrawing(sectorImageId) {
            this.extraDrawing = null;
            if (!sectorImageId) return;
            try {
                const res = await axios.get('/get_sector/get_sector_image_extra_drawing/get/' + sectorImageId);
                const drawing = res.data && res.data.extra_drawing;
                if (!drawing || !drawing.json) return;
                let parsed = typeof drawing.json === 'string' ? JSON.parse(drawing.json) : drawing.json;
                if (typeof parsed === 'string') parsed = JSON.parse(parsed);
                this.extraDrawing = {
                    json: parsed,
                    canvas_width: drawing.canvas_width || null,
                    canvas_height: drawing.canvas_height || null,
                    bg_left: drawing.bg_left ?? null,
                    bg_top: drawing.bg_top ?? null,
                    bg_width: drawing.bg_width || null,
                    bg_height: drawing.bg_height || null,
                };
            } catch (_) {}
        },
        selectPitch(pitchId) {
            this.selected_pitch_id = this.selected_pitch_id == pitchId ? null : pitchId;
            if (this.selected_pitch_id) {
                this.$nextTick(() => {
                    const rows = this.$refs['pitch-row-' + this.selected_pitch_id];
                    const el   = Array.isArray(rows) ? rows[0] : rows;
                    if (el) el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                });
            }
        },
        lead_grade_chart(grade_fr)    { return this.lead(grade_fr); },
        boulder_grade_chart(grade_fr) { return this.boulder(grade_fr); },

        show_mtp_modal(id) {
            this.loading = true;
            this.mtp_detals = {};
            this.selected_pitch_id = null;
            this.is_show_mtp_modal = false;
            axios.get("/get_mtp/get_mtp_for_modal/" + id)
                .then(response => {
                    this.mtp_detals = response.data;
                    this.loading = false;
                    this.is_show_mtp_modal = true;
                })
                .catch(() => {
                    this.mtp_detals = {};
                    this.loading = false;
                });
        },
        close_mtp_modal() {
            this.is_show_mtp_modal = false;
            this.loading = false;
            this.mtp_detals = {};
            this.selected_pitch_id = null;
            this.extraDrawing = null;
        },
        open_review_modal() {
            this.is_show_mtp_modal = false;
            this.$emit('show_mtp_review_modal', this.mtp_detals.mtp.id);
        },
        open_all_reviews_modal() {
            this.is_show_mtp_modal = false;
            this.$emit('show_mtp_all_review_modal', this.mtp_detals.mtp.id);
        },
        open_ascent_modal() {
            this.is_show_mtp_modal = false;
            this.$emit('show_mtp_ascent_modal', this.mtp_detals.mtp.id);
        },
        open_ascents_list_modal() {
            this.is_show_mtp_modal = false;
            this.$emit('show_mtp_ascents_list_modal', this.mtp_detals.mtp.id);
        },
    },
};
</script>

<style scoped>
.modal-section {
    margin-bottom: 1.5rem;
    padding: 1rem;
    background-color: var(--cg-chalk);
    border-radius: 8px;
    border: 1px solid var(--cg-line);
}
.section-title {
    font-weight: 600;
    font-size: 1.4rem;
    color: var(--cg-stone);
    margin-bottom: 0.75rem;
    border-bottom: 2px solid var(--cg-accent);
    padding-bottom: 0.4rem;
}
.route-detail {
    margin-bottom: 0.4rem;
    font-size: 1rem;
    color: var(--cg-ink-2);
}
/* Canvas block */
.pitch-canvas-block {
    border-radius: 6px;
    overflow: hidden;
    background: var(--cg-ink-2);
}
/* Selection hint */
.select-hint { min-height: 22px; font-size: 13px; }
.green-tag {
    background: #00e64d;
    color: #000;
    padding: 2px 8px;
    border-radius: 4px;
    font-size: 12px;
    font-weight: 600;
}
/* Pitch table */
.pitch-table { margin-bottom: 0; }
.pitch-table th, .pitch-table td {
    vertical-align: middle;
    text-align: center;
    font-size: 14px;
    padding: 6px 8px;
}
.pitch-table th:nth-child(2), .pitch-table td:nth-child(2) { text-align: left; }
.pitch-row { cursor: pointer; }
.pitch-active { outline: 2px solid #00e64d; outline-offset: -2px; }
.pitch-active td { background-color: rgba(0,230,77,0.18) !important; font-weight: 600; }
/* Text blocks */
.pitch-text-block {
    border-left: 3px solid var(--cg-line);
    border-radius: 4px;
    background: #fff;
    transition: border-color 0.2s;
}
.pitch-text-selected { border-left-color: #00e64d; }
</style>
