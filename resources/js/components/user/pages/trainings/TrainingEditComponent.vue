<template>
    <div class="tabs">

        <div class="row justify-content-center" v-show="is_loading">
            <div class="col-md-4">
                <img loading="eager" decoding="async" :src="'/images/site_img/loading.gif'" alt="loading">
            </div>
        </div>

        <div class="row" v-show="!is_loading">
            <div class="form-group">
                <button type="button" class="btn btn-primary" @click="$router.push({name: 'trainingsList'})">{{ $t('common.back') }}</button>
            </div>
        </div>

        <div class="row" v-show="!is_loading">
            <div class="form-group">
                <button type="button" class="btn btn-primary" @click="save()">{{ $t('common.save') }}</button>
            </div>
        </div>

        <div class="row" v-show="!is_loading && errors && Object.keys(errors).length">
            <div class="col-md-12">
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        <li v-for="(msgs, field) in errors" :key="field">{{ msgs[0] }}</li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="row" v-show="!is_loading">
            <div class="col-md-12">
                <div class="row">
                    <div class="col">
                        <input type="radio" id="tab1" :value="1" v-model="tab_num">
                        <label for="tab1">{{ $t('common.global_info') }}</label>
                    </div>
                    <div class="col">
                        <input type="radio" id="tab2" :value="2" v-model="tab_num">
                        <label for="tab2">{{ $t('admin.training.tab_steps') }}</label>
                    </div>
                    <div class="col">
                        <input type="radio" id="tab3" :value="3" v-model="tab_num">
                        <label for="tab3">{{ $t('common.georgian_text') }}</label>
                    </div>
                    <div class="col">
                        <input type="radio" id="tab4" :value="4" v-model="tab_num">
                        <label for="tab4">{{ $t('admin.training.tab_products') }}</label>
                    </div>
                    <div class="col">
                        <input type="radio" id="tab5" :value="5" v-model="tab_num">
                        <label for="tab5">{{ $t('admin.training.tab_planner') }}</label>
                    </div>
                    <div class="col">
                        <input type="radio" id="tab6" :value="6" v-model="tab_num">
                        <label for="tab6">{{ $t('admin.training.tab_feedback') }}</label>
                    </div>
                </div>
            </div>

            <!-- Tab 1: Global info -->
            <div class="col-md-12" v-show="tab_num == 1">

                <!-- Shop product: its own coloured block so it's clearly separate from the training details -->
                <div class="shop-product-block mb-4" :class="{ 'is-shop': trainingMode === 'shop_product' }">
                    <div class="spb-head d-flex align-items-center gap-2 mb-2">
                        <i class="fa fa-shopping-bag" aria-hidden="true"></i>
                        <strong>{{ $t('admin.training.shop_block_title') }}</strong>
                    </div>
                    <p class="small mb-3">{{ $t('admin.training.shop_block_intro') }}</p>

                    <label class="fw-bold">{{ $t('admin.training.mode_label') }}</label>
                    <select v-model="trainingMode" class="form-control" @change="onModeChange">
                        <option value="custom">{{ $t('admin.training.mode_custom') }}</option>
                        <option value="shop_product">{{ $t('admin.training.mode_shop_product') }}</option>
                    </select>
                    <p class="mb-0 mt-2 small" :class="{ 'spb-warning': trainingMode === 'shop_product' }">
                        {{ trainingMode === 'shop_product' ? $t('admin.training.mode_warning_shop') : $t('admin.training.mode_warning_custom') }}
                    </p>

                    <div class="mt-3" v-if="trainingMode === 'shop_product'">
                        <label>{{ $t('admin.training.category_label') }}</label>
                        <select v-model="selectedCategoryId" class="form-control" @change="onCategoryChange">
                            <option :value="0" disabled>{{ $t('admin.training.select_category') }}</option>
                            <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.us_name }}</option>
                        </select>

                        <label class="mt-2" v-if="selectedCategoryId">{{ $t('admin.training.subcategory_label') }}</label>
                        <select v-if="selectedCategoryId" v-model="selectedSubcategoryId" class="form-control" @change="onSubcategoryChange">
                            <option :value="0" disabled>{{ $t('admin.training.select_subcategory') }}</option>
                            <option v-for="s in subcategories" :key="s.id" :value="s.id">{{ s.us_name }}</option>
                        </select>

                        <label class="mt-2" v-if="selectedSubcategoryId">{{ $t('admin.training.product_label') }}</label>
                        <select v-if="selectedSubcategoryId" v-model="form.product_id" class="form-control">
                            <option :value="null" disabled>{{ $t('admin.training.select_product') }}</option>
                            <option v-for="p in products" :key="p.id" :value="p.id">{{ p.title }}</option>
                        </select>
                        <small v-if="selectedSubcategoryId && !products.length" class="text-muted d-block mt-1">{{ $t('admin.training.no_products_in_subcategory') }}</small>
                    </div>

                    <div class="spb-linked d-flex flex-wrap align-items-center gap-2 mt-3 pt-3">
                        <span class="small">{{ $t('admin.training.shop_block_linked', { count: selectedProducts.length }) }}</span>
                        <button type="button" class="btn btn-outline-secondary btn-sm" @click="tab_num = 4">{{ $t('admin.training.shop_block_linked_btn') }}</button>
                    </div>
                </div>

                <h5 class="training-details-title">{{ $t('admin.training.details_title') }}</h5>

                <div class="form-group">
                    <label>{{ $t('admin.training.name_label') }} <span class="text-danger">*</span></label>
                    <input type="text" v-model="form.name" class="form-control">
                </div>

                <div class="form-group">
                    <label>{{ $t('common.description') }}</label>
                    <textarea v-model="form.description" class="form-control" rows="3"></textarea>
                </div>

                <div class="row g-2">
                    <div class="form-group col-md-6">
                        <label>{{ $t('admin.training.type_label') }} <span class="text-danger">*</span></label>
                        <select v-model="form.type" class="form-control">
                            <option v-for="t in types" :key="t" :value="t">{{ $t('admin.training.type_' + t) }}</option>
                        </select>
                    </div>
                    <div class="form-group col-md-6">
                        <label>{{ $t('admin.training.difficulty_label') }}</label>
                        <select v-model="form.difficulty" class="form-control">
                            <option v-for="d in difficulties" :key="d" :value="d">{{ $t('admin.training.difficulty_' + d) }}</option>
                        </select>
                    </div>
                </div>

                <!-- normal workout / warm-up / cool-down (docs/FUNCTIONS_DOCS/training/warmup_cooldown.md) -->
                <training_role_field v-model:role="form.role" v-model:suits="form.suits" />

                <div class="form-group">
                    <label>{{ $t('admin.training.target_muscle_label') }}</label>
                    <input type="text" v-model="form.target_muscle" class="form-control">
                </div>

                <div class="form-group">
                    <label>{{ $t('admin.training.coach_tip_label') }}</label>
                    <textarea v-model="form.coach_tip" class="form-control" rows="2"></textarea>
                </div>

                <div class="form-group">
                    <single_image_edit
                        :title_prop="$t('admin.training.cover_image_label')"
                        :existing_image_url_prop="form.image_url || ''"
                        :crop_ratio_prop="{ width: 16, height: 9 }"
                        :keep_gif_animation_prop="true"
                        @update_single_image="mainImageFile = $event"
                    />
                </div>

                <div class="row g-2">
                    <!-- campus: hangs are untimed and follow each other with no rest — only the recover between sets is timed -->
                    <div v-if="!isCampus" class="form-group col-md-3">
                        <label>{{ $t('admin.training.work_time_label_' + workPhase) }}</label>
                        <input type="number" min="0" v-model.number="form.hang_time" class="form-control">
                    </div>
                    <div v-if="!isCampus" class="form-group col-md-3">
                        <label>{{ $t('admin.training.rest_time_label') }}</label>
                        <input type="number" min="0" v-model.number="form.rest_time" class="form-control">
                    </div>
                    <div class="form-group col-md-3">
                        <label>{{ $t('admin.training.reps_label') }}</label>
                        <input type="number" min="0" v-model.number="form.reps" class="form-control">
                    </div>
                    <div class="form-group col-md-3">
                        <label>{{ $t('admin.training.sets_label') }}</label>
                        <input type="number" min="0" v-model.number="form.sets" class="form-control">
                    </div>
                </div>

                <div class="form-group">
                    <label>{{ $t('admin.training.recover_time_label') }}</label>
                    <input type="number" min="0" v-model.number="form.recover_time" class="form-control">
                </div>

                <div class="form-group clearfix row">
                    <label class="col-md-2 control-label">{{ $t('admin.common.publish') }}</label>
                    <div class="col-md-10">
                        <select class="form-control" v-model="form.is_published">
                            <option :value="0">{{ $t('admin.common.not_public') }}</option>
                            <option :value="1">{{ $t('admin.common.public') }}</option>
                        </select>
                    </div>
                </div>

            </div>

            <!-- Tab 2: Steps -->
            <div class="col-md-12" v-show="tab_num == 2">
                <div class="alert alert-info">
                    <p class="mb-2">{{ $t(isCampus ? 'admin.training.generate_steps_hint_campus' : 'admin.training.generate_steps_hint', { sets: form.sets, reps: form.reps, total: form.sets * form.reps, phase: $t('admin.training.phase_' + workPhase) }) }}</p>
                    <button type="button" class="btn btn-outline-primary btn-sm" @click="generateStepsFromFormula()">{{ $t('admin.training.generate_steps_btn') }}</button>
                </div>

                <p v-if="form.steps.length == 0" class="text-muted">{{ $t('admin.training.no_steps_hint') }}</p>

                <training_steps_editor :steps="form.steps" :image_required="trainingMode === 'shop_product'" :default_phase="workPhase" :untimed_work="isCampus" />
            </div>

            <!-- Tab 3: Georgian translation -->
            <div class="col-md-12" v-show="tab_num == 3">
                <p class="text-muted">{{ $t('admin.training.ka_translation_hint') }}</p>

                <div class="form-group">
                    <label>{{ $t('admin.training.name_label') }} (KA)</label>
                    <input type="text" v-model="form.translations.ka.name" class="form-control">
                </div>

                <div class="form-group">
                    <label>{{ $t('common.description') }} (KA)</label>
                    <textarea v-model="form.translations.ka.description" class="form-control" rows="3"></textarea>
                </div>

                <div class="form-group">
                    <label>{{ $t('admin.training.target_muscle_label') }} (KA)</label>
                    <input type="text" v-model="form.translations.ka.target_muscle" class="form-control">
                </div>

                <div class="form-group">
                    <label>{{ $t('admin.training.coach_tip_label') }} (KA)</label>
                    <textarea v-model="form.translations.ka.coach_tip" class="form-control" rows="2"></textarea>
                </div>
            </div>

            <!-- Tab 4: Linked Products -->
            <div class="col-md-12" v-show="tab_num == 4">
                <p class="text-muted">{{ $t('admin.training.linked_products_hint') }}</p>

                <div v-if="selectedProducts.length > 0" class="mb-3">
                    <label class="form-label">{{ $t('admin.training.selected_products_count', { count: selectedProducts.length }) }}</label>
                    <div class="d-flex flex-wrap gap-1">
                        <span v-for="p in selectedProducts" :key="p.id" class="opt-tag">
                            {{ p.title }}
                            <span class="opt-tag-x" @click="removeProduct(p.id)">✕</span>
                        </span>
                    </div>
                </div>

                <div class="form-group">
                    <label>{{ $t('admin.training.product_search_placeholder') }}</label>
                    <input type="text" v-model="productSearchQuery" @input="onProductSearchInput" class="form-control" :placeholder="$t('admin.training.product_search_placeholder')">
                </div>

                <div v-if="productSearchResults.length > 0" class="options-list border rounded">
                    <div v-for="p in productSearchResults" :key="p.id"
                         class="opt-row d-flex align-items-center gap-2 p-2 border-bottom"
                         :class="{ 'opt-selected': isProductSelected(p.id) }"
                         @click="toggleProduct(p)">
                        <input type="checkbox" :checked="isProductSelected(p.id)" @click.stop="toggleProduct(p)">
                        <div class="fw-bold" style="font-size:13px;">{{ p.title }}</div>
                    </div>
                </div>
            </div>

            <!-- Tab 5: Planner & access (adaptive planner metadata, paid category) -->
            <div class="col-md-12" v-show="tab_num == 5">
                <training_planner_tab :form="form" />
            </div>

            <!-- Tab 6: Feedback from the training app (read-only) -->
            <div class="col-md-12" v-if="tab_num == 6">
                <training_feedback_tab :training-id="$route.params.id" />
            </div>
        </div>

    </div>
</template>

<script>
import single_image_edit from '../../items/single_image/singleImageEditComponent.vue'
import training_role_field from './items/TrainingRoleField.vue'
import training_steps_editor, { new_step, work_phase_for } from './items/TrainingStepsEditor.vue'
import training_planner_tab, { planner_form_from, empty_planner_form, append_planner_fields } from './items/TrainingPlannerTab.vue'
import training_feedback_tab from './items/TrainingFeedbackTab.vue'

export default {
    name: 'TrainingEditComponent',
    components: { training_role_field,
        single_image_edit,
        training_planner_tab,
        training_steps_editor,
        training_feedback_tab,
    },
    data() {
        return {
            is_back_action_query: true,
            type_watch_ready: false,
            tab_num: 1,
            mainImageFile: null,
            is_loading: false,
            types: ['fingerboard', 'campus', 'flexibility', 'strength', 'endurance'],
            difficulties: ['easy', 'medium', 'hard'],
            phases: ['prepare', 'hang', 'rest', 'recover', 'work', 'stretch'],
            trainingMode: 'custom',
            categories: [],
            subcategories: [],
            products: [],
            selectedCategoryId: 0,
            selectedSubcategoryId: 0,
            selectedProducts: [],
            productSearchQuery: '',
            productSearchResults: [],
            productSearchTimeout: null,
            form: {
                name: '',
                description: '',
                type: 'fingerboard',
                role: 'workout',     // workout | warmup | cooldown | both
                suits: [],           // categories a warm-up / cool-down fits; [] = general
                difficulty: 'medium',
                target_muscle: '',
                coach_tip: '',
                image_url: '',
                product_id: null,
                hang_time: 7,
                rest_time: 3,
                reps: 6,
                sets: 4,
                recover_time: 180,
                is_published: 1,
                ...empty_planner_form(),
                steps: [],
                translations: {
                    ka: { name: '', description: '', coach_tip: '', target_muscle: '' },
                },
            },
            errors: {},
        }
    },
    computed: {
        // hang (fingerboard/campus), work (strength/endurance) or stretch (flexibility)
        workPhase() {
            return work_phase_for(this.form.type);
        },
        // campus board: untimed hangs (0 s = tap Done) back to back, timed recover only between sets
        isCampus() {
            return this.form.type === 'campus';
        },
    },
    watch: {
        'form.type'(type, old) {
            if (!this.type_watch_ready || !old) return;
            this.convertWorkSteps(work_phase_for(old), work_phase_for(type));
        },
    },
    beforeRouteLeave(to, from, next) {
        // Same as the article forms: ask before leaving with unsaved changes
        // (form back button and browser back both pass through here).
        if (this.is_back_action_query && !window.confirm(this.$t('common.confirm_leave_unsaved'))) {
            next(false);
            return;
        }
        next();
    },
    mounted() {
        document.querySelector('body').style.marginLeft = '0';
        document.querySelector('.admin_page_header_navbar').style.marginLeft = '0';
        this.load();
    },
    methods: {
        load() {
            this.is_loading = true;
            axios
            .get('/set_training/get_training_data/' + this.$route.params.id)
            .then(response => {
                const data = response.data;
                this.form.name = data.name;
                this.form.description = data.description;
                this.form.type = data.type;
                this.form.difficulty = data.difficulty;
                this.form.role = data.role || 'workout';
                this.form.suits = Array.isArray(data.suits) ? data.suits : [];
                this.form.target_muscle = data.target_muscle;
                this.form.coach_tip = data.coach_tip;
                this.form.image_url = data.image_url;
                this.form.hang_time = data.hang_time;
                this.form.rest_time = data.rest_time;
                this.form.reps = data.reps;
                this.form.sets = data.sets;
                this.form.recover_time = data.recover_time;
                this.form.is_published = data.is_published ? 1 : 0;
                Object.assign(this.form, planner_form_from(data));
                this.form.product_id = data.product_id || null;
                this.form.steps = (data.steps || []).map(step => ({
                    phase: step.phase,
                    label: step.label,
                    duration_seconds: step.duration_seconds,
                    image_url: step.image_url,
                    instructions: step.instructions,
                    _imageFile: null,
                }));

                this.selectedProducts = (data.products || []).map(p => ({
                    id: p.id,
                    title: (p.us_product && p.us_product.title) || ('Product #' + p.id),
                }));

                if (data.product_id) {
                    this.trainingMode = 'shop_product';
                    this.fetchCategories();
                    const subcategory = data.product && data.product.product_subcategory;
                    if (subcategory) {
                        this.selectedCategoryId = subcategory.category_id;
                        axios.get('/get_product/get_product_category/get_subcategory/get_subcategories_for_category/' + subcategory.category_id)
                            .then(response => {
                                this.subcategories = response.data || [];
                                this.selectedSubcategoryId = subcategory.id;
                                return axios.get('/set_training/search_products', { params: { subcategory_id: subcategory.id } });
                            })
                            .then(response => {
                                this.products = response.data.products || [];
                            });
                    }
                } else {
                    this.trainingMode = 'custom';
                }

                const kaTranslation = (data.translations || []).find(t => t.locale === 'ka');
                if (kaTranslation) {
                    this.form.translations.ka = {
                        name: kaTranslation.name,
                        description: kaTranslation.description,
                        coach_tip: kaTranslation.coach_tip,
                        target_muscle: kaTranslation.target_muscle,
                    };
                }
            })
            .catch(error => console.log(error))
            .finally(() => {
                this.is_loading = false;
                // only react to type changes the admin makes, not to loading the training
                this.$nextTick(() => this.type_watch_ready = true);
            });
        },
        /** Type changed (e.g. fingerboard → flexibility): offer to turn the old effort steps (Hang) into the new kind (Stretch). */
        convertWorkSteps(from, to) {
            if (from === to) return;
            const affected = this.form.steps.filter(s => s.phase === from);
            if (!affected.length) return;
            const from_name = this.$t('admin.training.phase_' + from);
            const to_name = this.$t('admin.training.phase_' + to);
            if (!confirm(this.$t('admin.training.convert_steps_confirm', { count: affected.length, from: from_name, to: to_name }))) return;
            affected.forEach(s => {
                s.phase = to;
                if (s.label) s.label = s.label.split(from_name).join(to_name);
            });
        },
        generateStepsFromFormula() {
            const sets = parseInt(this.form.sets) || 0;
            const reps = parseInt(this.form.reps) || 0;
            if (sets < 1 || reps < 1) return;

            if (this.form.steps.length && !confirm(this.$t('admin.training.generate_steps_confirm'))) {
                return;
            }

            const work = this.workPhase;
            const work_name = this.$t('admin.training.phase_' + work);
            const steps = [];
            for (let s = 1; s <= sets; s++) {
                for (let r = 1; r <= reps; r++) {
                    steps.push(new_step({
                        phase: work,
                        label: this.$t('admin.training.generated_work_label', { set: s, rep: r, phase: work_name }),
                        duration_seconds: this.isCampus ? 0 : this.form.hang_time,
                    }));
                    // Rest only between reps of a set — the last rep goes straight
                    // into the recovery (or ends the workout), no rest around it.
                    // Campus: no rest between hangs.
                    if (r < reps && !this.isCampus) {
                        steps.push(new_step({
                            phase: 'rest',
                            label: this.$t('admin.training.generated_rest_label', { set: s }),
                            duration_seconds: this.form.rest_time,
                        }));
                    }
                }
                if (s < sets) {
                    steps.push(new_step({
                        phase: 'recover',
                        label: this.$t('admin.training.generated_recover_label', { set: s + 1 }),
                        duration_seconds: this.form.recover_time,
                    }));
                }
            }
            this.form.steps = steps;
        },
        onModeChange() {
            if (this.trainingMode === 'custom') {
                this.form.product_id = null;
                this.selectedCategoryId = 0;
                this.selectedSubcategoryId = 0;
                this.subcategories = [];
                this.products = [];
            } else if (!this.categories.length) {
                this.fetchCategories();
            }
        },
        fetchCategories() {
            axios.get('/get_product/get_product_category/get_all_product_category')
                .then(response => {
                    this.categories = response.data || [];
                });
        },
        onCategoryChange() {
            this.selectedSubcategoryId = 0;
            this.products = [];
            this.form.product_id = null;
            this.subcategories = [];
            if (this.selectedCategoryId) {
                axios.get('/get_product/get_product_category/get_subcategory/get_subcategories_for_category/' + this.selectedCategoryId)
                    .then(response => {
                        this.subcategories = response.data || [];
                    });
            }
        },
        onSubcategoryChange() {
            this.products = [];
            this.form.product_id = null;
            if (this.selectedSubcategoryId) {
                axios.get('/set_training/search_products', { params: { subcategory_id: this.selectedSubcategoryId } })
                    .then(response => {
                        this.products = response.data.products || [];
                    });
            }
        },
        onProductSearchInput() {
            clearTimeout(this.productSearchTimeout);
            this.productSearchTimeout = setTimeout(() => {
                axios.get('/set_training/search_products', { params: { query: this.productSearchQuery } })
                    .then(response => {
                        this.productSearchResults = response.data.products || [];
                    });
            }, 300);
        },
        isProductSelected(id) {
            return this.selectedProducts.some(p => p.id === id);
        },
        toggleProduct(p) {
            if (this.isProductSelected(p.id)) {
                this.removeProduct(p.id);
            } else {
                this.selectedProducts.push(p);
            }
        },
        removeProduct(id) {
            const i = this.selectedProducts.findIndex(p => p.id === id);
            if (i !== -1) this.selectedProducts.splice(i, 1);
        },
        buildStepsFormData(formData) {
            // a file shared by several steps ("use for all Hang steps") is sent once;
            // the other steps point at it with image_from (big GIFs would blow post_max_size)
            const sent = new Map();
            this.form.steps.forEach((step, i) => {
                formData.append(`steps[${i}][phase]`, step.phase);
                if (step.label) formData.append(`steps[${i}][label]`, step.label);
                // campus hangs are untimed — always 0, even if an old value is still in the field
                formData.append(`steps[${i}][duration_seconds]`, this.isCampus && step.phase === this.workPhase ? 0 : step.duration_seconds);
                if (step.instructions) formData.append(`steps[${i}][instructions]`, step.instructions);
                if (step._imageFile && sent.has(step._imageFile)) {
                    formData.append(`steps[${i}][image_from]`, sent.get(step._imageFile));
                } else if (step._imageFile) {
                    formData.append(`steps[${i}][image]`, step._imageFile);
                    sent.set(step._imageFile, i);
                } else if (step.image_url) {
                    formData.append(`steps[${i}][image_url]`, step.image_url);
                }
            });
        },
        buildFormData() {
            const formData = new FormData();
            formData.append('name', this.form.name);
            if (this.form.description) formData.append('description', this.form.description);
            formData.append('type', this.form.type);
            formData.append('difficulty', this.form.difficulty);
            formData.append('role', this.form.role || 'workout');
            if (this.form.role !== 'workout' && this.form.suits.length) this.form.suits.forEach(c => formData.append('suits[]', c));
            else formData.append('suits', '');
            if (this.form.target_muscle) formData.append('target_muscle', this.form.target_muscle);
            if (this.form.coach_tip) formData.append('coach_tip', this.form.coach_tip);
            if (this.mainImageFile) {
                formData.append('image', this.mainImageFile);
            } else if (this.form.image_url) {
                formData.append('image_url', this.form.image_url);
            }
            if (this.form.product_id) formData.append('product_id', this.form.product_id);
            formData.append('hang_time', this.isCampus ? 0 : this.form.hang_time);
            formData.append('rest_time', this.isCampus ? 0 : this.form.rest_time);
            formData.append('reps', this.form.reps);
            formData.append('sets', this.form.sets);
            formData.append('recover_time', this.form.recover_time);
            formData.append('is_published', this.form.is_published);
            append_planner_fields(formData, this.form);
            Object.keys(this.form.translations.ka).forEach(k => {
                if (this.form.translations.ka[k]) formData.append(`translations[ka][${k}]`, this.form.translations.ka[k]);
            });
            this.selectedProducts.forEach(p => formData.append('product_ids[]', p.id));
            this.buildStepsFormData(formData);
            return formData;
        },
        save() {
            this.errors = {};

            if (this.trainingMode === 'shop_product') {
                const missing = this.form.steps.map((s, i) => (!s.image_url && !s._imageFile) ? '#' + (i + 1) : null).filter(Boolean);
                if (this.form.steps.length === 0 || missing.length) {
                    this.errors = { steps: [this.$t('admin.training.step_image_required_error') + (missing.length ? ' ' + this.$t('admin.training.steps_without_image', { steps: missing.join(', ') }) : '')] };
                    this.tab_num = 2;
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    return;
                }
            }

            this.is_loading = true;

            axios
            .post('/set_training/update_training/' + this.$route.params.id, this.buildFormData())
            .then(() => {
                this.is_back_action_query = false;
                this.$router.push({ name: 'trainingsList' });
            })
            .catch(error => {
                if (error.response && error.response.status == 422) {
                    this.errors = error.response.data.errors || {};
                } else {
                    const msg = error.response && error.response.data && (error.response.data.message || error.response.data.error);
                    this.errors = { server: [this.$t('admin.training.save_failed_error') + (msg ? ' (' + msg + ')' : '')] };
                }
                window.scrollTo({ top: 0, behavior: 'smooth' });
            })
            .finally(() => this.is_loading = false);
        },
    }
}
</script>

<style scoped>
.tabs {
    flex-wrap: wrap;
}
.tabs label {
    display: inline-block;
    padding: 0.75rem 1.5rem;
    margin-right: 0.2rem;
    cursor: pointer;
    background: #ccced0;
    font-weight: bold;
    transition: background ease 0.2s;
}
.tabs input[type="radio"] {
    display: none;
}
.tabs input[type="radio"]:checked + label {
    background: #fff;
    border: 1px solid #ccc !important;
}
.shop-product-block {
    border: 2px dashed #ccced0;
    border-radius: 10px;
    padding: 1rem 1.25rem;
    background: var(--cg-chalk);
}
.shop-product-block.is-shop {
    border: 2px solid var(--cg-accent);
    background: var(--cg-accent-soft);
}
.shop-product-block .spb-head {
    font-size: 1.05rem;
}
.shop-product-block .spb-head i {
    color: var(--cg-accent);
}
.shop-product-block .spb-warning {
    font-weight: 600;
}
.shop-product-block .spb-linked {
    border-top: 1px solid rgba(0, 0, 0, .1);
}
.training-details-title {
    margin-bottom: .75rem;
}
.step-card {
    border-radius: 8px;
    overflow: hidden;
}
.step-card .card-header {
    background: var(--cg-chalk);
}
.options-list {
    max-height: 340px;
    overflow-y: auto;
}
.opt-row {
    cursor: pointer;
    transition: background .12s;
}
.opt-row:hover {
    background: var(--cg-accent-soft);
}
.opt-selected {
    background: var(--cg-accent-soft);
}
.opt-tag {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    background: var(--cg-accent);
    color: #fff;
    border-radius: 4px;
    padding: 3px 8px;
    font-size: 12px;
}
.opt-tag-x {
    cursor: pointer;
    opacity: .8;
}
.opt-tag-x:hover {
    opacity: 1;
}
</style>
