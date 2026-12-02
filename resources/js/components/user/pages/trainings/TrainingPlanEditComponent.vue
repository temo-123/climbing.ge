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

        <div class="row" v-show="!is_loading">
            <div class="col-md-12">
                <ul class="nav nav-tabs mb-3" role="tablist">
                    <li v-for="t in tabs" :key="t.num" class="nav-item" role="presentation">
                        <button type="button" class="nav-link" :class="{ active: tab_num == t.num }" role="tab" :aria-selected="tab_num == t.num" @click="tab_num = t.num">
                            <i class="fa" :class="t.icon" aria-hidden="true"></i> {{ t.label }}
                            <span v-if="t.count !== undefined" class="badge rounded-pill text-bg-secondary">{{ t.count }}</span>
                        </button>
                    </li>
                </ul>
            </div>

            <!-- Tab 1: Global info -->
            <div class="col-md-12" v-show="tab_num == 1">

                <div class="form-group">
                    <label>{{ $t('admin.training.name_label') }} <span class="text-danger">*</span></label>
                    <input type="text" v-model="form.name" class="form-control">
                </div>

                <div class="row g-2">
                    <div class="form-group col-md-6">
                        <label>{{ $t('admin.training.emoji_label') }}</label>
                        <input type="text" v-model="form.emoji" class="form-control">
                    </div>
                    <div class="form-group col-md-6">
                        <label>{{ $t('admin.training.level_label') }} <span class="text-danger">*</span></label>
                        <select v-model="form.level" class="form-control">
                            <option v-for="l in levels" :key="l" :value="l">{{ $t('admin.training.level_' + l) }}</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label>{{ $t('admin.training.tagline_label') }}</label>
                    <input type="text" v-model="form.tagline" class="form-control">
                </div>

                <div class="form-group">
                    <label>{{ $t('common.description') }}</label>
                    <textarea v-model="form.description" class="form-control" rows="3"></textarea>
                </div>

                <div class="form-group">
                    <label>{{ $t('admin.training.coach_note_label') }}</label>
                    <textarea v-model="form.coach_note" class="form-control" rows="2"></textarea>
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

                <div class="form-group clearfix row">
                    <label class="col-md-2 control-label">{{ $t('admin.training.category_group_label') }}</label>
                    <div class="col-md-10">
                        <div class="cg-cat-checks">
                            <span v-if="!groups.length" class="text-muted small">{{ $t('admin.training.category_free') }}</span>
                            <div v-for="g in groups" :key="g.id" class="form-check form-check-inline">
                                <input :id="'pcg-' + g.id" v-model="form.category_group_ids" type="checkbox" class="form-check-input" :value="g.id">
                                <label :for="'pcg-' + g.id" class="form-check-label">
                                    {{ g.us_name }} <span class="text-muted small">({{ $t('admin.training.tier', { tier: g.tier }) }}){{ g.is_published ? '' : ' — ' + $t('admin.common.not_public') }}</span>
                                </label>
                            </div>
                            <span class="badge" :class="form.category_group_ids.length ? 'text-bg-primary' : 'text-bg-secondary'">
                                {{ form.category_group_ids.length ? $t('admin.training.category_paid_in', { n: form.category_group_ids.length }) : $t('admin.training.category_free') }}
                            </span>
                        </div>
                        <small class="text-muted">{{ $t('admin.training.plan_category_group_hint') }}</small>
                    </div>
                </div>

            </div>

            <!-- Tab 2: Weekly schedule -->
            <div class="col-md-12" v-show="tab_num == 2">
                <training_plan_week_editor
                    :sessions="form.sessions"
                    :trainings="availableTrainings"
                    v-model:days_per_week="form.days_per_week"
                    v-model:weeks="form.weeks"
                />
            </div>

            <!-- Tab 3: Georgian translation -->
            <div class="col-md-12" v-show="tab_num == 3">
                <p class="text-muted">{{ $t('admin.training.ka_translation_hint') }}</p>

                <div class="form-group">
                    <label>{{ $t('admin.training.name_label') }} (KA)</label>
                    <input type="text" v-model="form.translations.ka.name" class="form-control">
                </div>

                <div class="form-group">
                    <label>{{ $t('admin.training.tagline_label') }} (KA)</label>
                    <input type="text" v-model="form.translations.ka.tagline" class="form-control">
                </div>

                <div class="form-group">
                    <label>{{ $t('common.description') }} (KA)</label>
                    <textarea v-model="form.translations.ka.description" class="form-control" rows="3"></textarea>
                </div>

                <div class="form-group">
                    <label>{{ $t('admin.training.coach_note_label') }} (KA)</label>
                    <textarea v-model="form.translations.ka.coach_note" class="form-control" rows="2"></textarea>
                </div>
            </div>
        </div>

    </div>
</template>

<script>
import training_plan_week_editor from './items/TrainingPlanWeekEditor.vue'

export default {
    components: { training_plan_week_editor },
    name: 'TrainingPlanEditComponent',
    data() {
        return {
            is_back_action_query: true,
            tab_num: 1,
            is_loading: false,
            levels: ['beginner', 'intermediate', 'expert', 'maintenance'],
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
                sessions: [],
                translations: {
                    ka: { name: '', tagline: '', description: '', coach_note: '' },
                },
            },
            errors: {},
        }
    },
    computed: {
        tabs() {
            return [
                { num: 1, icon: 'fa-info-circle', label: this.$t('common.global_info') },
                { num: 2, icon: 'fa-calendar', label: this.$t('admin.training.plan_schedule_tab'), count: this.form.sessions.length },
                { num: 3, icon: 'fa-language', label: this.$t('common.georgian_text') },
            ]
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
        this.load_trainings();
        axios.get('/set_training/get_category_groups').then(r => { this.groups = r.data || [] }).catch(() => {});
        this.load();
    },
    methods: {
        load_trainings() {
            axios
            .get('/set_training/get_all_trainings')
            .then(response => this.availableTrainings = response.data)
            .catch(error => console.log(error));
        },
        load() {
            this.is_loading = true;
            axios
            .get('/set_training_plan/get_plan_data/' + this.$route.params.id)
            .then(response => {
                const data = response.data;
                this.form.name = data.name;
                this.form.emoji = data.emoji;
                this.form.level = data.level;
                this.form.tagline = data.tagline;
                this.form.description = data.description;
                this.form.coach_note = data.coach_note;
                this.form.days_per_week = data.days_per_week;
                this.form.weeks = data.weeks;
                this.form.is_published = data.is_published ? 1 : 0;
                this.form.category_group_ids = Array.isArray(data.category_groups) ? data.category_groups.map(g => g.id) : (data.category_group_id ? [data.category_group_id] : []);
                this.form.sessions = (data.sessions || []).map(session => ({
                    day_index: session.day_index,
                    day_label: session.day_label,
                    training_ids: (session.plan_session_trainings || []).map(pst => pst.training_id),
                }));

                const kaTranslation = (data.translations || []).find(t => t.locale === 'ka');
                if (kaTranslation) {
                    this.form.translations.ka = {
                        name: kaTranslation.name,
                        tagline: kaTranslation.tagline,
                        description: kaTranslation.description,
                        coach_note: kaTranslation.coach_note,
                    };
                }
            })
            .catch(error => console.log(error))
            .finally(() => this.is_loading = false);
        },
        save() {
            this.is_loading = true;
            this.errors = {};

            axios
            .post('/set_training_plan/update_plan/' + this.$route.params.id, this.form)
            .then(() => {
                this.is_back_action_query = false;
                this.$router.push({ name: 'trainingPlansList' });
            })
            .catch(error => {
                if (error.response && error.response.status == 422) {
                    this.errors = error.response.data.errors || {};
                    if (Object.keys(this.errors).some(k => k.startsWith('sessions'))) this.tab_num = 2;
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

<style scoped>
.nav-tabs .nav-link { display: inline-flex; align-items: center; gap: .4rem; }
.nav-tabs .nav-link.active { border-bottom-color: var(--cg-accent); }
</style>
