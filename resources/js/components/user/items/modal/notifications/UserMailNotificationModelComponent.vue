<template>
    <!-- Users → Notifications tab → "Make mail notification". docs/FUNCTIONS_DOCS/user/send_mail_notification.md -->
    <StackModal
        :show="is_open"
        size="lg"
        :title="$t('admin.notifications.send_mail_notification_title')"
        @close="close_modal()"
    >
        <form id="send_user_notification" class="mn" @submit.prevent="send_mail">

            <!-- Mode -->
            <div class="mn__modes" role="tablist">
                <button type="button" role="tab" class="mn__mode" :class="{ 'is-active': mode === 'content' }" :aria-selected="mode === 'content'" @click="set_mode('content')">
                    <i class="fa fa-envelope-o" aria-hidden="true"></i>
                    <span>
                        <span class="mn__mode-title">{{ $t('admin.notifications.mode_content') }}</span>
                        <span class="mn__mode-desc">{{ $t('admin.notifications.mode_content_desc') }}</span>
                    </span>
                </button>
                <button type="button" role="tab" class="mn__mode mn__mode--alert" :class="{ 'is-active': mode === 'special' }" :aria-selected="mode === 'special'" @click="set_mode('special')">
                    <i class="fa fa-bullhorn" aria-hidden="true"></i>
                    <span>
                        <span class="mn__mode-title">{{ $t('admin.notifications.mode_special') }}</span>
                        <span class="mn__mode-desc">{{ $t('admin.notifications.mode_special_desc') }}</span>
                    </span>
                </button>
            </div>

            <!-- ============ Content notification ============ -->
            <template v-if="mode === 'content'">
                <!-- 1. Category -->
                <section class="mn__step">
                    <h3 class="mn__step-label"><span class="mn__num">1</span>{{ $t('admin.notifications.step_category') }}</h3>
                    <div v-for="group in category_groups" :key="group.label" class="mn__group">
                        <div class="mn__group-label">{{ $t(group.label) }}</div>
                        <div class="mn__chips">
                            <button
                                v-for="cat in group.items"
                                :key="cat.value"
                                type="button"
                                class="mn__chip"
                                :class="{ 'is-active': category === cat.value }"
                                @click="select_category(cat.value)"
                            >
                                <i class="fa" :class="cat.icon" aria-hidden="true"></i> {{ $t(cat.label) }}
                            </button>
                        </div>
                    </div>
                </section>

            </template>

            <!-- ============ Important announcement ============ -->
            <div v-else class="mn__alert-intro">
                <i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
                <span>{{ $t('admin.notifications.special_all_users_warning') }}</span>
            </div>

            <!-- Item (both modes) -->
            <section class="mn__step" v-if="active_category">
                <h3 class="mn__step-label">
                    <span class="mn__num">{{ mode === 'special' ? 1 : 2 }}</span>{{ $t(mode === 'special' ? 'admin.notifications.step_special_article' : 'admin.notifications.step_item') }}
                </h3>

                <div v-if="items_loading" class="mn__muted"><i class="fa fa-spinner fa-spin"></i> {{ $t('admin.notifications.loading_items') }}</div>
                <div v-else-if="!items.length" class="mn__empty"><i class="fa fa-inbox" aria-hidden="true"></i> {{ $t('admin.notifications.no_items_for_notification') }}</div>
                <template v-else>
                    <div class="mn__search" v-if="items.length > 6">
                        <i class="fa fa-search" aria-hidden="true"></i>
                        <input type="search" class="form-control" v-model="search" :placeholder="$t('admin.notifications.search_placeholder')">
                    </div>
                    <div class="mn__items">
                        <button
                            v-for="item in filtered_items"
                            :key="item.id"
                            type="button"
                            class="mn__item"
                            :class="{ 'is-active': item_id === item.id }"
                            @click="select_item(item.id)"
                        >
                            <i class="fa mn__item-radio" :class="item_id === item.id ? 'fa-dot-circle-o' : 'fa-circle-o'" aria-hidden="true"></i>
                            <span class="mn__item-title">{{ item.title }}</span>
                            <span v-if="!item.live" class="badge text-bg-secondary">{{ $t('admin.notifications.hidden_badge') }}</span>
                            <span v-if="item.date" class="mn__item-date">{{ String(item.date).slice(0, 10) }}</span>
                        </button>
                        <div v-if="!filtered_items.length" class="mn__empty">{{ $t('admin.notifications.nothing_found') }}</div>
                    </div>
                </template>
            </section>

            <!-- 3. New / update -->
            <section class="mn__step" v-if="mode === 'content' && category && category !== 'event' && item_id">
                <h3 class="mn__step-label"><span class="mn__num">3</span>{{ $t('admin.notifications.step_kind') }}</h3>
                <div class="btn-group w-100" role="group">
                    <button type="button" class="btn" :class="kind === 'new' ? 'btn-primary' : 'btn-outline-secondary'" @click="set_kind('new')">
                        <i class="fa fa-star-o" aria-hidden="true"></i> {{ $t('admin.notifications.kind_new') }}
                    </button>
                    <button type="button" class="btn" :class="kind === 'update' ? 'btn-primary' : 'btn-outline-secondary'" @click="set_kind('update')">
                        <i class="fa fa-refresh" aria-hidden="true"></i> {{ $t('admin.notifications.kind_update') }}
                    </button>
                </div>
                <div class="form-text">{{ $t(kind === 'new' ? 'admin.notifications.kind_new_hint' : 'admin.notifications.kind_update_hint') }}</div>
            </section>

            <!-- Preview -->
            <section class="mn__step" v-if="preview || preview_loading || preview_error">
                <h3 class="mn__step-label"><i class="fa fa-eye" aria-hidden="true"></i>{{ $t('admin.notifications.step_preview') }}</h3>

                <div v-if="preview_loading" class="mn__muted"><i class="fa fa-spinner fa-spin"></i> {{ $t('admin.notifications.counting_recipients') }}</div>
                <div v-else-if="preview_error" class="alert alert-warning mb-0">{{ preview_error }}</div>

                <div v-else class="mn__preview" :class="{ 'mn__preview--alert': mode === 'special' }">
                    <div class="mn__preview-title">{{ preview.item_title }}</div>
                    <a :href="preview.url" target="_blank" rel="noopener" class="mn__preview-url">{{ preview.url }} <i class="fa fa-external-link" aria-hidden="true"></i></a>
                    <div class="mn__preview-meta">
                        <span class="mn__pill" :class="{ 'is-zero': preview.recipients === 0 }">
                            <i class="fa fa-users" aria-hidden="true"></i> {{ $t('admin.notifications.recipients_count', { count: preview.recipients }) }}
                        </span>
                        <span v-if="preview.favoriters" class="mn__pill mn__pill--soft">
                            <i class="fa fa-heart" aria-hidden="true"></i> {{ $t('admin.notifications.favoriters_count', { count: preview.favoriters }) }}
                        </span>
                    </div>
                    <div v-if="preview.recipients === 0" class="form-text mt-2">{{ $t('admin.notifications.no_recipients_hint') }}</div>
                </div>

                <div v-if="mode === 'special' && preview && preview.recipients" class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" id="mn_confirm_special" v-model="special_confirmed">
                    <label class="form-check-label" for="mn_confirm_special">{{ $t('admin.notifications.special_confirm', { count: preview.recipients }) }}</label>
                </div>
            </section>

            <div class="alert alert-danger mt-3 mb-0" role="alert" v-if="send_error">{{ send_error }}</div>
        </form>

        <template #footer>
            <div class="modal-footer">
                <button type="button" class="btn btn-light me-auto" @click="close_modal()">{{ $t('common.close') }}</button>
                <button type="submit" form="send_user_notification" class="btn" :class="mode === 'special' ? 'btn-danger' : 'btn-primary'" :disabled="!can_send">
                    <i class="fa" :class="is_sending ? 'fa-spinner fa-spin' : 'fa-paper-plane'" aria-hidden="true"></i>
                    <template v-if="preview && preview.recipients">{{ $t('admin.notifications.send_to_btn', { count: preview.recipients }) }}</template>
                    <template v-else>{{ $t('admin.notifications.send_btn') }}</template>
                </button>
            </div>
        </template>
    </StackModal>
</template>

<script>
    const BASE = '/set_user/set_notifications/'

    export default {
        emits: ['sent'],
        data() {
            return {
                is_open: false,
                mode: 'content',            // content | special

                category_groups: [
                    { label: 'admin.notifications.group_guide', items: [
                        { value: 'outdoor',  icon: 'fa-map-marker', label: 'admin.notifications.cat_outdoor' },
                        { value: 'sector',   icon: 'fa-th-large',   label: 'admin.notifications.cat_sector' },
                        { value: 'indoor',   icon: 'fa-building-o', label: 'admin.notifications.cat_indoor' },
                        { value: 'ice',      icon: 'fa-snowflake-o', label: 'admin.notifications.cat_ice' },
                        { value: 'mount',    icon: 'fa-area-chart', label: 'admin.notifications.cat_mount' },
                        { value: 'tech_tip', icon: 'fa-lightbulb-o', label: 'admin.notifications.cat_tech_tip' },
                        { value: 'news',     icon: 'fa-newspaper-o', label: 'admin.notifications.cat_news' },
                        { value: 'event',    icon: 'fa-calendar',   label: 'admin.notifications.cat_event' },
                    ] },
                    { label: 'admin.notifications.group_shop', items: [
                        { value: 'product', icon: 'fa-shopping-bag', label: 'admin.notifications.cat_product' },
                        { value: 'service', icon: 'fa-wrench',       label: 'admin.notifications.cat_service' },
                        { value: 'tour',    icon: 'fa-compass',      label: 'admin.notifications.cat_tour' },
                    ] },
                    { label: 'admin.notifications.group_more', items: [
                        { value: 'summit',    icon: 'fa-flag',   label: 'admin.notifications.cat_summit' },
                        { value: 'blog_post', icon: 'fa-pencil', label: 'admin.notifications.cat_blog_post' },
                        { value: 'film',      icon: 'fa-film',   label: 'admin.notifications.cat_film' },
                    ] },
                ],

                category: null,
                kind: 'new',                // new | update
                item_id: 0,
                items: [],
                items_loading: false,
                search: '',

                preview: null,
                preview_loading: false,
                preview_error: '',
                special_confirmed: false,

                is_sending: false,
                send_error: '',
                seq: 0,
            }
        },
        computed: {
            active_category() {
                return this.mode === 'special' ? 'special' : this.category
            },
            filtered_items() {
                const q = this.search.trim().toLowerCase()
                return q ? this.items.filter(i => i.title.toLowerCase().includes(q)) : this.items
            },
            can_send() {
                if (this.is_sending || this.preview_loading || !this.preview || !this.preview.recipients) return false
                return this.mode !== 'special' || this.special_confirmed
            },
        },
        methods: {
            show_modal() {
                this.set_mode('content')
                this.is_open = true
            },
            close_modal() {
                this.is_open = false
            },

            clear_selection() {
                this.item_id = 0
                this.items = []
                this.search = ''
                this.kind = 'new'
                this.clear_preview()
            },
            clear_preview() {
                this.seq++
                this.preview = null
                this.preview_error = ''
                this.preview_loading = false
                this.special_confirmed = false
                this.send_error = ''
            },

            set_mode(mode) {
                this.mode = mode
                this.category = null
                this.clear_selection()
                if (mode === 'special') this.load_items(true)
            },
            select_category(category) {
                if (this.category === category) return
                this.category = category
                this.clear_selection()
                this.load_items()
            },
            select_item(id) {
                if (this.item_id === id) return
                this.item_id = id
                this.load_preview()
            },
            set_kind(kind) {
                if (this.kind === kind) return
                this.kind = kind
                this.load_preview()
            },

            load_items(select_first = false) {
                const category = this.active_category
                this.items_loading = true
                axios.get(BASE + 'get_notification_items/' + category)
                    .then(response => {
                        if (category !== this.active_category) return
                        this.items = response.data || []
                        // announcement: preselect the latest special article
                        if (select_first && this.items.length) this.select_item(this.items[0].id)
                    })
                    .catch(error => console.log(error))
                    .finally(() => { if (category === this.active_category) this.items_loading = false })
            },

            load_preview() {
                this.clear_preview()
                const seq = this.seq
                this.preview_loading = true

                axios.get(BASE + 'get_notification_preview/' + this.active_category, { params: this.payload() })
                    .then(response => { if (seq === this.seq) this.preview = response.data })
                    .catch(error => {
                        if (seq === this.seq) this.preview_error = error.response?.data?.error || this.$t('admin.notifications.preview_failed')
                    })
                    .finally(() => { if (seq === this.seq) this.preview_loading = false })
            },

            payload() {
                return { id: this.item_id, mode: this.kind }
            },

            send_mail() {
                if (!this.can_send) return
                this.is_sending = true
                this.send_error = ''

                axios.post(BASE + 'send_user_favorites_notification/' + this.active_category, this.payload())
                    .then(response => {
                        this.$bus.$emit('toast', {
                            type: 'success',
                            title: this.$t('admin.notifications.send_mail_notification_title'),
                            message: this.$t('admin.notifications.notification_sent_count_msg', { count: response.data.sent }),
                        })
                        this.$emit('sent')
                        this.close_modal()
                    })
                    .catch(error => {
                        this.send_error = error.response?.data?.error || error.response?.data?.message || this.$t('admin.notifications.send_failed')
                    })
                    .finally(() => this.is_sending = false)
            },
        },
    }
</script>

<style scoped>
/* ---------- mode switch ---------- */
.mn__modes {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: .6rem;
    margin-bottom: 1.25rem;
}
@media (max-width: 575.98px) {
    .mn__modes { grid-template-columns: 1fr; }
}
.mn__mode {
    display: flex;
    align-items: flex-start;
    gap: .75rem;
    padding: .85rem 1rem;
    text-align: left;
    background: var(--cg-surface);
    border: 1.5px solid var(--cg-line);
    border-radius: var(--cg-r);
    transition: border-color .15s var(--cg-ease), background-color .15s var(--cg-ease), box-shadow .15s var(--cg-ease);
}
.mn__mode > .fa {
    margin-top: .15rem;
    font-size: 1.2rem;
    color: var(--cg-accent);
}
.mn__mode > span { display: flex; flex-direction: column; }
.mn__mode-title { font-weight: 700; color: var(--cg-ink); }
.mn__mode-desc { font-size: .8rem; line-height: 1.35; color: var(--cg-muted); }
.mn__mode:hover { border-color: rgba(var(--cg-accent-rgb), .5); }
.mn__mode.is-active {
    border-color: var(--cg-accent);
    background: var(--cg-accent-soft);
    box-shadow: 0 0 0 3px rgba(var(--cg-accent-rgb), .12);
}
.mn__mode--alert > .fa { color: var(--bs-danger); }
.mn__mode--alert:hover { border-color: rgba(var(--bs-danger-rgb), .5); }
.mn__mode--alert.is-active {
    border-color: var(--bs-danger);
    background: rgba(var(--bs-danger-rgb), .07);
    box-shadow: 0 0 0 3px rgba(var(--bs-danger-rgb), .12);
}

.mn__alert-intro {
    display: flex;
    gap: .6rem;
    align-items: flex-start;
    padding: .75rem .9rem;
    margin-bottom: 1.25rem;
    font-size: .88rem;
    color: var(--bs-danger-text-emphasis);
    background: var(--bs-danger-bg-subtle);
    border-radius: var(--cg-r-sm);
}
.mn__alert-intro .fa { margin-top: .15rem; }

/* ---------- steps ---------- */
.mn__step + .mn__step {
    margin-top: 1.25rem;
    padding-top: 1.25rem;
    border-top: 1px solid var(--cg-line);
}
.mn__step-label {
    display: flex;
    align-items: center;
    gap: .5rem;
    margin: 0 0 .75rem;
    font-size: .8rem;
    font-weight: 700;
    letter-spacing: .04em;
    text-transform: uppercase;
    color: var(--cg-ink-2);
}
.mn__num {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.4rem;
    height: 1.4rem;
    border-radius: 50%;
    background: var(--cg-accent-soft);
    color: var(--cg-accent-dark);
    font-size: .75rem;
}

/* ---------- categories ---------- */
.mn__group + .mn__group { margin-top: .7rem; }
.mn__group-label {
    margin-bottom: .35rem;
    font-size: .72rem;
    font-weight: 600;
    color: var(--cg-muted);
}
.mn__chips { display: flex; flex-wrap: wrap; gap: .4rem; }
.mn__chip {
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    padding: .38rem .8rem;
    font-size: .85rem;
    font-weight: 500;
    color: var(--cg-ink-2);
    background: var(--cg-surface);
    border: 1px solid var(--cg-line);
    border-radius: 999px;
    transition: border-color .15s var(--cg-ease), background-color .15s var(--cg-ease), color .15s var(--cg-ease);
}
.mn__chip .fa { color: var(--cg-accent); }
.mn__chip:hover { border-color: rgba(var(--cg-accent-rgb), .55); }
.mn__chip.is-active {
    color: var(--cg-accent-contrast);
    background: var(--cg-accent);
    border-color: var(--cg-accent);
}
.mn__chip.is-active .fa { color: inherit; }

/* ---------- item picker ---------- */
.mn__search { position: relative; margin-bottom: .5rem; }
.mn__search .fa {
    position: absolute;
    top: 50%;
    left: .75rem;
    transform: translateY(-50%);
    color: var(--cg-muted);
}
.mn__search .form-control { padding-left: 2.1rem; }
.mn__items {
    max-height: 260px;
    overflow-y: auto;
    border: 1px solid var(--cg-line);
    border-radius: var(--cg-r-sm);
}
.mn__item {
    display: flex;
    align-items: center;
    gap: .6rem;
    width: 100%;
    padding: .55rem .8rem;
    text-align: left;
    font-size: .9rem;
    background: var(--cg-surface);
    border: 0;
    border-bottom: 1px solid var(--cg-line);
}
.mn__item:last-child { border-bottom: 0; }
.mn__item:hover { background: var(--cg-chalk); }
.mn__item.is-active { background: var(--cg-accent-soft); }
.mn__item-radio { color: var(--cg-muted); }
.mn__item.is-active .mn__item-radio { color: var(--cg-accent); }
.mn__item-title {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    color: var(--cg-ink);
}
.mn__item-date { font-size: .75rem; color: var(--cg-muted); white-space: nowrap; }

.mn__muted { font-size: .9rem; color: var(--cg-muted); }
.mn__empty {
    padding: .9rem;
    text-align: center;
    font-size: .9rem;
    color: var(--cg-muted);
    background: var(--cg-chalk);
    border-radius: var(--cg-r-sm);
}

/* ---------- preview ---------- */
.mn__preview {
    padding: .9rem 1rem;
    background: var(--cg-chalk);
    border: 1px solid var(--cg-line);
    border-left: 4px solid var(--cg-accent);
    border-radius: var(--cg-r-sm);
}
.mn__preview--alert { border-left-color: var(--bs-danger); }
.mn__preview-title { font-weight: 600; color: var(--cg-ink); }
.mn__preview-url {
    display: block;
    margin-top: .15rem;
    font-size: .8rem;
    word-break: break-all;
}
.mn__preview-meta { display: flex; flex-wrap: wrap; gap: .4rem; margin-top: .6rem; }
.mn__pill {
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    padding: .25rem .65rem;
    font-size: .85rem;
    font-weight: 600;
    border-radius: 999px;
    background: var(--cg-accent-soft);
    color: var(--cg-accent-dark);
}
.mn__pill--soft { background: var(--cg-chalk-2); color: var(--cg-ink-2); font-weight: 500; }
.mn__pill.is-zero { background: var(--cg-chalk-2); color: var(--cg-muted); }
</style>
