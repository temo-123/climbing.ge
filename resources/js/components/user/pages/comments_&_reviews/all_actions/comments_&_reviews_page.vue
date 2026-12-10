<template>
    <!-- Comments & reviews (comment › show): guidebook comments (tab 1), product feedback (2),
         sport-route reviews (3), multi-pitch reviews (4). The old "All route reviews" page
         (/all_routes_reviews) redirects here with ?tab=3. docs/FRONTEND/ADMIN_PAGES_AUDIT.md -->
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
                        :table_data="data_for_tab"
                        :selection_functions="false"
                        @update="load_all"

                        @show_comment_modal="on_show_comment"
                        @hide_comment="on_admin_hide_comment"

                        @show_feedback="on_show_feedback"
                        @show_feedback_hide="on_admin_hide_feedback"

                        @show_review="show_review_modal"
                        @hide_review="on_hide_review"
                        @show_mtp_review="show_mtp_review_modal"
                        @hide_mtp_review="on_hide_mtp_review"
                    />
                </div>
            </div>
        </div>

        <comment_show_modal ref="show_comment_modal" @restart="get_all_guide_comments_data" />
        <adminHideModal ref="admin_hide_modal" @restart="load_all" />
        <feedbackShowModal ref="feedback_show_modal" />
        <reviewShowModal ref="review_show_modal" />
        <mtpReviewShowModal ref="mtp_review_show_modal" />
    </div>
</template>

<script>
import tabsComponent from "../../../items/data_table/TabsComponent.vue";
import breadcrumb from "../../../items/BreadcrumbComponent.vue";

import comment_show_modal from "../../../items/modal/comments/CommentShowModal.vue";
import adminHideModal from '../../../items/modal/AdminHideModal.vue';
import feedbackShowModal from '../../../items/modal/feedback/FeedbackShowModal.vue';
import reviewShowModal from '../../../items/modal/review/ReviewShowModal.vue';
import mtpReviewShowModal from '../../../items/modal/review/MtpReviewShowModal.vue';
import { preselect_tab } from '../../../../../services/tabFromQuery.js';

export default {
    components: {
        comment_show_modal,
        adminHideModal,
        feedbackShowModal,
        reviewShowModal,
        mtpReviewShowModal,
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
            this.get_all_guide_comments_data();
            this.get_all_shop_feedbacks_data();
            this.load_all_route_reviews();
            this.load_all_mtp_reviews();
        },
        get_all_guide_comments_data: function () {
            axios
                .get("get_article/get_guide_comment/get_all_comments")
                .then((response) => {
                    this.tables.comments = ({
                        id: 1,
                        table_name: this.$t('admin.comments.guidebook_comments_table'),
                        tab_data: {
                            data: (response.data || []).map(item => this.comment_row(item)),
                            tab: {
                                head: [this.$t('common.id'), this.$t('admin.comments.col_date'), this.$t('common.name'), this.$t('common.email'), this.$t('admin.comments.col_text'), this.$t('admin.comments.col_reply_to'), this.$t('admin.comments.col_article'), this.$t('admin.comments.col_status'), this.$t('admin.common.published'), this.$t('admin.comments.col_read_more'), this.$t('admin.comments.col_hide')],
                                body: [
                                    ["data", ["comment", "id"]],
                                    ["data", ["created_date"]],
                                    ["data", [["comment", "name"], ["comment", "surname"]]],
                                    ["data", ["comment", "email"]],
                                    ["data", ["_text"]],
                                    ["data", ["_reply_to"]],
                                    ["data", ["article_title"]],
                                    ["data", ["_status"]],
                                    ["data", ["comment", "published"], "bool"],
                                    ["action_fun_id", "show_comment_modal", "btn btn-info btn-sm", '<i class="fa fa-eye" aria-hidden="true"></i>', ["comment", "id"]],
                                    ["action_fun_id", "hide_comment", "btn btn-warning btn-sm", '<i class="fa fa-eye-slash" aria-hidden="true"></i>', ["comment", "id"]],
                                ],
                                perm: [["no"], ["no"], ["no"], ["no"], ["no"], ["no"], ["no"], ["no"], ["no"], ["no"], ["no"]],
                            },
                        },
                    });
                })
                .catch((error) => console.log(error));
        },
        get_all_shop_feedbacks_data: function () {
            axios
                .get("set_product/set_product_feedback/get_all_feedbacks")
                .then((response) => {
                    this.tables.feedbacks = ({
                        id: 2,
                        table_name: this.$t('admin.comments.product_feedbacks_table'),
                        tab_data: {
                            data: (response.data || []).map(item => ({ ...item, id: item.feedback?.id, _row_class: item.feedback?.admin_hidden ? 'table-danger' : (item.feedback?.published == 0 ? 'table-warning' : '') })),
                            tab: {
                                head: [this.$t('common.id'), this.$t('admin.common.published'), this.$t('admin.comments.col_product'), this.$t('admin.comments.col_stars'), this.$t('admin.comments.col_commenter'), this.$t('common.email'), this.$t('admin.comments.col_read_more'), this.$t('admin.comments.col_hide')],
                                body: [
                                    ["data", ["feedback", "id"]],
                                    ["data", ["feedback", "published"], "bool"],
                                    ["data", ["locale_product", "title"]],
                                    ["stars", ["feedback", "stars"]],
                                    ["data", [["feedback", "name"], ["feedback", "surname"]]],
                                    ["data", ["feedback", "email"]],
                                    ["action_fun_id", "show_feedback", "btn btn-info btn-sm", '<i class="fa fa-eye" aria-hidden="true"></i>', ["feedback", "id"]],
                                    ["action_fun_id", "show_feedback_hide", "btn btn-warning btn-sm", '<i class="fa fa-eye-slash" aria-hidden="true"></i>', ["feedback", "id"]],
                                ],
                                perm: [["no"], ["no"], ["no"], ["no"], ["no"], ["no"], ["no"], ["no"]],
                            },
                        },
                    });
                })
                .catch((error) => console.log(error));
        },
        // flat display fields for the table (rows from CommentController::list_rows)
        comment_row(item) {
            const c = item.comment || {};
            const text = String(c.text || '');
            return {
                ...item,
                id: c.id,
                _text: text.length > 80 ? text.slice(0, 80) + '…' : text,
                _reply_to: item.reply_to ? '↳ ' + (item.reply_to.name || ('#' + item.reply_to.id)) : this.$t('admin.comments.top_level'),
                _status: this.$t('admin.comments.status_' + (item.status || 'published')) + (item.is_guest ? ' · ' + this.$t('admin.comments.guest') : ''),
                _row_class: c.admin_hidden ? 'table-danger' : (c.published == 0 || c.published == null ? 'table-warning' : ''),
            };
        },
        // ── route / multi-pitch reviews (moved here from the old All route reviews page) ──
        load_all_route_reviews() {
            axios.get('/set_route/set_route_review/get_all_review').then(response => {
                this.tables.route_reviews = {
                    id: 3,
                    table_name: this.$t('admin.comments.all_route_reviews_table'),
                    tab_data: {
                        data: (response.data || []).map(item => ({ ...item, id: item.review?.id, _row_class: item.review?.admin_hidden ? 'table-danger' : (item.review?.published == 0 ? 'table-warning' : '') })),
                        tab: {
                            head: [this.$t('common.id'), this.$t('common.name'), this.$t('common.email'), this.$t('admin.comments.col_stars'), this.$t('admin.comments.col_climbing_route'), this.$t('admin.comments.col_read_more'), this.$t('admin.comments.col_hide')],
                            body: [
                                ['data', ['review', 'id']],
                                ['data', [['user', 'name'], ['user', 'surname']]],
                                ['data', ['user', 'email']],
                                ['stars', ['review', 'stars']],
                                ['data', ['route', 'name']],
                                ['action_fun_id', 'show_review', 'btn btn-info btn-sm', '<i class="fa fa-eye"></i>', ['review', 'id']],
                                ['action_fun_id', 'hide_review', 'btn btn-warning btn-sm', '<i class="fa fa-eye-slash" aria-hidden="true"></i>', ['review', 'id']],
                            ],
                            perm: [['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no']],
                        },
                    },
                };
            }).catch(e => console.log(e));
        },
        load_all_mtp_reviews() {
            axios.get('/set_mtp_review/get_all_mtp_reviews_admin').then(response => {
                this.tables.mtp_reviews = {
                    id: 4,
                    table_name: this.$t('admin.comments.all_mtp_reviews_table'),
                    tab_data: {
                        data: (response.data || []).map(item => ({ ...item, id: item.review?.id, _row_class: item.review?.admin_hidden ? 'table-danger' : (item.review?.published == 0 ? 'table-warning' : '') })),
                        tab: {
                            head: [this.$t('common.id'), this.$t('common.name'), this.$t('common.email'), this.$t('admin.comments.col_multi_pitch'), this.$t('admin.comments.col_stars'), this.$t('admin.comments.col_read_more'), this.$t('admin.comments.col_hide')],
                            body: [
                                ['data', ['review', 'id']],
                                ['data', [['user', 'name'], ['user', 'surname']]],
                                ['data', ['user', 'email']],
                                ['data', ['mtp', 'name']],
                                ['stars', ['review', 'stars']],
                                ['action_fun_id', 'show_mtp_review', 'btn btn-info btn-sm', '<i class="fa fa-eye"></i>', ['review', 'id']],
                                ['action_fun_id', 'hide_mtp_review', 'btn btn-warning btn-sm', '<i class="fa fa-eye-slash" aria-hidden="true"></i>', ['review', 'id']],
                            ],
                            perm: [['no'], ['no'], ['no'], ['no'], ['no'], ['no'], ['no']],
                        },
                    },
                };
            }).catch(e => console.log(e));
        },
        find_review_row(id, tabId) {
            const tab = this.data_for_tab.find(t => t.id === tabId);
            if (!tab) return null;
            return tab.tab_data.data.find(r => r.id == id) || null;
        },
        on_hide_review(id) {
            this.$refs.admin_hide_modal.show_modal('/set_route/set_route_review/hide_route_review/', { id });
        },
        on_hide_mtp_review(id) {
            this.$refs.admin_hide_modal.show_modal('/set_mtp_review/hide_mtp_review/', { id });
        },
        show_review_modal(id) {
            const row = this.find_review_row(id, 3);
            if (row) this.$refs.review_show_modal.show_modal(row);
        },
        show_mtp_review_modal(id) {
            const row = this.find_review_row(id, 4);
            if (row) this.$refs.mtp_review_show_modal.show_modal(row);
        },
        find_comment_row(id) {
            const tab = this.data_for_tab.find(t => t.id === 1);
            if (!tab) return null;
            return tab.tab_data.data.find(r => r.id == id) || null;
        },
        find_feedback_row(id) {
            const tab = this.data_for_tab.find(t => t.id === 2);
            if (!tab) return null;
            return tab.tab_data.data.find(r => r.id == id) || null;
        },
        on_show_comment(id) {
            const row = this.find_comment_row(id);
            if (row) this.$refs.show_comment_modal.show_modal(row.comment, row);
        },
        on_admin_hide_comment(id) {
            axios
                .get("set_article/set_guide_comment/get_actyve_comment/" + id)
                .then((response) => {
                    this.$refs.admin_hide_modal.show_modal(
                        'set_article/set_guide_comment/admin_hide_comment/',
                        response.data
                    );
                })
                .catch((error) => console.log(error));
        },
        on_show_feedback(id) {
            const row = this.find_feedback_row(id);
            if (row) this.$refs.feedback_show_modal.show_modal(row);
        },
        on_admin_hide_feedback(id) {
            axios
                .get('set_product/set_product_feedback/get_actyve_feedback/' + id)
                .then(response => {
                    this.$refs.admin_hide_modal.show_modal(
                        'set_product/set_product_feedback/admin_hide_feedback/',
                        response.data
                    );
                })
                .catch(error => console.log(error));
        },
        go_to_article_page(url_title, category) {
            window.open(this.MIX_APP_SSH + this.MIX_SITE_URL + "/" + category + "/" + url_title);
        },
        go_to_product_page(url_title) {
            window.open(this.MIX_APP_SSH + this.MIX_SHOP_URL + '/product/' + url_title);
        },
    },
};
</script>
