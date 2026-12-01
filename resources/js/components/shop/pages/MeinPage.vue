<template>
    <div class="col-sm-12">

        <swiperComponent 
            :category_prop="'shop'"
            :image_path_prop="'/images/head_slider_img/shop/'"
            :full_width="true"
        />

        <!-- big sales: running (countdown) + starting within a week -->
        <saleBanner />

        <div class="row">

            <h2 class="index_h2">{{ $t('shop.title.products') }}</h2>
            <div class="bar"><i class="fa fa-exclamation-triangle"></i></div>

            <h3 class="article_list_short_description">
                <span v-html="this.$siteData.data.shop_short_description"></span>
            </h3>

            <div class="col-sm-12">
                <section class="portfolio inner" id="portfolio" >
                    <div class="layout">
                        <ul class="grid grid--four">
                            <catalogItem
                                v-for="product in products"
                                :key='product.id'
                                :product_data="product"
                            />
                        </ul>
                    </div>
                </section>
            </div>
        </div>
        
        <!-- donation products: own block, kept out of every catalog list (same slider as the guidebook home) -->
        <productsSliderComponent />

        <div class="row" v-if="tours.length > 0">
            <h2 class="index_h2">{{ $t('shop.title.tours') }}</h2>

            <div class="bar"><i class="fa fa-exclamation-triangle"></i></div>

            <h3 class="article_list_short_description">
                <span v-html="this.$siteData.data.tour_description"></span>
            </h3>
            <div class="row g-4">
                <tourItem
                    v-for="tour in tours"
                    :key='tour.global_data.id'
                    :tour_data_prop="tour">
                </tourItem>
            </div>
            <div class="text-center mb-4">
                <router-link :to="{name: 'tours', params: {locale: $locale_param()}}" class="cg-tours-all">
                    {{ $t('shop.tour.all_tours') }} <i class="fa fa-arrow-right" aria-hidden="true"></i>
                </router-link>
            </div>
        </div>

        <div class="row" >
            <h2 class="index_h2">{{ $t('shop.title.services') }}</h2>

            <div class="bar"><i class="fa fa-exclamation-triangle"></i></div>

            <h3 class="article_list_short_description">
                <span v-html="this.$siteData.data.services_description"></span>
            </h3>
            <div class="row g-4">
                <ServiceItem
                    v-for="service in services"
                    :key='service.id'
                    :service_data="service">
                </ServiceItem>
            </div>
        </div>

        <div v-if="tours.length == 0 && services.length == 0 && products.length == 0">
            <emptyPageComponent />
        </div>

        <metaData
            :title="$t('shop.meta.mein page')"
            :description="'Discover climbing gear, guided tours, and outdoor services at Climbing.ge – Georgia\'s premier marketplace for rock climbing and mountaineering.'"
            :image="'/public/images/meta_img/services.jpg'"
        />
    </div>
</template>

<script>
import catalogItem from '../items/cards/CatalogItemComponent'
import ServiceItem from '../items/cards/ServiceItemComponent'
import tourItem from '../items/cards/TourCardComponent'
import productsSliderComponent from '../../guide/items/shop_items_for_guide/ProductsSliderComponent'

import swiperComponent from '../../global_components/SwiperComponent.vue'
import saleBanner from '../items/SaleBannerComponent.vue'

import metaData from '../items/MetaDataComponent'
import emptyPageComponent from '../../global_components/EmptyPageComponent'

export default {
    components: {
        catalogItem,
        ServiceItem,
        metaData,
        tourItem,
        productsSliderComponent,
        swiperComponent,
        saleBanner,
        emptyPageComponent,
    },
    data: function () {
        return {
            products: [],
            services: [],
            tours: [],
        };
    },
    mounted() {
        this.get_products()
        this.get_services()
        this.get_tours()
    },
        watch: {
            '$route' (to, from) {
                this.get_products()
                this.get_services()
                this.get_tours()

                window.scrollTo(0,0)
            }
        },
    methods: {
        get_products(){
            axios
            .get('/get_product/get_products_for_index/' + (localStorage.getItem('lang') || 'en'))
            .then(response => {
                this.products = response.data.slice(0, 4);
            })
            .catch(error => {
                
            })
            // .finally(() => this.products_loading = false);
        },
        get_services(){
            axios
            .get('/get_service/get_services_for_index/' + (localStorage.getItem('lang') || 'en'))
            .then(response => {
                // this.services = response.data
                this.services = response.data.slice(0, 4);
            })
            .catch(error => {
                
            })
            // .finally(() => this.services_loading = false);
        },
        get_tours(){
            axios
            .get('/get_tour/get_tours_for_index/' + (localStorage.getItem('lang') || 'en'))
            .then(response => {
                // this.services = response.data
                this.tours = response.data.slice(0, 3);
            })
            .catch(error => {
                          })
            // .finally(() => this.services_loading = false);
        },
    }
}
</script>

<style lang="scss" scoped>
    .cg-tours-all {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: .55rem 1.4rem;
        border: 2px solid var(--cg-accent);
        border-radius: 2rem;
        color: var(--cg-accent);
        font-weight: 700;
        text-decoration: none;
        transition: background 0.2s ease, color 0.2s ease;

        &:hover {
            background: var(--cg-accent);
            color: #fff;
        }
    }

    // index product block: 4 per row on desktop (shared .grid-tile is 3)
    @media (min-width: 1024px) {
        .grid--four :deep(.grid-tile) { width: 25%; }
    }
</style>