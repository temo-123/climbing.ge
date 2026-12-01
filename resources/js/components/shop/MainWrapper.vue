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
            :style="'background-image: url(' + this.publicPath + '/public/images/svg/mountains.svg)'"
        ></div>
        <footter />
        <loginModal />
        <welcomeQuestions public_site />
        <go_to_top />
        <toast-notification />
    </div>
</template>

<script>
    import navbar from "./items/navbars/NavbarComponent.vue";
    import footter from "./items/FooterComponent";
    import loginModal from "../global_components/modals/LoginModalComponent.vue";
    import welcomeQuestions from "../user/items/preferences/WelcomeQuestionsComponent.vue";
    import go_to_top from "../global_components/GoOnTopComponent.vue";

    import preloader from "../global_components/loaders/PreloaderComponent.vue";
    import routeloader from "../global_components/loaders/RouteloaderComponent.vue";
    import { useAuthStore } from "../../store/auth.js";
    import { recover_shared_token, watch_shared_login } from "../../services/authUser.js";
    // toast-notification is already globally registered in app.js — no local
    // import/registration needed, the tag below resolves to it directly.

    export default {
        data: function () {
            return {
                // is_add_social_link_model: false,

                publicPath: window.location.protocol + '//' + window.location.hostname
            };
        },
        components: {
            navbar,
            footter,
            loginModal,
            welcomeQuestions,
            preloader,
            routeloader,
            go_to_top
        },
        async mounted() {
            // Unlike user.climbing.ge, the shop subdomain never fetches CASL
            // permissions on its own — app.js only does that inside its
            // user-subdomain-specific router guard. That left $can() stuck at
            // its empty default here, so any admin-only shop UI (like the wall
            // calculator's PDF export button) could never show for anyone.
            // own token, or one recovered from the shared session cookie (services/authUser.js);
            // also re-checked when the tab comes back (logged in on another subdomain meanwhile)
            const token = await recover_shared_token();
            if (token) useAuthStore().fetchUser();
            watch_shared_login(() => useAuthStore().fetchUser());
        },
        methods: {},
    };
</script>
