// films.climbing.ge — only this app's shell + routes (docs/FRONTEND/FRONTEND.md#bundle--boot)
import { start } from "../boot/core.js";
import Films from "../components/films/StudiaComponent.vue";
import routes from "../routes/FilmsRoutes";

start({ root: Films, routes, components: { "studia-component": Films } });
