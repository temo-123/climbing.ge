<template>
    <!-- Add / edit a tech tip category — docs/FUNCTIONS_DOCS/guide/tech_tip_categories.md -->
    <stack-modal
        :show="is_show_modal"
        :title="category_id ? $t('admin.tech_tip_categories.edit_title') : $t('admin.tech_tip_categories.add_title')"
        @close="close_modal()"
        @save="save_category()"
        :saveButton="{ visible: !is_loading, title: $t('common.save'), btnClass: { 'btn btn-primary': true } }"
        :cancelButton="{ visible: true, title: $t('common.close'), btnClass: { 'btn btn-secondary': true } }"
    >
        <div class="text-center py-3" v-if="is_loading">
            <i class="fa fa-spinner fa-spin fa-2x"></i>
        </div>

        <form v-else @submit.prevent="save_category()">
            <div class="alert alert-danger" role="alert" v-for="(messages, field) in error" :key="field">
                {{ $t('admin.tech_tip_categories.field_' + field) }}: {{ messages[0] }}
            </div>

            <div class="mb-3">
                <label class="form-label" for="tech_tip_category_us_name">{{ $t('admin.tech_tip_categories.field_us_name') }}</label>
                <input type="text" class="form-control" id="tech_tip_category_us_name" v-model="form_data.us_name" maxlength="191">
            </div>

            <div class="mb-3">
                <label class="form-label" for="tech_tip_category_ka_name">{{ $t('admin.tech_tip_categories.field_ka_name') }}</label>
                <input type="text" class="form-control" id="tech_tip_category_ka_name" v-model="form_data.ka_name" maxlength="191">
            </div>

            <div class="mb-3">
                <label class="form-label" for="tech_tip_category_sort_num">{{ $t('admin.tech_tip_categories.field_sort_num') }}</label>
                <input type="number" min="0" class="form-control" id="tech_tip_category_sort_num" v-model.number="form_data.sort_num">
                <div class="form-text">{{ $t('admin.tech_tip_categories.sort_num_help') }}</div>
            </div>
        </form>
    </stack-modal>
</template>

<script>
    const empty_form = () => ({ us_name: '', ka_name: '', sort_num: 0 })

    export default {
        emits: ['restart'],
        data() {
            return {
                is_show_modal: false,
                is_loading: false,
                category_id: null,
                form_data: empty_form(),
                error: {},
            }
        },
        methods: {
            // category_id = null → add, otherwise edit
            open_modal(category_id = null) {
                this.category_id = category_id
                this.form_data = empty_form()
                this.error = {}
                this.is_show_modal = true
                if (category_id) this.get_editing_data()
            },
            close_modal() {
                this.is_show_modal = false
            },
            get_editing_data() {
                this.is_loading = true
                axios
                .get('/set_tech_tip_category/get_editing_category/' + this.category_id)
                .then(response => {
                    this.form_data = {
                        us_name: response.data.us_name,
                        ka_name: response.data.ka_name,
                        sort_num: response.data.sort_num,
                    }
                })
                .catch(error => console.log(error))
                .finally(() => this.is_loading = false)
            },
            save_category() {
                if (this.is_loading) return
                this.is_loading = true
                this.error = {}
                const url = this.category_id
                    ? '/set_tech_tip_category/edit_category/' + this.category_id
                    : '/set_tech_tip_category/add_category'
                axios
                .post(url, { data: this.form_data })
                .then(() => {
                    this.$emit('restart')
                    this.close_modal()
                })
                .catch(error => {
                    if (error.response && error.response.status == 422) {
                        this.error = error.response.data.errors || {}
                    }
                })
                .finally(() => this.is_loading = false)
            },
        }
    }
</script>
