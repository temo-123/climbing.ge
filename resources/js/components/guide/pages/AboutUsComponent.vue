<template>
    <div class="container">
        <!--About text-->
        <div class="aboutus-section">
            <div class="container">
                <div class="row">
                    <div class="col-md-12 col-sm-12 col-12">
                        <section class="cg-page-head cg-page-head--list cg-art-rope">
                            <span class="cg-page-head__icon"><i class="fa fa-users" aria-hidden="true"></i></span>
                            <div class="cg-page-head__text">
                                <h1>{{ $t('guide.menu.about us') }}</h1>
                                <div class="cg-page-head__lead" v-html="this.$siteData.data.guid_short_description"></div>
                            </div>
                        </section>
                        <div class="aboutus cg-panel">
                            <span v-html="this.$siteData.data.guid_description"></span>
                            
                            <hr>

                            <h2>{{ $t('guide.about.organization_contacts') }}</h2>
                            <!-- Legal name, form, identification code, address (site data; empty until filled in admin) -->
                            <div v-if="this.$siteData.data.organization_legal_info" v-html="this.$siteData.data.organization_legal_info"></div>
                            <p v-if="this.$globalSiteData.data.email">{{ $t('shop.seller.email') }} - {{ this.$globalSiteData.data.email }}</p>
                            <p v-if="this.$globalSiteData.data.number">{{ $t('common.phone_number') }} - {{ this.$globalSiteData.data.number }}</p>

                            <serviceMap service="guide" />

                            <hr>

                            <h2>{{ $t('guide.donation.support_title') }}</h2>
                            <Donation position="left"/>

                            <h2>{{ $t('guide.article.other_sites') }}</h2>
                            <span v-for="link in site_social_links" :key="link.id">
                                <p v-if="link.title">
                                    <a :href="link.url" target="_blank">{{ link.title }}</a>
                                </p>
                                <p v-else>
                                    <a :href="link.url" target="_blank">{{ from_user_site_url_get_domen(link.url) }}</a>
                                </p>
                            </span>

                            <hr>

                            <!-- <h2>Alse you can see sport climbing routes authers and them conts.</h2> -->
                            <routesAutersModal />
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <servicesListComponent />

        <serviceSliderComponent />

        <suportLocalBisnesIndexComponent />

        <legalLinks />

        <messageComponent />

        <partnersComponent />
        
        <metaData 
            :title = " $t('guide.meta.about us') "
            :description = "this.$siteData.data.guid_short_description"
            :image = "'/public/images/meta_img/outdoor.jpg'"
        />

    </div>
</template>

<script>
    import servicesListComponent from '../../global_components/ServicesListComponent.vue'
    import messageComponent from '../../global_components/MessageComponent'
    import legalLinks from '../../global_components/LegalLinksComponent.vue'
    import serviceMap from '../../global_components/ServiceMapComponent.vue'
    import metaData from '../items/MetaDataComponent'
    import RoutesAutersModal from '../items/climbing_routes/items/modals/statistic_modals/RoutesAutersListModal.vue'
    
    import serviceSliderComponent from '../items/shop_items_for_guide/ServiceSliderComponent'
    import partnersComponent from '../items/PartnersComponent.vue'
    import Donation from '../items/DonationComponent.vue';
    import suportLocalBisnesIndexComponent from '../items/SuportLocalBisnesIndexComponent'

    export default {
        components: {
            serviceMap,
            legalLinks,
            metaData,
            messageComponent,
            servicesListComponent,
            RoutesAutersModal,
            serviceSliderComponent,
            partnersComponent,
            Donation,
            suportLocalBisnesIndexComponent,
        },
        data() {
            return {
                site_social_links: [],
            }
        },
        mounted() { 
            this.get_social_links()
        },
        methods: {
            from_user_site_url_get_domen(url){
                return new URL(url).hostname;
            },

            get_social_links(){
                axios
                .get('/get_site_social_links/get_site_social_links')
                .then(response => {
                    this.site_social_links = response.data
                })
                .catch(
                    error => console.log(error)
                );
            },
        }
    }
</script>
