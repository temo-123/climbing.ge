// shop.climbing.ge — only this app's shell + routes (docs/FRONTEND/FRONTEND.md#bundle--boot)
import { start } from "../boot/core.js";
import MainWrapper from "../components/shop/MainWrapper.vue";
import guide_img from "../components/guide/items/ImageComponent.vue";
import routes from "../routes/ShopRoutes";

start({ root: MainWrapper, routes, components: { "main-wrapper-component": MainWrapper, "shop-img": guide_img, "site-img": guide_img } });
