// blog.climbing.ge — only this app's shell + routes (docs/FRONTEND/FRONTEND.md#bundle--boot)
import { start } from "../boot/core.js";
import Blog from "../components/blog/BlogMainComponent.vue";
import routes from "../routes/BlogRoutes";

start({ root: Blog, routes, components: { "blog-component": Blog } });
