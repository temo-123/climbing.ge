<template>
    <div>
        <preloader />
        <routeloader />
        <navbar />
        <div class="container top_menu_margin h-recent-work">
            <router-view />
        </div>

        <div
            class="footer__graphic"
            :style="'background-image: url(../images/svg/mountains.svg)'"
        ></div>
        <footter />
        <loginModal />
        <welcomeQuestions public_site />
        <go_to_top />
        <toast-notification />
    </div>
</template>

<script>
    import navbar from "./items/NavbarComponent";
    import footter from "./items/FooterComponent";
    import loginModal from "../global_components/modals/LoginModalComponent.vue";
    import welcomeQuestions from "../user/items/preferences/WelcomeQuestionsComponent.vue";
    import go_to_top from "../global_components/GoOnTopComponent.vue";

    import preloader from "../global_components/loaders/PreloaderComponent.vue";
    import routeloader from "../global_components/loaders/RouteloaderComponent.vue";
    import { useAuthStore } from "../../store/auth.js";
    import { recover_shared_token, watch_shared_login } from "../../services/authUser.js";

    export default {
        data: function () {
            return {
                // cart_products: [],
            };
        },
        components: {
            navbar,
            footter,
            loginModal,
            welcomeQuestions,
            preloader,
            go_to_top,
            routeloader
        },
        async mounted() {
            // localStorage is per-subdomain — logging in on user.climbing.ge
            // (or any other subdomain) leaves this subdomain's own localStorage
            // empty even though the same Sanctum session cookie is shared
            // across every subdomain. Recover a Bearer token off that shared
            // cookie before concluding no one's logged in (same fix as
            // shop/MainWrapper.vue and the user subdomain's router guard in app.js).
            // own token, or one recovered from the shared session cookie (services/authUser.js);
            // also re-checked when the tab comes back (logged in on another subdomain meanwhile)
            const token = await recover_shared_token();
            if (token) useAuthStore().fetchUser();
            watch_shared_login(() => useAuthStore().fetchUser());
        },
        methods: {},
    };
</script>
