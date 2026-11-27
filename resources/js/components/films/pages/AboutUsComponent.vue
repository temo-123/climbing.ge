<template>
    <div class="container top_menu_margin">
        <div class="aboutus-section">
            <div class="container">
                <div class="row">
                    <div class="col-md-12 col-sm-12 col-12">
                        <div class="aboutus">

                            <span v-html="this.$siteData.data.shop_description"></span>
                            
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <servicesListComponent />
        
        <div class="container"><serviceMap service="films" /></div>

        <legalLinks />

        <messageComponent />

        <metaData
            :title = "$t('films.meta_title')"
            :description = "$t('films.meta_description')"
            :image = "'../../../../public/images/meta_img/films.jpg'"
        />
    </div>
</template>

<script>
    import servicesListComponent from '../../global_components/ServicesListComponent.vue'
    import messageComponent from '../../global_components/MessageComponent.vue'
    import legalLinks from '../../global_components/LegalLinksComponent.vue'
    import serviceMap from '../../global_components/ServiceMapComponent.vue'
    import metaData from '../items/MetaDataComponent'
    export default {
        components: {
            serviceMap,
            legalLinks,
            metaData,
            messageComponent,
            servicesListComponent,
        },
        data: function () {
            return {
                cart_products: [],
                site_data: [],
            };
        },
        mounted() {
        },
        methods: {
        }
    }
</script>
