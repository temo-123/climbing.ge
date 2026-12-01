<template>
    <div class="steps-editor">
        <!-- Toolbar: summary + bulk image upload + expand/collapse -->
        <div class="steps-toolbar d-flex flex-wrap align-items-center gap-2 mb-3" v-if="steps.length">
            <span class="steps-summary">
                {{ $t('admin.training.steps_summary', { count: steps.length, time: format_time(total_seconds), with_image: with_image_count }) }}
            </span>
            <div class="ms-auto d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-outline-primary btn-sm" @click="$refs.bulkInput.click()" :disabled="busy">
                    <i class="fa fa-images" aria-hidden="true"></i> {{ $t('admin.training.steps_bulk_upload_btn') }}
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm" @click="set_all_open(true)">{{ $t('admin.training.step_expand_all') }}</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" @click="set_all_open(false)">{{ $t('admin.training.step_collapse_all') }}</button>
            </div>
            <input type="file" ref="bulkInput" accept="image/*" multiple style="display:none" @change="on_bulk_input">
        </div>
        <p class="small text-muted mb-3" v-if="steps.length">{{ $t('admin.training.steps_bulk_upload_hint') }}</p>

        <span v-if="busy" class="badge bg-warning mb-2">{{ $t('admin.single_image.compressing_image') }}</span>

        <div v-for="(step, index) in steps" :key="uid(step)"
             class="card mb-2 step-card"
             :class="{ 'step-missing-image': image_required && !has_image(step), 'drag-over': drag_uid === uid(step) }"
             @dragover.prevent="drag_uid = uid(step)"
             @dragleave.self="drag_uid = null"
             @drop.prevent="on_drop($event, step)">

            <!-- Compact header: always visible -->
            <div class="card-header step-head d-flex align-items-center gap-2" @click="toggle(step)">
                <span class="step-num">#{{ index + 1 }}</span>
                <span class="step-thumb">
                    <img v-if="preview_of(step)" :src="preview_of(step)" alt="">
                    <i v-else class="fa fa-image" aria-hidden="true"></i>
                </span>
                <span class="badge step-phase" :class="'phase-' + step.phase">{{ $t('admin.training.phase_' + step.phase) }}</span>
                <span class="step-title text-truncate">{{ step.label || '—' }}</span>
                <span v-if="is_untimed(step)" class="badge bg-secondary">{{ $t('admin.training.step_no_timer') }}</span>
                <span v-else class="step-dur">{{ step.duration_seconds || 0 }}s</span>
                <span v-if="image_required && !has_image(step)" class="badge bg-danger">{{ $t('admin.training.step_no_image') }}</span>

                <div class="ms-auto d-flex gap-1" @click.stop>
                    <button type="button" class="btn btn-light btn-sm" :disabled="index === 0" :title="$t('admin.training.step_move_up')" @click="move(index, -1)">↑</button>
                    <button type="button" class="btn btn-light btn-sm" :disabled="index === steps.length - 1" :title="$t('admin.training.step_move_down')" @click="move(index, 1)">↓</button>
                    <button type="button" class="btn btn-light btn-sm" :title="$t('admin.training.step_duplicate')" @click="duplicate(index)">⧉</button>
                    <button type="button" class="btn btn-danger btn-sm" @click="remove(index)">{{ $t('admin.training.remove_step_btn') }}</button>
                </div>
            </div>

            <!-- Full editor (same fields as before) -->
            <div class="card-body" v-show="is_open(step)">
                <div class="row g-2">
                    <div class="form-group col-md-4">
                        <label>{{ $t('admin.training.step_phase_label') }}</label>
                        <select v-model="step.phase" class="form-control" @change="on_phase_change(step)">
                            <option v-for="p in phases" :key="p" :value="p">{{ $t('admin.training.phase_' + p) }}</option>
                        </select>
                    </div>
                    <div class="form-group col-md-4">
                        <label>{{ $t('admin.training.step_label_label') }}</label>
                        <input type="text" v-model="step.label" maxlength="120" class="form-control">
                    </div>
                    <div class="form-group col-md-4">
                        <label>{{ $t('admin.training.step_duration_label') }}</label>
                        <!-- campus hangs have no timer: the climber taps Done -->
                        <div v-if="untimed_work && step.phase === default_phase" class="form-control-plaintext text-muted small">{{ $t('admin.training.step_no_timer_hint') }}</div>
                        <input v-else type="number" min="0" v-model.number="step.duration_seconds" class="form-control">
                    </div>
                </div>
                <div class="form-group">
                    <label>{{ $t('admin.training.step_instructions_label') }}</label>
                    <textarea v-model="step.instructions" class="form-control" rows="2"></textarea>
                </div>

                <label>{{ $t('admin.training.step_image_label') }}<span v-if="image_required" class="text-danger"> *</span></label>
                <div class="step-image d-flex flex-wrap align-items-start gap-3">
                    <div class="step-image-box" @click="choose_file(step)">
                        <img v-if="preview_of(step)" :src="preview_of(step)" alt="">
                        <div v-else class="step-image-empty">
                            <i class="fa fa-cloud-upload" aria-hidden="true"></i>
                            <div class="small">{{ $t('admin.training.step_image_drop') }}</div>
                        </div>
                    </div>
                    <div class="d-flex flex-column gap-1">
                        <button type="button" class="btn btn-primary btn-sm" @click="choose_file(step)">
                            {{ has_image(step) ? $t('admin.training.step_image_replace') : $t('admin.single_image.upload_image_btn') }}
                        </button>
                        <button v-if="has_image(step)" type="button" class="btn btn-outline-danger btn-sm" @click="clear_image(step)">
                            {{ $t('admin.training.step_image_remove') }}
                        </button>
                        <button v-if="has_image(step) && empty_same_phase(step) > 0" type="button" class="btn btn-outline-secondary btn-sm" @click="apply_to_same_phase(step)">
                            {{ $t('admin.training.step_image_apply_same_phase', { phase: $t('admin.training.phase_' + step.phase), count: empty_same_phase(step) }) }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <input type="file" ref="singleInput" accept="image/*" style="display:none" @change="on_single_input">

        <button type="button" class="btn btn-secondary mt-2" @click="add()">{{ $t('admin.training.add_step_btn') }}</button>

        <ImageCropperModal
            :show="crop_modal_visible"
            :file="crop_modal_file"
            :ratio_prop="crop_ratio_prop"
            @confirm="onCropConfirm"
            @cancel="onCropCancel"
        />
    </div>
</template>

<script>
import { toRaw } from 'vue'
import image_compression_mixin from '../../../../../mixins/image_compression_mixin.js'
import image_crop_mixin from '../../../../../mixins/image_crop_mixin.js'
import ImageCropperModal from '../../../items/image_cropper/ImageCropperModal.vue'

let next_uid = 1

/**
 * The "effort" phase of a training type: fingerboard/campus hang, strength/endurance
 * work, flexibility stretch. Used by Generate steps, Add step and the formula labels.
 */
export const WORK_PHASE = { fingerboard: 'hang', campus: 'hang', strength: 'work', endurance: 'work', flexibility: 'stretch' }
export function work_phase_for(type) {
    return WORK_PHASE[type] || 'work'
}

/** A new empty step (Add Step / generated steps share this shape). */
export function new_step(attrs = {}) {
    return { phase: 'work', label: '', duration_seconds: 30, image_url: '', instructions: '', _imageFile: null, ...attrs }
}

/**
 * Steps tab of the training Add / Edit forms. Edits the `steps` array in place;
 * each step: { phase, label, duration_seconds, instructions, image_url (saved), _imageFile (new upload) }.
 * docs/TRAINING.md → "Steps"
 */
export default {
    name: 'TrainingStepsEditor',
    mixins: [image_compression_mixin, image_crop_mixin],
    components: { ImageCropperModal },
    props: {
        steps: { type: Array, required: true },
        image_required: { type: Boolean, default: false },
        default_phase: { type: String, default: 'work' },
        // campus: effort (default_phase) steps are untimed — duration 0, the climber taps Done
        untimed_work: { type: Boolean, default: false },
        crop_ratio_prop: { type: Object, default: () => ({ width: 16, height: 9 }) },
        keep_gif_animation_prop: { type: Boolean, default: true },
        max_size_mb: { type: Number, default: 1.5 },
    },
    data() {
        return {
            phases: ['prepare', 'hang', 'rest', 'recover', 'work', 'stretch'],
            uids: new WeakMap(),
            open: {},          // uid → bool; a step is collapsed unless opened
            previews: new WeakMap(),
            drag_uid: null,
            target_step: null,
            busy: false,
            isCompressing: false,
        }
    },
    computed: {
        total_seconds() {
            return this.steps.reduce((s, st) => s + (this.is_untimed(st) ? 0 : (parseInt(st.duration_seconds) || 0)), 0)
        },
        with_image_count() {
            return this.steps.filter(s => this.has_image(s)).length
        },
    },
    methods: {
        uid(step) {
            const raw = toRaw(step)
            if (!this.uids.has(raw)) this.uids.set(raw, next_uid++)
            return this.uids.get(raw)
        },
        is_open(step) {
            return !!this.open[this.uid(step)]
        },
        toggle(step) {
            const id = this.uid(step)
            this.open = { ...this.open, [id]: !this.open[id] }
        },
        set_all_open(value) {
            const o = {}
            this.steps.forEach(s => { o[this.uid(s)] = value })
            this.open = o
        },
        has_image(step) {
            return !!(step._imageFile || step.image_url)
        },
        preview_of(step) {
            if (step._imageFile) {
                const raw = toRaw(step._imageFile)
                if (!this.previews.has(raw)) this.previews.set(raw, URL.createObjectURL(raw))
                return this.previews.get(raw)
            }
            return step.image_url || ''
        },
        format_time(sec) {
            const m = Math.floor(sec / 60), s = sec % 60
            return m ? `${m}m ${s}s` : `${s}s`
        },

        is_untimed(step) {
            return (this.untimed_work && step.phase === this.default_phase) || !(parseInt(step.duration_seconds) > 0)
        },
        on_phase_change(step) {
            if (this.untimed_work && step.phase === this.default_phase) step.duration_seconds = 0
        },
        add() {
            const step = new_step({ phase: this.default_phase, ...(this.untimed_work ? { duration_seconds: 0 } : {}) })
            this.steps.push(step)
            this.open = { ...this.open, [this.uid(step)]: true }
        },
        remove(index) {
            this.steps.splice(index, 1)
        },
        move(index, dir) {
            const to = index + dir
            if (to < 0 || to >= this.steps.length) return
            const [step] = this.steps.splice(index, 1)
            this.steps.splice(to, 0, step)
        },
        duplicate(index) {
            const src = this.steps[index]
            const copy = new_step({
                phase: src.phase, label: src.label, duration_seconds: src.duration_seconds,
                instructions: src.instructions, image_url: src.image_url, _imageFile: src._imageFile,
            })
            this.steps.splice(index + 1, 0, copy)
        },

        // ---- images ----
        choose_file(step) {
            this.target_step = step
            this.$refs.singleInput.value = ''
            this.$refs.singleInput.click()
        },
        async on_single_input(e) {
            const file = e.target.files[0]
            if (file && this.target_step) await this.set_file(this.target_step, file)
            this.target_step = null
        },
        async on_drop(e, step) {
            this.drag_uid = null
            const files = Array.from(e.dataTransfer.files || []).filter(f => f.type.startsWith('image/'))
            if (!files.length) return
            if (files.length === 1) return this.set_file(step, files[0])
            // several files dropped on one step → this step and the next empty ones
            await this.fill_steps(files, this.steps.indexOf(step), true)
        },
        /** Crop (16:9) + compress, then attach to the step. Returns false if cancelled. */
        async prepare(file) {
            if (!this.validateFileType(file)) return null
            const cropped = await this.maybeCropImage(file)
            if (!cropped) return null
            return await this.compressIfNeeded(cropped)
        },
        async set_file(step, file) {
            this.busy = true
            try {
                const processed = await this.prepare(file)
                if (processed) step._imageFile = processed
            } finally {
                this.busy = false
            }
        },
        clear_image(step) {
            step._imageFile = null
            step.image_url = ''
        },
        empty_same_phase(step) {
            return this.steps.filter(s => s !== step && s.phase === step.phase && !this.has_image(s)).length
        },
        apply_to_same_phase(step) {
            let n = 0
            this.steps.forEach(s => {
                if (s !== step && s.phase === step.phase && !this.has_image(s)) {
                    s._imageFile = step._imageFile
                    s.image_url = step._imageFile ? '' : step.image_url
                    n++
                }
            })
            this.toast(this.$t('admin.training.step_image_applied', { count: n }))
        },
        async on_bulk_input(e) {
            const files = Array.from(e.target.files || [])
            e.target.value = ''
            await this.fill_steps(files, 0)
        },
        /** Files (sorted by name) fill the steps without an image from `from` on (`include_from`: that step even if it has one). */
        async fill_steps(files, from, include_from = false) {
            files = files.slice().sort((a, b) => a.name.localeCompare(b.name, undefined, { numeric: true }))
            const targets = this.steps.filter((s, i) => i >= from && ((include_from && i === from) || !this.has_image(s)))
            if (!targets.length) {
                this.toast(this.$t('admin.training.steps_bulk_no_empty'), 'warning')
                return
            }
            this.busy = true
            let n = 0
            try {
                for (let i = 0; i < files.length && i < targets.length; i++) {
                    const processed = await this.prepare(files[i])
                    if (processed) { targets[i]._imageFile = processed; n++ }
                }
            } finally {
                this.busy = false
            }
            this.toast(this.$t('admin.training.steps_bulk_uploaded', { count: n }))
        },
        toast(message, type = 'success') {
            this.$bus.$emit('toast', { type, message, duration: 3000 })
        },
    },
}
</script>

<style scoped>
.step-card { border-left: 4px solid var(--cg-accent); }
.step-card.step-missing-image { border-left-color: var(--bs-danger); }
.step-card.drag-over { outline: 2px dashed var(--cg-accent); }
.step-head { cursor: pointer; user-select: none; }
.step-num { font-weight: 700; min-width: 2.2rem; }
.step-thumb {
    width: 48px; height: 27px; border-radius: 4px; overflow: hidden; flex: none;
    background: var(--cg-chalk); display: inline-flex; align-items: center; justify-content: center; color: #999;
}
.step-thumb img { width: 100%; height: 100%; object-fit: cover; }
.step-title { max-width: 40%; }
.step-dur { color: #666; font-variant-numeric: tabular-nums; }
.step-phase { background: #6c757d; }
.step-phase.phase-hang, .step-phase.phase-work { background: var(--cg-accent); }
.step-phase.phase-rest { background: #3b82f6; }
.step-phase.phase-recover { background: #16a34a; }
.step-phase.phase-prepare { background: #a855f7; }
.step-phase.phase-stretch { background: #f59e0b; }
.step-image-box {
    width: 240px; aspect-ratio: 16 / 9; border-radius: 6px; overflow: hidden; cursor: pointer;
    border: 2px dashed #ccced0; background: var(--cg-chalk);
    display: flex; align-items: center; justify-content: center; text-align: center; color: #777;
}
.step-image-box img { width: 100%; height: 100%; object-fit: cover; }
.step-image-empty i { font-size: 1.6rem; }
.steps-summary { font-weight: 600; }
</style>
