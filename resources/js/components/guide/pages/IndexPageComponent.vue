<template>
    <div>
        <h1 style="display: none;"><span v-html="this.$siteData.data.guid_title"></span></h1>

        <swiperComponent 
            :category_prop="'guide'"
            :image_path_prop="'/images/head_slider_img/guide/'"
            :full_width="true"
        />

        <div class="container mt-4">
            <recentlyViewed />
        </div>

        <whatWeDoComponent />

        <div class="container h-recent-work" v-if="map_points_count !== 0 || (this.$globalSiteData.data.map && this.$globalSiteData.data.map != 'function map() { [native code] }')">

            <h2 class='index_h2'>{{ $t('guide.title.topo') }}</h2>

            <div class="bar"><i class="fa fa-map-marker"></i></div>
            
            <h3 class="article_list_short_description"> {{this.$siteData.data.topo_description}} </h3>

            <!-- "Climbing map of Georgia": the site's Google map ($globalSiteData.data.map) and the same
                 map on OpenStreetMap with article cards on the pins (GET /api/map/site,
                 docs/FUNCTIONS_DOCS/guide/climbing_map.md); the plain embed only if that request fails -->
            <climbingMapComponent class="cg-index-map" @loaded="map_points_count = $event" />
            <div v-if="map_points_count === 0" class="cg-index-map" v-html="this.$globalSiteData.data.map"></div>
        </div>

        <div class="h-recent-work" v-if="lastNews != [] && lastNews.length != 0">
            <div class="container">
                <h2 class='index_h2' id="news">{{ $t('guide.title.news') }}</h2>
                <div class="bar"><i class="fa fa-newspaper-o"></i></div>
                <h3 class="article_list_short_description"> {{ this.$siteData.data.news_description }} </h3>

                <span v-if="lastNews != []">
                    <bigNewsCard 
                        :news="lastNews"
                    />
                </span>
                
                <section v-if="newses.length >= 6" class="m-collection-strip mm-collection-strip--is-stretched m-component-stack mm-component-stack--is-stacked mm-component-stack--has-header">
                    <div class="m-collection-strip--carousel">
                        <div class="m-collection-strip--carousel-wrapper">
                            <div class="m-collection-strip--carousel-container">
                                <div class="m-collection-strip--carousel-content">
                                    <newsCard
                                        v-for="news in newses"
                                        :key='news.id'
                                        :news="news"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

            </div>
        </div>

        <specialArticleComponent/>

        <eventComponent/>

        <otherArticlesComponent/>

        <toursSliderComponent />

        <techtipsComponent/>

        <indexGalleryComponent />

        <teamMembersSliderComponent />

        <productsSliderComponent />

        <suportLocalBisnesIndexComponent />
        
        <metaData
            :title="$t('guide.meta.index')"
            :description="$siteData.data.guid_short_description || 'Explore rock climbing spots, mountaineering routes, and outdoor adventures in Georgia. The complete Georgian climbing guidebook.'"
            :image="'/public/images/meta_img/outdoor.jpg'"
        />
    </div>
</template>

<script>
    import { defineAsyncComponent } from 'vue'
    import recentlyViewed from '../items/RecentlyViewedComponent.vue'
    import indexGalleryComponent from '../items/galleries/IndexGalleryComponent'
    import techtipsComponent from '../items/TechtipsComponent'
    import otherArticlesComponent from '../items/OtherArticlesComponent'
    import eventComponent from '../items/EventComponent'
    import swiperComponent from '../../global_components/SwiperComponent.vue'
    import whatWeDoComponent from '../items/WhatWeDoComponent'

    import newsCard from '../items/cards/NewsCardComponent'
    import bigNewsCard from '../items/cards/BigNewsCardComponent'
    import specialArticleComponent from '../items/SpecialArticleComponent'

    import productsSliderComponent from '../items/shop_items_for_guide/ProductsSliderComponent'
    // Leaflet is big — own chunk, like MountMassifOsmMapComponent
    const climbingMapComponent = defineAsyncComponent(() => import('../items/maps/ClimbingMapComponent.vue'))
    import toursSliderComponent from '../items/shop_items_for_guide/ToursSliderComponent'
    import teamMembersSliderComponent from '../items/TeamMembersSliderComponent'
    import suportLocalBisnesIndexComponent from '../items/SuportLocalBisnesIndexComponent'

    import metaData from '../items/MetaDataComponent'

    import axios_mixin from '../../../mixins/axios_mixin'

    export default {
        mixins: [
            axios_mixin
        ],
        data: function () {
            return {
                // pins on the OpenStreetMap: null = loading, 0 = none (old Google embed shown)
                map_points_count: null,
                newses: [],
                lastNews: [],
                // products: [],

                // team_members: [],
                // partners: [],
            };
        },
        components: {
            recentlyViewed,
            metaData,
            indexGalleryComponent,
            techtipsComponent,
            otherArticlesComponent,
            eventComponent,
            swiperComponent,
            newsCard,
            bigNewsCard,
            whatWeDoComponent,
            specialArticleComponent,
            productsSliderComponent,
            climbingMapComponent,
            toursSliderComponent,
            teamMembersSliderComponent,
            suportLocalBisnesIndexComponent,
        },
        mounted() {
            this.get_news()
        },
        watch: {
            '$route' (to, from) {
                this.get_news()

                window.scrollTo(0,0)
            }
        },
        methods: {
            get_news(){
                this.get_articles('news', localStorage.getItem('lang'),
                    (data) => {
                        this.newses = data.slice(1, 7);
                        this.lastNews = data[0];
                    },
                    (error) => {
                        console.error('Error fetching articles:', error);
                    },
                    () => {
                        this.indoor_article_loading = false;
                    }
                );
            },
        }
    }
</script>
