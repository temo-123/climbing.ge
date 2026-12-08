// Unknown host: no app is mounted (as before), only the error routes exist
import { start } from "../boot/core.js";
import routes from "../routes/ErrorRoutes";

start({ root: null, routes, api: false });
