<template>
    <header class="cg-nav shop-navbar" :class="{ 'is-open': is_open }">
        <div class="cg-nav__inner">

            <cg-brand service="shop" :to="{ name: 'index' }" />

            <button type="button" class="cg-nav__toggle" :aria-expanded="is_open" :aria-label="$t('global.menu_toggle')" @click="open_navbar()">
                <span></span><span></span><span></span>
            </button>

            <nav class="cg-nav__menu" id="alignment-example">
                <ul class="cg-nav__links">
                    <products-mega-menu :sale_count="sale_products_count" :outlet_count="outlet_products_count" />
                    <li v-if="outlet_products_count > 0"><router-link :to="{name: 'outlet_products', params: {locale: $locale_param()}}" exact><span>{{ $t('shop.menu.outlet_products') }}</span></router-link></li>
                    <li><router-link :to="{name: 'wall_price_colculator', params: {locale: $locale_param()}}" exact><span>{{ $t('shop.menu.climbing wall') }}</span></router-link></li>
                    <li><router-link :to="{name: 'services', params: {locale: $locale_param()}}" exact><span>{{ $t('shop.menu.services') }}</span></router-link></li>
                    <li><router-link :to="{name: 'tours', params: {locale: $locale_param()}}" exact><span>{{ $t('shop.menu.tours') }}</span></router-link></li>
                    <li><router-link :to="{name: 'about_store', params: {locale: $locale_param()}}" exact><span>{{ $t('shop.menu.about us') }}</span></router-link></li>
                </ul>

                <ul class="cg-nav__tools">
                    <navbar-search site="shop" search_route="search_products" />
                    <motion-toggle />
                    <localeSwitcher />
                    <services-switcher current="shop" />
                    <nav-badges />
                </ul>
            </nav>

        </div>
    </header>
</template>

<script>
    // import search from './SearchComponent'
    import localeSwitcher from '../../../global_components/LocaleChangeComponent.vue'
    import productsMegaMenu from './ProductsMegaMenuComponent.vue'
    import go_to_service_mixin from '../../../../mixins/go_to_service_mixin.js'

    export default {
        mixins: [
            go_to_service_mixin
        ],
        data: function () {
            return {
                MIX_SITE_URL: process.env.MIX_SITE_URL,
                MIX_APP_SSH: process.env.MIX_APP_SSH,

                is_open: false,

                // Hidden until confirmed non-empty, so the nav never shows a
                // link to a page that would just render EmptyPageComponent.
                sale_products_count: 0,
                outlet_products_count: 0,

                get activ_lang() {
                    return localStorage.getItem('lang') || 'en';
                },
                set activ_lang(value) {
                    localStorage.setItem('lang', value);
                },
            };
        },
        components: {
            localeSwitcher,
            productsMegaMenu,
        },
        mounted() {
            this.check_sale_and_outlet_products();
        },
        watch: {
            '$route' (to, from) {
                this.is_open = false
            }
        },
        methods: {
            check_sale_and_outlet_products(){
                const lang = localStorage.getItem('lang') || 'us';
                axios
                .get('/get_product/get_local_saled_products/' + lang)
                .then(response => { this.sale_products_count = (response.data || []).length; })
                .catch(() => {});
                axios
                .get('/get_product/get_outlet_products/' + lang)
                .then(response => { this.outlet_products_count = (response.data || []).length; })
                .catch(() => {});
            },
            open_navbar(){
                this.is_open = !this.is_open
            }
        }
    }
</script>
