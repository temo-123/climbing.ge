<template>
    <div class="current-user-card" v-if="user && user.id">
        <div class="current-user-card__avatar-wrap" @click="open_my_profile_modal">
            <img loading="lazy" decoding="async"
                v-if="user.image"
                :src="profile_img(user.image)"
                class="current-user-card__avatar"
                alt="avatar"
            >
            <div v-else class="current-user-card__avatar current-user-card__avatar--placeholder">
                <i class="fa fa-user" aria-hidden="true"></i>
            </div>
        </div>

        <div class="current-user-card__body">
            <div class="current-user-card__name" @click="open_my_profile_modal">{{ user.name }} {{ user.surname }}</div>

            <div class="current-user-card__stats">
                <span class="current-user-card__badge">
                    <i class="fa fa-users" aria-hidden="true"></i> {{ counts.followers_count }} {{ $t('global.follow.followers_label') }}
                </span>
                <span class="current-user-card__badge">
                    <i class="fa fa-user-plus" aria-hidden="true"></i> {{ counts.following_count }} {{ $t('global.follow.following_label') }}
                </span>
                <span class="current-user-card__badge current-user-card__badge--points">
                    <i class="fa fa-star" aria-hidden="true"></i> {{ counts.points_total }} {{ $t('global.follow.points_label') }}
                </span>
            </div>

            <div class="current-user-card__extra" v-if="$slots.extra">
                <slot name="extra"></slot>
            </div>
        </div>

        <div class="current-user-card__chart">
            <radar-stats-chart
                :labels="[$t('global.follow.route_reviews_label'), $t('global.follow.mtp_reviews_label'), $t('global.follow.ascents_label'), $t('global.follow.route_ascents_label'), $t('global.follow.mtp_ascents_label'), $t('global.follow.comments_label')]"
                :values="[counts.route_reviews_count, counts.mtp_reviews_count, counts.ascents_count, counts.route_ascents_count, counts.mtp_ascents_count, counts.comments_count]"
                :size="180"
            />
        </div>

        <climber-profile-modal ref="profile_modal" />
    </div>

    <div class="current-user-card current-user-card--guest" v-else-if="checked">
        <div class="current-user-card__guest-icon">
            <i class="fa fa-user-circle" aria-hidden="true"></i>
        </div>
        <div class="current-user-card__guest-body">
            <p class="current-user-card__guest-text">{{ $t('global.follow.guest_prompt_text') }}</p>
            <div class="current-user-card__guest-actions">
                <button type="button" class="btn btn-primary btn-sm" @click="open_login_modal">
                    <i class="fa fa-sign-in" aria-hidden="true"></i> {{ $t('common.login') }}
                </button>
                <a href="#" class="btn btn-outline-primary btn-sm" @click.prevent="go_to_register">
                    {{ $t('global.follow.register_btn') }}
                </a>
            </div>
        </div>
    </div>
</template>

<script>
    import { profile_img } from '../../services/image/profileImage.js'
    import { get_auth_user } from '../../services/authUser.js'
    import ClimberProfileModal from '../guide/items/climber/ClimberProfileModalComponent.vue'
    import RadarStatsChart from './RadarStatsChartComponent.vue'

    export default {
        components: {
            'climber-profile-modal': ClimberProfileModal,
            'radar-stats-chart': RadarStatsChart,
        },
        emits: ['loaded'],
        data() {
            return {
                user: {},
                checked: false,
                counts: {
                    followers_count: 0,
                    following_count: 0,
                    points_total: 0,
                    route_reviews_count: 0,
                    mtp_reviews_count: 0,
                    ascents_count: 0,
                    route_ascents_count: 0,
                    mtp_ascents_count: 0,
                    comments_count: 0,
                },
            };
        },
        mounted() {
            this.get_user_data();
        },
        methods: {
            profile_img,
            get_user_data() {
                get_auth_user()
                    .then(response => {
                        this.user = response.data || {};
                        if (this.user.id) {
                            this.get_profile_counts();
                            this.$emit('loaded', this.user.id);
                        }
                    })
                    .catch(() => { this.user = {}; })
                    .finally(() => { this.checked = true; });
            },
            get_profile_counts() {
                axios.get('get_climber_profile/' + this.user.id)
                    .then(response => {
                        this.counts.followers_count = response.data.followers_count;
                        this.counts.following_count = response.data.following_count;
                        this.counts.points_total = response.data.points_total;
                        this.counts.route_reviews_count = response.data.route_reviews_count;
                        this.counts.mtp_reviews_count = response.data.mtp_reviews_count;
                        this.counts.ascents_count = response.data.ascents_count;
                        this.counts.route_ascents_count = response.data.route_ascents_count || 0;
                        this.counts.mtp_ascents_count = response.data.mtp_ascents_count || 0;
                        this.counts.comments_count = response.data.comments_count;
                    })
                    .catch(() => {});
            },
            open_my_profile_modal() {
                this.$refs.profile_modal.show_modal(this.user.id);
            },
            open_login_modal() {
                this.$bus.$emit('open-login-modal', () => this.get_user_data());
            },
            go_to_register() {
                const ssh = process.env.MIX_APP_SSH || 'http://';
                const userHost = process.env.MIX_USER_PAGE_URL || '';
                window.open(ssh + userHost + '/register');
            },
        },
    };
</script>

<style scoped>
/* Sizes are px on purpose: this card is shared by the guide (Bootstrap 3, 10px root)
   and the admin dashboard (16px root), so rem rendered 60% bigger in the admin. */
.current-user-card {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 18px 24px;
    padding: 18px 22px;
    margin: 0 0 24px;
    border-radius: var(--cg-r-lg, 14px);
    background: linear-gradient(135deg, #f4f9fb 0%, #eef3f5 100%);
    border: 1px solid var(--cg-line, #e2e9ec);
    box-shadow: var(--cg-shadow-sm, none);
}
.current-user-card__avatar-wrap {
    cursor: pointer;
    flex: 0 0 auto;
}
.current-user-card__avatar {
    width: 66px;
    height: 66px;
    border-radius: 50%;
    object-fit: cover;
    border: 2px solid #fff;
    box-shadow: 0 0 0 2px var(--cg-accent);
}
.current-user-card__avatar--placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    background: #dfe7ea;
    color: #8a9aa1;
    font-size: 20px;
}
.current-user-card__body {
    flex: 1 1 220px;
    min-width: 0;
}
.current-user-card__name {
    cursor: pointer;
    font-size: 19px;
    font-weight: 700;
    margin-bottom: 6px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.current-user-card__stats {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.current-user-card__badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 13px;
    font-weight: 600;
    padding: 4px 10px;
    border-radius: 999px;
    background: #fff;
    color: var(--cg-stone);
    border: 1px solid #e2e9ec;
}
.current-user-card__badge--points {
    background: #fff7e0;
    color: #b5860a;
    border-color: #f2e2ab;
}
/* the chart takes its own column on the right; when the card is too narrow
   it wraps to a full-width row and is centred */
.current-user-card__chart {
    flex: 0 1 auto;
    display: flex;
    justify-content: center;
    margin-left: auto;
    min-width: 0;
    max-width: 100%;
}
.current-user-card__extra {
    margin-top: 10px;
}
@media (max-width: 767.98px) {
    .current-user-card__chart { flex-basis: 100%; margin-left: 0; }
}

.current-user-card--guest {
    align-items: center;
}
.current-user-card__guest-icon {
    flex: 0 0 auto;
    font-size: 34px;
    color: #b6c3c9;
}
.current-user-card__guest-body {
    flex: 1 1 auto;
}
.current-user-card__guest-text {
    margin: 0 0 8px;
    font-size: 15px;
    color: var(--cg-stone);
}
.current-user-card__guest-actions {
    display: flex;
    gap: 10px;
}
</style>
