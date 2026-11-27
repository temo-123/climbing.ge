<template>
    <!-- same look as the shop tour card (components/shop/items/cards/TourCardComponent.vue);
         keep the two in sync. Plain href (cross-subdomain) instead of router-link. -->
    <article class="cg-tour" role="article">
        <a :href="tour_url" target="_blank" rel="noopener" class="cg-tour__link" :aria-label="$t('guide.view_details_for_prefix') + ' ' + tour_data.locale_data.title">
            <div class="cg-tour__pic cg-wm">
                <site-img v-if="tour_data.image && tour_data.image.length > 0" :src="'/public/images/tour_img/' + tour_data.image" :alt="tour_data.locale_data.title" :width="400" :height="225" />
                <site-img v-else :src="'/public/images/site_img/demo_imgs/tour_demo.jpg'" :alt="tour_data.locale_data.title" :width="400" :height="225" />

                <span class="cg-tour__price" v-if="tour_data.global_data.min_price">
                    {{ $t('shop.tour.from', { price: tour_data.global_data.min_price }) }}
                </span>
                <span class="cg-tour__days" v-if="duration_text">
                    <i class="fa fa-clock-o" aria-hidden="true"></i> {{ duration_text }}
                </span>
            </div>

            <div class="cg-tour__body">
                <h3 class="cg-tour__title">{{ tour_data.locale_data.title }}</h3>

                <div class="cg-tour__meta" v-if="tour_data.locale_data.location || sched.season">
                    <span v-if="tour_data.locale_data.location">
                        <i class="fa fa-map-marker" aria-hidden="true"></i> {{ tour_data.locale_data.location }}
                    </span>
                    <span v-if="sched.season">
                        <i class="fa fa-calendar" aria-hidden="true"></i> {{ sched.season }}
                    </span>
                </div>

                <div class="cg-tour__desc" v-if="tour_data.locale_data.short_description" v-html="tour_data.locale_data.short_description"></div>

                <span class="cg-tour__btn">
                    {{ $t('shop.tour.more') }} <i class="fa fa-angle-right" aria-hidden="true"></i>
                </span>
            </div>
        </a>
    </article>
</template>

<script>
    import { schedule_summary } from '../../../../../services/shop/tourSchedule.js'

    export default {
        props: [
            'tour_data'
        ],
        data: function () {
            return {
                MIX_SITE_URL: process.env.MIX_SITE_URL,
                MIX_APP_SSH: process.env.MIX_APP_SSH,
            };
        },
        computed: {
            // season + duration from the Season & duration tab (TourScheduleService::summary)
            sched() {
                return schedule_summary(this.tour_data.schedule, this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB');
            },
            duration_text() {
                if (this.sched.duration) {
                    return this.sched.duration === '1' ? this.$t('shop.tour.calc.one_day') : this.$t('shop.tour.calc.n_days', { n: this.sched.duration });
                }
                return (this.tour_data.locale_data && this.tour_data.locale_data.duration) || '';
            },
            // plain href (not window.open) so crawlers follow guide → shop tour links
            tour_url() {
                return this.MIX_APP_SSH + 'shop.' + this.MIX_SITE_URL
                    + (this.$i18n.locale === 'ka' ? '/ka' : '')
                    + '/tour/' + this.tour_data.global_data.url_title
            },
        },
    }
</script>

<style scoped>
    .cg-tour {
        height: 100%;
        background: #fff;
        border: 1px solid var(--cg-line);
        border-radius: var(--cg-r-lg);
        box-shadow: var(--cg-shadow-sm);
        overflow: hidden;
        transition: box-shadow 0.3s ease, transform 0.3s ease;
    }

    .cg-tour:hover {
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.16);
        transform: translateY(-4px);
    }

    .cg-tour__link {
        display: flex;
        flex-direction: column;
        height: 100%;
        color: inherit;
        text-decoration: none;
    }

    /* fixed 16:9 frame the photo fills */
    .cg-tour__pic {
        position: relative;
        flex: 0 0 auto;
        aspect-ratio: 16 / 9;
        overflow: hidden;
        background: var(--cg-line);
    }

    .cg-tour__pic :deep(#image) {
        position: absolute;
        inset: 0;
    }

    .cg-tour__pic :deep(img) {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform 0.4s ease;
    }

    .cg-tour:hover .cg-tour__pic :deep(img) {
        transform: scale(1.05);
    }

    /* soft fade so the badges stay readable on bright photos */
    .cg-tour__pic::after {
        content: '';
        position: absolute;
        inset: auto 0 0 0;
        height: 45%;
        background: linear-gradient(to top, rgba(0, 0, 0, 0.45), transparent);
        pointer-events: none;
    }

    .cg-tour__price,
    .cg-tour__days {
        position: absolute;
        bottom: 12px;
        z-index: 1;
        padding: 4px 10px;
        border-radius: 2rem;
        font-size: 0.8rem;
        font-weight: 700;
        line-height: 1.4;
    }

    .cg-tour__price {
        left: 12px;
        background: var(--cg-accent);
        color: #fff;
    }

    .cg-tour__days {
        right: 12px;
        background: rgba(255, 255, 255, 0.92);
        color: var(--cg-ink-2);
    }

    .cg-tour__body {
        flex: 1;
        display: flex;
        flex-direction: column;
        gap: 8px;
        padding: 14px 16px 16px;
        text-align: left;
    }

    .cg-tour__title {
        margin: 0;
        font-size: 1.05rem;
        font-weight: 700;
        line-height: 1.35;
        color: var(--cg-ink-2);
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    .cg-tour__meta {
        display: flex;
        flex-wrap: wrap;
        gap: 4px 14px;
        font-size: 0.85rem;
        color: var(--cg-stone);
    }

    .cg-tour__meta i {
        color: var(--cg-accent);
    }

    .cg-tour__desc {
        font-size: 0.88rem;
        line-height: 1.5;
        color: var(--cg-stone);
        display: -webkit-box;
        -webkit-line-clamp: 3;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    .cg-tour__desc :deep(p) {
        margin: 0;
    }

    .cg-tour__btn {
        align-self: flex-start;
        margin-top: auto;
        padding: .45rem 1.1rem;
        border-radius: 2rem;
        background: var(--cg-accent);
        color: #fff;
        font-size: .85rem;
        font-weight: 700;
        transition: background 0.25s ease;
    }

    .cg-tour:hover .cg-tour__btn {
        background: var(--cg-accent-dark);
    }

    .cg-tour__btn i {
        margin-left: 4px;
        transition: transform 0.25s ease;
    }

    .cg-tour:hover .cg-tour__btn i {
        transform: translateX(3px);
    }

    @media (max-width: 768px) {
        .cg-tour__body {
            padding: 12px 14px 14px;
        }

        .cg-tour__title {
            font-size: 1rem;
        }
    }
</style>
