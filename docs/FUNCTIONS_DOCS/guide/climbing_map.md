# Climbing map (guidebook home + region "Show map")

`items/maps/ClimbingMapComponent.vue`: one map with two tabs, **OpenStreetMap** first and **Google Map**. Both show the same map. Data comes from our own geometry ([map_geometry.md](map_geometry.md)).

| Where | Google tab | OpenStreetMap data |
|---|---|---|
| Guidebook home, "Topo" section (`IndexPageComponent.vue`) | the site's general map `sites.map` (= `$globalSiteData.data.map`, admin → Site info → "map") | `GET /api/map/site/{lang}`: that map's imported `map_features` + every published outdoor / ice / indoor spot (article cards) + every published summit from the summits table (summit cards). No mountaineering routes: they only had their massif's pin and stacked on it |
| Region "Show map" modal (`RegionMapModalComponent`, `:region="id"`, `height="60vh"`) | the region's embed `regions.map` | `GET /api/map/regions/{lang}`: that region's features + its articles (`region_id`) |

## Design

- **No cards outside the map.** Every article pin opens its card **in the pin's popup** (`MapPopupCardComponent`): 16:9 photo with a category badge, title, short note, a big **Open** button (the article page, router link, keeps `/ka`) and a **Directions** button (Google Maps directions). A pin without an article shows its name, type badge, note and Directions. The popup chrome is rounder and flush, and the close × is white over the photo.
- **Pins:** the map's own points, lines (approaches dashed) and areas, plus one pin per article. Merge rules (`merge()`):
  - An article already linked by a Google pin isn't added again.
  - An unlinked Google climbing pin (`crag`, `sector`, `summit`, `other` or no type) within **300 m** of an article becomes that article's pin and gets its card. A camp, parking or shop next to the crag stays itself.
  - Otherwise the article gets its own pin.
  - **Summits** (home) come from the summits table as summit pins with the summit card (`MapSummitCardComponent`: height, massif, Summit page, Log ascent). Summits come **only** from the summits table: the API leaves out the Google map's own summit-type pins ("Mount Ushba", "Caukhi masiv"…) and pins linked to mountaineering routes.
- **Signs** like the app: each pin is a coloured round marker with an icon by its sign (crags, ice, gyms, summits, parking, transport, camps & huts, food, shops, water, other; [map_geometry.md#pin-signs](map_geometry.md#pin-signs)). A legend in the bottom-left corner shows the signs on the map. Hover shows the title.
- **Navigation:** Map / Topo / Satellite (top right). Full screen, my location and show all are under the zoom buttons, and **Find a spot** search is at the top. Click the map or hold Ctrl to zoom with the wheel; on phones use two fingers or full screen. See [map_geometry.md#navigation](map_geometry.md#navigation).
- With only one of the two (no Google embed, or nothing to draw), there's no switch. If the request fails, the home page shows the plain Google embed as before.
- It stays inline on the home page (the app shows it behind a card + modal). Leaflet loads only with this async component.

## Summit maps

Same popup style for summits: `MapSummitCardComponent` (photo or a mountain placeholder, ▲ height badge, title, massif name, **Summit page** + Directions, **Log ascent**). Summit links are router links on the summit subdomain and absolute links from the guidebook (`mapLinks.summit_link`). Used by `SummitsMapComponent` (summit home + /summits/map), `MountSummitsMapModalComponent` and `MountMassifOsmMapComponent` (route page massif card); all of them also have the layer switch and draw the massif's features.

## Editing

The home map's pins are the site map's geometry. Edit them in admin → Site info, in the map editor under the general map field, or change the Google map and re-import (`php artisan maps:import-google --model=site`; saving a changed map imports by itself). Region pins are edited in the region form.
