// Fallback entry: picks the subdomain's app by hostname and loads only that one (as a lazy
// chunk). The layouts load their own entry directly — assets/js/<service>.js, see
// resources/views/*/layouts/app.blade.php — so this is only used by a page that still
// includes app.js. Each app: resources/js/entries/<service>.js → boot/core.js start().
const host = window.location.hostname;
const apps = {
    [process.env.MIX_SITE_URL]:      () => import(/* webpackChunkName: "app-site" */ "./entries/site.js"),
    [process.env.MIX_SHOP_URL]:      () => import(/* webpackChunkName: "app-shop" */ "./entries/shop.js"),
    [process.env.MIX_SUMMIT_URL]:    () => import(/* webpackChunkName: "app-summit" */ "./entries/summit.js"),
    [process.env.MIX_FILMS_URL]:     () => import(/* webpackChunkName: "app-films" */ "./entries/films.js"),
    [process.env.MIX_BLOG_URL]:      () => import(/* webpackChunkName: "app-blog" */ "./entries/blog.js"),
    [process.env.MIX_USER_PAGE_URL]: () => import(/* webpackChunkName: "app-user" */ "./entries/user.js"),
};
(apps[host] || (() => import(/* webpackChunkName: "app-error" */ "./entries/error.js")))();
