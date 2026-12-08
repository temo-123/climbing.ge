// summit.climbing.ge — only this app's shell + routes (docs/FRONTEND/FRONTEND.md#bundle--boot)
import { start } from "../boot/core.js";
import Summit from "../components/summit/SummitMainComponent.vue";
import routes from "../routes/SummitRouter";

start({ root: Summit, routes, components: { "summit-component": Summit } });
