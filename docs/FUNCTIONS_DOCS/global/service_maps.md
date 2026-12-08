# Service maps on "About us" pages

One map per service, shown on that service's About us page.

| Service | Column (`sites`) | Page |
|---|---|---|
| Guidebook | `guide_map` | `guide/pages/AboutUsComponent.vue` (under the contacts) |
| Shop | `shop_map` | `shop/pages/AboutUs.vue` (under the seller contacts) |
| Blog | `blog_map` | `blog/pages/AboutUsPage.vue` |
| Summit | `summit_map` | `summit/pages/AboutUsPage.vue` |
| Films | `films_map` | `films/pages/AboutUsComponent.vue` |

The old `sites.map` column is separate and unchanged. The old `sites.ad` block was removed (migration `2026_11_27_200000_add_service_maps_and_drop_ad_from_sites`).

## Editing

User panel → Site info → Global data → Edit (`siteGlobalDataEdit`). Each service has a textarea: paste the map's `<iframe>` embed code (Google Maps → Share → Embed a map, or Google My Maps → Embed). Leave it empty to hide the map on that page. The general `map` (the Georgia-wide map of all climbing sectors / regions) uses the same field style. Each field shows a small live preview of the pasted embed.

The Site info table shows every map (general + five service maps) as a small, non-clickable 220×130 preview with an **Open bigger** button, which opens that map in a large `StackModal` (70 vh).

Save: `POST /api/set_site_data/edit_site_global_data` (`auth:sanctum` + `banned`, permission `site_data` / `edit`). Only `email`, `number`, `map` and the five `*_map` columns are saved. A service map must be one `<iframe src="https://…"></iframe>` with no `on*=` / `srcdoc=` attributes (it is rendered with `v-html`); otherwise the request returns 422 and the form shows the message under the field.

The whole `set_site_data/*` group (global data, site texts, dashboard counts) is login-only. Before November 2026 it was public.

## Display

`global_components/ServiceMapComponent.vue` (`<serviceMap service="shop" />`) reads `$globalSiteData.data[service + '_map']`, which `boot/core.js` loads on every subdomain (`get_site_locale_data_for_site`). It renders nothing when the value has no `<iframe>`. Do not check embeds with a "has text" helper that strips tags: an iframe-only value would look empty. That bug hid every article map once (`ArticleTextBlocksComponent.has_map`).

The frame is 16:9 (4:3 on phones), with rounded corners and a border, and is hidden when printing. The title is `common.service_map_title`.
