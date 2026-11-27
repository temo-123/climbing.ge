<template>
    <StackModal
        v-model="is_coment_model"
        :title="$t('admin.comments.show_comment_title')"
        @close="close_modal()">
        <div>
            <table class="table table-bordered">
                <tbody>
                    <tr>
                        <th>{{ $t('common.name') }}</th>
                        <td>{{ quick_comment.name }} {{ quick_comment.surname }}</td>
                    </tr>
                    <tr>
                        <th>{{ $t('common.email') }}</th>
                        <td>{{ quick_comment.email }}</td>
                    </tr>
                    <tr>
                        <th>{{ $t('common.date') }}</th>
                        <td>{{ (row && row.created_date) || quick_comment.created_at || quick_comment.updated_at }}</td>
                    </tr>
                    <tr v-if="row && row.article_title">
                        <th>{{ $t('admin.comments.col_article') }}</th>
                        <td>{{ row.article_title }}</td>
                    </tr>
                    <tr v-if="row && row.reply_to">
                        <th>{{ $t('admin.comments.col_reply_to') }}</th>
                        <td>
                            <strong>{{ row.reply_to.name }}</strong>
                            <div class="text-muted small">{{ row.reply_to.text }}</div>
                        </td>
                    </tr>
                    <tr v-if="row && row.answers_count">
                        <th>{{ $t('admin.comments.col_answers') }}</th>
                        <td>{{ row.answers_count }}</td>
                    </tr>
                    <tr>
                        <th>{{ $t('admin.articles.locale_form.text_label') }}</th>
                        <td style="white-space: pre-line">{{ quick_comment.text }}</td>
                    </tr>
                </tbody>
            </table>
            <div v-if="quick_comment.published == 0"
                 class="alert mt-3"
                 :class="quick_comment.admin_hidden ? 'alert-danger' : 'alert-warning'">
                <strong v-if="quick_comment.admin_hidden"><i class="fa fa-ban"></i> {{ $t('admin.comments.hidden_by_admin') }}</strong>
                <strong v-else><i class="fa fa-eye-slash"></i> {{ $t('admin.comments.hidden_by_user') }}</strong>
                <div v-if="quick_comment.admin_hidden && quick_comment.hidden_reason" class="mt-1">
                    {{ $t('admin.comments.reason_prefix') }} <strong>{{ reasonLabel(quick_comment.hidden_reason) }}</strong>
                    <div v-if="quick_comment.hidden_reason_text" class="text-muted mt-1">{{ quick_comment.hidden_reason_text }}</div>
                </div>
            </div>
        </div>
    </StackModal>
</template>

<script>
    import { SlickList, SlickItem } from 'vue-slicksort';
    export default {
        components: {},
        props: [
            'table_info',
            'comments_tab_name'
        ],
        data(){
            return {
                is_coment_model: false,
                quick_comment: {},
                row: null,
            }
        },
        mounted(){
        },
        methods: {
            // row = the enriched list row (article title, reply-to, date) when the caller has it
            show_modal(comment, row = null){
                this.quick_comment = comment || {}
                this.row = row
                this.is_coment_model = true
            },
            close_modal(){
                this.is_coment_model = false
            },
            reasonLabel(r) {
                return {
                    spam: this.$t('admin.comments.reason_spam'),
                    aggressive_remark: this.$t('admin.comments.reason_aggressive_remark'),
                    offensive: this.$t('admin.comments.reason_offensive'),
                    other: this.$t('admin.comments.reason_other'),
                }[r] || r;
            },
        }
    }
</script>
