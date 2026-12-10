<template>
    <!-- My comments & reviews: guidebook comments (tab 1), product reviews (2), sport-route
         reviews (3), multi-pitch reviews (4). The old "My route reviews" page (/my_routes_review)
         redirects here with ?tab=3. docs/FRONTEND/ADMIN_PAGES_AUDIT.md -->
    <div class="row">
        <left-menu />
        <div class="col-md-12">
            <div class="row">
                <div class="col-md-12">
                    <breadcrumb />
                </div>
            </div>
            <div class="row">
                <div class="col-sm-12">
                    <tabsComponent
                        ref="tabsComponent"
                        :table_data="data_for_tab"
                        @update="load_all"

                        @show_comment_modal="on_show_comment"
                        @toggle_comment="on_toggle_comment"
                        @edit_comment_modal="on_edit_comment"
                        @del_comment="on_del_comment"

                        @show_feedback="on_show_feedback"
                        @toggle_feedback="on_toggle_feedback"
                        @edit_feedback_modal="on_edit_feedback_modal"
                        @del_feedback="on_del_feedback"

                        @show_review="show_review_modal"
                        @toggle_review="toggle_review"
                        @edit_review_modal="edit_review_modal"
                        @del_review="del_review"
                        @show_mtp_review="show_mtp_review_modal"
                        @toggle_mtp_review="toggle_mtp_review"
                        @edit_mtp_review_modal="edit_mtp_review_modal_fn"
                        @del_mtp_review="del_mtp_review"

                        @delete_selected="bulk_delete_dispatch"
                    />
                </div>
            </div>
        </div>

        <comment_show_modal ref="show_comment_modal" @restart="get_my_guide_comments_data" />
        <userCommentEditModal ref="comment_edit_modal" @restart="get_my_guide_comments_data" />
        <feedbackShowModal ref="feedback_show_modal" />
        <feedbackEditModal ref="feedback_edit_modal" @restart="get_my_products_feedbacks_data" />
        <reviewEditModal ref="review_edit_modal" @restart="load_reviews" />
        <reviewShowModal ref="review_show_modal" />
        <mtpReviewShowModal ref="mtp_review_show_modal" />
        <mtpReviewEditModal ref="mtp_review_edit_modal" @restart="load_reviews" />
    </div>
</template>

<script>
import tabsComponent from "../../../items/data_table/TabsComponent.vue";
import breadcrumb from "../../../items/BreadcrumbComponent.vue";

import comment_show_modal from "../../../items/modal/comments/CommentShowModal.vue";
import userCommentEditModal from "../../../items/modal/comments/UserCommentEditModal.vue";
import feedbackShowModal from '../../../items/modal/feedback/FeedbackShowModal.vue';
import feedbackEditModal from '../../../items/modal/feedback/FeedbackEditModal.vue';
import reviewEditModal from '../../../items/modal/review/ReviewEditModal.vue';
import reviewShowModal from '../../../items/modal/review/ReviewShowModal.vue';
import mtpReviewShowModal from '../../../items/modal/review/MtpReviewShowModal.vue';
import mtpReviewEditModal from '../../../items/modal/review/MtpReviewEditModal.vue';
import { preselect_tab } from '../../../../../services/tabFromQuery.js';

export default {
    components: {
        comment_show_modal,
        userCommentEditModal,
        feedbackShowModal,
        feedbackEditModal,
        reviewEditModal,
        reviewShowModal,
        mtpReviewShowModal,
        mtpReviewEditModal,
        tabsComponent,
        breadcrumb,
    },
    data() {
        return {
            // one slot per tab, so the tabs keep their order whatever loads first
            tables: { comments: null, feedbacks: null, route_reviews: null, mtp_reviews: null },
        };
    },
    computed: {
        data_for_tab() { return Object.values(this.tables).filter(Boolean); },
    },
    created() {
        preselect_tab(this.$route);
    },
    mounted() {
        this.load_all();
    },
    methods: {
        load_all() {
            this.get_my_guide_comments_data();
            this.get_my_products_feedbacks_data();
            this.load_reviews();
        },
        load_reviews() {
            this.load_route_reviews();
            this.load_mtp_reviews();
        },
        get_my_guide_comments_data() {
            axios.get("/get_article/get_guide_comment/get_user_comments")
                .then((response) => {
                    this.tables.comments = ({
                        id: 1,
                        table_name: this.$t('user.my_comments.tab_guide_comments'),
                        tab_data: {
                            data: (response.data || []).map(item => {
                                const text = String(item.comment?.text || '');
                                return {
                                    ...item,
                                    id: item.comment?.id ?? item.id,
                                    _text: text.length > 80 ? text.slice(0, 80) + '…' : text,
                                    _reply_to: item.reply_to ? '↳ ' + (item.reply_to.name || ('#' + item.reply_to.id)) : '—',
                                    _row_class: item.comment?.admin_hidden ? 'table-danger' : (item.comment?.published == 0 ? 'table-warning' : ''),
                                };
                            }),
                            tab: {
                                head: [
                                    this.$t('common.id'),
                                    this.$t('user.my_comments.col_date'),
                                    this.$t('user.my_comments.col_text'),
                                    this.$t('user.my_comments.col_reply_to'),
                                    this.$t('user.my_comments.col_article'),
                                    this.$t('user.my_comments.col_published'),
                                    this.$t('user.my_comments.col_read_more'),
                                    this.$t('user.my_comments.col_hide'),
                                    this.$t('common.edit'),
                                    this.$t('common.delete'),
                                ],
                                body: [
                                    ["data", ["comment", "id"]],
                                    ["data", ["created_date"]],
                                    ["data", ["_text"]],
                                    ["data", ["_reply_to"]],
                                    ["data", ["article_title"]],
                                    ["data", ["comment", "published"], "bool"],
                                    ["action_fun_id", "show_comment_modal", "btn btn-info btn-sm", '<i class="fa fa-eye"></i>', ["comment", "id"]],
                                    ["action_fun_id", "toggle_comment", "btn btn-warning btn-sm", '<i class="fa fa-eye-slash"></i>', ["comment", "id"]],
                                    ["action_fun_id", "edit_comment_modal", "btn btn-primary btn-sm", '<i class="fa fa-pencil"></i>', ["comment", "id"]],
                                    ["action_fun_id", "del_comment", "btn btn-danger btn-sm", '<i class="fa fa-trash"></i>', ["comment", "id"]],
                                ],
                                perm: [["no"], ["no"], ["no"], ["no"], ["no"], ["no"], ["no"], ["no"], ["no"], ["no"]],
                            },
                        },
                    });
                })
                .catch((error) => console.log(error));
        },
        get_my_products_feedbacks_data() {
            axios.get("/set_product/set_product_feedback/get_user_feedbacks")
                .then((response) => {
                    this.tables.feedbacks = ({
                        id: 2,
                        table_name: this.$t('user.my_comments.tab_product_reviews'),
                        tab_data: {
                            data: (response.data || []).map(item => ({ ...item, id: item.feedback?.id, _row_class: item.feedback?.admin_hidden ? 'table-danger' : (item.feedback?.published == 0 ? 'table-warning' : '') })),
                            tab: {
                                head: [
                                    this.$t('common.id'),
                                    this.$t('user.my_comments.col_published'),
                                    this.$t('common.product'),
                                    this.$t('user.my_comments.col_stars'),
                                    this.$t('user.my_comments.col_reviewer'),
                                    this.$t('common.email'),
                                    this.$t('user.my_comments.col_read_more'),
                                    this.$t('user.my_comments.col_hide'),
                                    this.$t('common.edit'),
                                    this.$t('common.delete'),
                                ],
                                body: [
                                    ["data", ["feedback", "id"]],
                                    ["data", ["feedback", "published"], "bool"],
                                    ["data", ["locale_product", "title"]],
                                    ["stars", ["feedback", "stars"]],
                                    ["data", [["feedback", "name"], ["feedback", "surname"]]],
                                    ["data", ["feedback", "email"]],
                                    ["action_fun_id", "show_feedback", "btn btn-info btn-sm", '<i class="fa fa-eye"></i>', ["feedback", "id"]],
                                    ["action_fun_id", "toggle_feedback", "btn btn-warning btn-sm", '<i class="fa fa-eye-slash"></i>', ["feedback", "id"]],
                                    ["action_fun_id", "edit_feedback_modal", "btn btn-primary btn-sm", '<i class="fa fa-pencil"></i>', ["feedback", "id"]],
                                    ["action_fun_id", "del_feedback", "btn btn-danger btn-sm", '<i class="fa fa-trash"></i>', ["feedback", "id"]],
                                ],
                                perm: [["no"], ["no"], ["no"], ["no"], ["no"], ["no"], ["no"], ["no"], ["no"], ["no"]],
                            },
                        },
                    });
                })
                .catch((error) => console.log(error));
        },
        find_comment_row(id) {
            const tab = this.data_for_tab.find(t => t.id === 1);
            return tab ? tab.tab_data.data.find(r => r.comment?.id == id) || null : null;
        },
        find_feedback_row(id) {
            const tab = this.data_for_tab.find(t => t.id === 2);
            return tab ? tab.tab_data.data.find(r => r.id == id) || null : null;
        },
        on_show_comment(id) {
            // from the row: get_actyve_comment is admin-only (comment.show), so a climber got a 403 / empty modal
            const tab = this.data_for_tab.find(t => t.id === 1);
            const row = tab && tab.tab_data.data.find(r => r.id == id);
            if (row) this.$refs.show_comment_modal.show_modal(row.comment, row);
        },
        on_toggle_comment(id) {
            const row = this.find_comment_row(id);
            if (!row) return;
            const c = row.comment;
            if (c.published == 1) {
                if (confirm(this.$t('user.my_comments.confirm_hide_comment'))) {
                    axios.post('/set_article/set_guide_comment/user_hide_comment/' + id)
                        .then(() => this.get_my_guide_comments_data()).catch(e => console.log(e));
                }
            } else if (c.admin_hidden) {
                this.$bus.$emit('toast', { type: 'warning', title: this.$t('user.my_comments.cannot_show_title'), message: this.$t('user.my_comments.comment_hidden_by_admin') });
            } else {
                if (confirm(this.$t('user.my_comments.confirm_show_comment'))) {
                    axios.post('/set_article/set_guide_comment/user_show_comment/' + id)
                        .then(() => this.get_my_guide_comments_data()).catch(e => console.log(e));
                }
            }
        },
        on_edit_comment(id) {
            const row = this.find_comment_row(id);
            if (row?.comment?.admin_hidden) {
                this.$bus.$emit('toast', { type: 'warning', title: this.$t('user.my_comments.action_blocked_title'), message: this.$t('user.my_comments.comment_hidden_cannot_modify') });
                return;
            }
            this.$refs.comment_edit_modal.show_modal(id);
        },
        on_del_comment(id) {
            const row = this.find_comment_row(id);
            if (row?.comment?.admin_hidden) {
                this.$bus.$emit('toast', { type: 'warning', title: this.$t('user.my_comments.action_blocked_title'), message: this.$t('user.my_comments.comment_hidden_cannot_modify') });
                return;
            }
            if (confirm(this.$t('user.my_comments.confirm_delete_comment'))) {
                axios.delete('/set_article/set_guide_comment/user_del_comment/' + id)
                    .then(() => this.get_my_guide_comments_data()).catch(e => console.log(e));
            }
        },
        on_show_feedback(id) {
            const row = this.find_feedback_row(id);
            if (row) this.$refs.feedback_show_modal.show_modal(row);
        },
        on_toggle_feedback(id) {
            const row = this.find_feedback_row(id);
            if (!row || !row.feedback) return;
            const fb = row.feedback;
            if (fb.published == 1) {
                if (confirm(this.$t('user.my_comments.confirm_hide_feedback'))) {
                    axios.post('/set_product/set_product_feedback/user_hide_feedback/' + id)
                        .then(() => this.get_my_products_feedbacks_data()).catch(e => console.log(e));
                }
            } else if (fb.admin_hidden) {
                this.$bus.$emit('toast', { type: 'warning', title: this.$t('user.my_comments.cannot_show_title'), message: this.$t('user.my_comments.feedback_hidden_by_admin') });
            } else {
                if (confirm(this.$t('user.my_comments.confirm_show_feedback'))) {
                    axios.post('/set_product/set_product_feedback/user_show_feedback/' + id)
                        .then(() => this.get_my_products_feedbacks_data()).catch(e => console.log(e));
                }
            }
        },
        on_edit_feedback_modal(id) {
            const row = this.find_feedback_row(id);
            if (row?.feedback?.admin_hidden) {
                this.$bus.$emit('toast', { type: 'warning', title: this.$t('user.my_comments.action_blocked_title'), message: this.$t('user.my_comments.review_hidden_cannot_modify') });
                return;
            }
            this.$refs.feedback_edit_modal.show_modal(id);
        },
        on_del_feedback(id) {
            const row = this.find_feedback_row(id);
            if (row?.feedback?.admin_hidden) {
                this.$bus.$emit('toast', { type: 'warning', title: this.$t('user.my_comments.action_blocked_title'), message: this.$t('user.my_comments.review_hidden_cannot_modify') });
                return;
            }
            if (confirm(this.$t('user.my_comments.confirm_delete_feedback'))) {
                axios.delete('/set_product/set_product_feedback/del_feedback/' + id)
                    .then(() => this.get_my_products_feedbacks_data()).catch(e => console.log(e));
            }
        },
        load_route_reviews() {
            axios.get('/get_route/get_route_review/get_user_review').then(response => {
                this.tables.route_reviews = ({
                    id: 3,
                    table_name: this.$t('user.my_comments.tab_route_reviews'),
                    tab_data: {
                        data: (response.data || []).map(item => ({ ...item, id: item.review?.id, _row_class: item.review?.admin_hidden ? 'table-danger' : (item.review?.published == 0 ? 'table-warning' : '') })),
                        tab: {
                            head: [
                                this.$t('common.id'),
                                this.$t('user.my_comments.col_climbing_route'),
                                this.$t('user.my_comments.col_stars'),
                                this.$t('user.my_comments.col_read_more'),
                                this.$t('user.my_comments.col_hide'),
                                this.$t('common.edit'),
                                this.$t('common.delete'),
                            ],
                            body: [
                                ['data', ['review', 'id']],
                                ['data', ['route', 'name']],
                                ['stars', ['review', 'stars']],
                                ['action_fun_id', 'show_review', 'btn btn-info btn-sm', '<i class="fa fa-eye"></i>', ['review', 'id']],
                                ['action_fun_id', 'toggle_review', 'btn btn-warning btn-sm', '<i class="fa fa-eye-slash"></i>', ['review', 'id']],
                                ['action_fun_id', 'edit_review_modal', 'btn btn-primary btn-sm', '<i class="fa fa-pencil"></i>', ['review', 'id']],
                                ['action_fun_id', 'del_review', 'btn btn-danger btn-sm', '<i class="fa fa-trash"></i>', ['review', 'id']],
                            ],
                            perm: [['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no']],
                        },
                    },
                });
            }).catch(e => console.log(e));
        },
        load_mtp_reviews() {
            axios.get('/get_mtp_review/get_user_mtp_reviews').then(response => {
                this.tables.mtp_reviews = ({
                    id: 4,
                    table_name: this.$t('user.my_comments.tab_mtp_reviews'),
                    tab_data: {
                        data: (response.data || []).map(item => ({ ...item, id: item.review?.id, _row_class: item.review?.admin_hidden ? 'table-danger' : (item.review?.published == 0 ? 'table-warning' : '') })),
                        tab: {
                            head: [
                                this.$t('common.id'),
                                this.$t('user.my_comments.col_multipitch'),
                                this.$t('user.my_comments.col_stars'),
                                this.$t('user.my_comments.col_read_more'),
                                this.$t('user.my_comments.col_hide'),
                                this.$t('common.edit'),
                                this.$t('common.delete'),
                            ],
                            body: [
                                ['data', ['review', 'id']],
                                ['data', ['mtp', 'name']],
                                ['stars', ['review', 'stars']],
                                ['action_fun_id', 'show_mtp_review', 'btn btn-info btn-sm', '<i class="fa fa-eye"></i>', ['review', 'id']],
                                ['action_fun_id', 'toggle_mtp_review', 'btn btn-warning btn-sm', '<i class="fa fa-eye-slash"></i>', ['review', 'id']],
                                ['action_fun_id', 'edit_mtp_review_modal', 'btn btn-primary btn-sm', '<i class="fa fa-pencil"></i>', ['review', 'id']],
                                ['action_fun_id', 'del_mtp_review', 'btn btn-danger btn-sm', '<i class="fa fa-trash"></i>', ['review', 'id']],
                            ],
                            perm: [['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no']],
                        },
                    },
                });
            }).catch(e => console.log(e));
        },
        find_row(id, tabId) {
            const tab = this.data_for_tab.find(t => t.id === tabId);
            if (!tab) return null;
            return tab.tab_data.data.find(r => r.id == id) || null;
        },
        toggle_review(id) {
            const row = this.find_row(id, 3);
            if (!row || !row.review) return;
            const r = row.review;
            if (r.published == 1) {
                if (confirm(this.$t('user.my_comments.confirm_hide_review'))) {
                    axios.post('/set_route/set_route_review/user_hide_review/' + id)
                        .then(() => this.load_reviews()).catch(e => console.log(e));
                }
            } else if (r.admin_hidden) {
                this.$bus.$emit('toast', { type: 'warning', title: this.$t('user.my_comments.cannot_show_title'), message: this.$t('user.my_comments.review_hidden_by_admin') });
            } else {
                if (confirm(this.$t('user.my_comments.confirm_show_review'))) {
                    axios.post('/set_route/set_route_review/user_show_review/' + id)
                        .then(() => this.load_reviews()).catch(e => console.log(e));
                }
            }
        },
        toggle_mtp_review(id) {
            const row = this.find_row(id, 4);
            if (!row || !row.review) return;
            const r = row.review;
            if (r.published == 1) {
                if (confirm(this.$t('user.my_comments.confirm_hide_review'))) {
                    axios.post('/set_mtp_review/user_hide_mtp_review/' + id)
                        .then(() => this.load_reviews()).catch(e => console.log(e));
                }
            } else if (r.admin_hidden) {
                this.$bus.$emit('toast', { type: 'warning', title: this.$t('user.my_comments.cannot_show_title'), message: this.$t('user.my_comments.review_hidden_by_admin') });
            } else {
                if (confirm(this.$t('user.my_comments.confirm_show_review'))) {
                    axios.post('/set_mtp_review/user_show_mtp_review/' + id)
                        .then(() => this.load_reviews()).catch(e => console.log(e));
                }
            }
        },
        del_review(id) {
            const row = this.find_row(id, 3);
            if (row?.review?.admin_hidden) {
                this.$bus.$emit('toast', { type: 'warning', title: this.$t('user.my_comments.action_blocked_title'), message: this.$t('user.my_comments.review_hidden_cannot_modify') });
                return;
            }
            if (confirm(this.$t('user.my_comments.confirm_delete_review'))) {
                axios.delete('/set_route/set_route_review/del_route_review/' + id)
                    .then(() => this.load_reviews()).catch(e => console.log(e));
            }
        },
        del_mtp_review(id) {
            const row = this.find_row(id, 4);
            if (row?.review?.admin_hidden) {
                this.$bus.$emit('toast', { type: 'warning', title: this.$t('user.my_comments.action_blocked_title'), message: this.$t('user.my_comments.review_hidden_cannot_modify') });
                return;
            }
            if (confirm(this.$t('user.my_comments.confirm_delete_review'))) {
                axios.delete('/set_mtp_review/del_mtp_review/' + id)
                    .then(() => this.load_reviews()).catch(e => console.log(e));
            }
        },
        edit_review_modal(id) {
            const row = this.find_row(id, 3);
            if (row?.review?.admin_hidden) {
                this.$bus.$emit('toast', { type: 'warning', title: this.$t('user.my_comments.action_blocked_title'), message: this.$t('user.my_comments.review_hidden_cannot_modify') });
                return;
            }
            this.$refs.review_edit_modal.show_modal(id);
        },
        show_review_modal(id) {
            const row = this.find_row(id, 3);
            if (row) this.$refs.review_show_modal.show_modal(row);
        },
        show_mtp_review_modal(id) {
            const row = this.find_row(id, 4);
            if (row) this.$refs.mtp_review_show_modal.show_modal(row);
        },
        edit_mtp_review_modal_fn(id) {
            const row = this.find_row(id, 4);
            if (row?.review?.admin_hidden) {
                this.$bus.$emit('toast', { type: 'warning', title: this.$t('user.my_comments.action_blocked_title'), message: this.$t('user.my_comments.review_hidden_cannot_modify') });
                return;
            }
            this.$refs.mtp_review_edit_modal.show_modal(id);
        },
        bulk_delete_dispatch(ids) {
            const tab_num = this.$refs.tabsComponent?.tab_num;
            if (tab_num === 1) {
                axios.post('/set_article/set_guide_comment/user_bulk_del_comment', { ids })
                    .then(() => this.get_my_guide_comments_data()).catch(e => console.log(e));
            } else if (tab_num === 2) {
                axios.post('/set_product/set_product_feedback/bulk_delete', { ids })
                    .then(() => this.get_my_products_feedbacks_data()).catch(e => console.log(e));
            } else if (tab_num === 3) {
                axios.post('/set_route/set_route_review/bulk_del_route_review', { ids })
                    .then(() => this.load_route_reviews()).catch(e => console.log(e));
            } else if (tab_num === 4) {
                axios.post('/set_mtp_review/bulk_del_mtp_review', { ids })
                    .then(() => this.load_mtp_reviews()).catch(e => console.log(e));
            }
        },
    },
};
</script>
