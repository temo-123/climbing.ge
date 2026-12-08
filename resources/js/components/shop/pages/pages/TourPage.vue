<template>
    <div v-if="tour" class="tour-container container h-recent-work">
        <div class="tour-header">
            <section class="cg-page-head cg-page-head--list cg-art-map">
                <span class="cg-page-head__icon"><i class="fa fa-compass" aria-hidden="true"></i></span>
                <div class="cg-page-head__text">
                    <h1 class="tour-title">{{ tour.locale_data.title }}</h1>
                </div>
            </section>
            <!-- guest rating (TourTripService::rating_summary) → jumps to the reviews -->
            <a v-if="tour.rating" href="#reviews" class="tour-rating"><i class="fa fa-star" aria-hidden="true"></i> {{ tour.rating.average }} · {{ $t('shop.tour.review.count', { n: tour.rating.count }) }}</a>
        </div>

        <!-- <breadcrumb /> -->

        <div class="tour-image-section cg-wm" v-if="tour.tour_images.length != 0">
            <img class="tour-image" :src="'../../images/tour_img/'+tour.tour_images[0].image" :alt="tour.locale_data.title" loading="eager" fetchpriority="high" decoding="async" />
        </div>

        <div class="tour-details-section">
            <div class="tour-detail" v-if="tour.locale_data.location">
                <strong>{{ $t('shop.tour.location') }} - <span v-html="tour.locale_data.location"></span></strong>
            </div>
            <!-- duration + season come from the Season & duration tab (TourScheduleService::summary);
                 the free-text duration is only the fallback for tours without one -->
            <div class="tour-detail" v-if="sched.duration">
                <strong>{{ $t('shop.tour.duration') }} - <span>{{ sched.duration === '1' ? $t('shop.tour.calc.one_day') : $t('shop.tour.calc.n_days', { n: sched.duration }) }}</span></strong>
            </div>
            <div class="tour-detail" v-else-if="tour.locale_data.duration">
                <strong>{{ $t('shop.tour.duration') }} - <span v-html="tour.locale_data.duration"></span></strong>
            </div>
            <div class="tour-detail" v-if="sched.season">
                <strong>{{ $t('shop.tour.schedule.season') }} - <span>{{ sched.season }}</span></strong>
            </div>
            <div class="tour-detail" v-else-if="tour.schedule">
                <strong>{{ $t('shop.tour.schedule.all_year') }}</strong>
            </div>
        </div>

        <div class="tour-description-section">
            <div class="tour-description" v-html="tour.locale_data.text"></div>
        </div>

        <div class="tour-guide-section" v-if="tour.users && tour.users.length > 0">
            <h2 class="section-title">{{ $t('shop.tour.guide') }}</h2>
            <teamCardsSlider
                :users="tour.users"
                :modal-type="'guide'"
                :show-status="false"
            />
        </div>

        <div class="tour-form-section">
            <!-- keyed: a similar tour opened from this page reuses the page, the form must reload its schedule -->
            <tourMessageForm
                :key="tour.global_data.id"
                :tour_id_prop="tour.global_data.id"
            />
        </div>

        <tourReviews :tour_id="tour.global_data.id" />

        <div class="gallery-section">
            <gallery
                :images_prop="tour.tour_images"
                :folder_path_prop="'/public/images/tour_img/'"
            />
        </div>

        <div class="similar-tours-section" v-if="this.tours.length != 0">
            <hr class="section-divider" />

            <h2 class="section-title">{{ $t('shop.title.similar.tours') }}</h2>

            <div class="tours-list">
                <tourItem
                    v-for="tr in tours"
                    :key='tr.global_data.id'
                    :tour_data_prop="tr">
                </tourItem>
            </div>
        </div>

        <metaData
            v-if="tour.tour_images.length != 0"
            :title="tour.locale_data.title"
            :description="tour.locale_data.short_description"
            :image="'/images/tour_img/'+tour.tour_images[0].image"
        />

    </div>
</template>

<script>
    import tourItem from '../../items/cards/TourCardComponent'
    import metaData from '../../items/MetaDataComponent'
    import breadcrumb from '../../items/BreadcrumbComponent.vue'
    import gallery from '../../items/GalleryComponent.vue'
    import tourMessageForm from '../../items/reservation_forms/TourMessageFormComponent.vue'
    import tourReviews from '../../items/tour/TourReviewsComponent.vue'

    import teamCardsSlider from '../../../global_components/TeamCardsSliderComponent.vue'
    import { schedule_summary } from '../../../../services/shop/tourSchedule.js'

    export default {
        components: {
            metaData,
            tourItem,
            breadcrumb,
            gallery,
            tourMessageForm,
            tourReviews,
            teamCardsSlider
        },
        props:[
            'data'
        ],
        data: function () {
            return {
                tours: [],
                tour: null,
            };
        },
        computed: {
            sched() {
                return schedule_summary(this.tour && this.tour.schedule, this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB');
            },
        },
        watch: {
            '$route' (to, from) {
                this.get_tour()
                window.scrollTo(0,0);
            }
        },
        mounted() {
            this.get_tour()
        },
        methods: {
            get_tours(activ_tour_id){
                axios
                .get('/get_tour/get_similar_tours/'+localStorage.getItem('lang')+'/'+activ_tour_id)
                .then(response => {
                    this.tours = response.data
                })
                .catch(error =>{
                })
            },
            get_tour(){
                axios
                .get('/get_tour/get_tour/'+localStorage.getItem('lang')+'/'+this.$route.params.url_title)
                .then(response => {
                    this.tour = response.data
                    this.get_tours(response.data.global_data.id)
                })
                .catch(error =>{
                })
            }
        }
    }
</script>

<style scoped>
    .tour-rating { display: inline-flex; gap: .35rem; align-items: center; margin: .25rem 0 .75rem; font-weight: 600; color: var(--cg-ink); text-decoration: none; }
    .tour-rating .fa { color: #e0a100; }
    .tour-container {
        width: 100%;
        /* padding: 20px; */
    }

    .tour-header {
        margin-bottom: 20px;
    }

    

    /* shrinks to the photo, so the watermark sits on the photo's corner */
    .tour-image-section {
        display: table;
        margin: 0 auto 20px;
        line-height: 0;
    }

    .tour-image {
        max-width: 100%;
        height: auto;
    }

    .tour-details-section {
        margin-bottom: 20px;
    }

    .tour-detail {
        margin-bottom: 10px;
    }

    .tour-description-section {
        margin-bottom: 20px;
    }

    .tour-description {
        /* max-width: 800px; */
        margin: 0 auto;
    }

    .tour-guide-section {
        margin-bottom: 20px;
    }

    .section-title {
        text-align: center;
        margin-bottom: 10px;
    }

    .tour-form-section {
        margin-bottom: 20px;
    }

    .gallery-section {
        margin-bottom: 20px;
    }

    .similar-tours-section {
        margin-top: 20px;
    }

    .section-divider {
        margin-bottom: 20px;
    }

    .tours-list {
        display: flex;
        flex-wrap: wrap;
        gap: 20px;
        justify-content: center;
    }

    /* Mobile responsiveness */
    @media (max-width: 768px) {
        .tour-container {
            padding: 15px;
        }

        .tour-header {
            margin-bottom: 15px;
        }

        .tour-image-section {
            margin-bottom: 15px;
        }

        .tour-details-section {
            margin-bottom: 15px;
        }

        .tour-detail {
            margin-bottom: 8px;
        }

        .tour-description-section {
            margin-bottom: 15px;
        }

        .tour-guide-section {
            margin-bottom: 15px;
        }

        .section-title {
            margin-bottom: 8px;
        }

        .tour-form-section {
            margin-bottom: 15px;
        }

        .gallery-section {
            margin-bottom: 15px;
        }

        .similar-tours-section {
            margin-top: 15px;
        }

        .tours-list {
            gap: 15px;
        }
    }
</style>
