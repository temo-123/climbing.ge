// user.climbing.ge (account + admin panel) — only this app's shell + routes (docs/FRONTEND/FRONTEND.md#bundle--boot)
import { start } from "../boot/core.js";
import Home from "../components/user/HomeComponent.vue";
import leftmenu from "../components/user/items/navbars/LeftMenuComponent.vue";
import validator_alerts_component from "../components/user/items/form/validator_alerts_component.vue";
import GlobalInfoFormBlock from "../components/user/items/form/parts/GlobalInfoFormBlockComponent.vue";
import guide_img from "../components/guide/items/ImageComponent.vue";
import routes from "../routes/UserRoutes";
import i18n from "../services/localization/i18n";
// the admin panel strings: public bundles leave them out (webpack.i18n-loader.js)
import en_admin from "../../lang/i18n/en.json?admin";
import ka_admin from "../../lang/i18n/ka.json?admin";

i18n.global.mergeLocaleMessage("en", en_admin);
i18n.global.mergeLocaleMessage("ka", ka_admin);

start({
    root: Home,
    routes,
    userPanel: true,   // auth / permission guard + per-page meta (boot/core.js)
    components: {
        "left-menu": leftmenu,
        "validator_alerts_component": validator_alerts_component,
        "GlobalInfoFormBlock": GlobalInfoFormBlock,
        "site-img": guide_img,
        "home-component": Home,
    },
});
