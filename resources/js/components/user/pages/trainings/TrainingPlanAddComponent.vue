<template>
    <div class="tabs">

        <div class="row justify-content-center" v-show="is_loading">
            <div class="col-md-4">
                <img loading="eager" decoding="async" :src="'/images/site_img/loading.gif'" alt="loading">
            </div>
        </div>

        <div class="cg-admin-toolbar" v-show="!is_loading">
            <button type="button" class="btn btn-outline-secondary" @click="$router.push({name: 'trainingPlansList'})">
                <i class="fa fa-arrow-left" aria-hidden="true"></i> {{ $t('common.back') }}
            </button>
            <button type="button" class="btn btn-primary" @click="save()">
                <i class="fa fa-check" aria-hidden="true"></i> {{ $t('common.save') }}
            </button>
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

        <!-- numbered steps: basics → week → warm-up & cool-down → Georgian → review
             (docs/FUNCTIONS_DOCS/training/admin_training_forms.md#plan-steps) -->
        <div v-show="!is_loading">
            <training_plan_form
                :form="form"
                :trainings="availableTrainings"
                :groups="groups"
                :errors="errors"
                :saving="is_loading"
                v-model:step="step"
                @save="save()"
            />
        </div>

    </div>
</template>

<script>
import training_plan_form from './items/TrainingPlanForm.vue'

export default {
    components: { training_plan_form },
    name: 'TrainingPlanAddComponent',
    data() {
        return {
            is_back_action_query: true,
            step: 1,
            is_loading: false,
            availableTrainings: [],
            groups: [],
            form: {
                name: '',
                emoji: '',
                level: 'beginner',
                tagline: '',
                description: '',
                coach_note: '',
                days_per_week: 3,
                weeks: 0,
                is_published: 1,
                category_group_ids: [],   // several allowed; [] = free
                sessions: [],             // [{ day_index, day_label, warmup_ids[], training_ids[], cooldown_ids[] }]
                translations: {
                    ka: { name: '', tagline: '', description: '', coach_note: '' },
                },
            },
            errors: {},
        }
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
        this.load_trainings();
        axios.get('/set_training/get_category_groups').then(r => { this.groups = r.data || [] }).catch(() => {});
    },
    methods: {
        load_trainings() {
            axios
            .get('/set_training/get_all_trainings')
            .then(response => this.availableTrainings = response.data)
            .catch(error => console.log(error));
        },
        save() {
            this.is_loading = true;
            this.errors = {};

            axios
            .post('/set_training_plan/create_plan', this.form)
            .then(() => {
                this.is_back_action_query = false;
                this.$router.push({ name: 'trainingPlansList' });
            })
            .catch(error => {
                if (error.response && error.response.status == 422) {
                    this.errors = error.response.data.errors || {};
                    const keys = Object.keys(this.errors);
                    // open the step that holds the first wrong field
                    if (keys.some(k => k.startsWith('sessions') && (k.includes('warmup') || k.includes('cooldown')))) this.step = 3;
                    else if (keys.some(k => k.startsWith('sessions') || k === 'days_per_week' || k === 'weeks')) this.step = 2;
                    else if (keys.some(k => k.startsWith('translations'))) this.step = 4;
                    else this.step = 1;
                } else {
                    this.errors = { server: [this.$t('common.server_error_try_again')] };
                }
                window.scrollTo({ top: 0, behavior: 'smooth' });
            })
            .finally(() => this.is_loading = false);
        },
    }
}
</script>
