import { createRouter, createWebHistory, createMemoryHistory } from "vue-router";
import { h } from "vue";
import { RouterView } from "vue-router";

import NotFound from "../components/errors/404Component.vue";

import i18n from "../services/localization/i18n";

function load(component) {
    return () => import(`../components/blog/pages/${component}.vue`);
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
{ path: '', name: "index", component: load("IndexPage"), meta: { title: 'climbing.ge blog' }},
{ path: "about_us", name: "about_us", component: load("AboutUsPage"), meta: { title: 'About This Blog' } },
            { path: "terms_of_use", name: "blog_terms", component: load("TermsOfUsePage"), meta: { title: 'Terms of Use' } },
            { path: 'privacy_policy', name: 'blog_privacy', component: load('TermsOfUsePage'), props: { doc: 'privacy_policy' }, meta: { title: 'Privacy Policy' } },
            { path: 'donation_terms', name: 'blog_donation_terms', component: load('TermsOfUsePage'), props: { doc: 'donation_terms_of_use' }, meta: { title: 'Donation Terms' } },

            { path: "post/:url_title", name: "post", component: load("pages/PostPage"), meta: { title: 'Post' }},
            { path: "news/:url_title", name: "news", component: load("pages/NewsPage"), meta: { title: 'News' }},
            { path: "search", name: "search_posts", component: load("SearchPageComponent"), meta: { title: 'Search Blog' }},

            { path: "404",    name: "not-found",    component: NotFound, meta: { title: 'Not Found' } },
            { path: "403",    name: "forbidden",    component: NotFound, meta: { title: 'Forbidden' } },
            { path: "500",    name: "server-error", component: NotFound, meta: { title: 'Server Error' } },
        ],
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
