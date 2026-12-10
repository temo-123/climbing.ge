import { createRouter, createWebHistory, createMemoryHistory } from "vue-router";
import { h } from "vue";
import { RouterView } from "vue-router";

import NotFound from '../components/errors/404Component.vue'

import i18n from "../services/localization/i18n";

import UnfollowComponent from "../components/global_components/varification_pages/UnfollowPage.vue";
import CommentEmailVerificationePage from "../components/global_components/varification_pages/CommentEmailVerificationePage.vue";

function load(component) {
    return () => import(`../components/shop/pages/${component}.vue`)
}

function getLocaleRegex() {
    let reg = process.env.MIX_VUE_APP_I18N_SUPORTED_LOCALE
    
    return `(${reg})`;
}

const routes = [
{
        path: `/:locale${getLocaleRegex()}?`,
        component: {
            render() {
                // return h("router-view");
                return h(RouterView);
            }
        },
        children: [
{ path: '', name: 'index', component: load('MeinPage'), meta: { title: 'Shop Index' } },

            { path: 'climbing_wall_colculator', name: 'wall_price_colculator', component: load('pages/wall_colculator/ClimbingWallPriceColculatePage'), meta: { title: 'Wall Price Calculator' } },

            { path: 'products', name: 'catalog', component: load('lists/ProductsCatalog'), meta: { title: 'Products Catalog' } },
            { path: 'sale_products', name: 'sale_products', component: load('lists/SaleProductsPage'), meta: { title: 'Sale Products' } },
            { path: 'outlet_products', name: 'outlet_products', component: load('lists/OutletProductsPage'), meta: { title: 'Outlet Products' } },
            { path: 'product/:url_title', name: 'product', component: load('pages/ProductPage'), meta: { title: 'Product' },},
                        
            { path: 'services', name: 'services', component: load('lists/ServicesCatalog'), meta: { title: 'Services' }, },
            { path: 'service/:url_title', name: 'service', component: load('pages/ServicePage'), meta: { title: 'Service' },},
                        
            { path: 'tours', name: 'tours', component: load('lists/ToursCatalog'), meta: { title: 'Tours' }, },
            { path: 'tour/:url_title', name: 'tour', component: load('pages/TourPage'), meta: { title: 'Tour' },},

            { path: 'about_us', name: 'about_store', component: load('AboutUs'), meta: { title: 'About Store' }, },
            { path: 'terms_of_use', name: 'shop_terms', component: load('TermsOfUsePage'), meta: { title: 'Terms of Use' } },
            { path: 'privacy_policy', name: 'shop_privacy', component: load('TermsOfUsePage'), props: { doc: 'privacy_policy' }, meta: { title: 'Privacy Policy' } },
            { path: 'donation_terms', name: 'shop_donation_terms', component: load('TermsOfUsePage'), props: { doc: 'donation_terms_of_use' }, meta: { title: 'Donation Terms' } },
            { path: 'search_products', name: 'search_products', component: load('SearchPage'), meta: { title: 'Search Products' }, },

            { path: "unfollow/:id", name: "unfollow", component: UnfollowComponent, meta: { title: 'Unfollow' } },
            { path: "confirm_comment_email/:comment_id/:email/:token", name: "confirm_comment_email", component: CommentEmailVerificationePage, meta: { title: 'Confirm Comment Email' } },
            // "your order is complete" mail → order + product reviews (docs/FUNCTIONS_DOCS/shop/order_review.md)
            { path: "order_review/:order_id/:token", name: "order_review", component: load('pages/OrderReviewPage'), meta: { title: 'Rate your order' } },
            // guest's reservation page + trip review (token links in the guest mails — docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md)
            { path: "my_reservation/:reservation_id/:token", name: "tour_manage", component: load('pages/TourManagePage'), meta: { title: 'My reservation' } },
            { path: "tour_review/:reservation_id/:token", name: "tour_review", component: load('pages/TourReviewPage'), meta: { title: 'Rate your trip' } },
            { path: "confirm_reservation/:reservation_id/:token", name: "confirm_tour_reservation", component: load('pages/verivficatione_pages/TourReservationVerificationePage'), meta: { title: 'Confirm Reservation' } },

            { path: "404",    name: "not-found",    component: NotFound, meta: { title: 'Not Found' } },
            { path: "403",    name: "forbidden",    component: NotFound, meta: { title: 'Forbidden' } },
            { path: "500",    name: "server-error", component: NotFound, meta: { title: 'Server Error' } },
        ]
    },
    { path: '/:pathMatch(.*)*', component: NotFound, beforeEnter: () => { window.location.replace((/^\/ka(\/|$)/.test(window.location.pathname) ? '/ka' : '') + '/404'); return false; } },
];

const router = createRouter({
    routes,
    history: createWebHistory(),
    scrollBehavior(to, from, savedPosition) {
        return { top: 0 };
    }
});

export default router;

