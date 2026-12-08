// climbing.ge (guidebook) — only this app's shell + routes (docs/FRONTEND/FRONTEND.md#bundle--boot)
import { start } from "../boot/core.js";
import Index from "../components/guide/IndexComponent.vue";
import guide_img from "../components/guide/items/ImageComponent.vue";
import routes from "../routes/SiteRoutes";

start({ root: Index, routes, components: { "index-component": Index, "site-img": guide_img } });
