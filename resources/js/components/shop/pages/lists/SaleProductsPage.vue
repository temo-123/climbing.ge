<template>
    <div class="col-sm-12">

        <section class="cg-page-head cg-page-head--list cg-art-sale">
            <span class="cg-page-head__icon"><i class="fa fa-tag" aria-hidden="true"></i></span>
            <div class="cg-page-head__text">
                <h1>{{ campaign_title || $t('shop.title.sale_products') }}</h1>
                <div class="cg-page-head__lead"><span v-html="this.$siteData.data.shop_short_description"></span></div>
            </div>
        </section>

        <!-- big sales: with ?campaign= only that sale (not a link), else every running / coming one -->
        <saleBanner :only="campaign_id" :linkable="!campaign_id" @loaded="on_banners" />
        <div v-if="campaign_id" class="cg-sale-filter">
            <span>{{ $t('shop.sale_banner.showing_campaign', { title: campaign_title || ('#' + campaign_id) }) }}</span>
            <router-link :to="{ name: 'sale_products', params: { locale: $locale_param() } }" class="btn btn-sm btn-outline-secondary">
                {{ $t('shop.sale_banner.all_sale_products') }} <i class="fa fa-times" aria-hidden="true"></i>
            </router-link>
        </div>

        <div class="col-md-12" v-if="products_loading">
            <div class="col-md-12">
                <skeleton-loader
                    viewBox="0 0"
                    primaryColor="#f3f3f3"
                    secondaryColor="#27bb7d8c"
                />
            </div>
        </div>

        <div class="col-md-12"  v-else>
            <div class="col-sm-12 ">
                <section class="portfolio inner" id="portfolio">
                    <filtrViewControlsComponent
                        :viewMode="viewMode"
                        :filters="currentFilters"
                        :products="products"
                        @update:viewMode="viewMode = $event"
                        @apply-filters="applyFilters"
                        @remove-filter="removeFilter"
                        @clear-filters="clear_filtrs"
                    />

                    <div class="layout" v-if="filtred_products.length > 0">
                        <!-- Grid View -->
                        <template v-if="viewMode === 'grid'">
                            <div class="grid">
                                <catalogItem
                                    v-for="product in filtred_products"
                                    :key='product.id'
                                    :product_data="product"
                                />
                            </div>
                        </template>
                        <!-- List View -->
                        <template v-else>
                            <div class="list-view-container">
                                <catalogHorizontalItem
                                    v-for="product in filtred_products"
                                    :key="product.id"
                                    :product_data="product"
                                />
                            </div>
                        </template>
                    </div>
                </section>

                <div v-if="filtred_products.length == 0">
                    <emptyPageComponent />
                </div>
            </div>
        </div>
        
        <metaData 
            :title = " $t('shop.meta.products') "
            :description = "'Climbing products. All products made in Georgia.'"
            :image = "'/public/images/meta_img/shop.jpg'"
        />
    </div>
</template>

<script>
    import catalogItem from '../../items/cards/CatalogItemComponent'
    import catalogHorizontalItem from '../../items/cards/CatalogHorizontalItemComponent'
    import emptyPageComponent from '../../../global_components/EmptyPageComponent'

    import metaData from '../../items/MetaDataComponent'
    import filtrViewControlsComponent from '../../items/FiltrViewControlsComponent'
    import saleBanner from '../../items/SaleBannerComponent.vue'

    export default {
        components: {
            metaData,
            catalogItem,
            catalogHorizontalItem,
            emptyPageComponent,

            filtrViewControlsComponent,
            saleBanner,
        },
        data: function () {
            return {
                products: [],
                products_loading: true,
                currentFilters: {
                    sale_type: null,
                    brand_id: null,
                    category_id: null,
                    subcategory_id: null,
                    price_min: null,
                    price_max: null
                },
                all_subcategories: [],
                campaign_id: null,      // ?campaign= : products of one big sale
                campaign_title: '',
                viewMode: 'grid' // 'grid' or 'list'
            };
        },
        mounted() {
            this.loadFiltersFromUrl();
            this.get_products();
            this.load_all_subcategories();
        },
        watch: {
            '$route.query': {
                handler(newQuery) {
                    const prev = this.campaign_id;
                    this.loadFiltersFromUrl();
                    if (prev !== this.campaign_id) this.get_products();
                },
                deep: true
            },
            viewMode(newMode) {
                this.updateUrl();
            }
        },
        computed: {
            filtred_products() {
                let filtered = this.products;
                if (this.currentFilters.sale_type) {
                    filtered = filtered.filter(p => p.global_product.sale_type == this.currentFilters.sale_type);
                }
                if (this.currentFilters.brand_id) {
                    filtered = filtered.filter(p => p.global_product.brand_id == this.currentFilters.brand_id);
                }
                if (this.currentFilters.subcategory_id) {
                    filtered = filtered.filter(p => p.global_product.subcategory_id == this.currentFilters.subcategory_id);
                } else if (this.currentFilters.category_id) {
                    const subcategory_ids = this.all_subcategories
                        .filter(sc => sc.category_id == this.currentFilters.category_id)
                        .map(sc => sc.id);
                    filtered = filtered.filter(p => subcategory_ids.includes(p.global_product.subcategory_id));
                }
                if (this.currentFilters.price_min !== null && this.currentFilters.price_min !== undefined && this.currentFilters.price_min > 0) {
                    filtered = filtered.filter(p => (p.min_price !== undefined ? p.min_price : 0) >= this.currentFilters.price_min);
                }
                if (this.currentFilters.price_max !== null && this.currentFilters.price_max !== undefined && this.currentFilters.price_max > 0) {
                    filtered = filtered.filter(p => (p.max_price !== undefined ? p.max_price : 0) <= this.currentFilters.price_max);
                }
                return filtered;
            },
            hasActiveFilters() {
                return this.currentFilters.sale_type || this.currentFilters.brand_id || this.currentFilters.category_id || this.currentFilters.subcategory_id || this.currentFilters.price_min || this.currentFilters.price_max;
            },
            activeFilterCount() {
                return Object.values(this.currentFilters).filter(v => v !== null && v !== undefined && v !== '').length;
            }
        },
        methods: {
            get_products(){
                this.products_loading = true
                axios
                .get('/get_product/get_local_saled_products/' + (localStorage.getItem('lang') || 'en'), {
                    params: this.campaign_id ? { campaign: this.campaign_id } : {}
                })
                .then(response => {
                    this.products = response.data
                })
                .catch(error =>{
                })
                .finally(() => this.products_loading = false);
            },

            on_banners(banners) {
                const b = banners.find(x => Number(x.id) === Number(this.campaign_id));
                this.campaign_title = b ? b.title : '';
            },

            load_all_subcategories(){
                axios
                .get('/get_product/get_product_category/get_subcategory/get_all_subcategories')
                .then(response => {
                    this.all_subcategories = response.data
                })
                .catch(error => {
                })
            },

            updateUrl(){
                let query = {};
                if (this.currentFilters.sale_type && this.currentFilters.sale_type !== '0') query.sale_type = this.currentFilters.sale_type;
                if (this.currentFilters.brand_id && this.currentFilters.brand_id !== 0) query.brand_id = this.currentFilters.brand_id;
                if (this.currentFilters.category_id && this.currentFilters.category_id !== 0) query.category_id = this.currentFilters.category_id;
                if (this.currentFilters.subcategory_id && this.currentFilters.subcategory_id !== 0) query.subcategory_id = this.currentFilters.subcategory_id;
                if (this.currentFilters.price_min !== null && this.currentFilters.price_min !== 0 && this.currentFilters.price_min !== undefined) query.price_min = this.currentFilters.price_min;
                if (this.currentFilters.price_max !== null && this.currentFilters.price_max !== 0 && this.currentFilters.price_max !== undefined && this.currentFilters.price_max < 5000) query.price_max = this.currentFilters.price_max;
                if (this.viewMode && this.viewMode !== 'grid') query.view = this.viewMode;
                if (this.campaign_id) query.campaign = this.campaign_id;
                this.$router.replace({ query });
            },

            loadFiltersFromUrl(){
                const query = this.$route.query;
                this.currentFilters = {
                    sale_type: query.sale_type || null,
                    brand_id: query.brand_id ? Number(query.brand_id) : null,
                    category_id: query.category_id ? Number(query.category_id) : null,
                    subcategory_id: query.subcategory_id ? Number(query.subcategory_id) : null,
                    price_min: query.price_min ? Number(query.price_min) : null,
                    price_max: query.price_max ? Number(query.price_max) : null
                };
                if (query.view === 'list') this.viewMode = 'list';
                this.campaign_id = query.campaign ? Number(query.campaign) : null;
            },

            applyFilters(filters) {
                this.currentFilters = {
                    sale_type: filters.sale_type || null,
                    brand_id: filters.brand_id || null,
                    category_id: filters.category_id || null,
                    subcategory_id: filters.subcategory_id || null,
                    price_min: filters.price_min !== null && filters.price_min !== undefined ? filters.price_min : null,
                    price_max: filters.price_max !== null && filters.price_max !== undefined ? filters.price_max : null
                };
                this.updateUrl();
            },

            clear_filtrs(){
                this.currentFilters = {
                    sale_type: null,
                    brand_id: null,
                    category_id: null,
                    subcategory_id: null,
                    price_min: null,
                    price_max: null
                };
                this.updateUrl();
            },

            removeFilter(key) {
                if (key === 'sale_type') {
                    this.currentFilters.sale_type = null;
                } else if (key === 'brand_id') {
                    this.currentFilters.brand_id = null;
                } else if (key === 'category_id') {
                    this.currentFilters.category_id = null;
                } else if (key === 'subcategory_id') {
                    this.currentFilters.subcategory_id = null;
                } else if (key === 'price_min') {
                    this.currentFilters.price_min = null;
                } else if (key === 'price_max') {
                    this.currentFilters.price_max = null;
                }
                this.updateUrl();
            }
        }
    }
</script>

<style scoped>
    .cg-sale-filter { display: flex; align-items: center; justify-content: space-between; gap: .75rem; flex-wrap: wrap; margin: -.25rem 0 1rem; font-weight: 600; }
    .model_price_text_size{
        font-size: 2.5em;
    }
    .margin_bottom_top{
        margin-top: -3%;
        margin-bottom: -3%;
    }
    .list_btn{
        border: 1px solid !important;
        border-radius: 3.5px !important;
        border-color: #b3b3b3 !important;
    }

    .range-slider{
        width: 100%;
    }

    .range-slider svg, .range-slider input[type = range]{
        position: absolute;
        left: 0;
        right: 0;
    }

    input[type=range]::-webkit-slider-thumb{
        z-index: 2;
        position: relative;
        top: 2px;
        margin-top: -7px;
    }

    .price_range{
        width: 100%
    }

    .price_range_text p{
        margin-bottom: 0% !important;
    }

    /* Switch button */
    .btn-default.btn-on.active{
        background-color: #8ee48e;
    }
    .btn-default.btn-off.active{
        background-color: #fc8480;
    }

    .product_style_but_icon{
        font-size: 180%;
    }

    .modal-content {
        margin-top: 50% !important;
    }
</style>

