# Map geometry (own coordinates + map features)

Our own map data for **articles, events, mounts, regions and the site's general map** (`sites.map`, the guidebook home map). It is imported automatically from the existing Google embeds, can be edited in the admin, and is returned by the API to the website and the mobile app. The Google `<iframe>` in `map` stays as it is: the Google tabs keep using it. `map_info` (the parsed embed, [map_info.md](map_info.md)) and `articles.parking` are unchanged.

This follows the mobile app's spec (one polymorphic features table). It replaced the first web-only version, a `map_points` table of region pins only, which was never deployed.

## Data

**Main pin** — `latitude` / `longitude` (`decimal(10,7)`, nullable, after `map`) on `articles`, `events`, `mounts`, `regions` and `sites`. For an article it's the crag, gym or route start. For a region or massif it's the centre. Cast to float, so the JSON carries numbers.

**`map_features`** (model `App\Models\Guide\MapFeature`):

| column | |
|---|---|
| `mappable_type` / `mappable_id` | morph to `App\Models\Guide\Article`, `Region`, `Mount`, `Event` or `App\Models\Site` (full class names) |
| `kind` | `point` / `line` / `area` |
| `type` | `crag`, `sector`, `parking`, `bus_stop`, `approach`, `camp`, `water`, `hut`, `viewpoint`, `danger`, `summit`, `shop`, `food`, `other` (`MapFeature::TYPES`, same as the app). Clients draw one sign per type, see [Pin signs](#pin-signs) |
| `title` / `ka_title` | English / Georgian |
| `note` | text |
| `coords` | JSON `[[lat, lng], …]`: 1 pair = point, ≥ 2 = line, ≥ 3 = area (open ring). **Always `[lat, lng]`** (Leaflet order). KML / GeoJSON are `lng,lat` and are swapped on import |
| `color` | `#RRGGBB` or null (then the type colour) |
| `link_article_id` | FK → `articles`, null on delete. The popup shows that article's card |
| `sort` | order |
| `source` | `manual` / `google_kml` / `google_pb`. A re-import replaces only non-manual rows |

The trait `App\Models\Concerns\HasMapFeatures` (on all 5 models) adds the `map_features()` morphMany, the float casts, and deletes the features with the record. When `map` changes (or a record is created with a map), it queues `ImportGoogleMapJob` after commit. The job re-imports in the background and logs failures (Horizon / `queue:work`).

## Import — `php artisan maps:import-google {--model=} {--id=} {--force} {--dry-run}`

`App\Services\MapGeometryService::import_record()` (also behind the admin "Import from Google map" button):

1. The embed is parsed by `MapEmbedService::parse()` (first `<iframe>` src, `&amp;` decoded, `//` → `https://`).
2. **My Maps** (`/maps/d/…?mid=`): GET `https://www.google.com/maps/d/kml?mid=<mid>&forcekml=1` (15 s). The command walks every `Placemark`, including nested folders and `MultiGeometry`: `Point` → point, `LineString` → line, `Polygon` outer ring → area (closing point dropped).
   - `title` = `<name>`. `note` = description without tags and without the climbing.ge URL.
   - `color` = the first 6-hex group of `styleUrl` (`#icon-1771-FFEA00` → `#FFEA00`).
   - `link_article_id` = a `climbing.ge/(ka/)(outdoor|ice|indoor|mountaineering|other|spot_project)/<url_title>` in the description (URL-decoded). Many pins link old, renamed slugs, so it resolves in the app's order (`utils/articleCards.js`, `MapGeometryService::resolve_url` / `resolve_name`):
     1. exact `url_title`, case-insensitive;
     2. `url_redirects` (slug-rename history);
     3. the same slug with only letters and digits (`climbing_in_katskhi_chiatura` → `Climbing_In_Katskhi_(Chiatura)`);
     4. one slug containing the other, when exactly one published article of that category fits (`climbing_in_s.k.lucky` → `S.K.Lucky`);
     5. no link, or a link that matched nothing: the pin's **name** against published outdoor / ice / indoor / mountaineering titles and slugs, exact, or the only one where one starts with the other ("Climbing in Kutaisi" → `Climbing_In_Kutaisi(Choma)`).
     An article's own map never links the article itself. Links that match nothing are reported (command output, the admin import result `warnings`) so they can be fixed in My Maps.
   - `type` is guessed from the pin's name, then from its **KML folder** name ("Camping", "Mountains", "Shop", "Ice climbing"…), in en / ka / ru. Order: parking, sector, bus / cable car, crag (climbing, boulder, via ferrata, ice, gym), summit (Mount …, Mt, peak, massif), hut, camp (guesthouse, hotel), food (bar, cafe, restaurant), shop, water, viewpoint, danger, approach. So "Sector Fuel station" is a sector and "Rock climbing at Caukhi camp" a crag. A line can only be `approach` or `danger`, so "From camp 1 to camp 2" is not a camp. A point that links an article is a `crag` (`summit` for a mountaineering article) unless it's parking, a bus stop or a sector. With no guess: the first point of an article is `crag`, other lines are `approach`, everything else is `other`.
3. **Google pin** (`/maps/embed?pb=`): `!2d<lng>!3d<lat>` becomes the main pin when the record has none, or when it's the same point, or with `--force`. Otherwise it becomes a `google_pb` point feature.
4. **Empty main pin** → set from the first crag, else the first sector, else the first point (articles, events). Regions and mounts use the bbox centre of all features.
5. **Idempotent:** non-manual features of the record are replaced in one transaction, and manual ones are never touched. The main pin is written with a raw query, so there are no model events (no import loop) and no `updated_at` bump (it versions the image URLs).
6. At the end the command lists every published record that **still has no coordinates**, with the reason: a `map` that isn't a Google embed (e.g. `"1"`), a place name only ("Mestia"), or no map at all (outdoor / ice / indoor articles, mount routes whose massif has no pin either, events, mounts, regions). It also warns when the home map (`sites.map`) is not a My Map, because then the home OpenStreetMap gets no pins. "N already up to date" counts records the re-import didn't change.
7. Errors never stop the batch. A private / missing My Map (HTTP 4xx or HTML instead of KML) comes back as `error` and is printed. Points outside Georgia's rough box (lat 41.0–43.7, lng 39.9–46.8) are warnings ("swapped lat/lng?").

Run once after deploying: `php artisan migrate && php artisan maps:import-google`. Dev DB, Nov 2026: 32 records, 183 features (58 lines), 17 linked to articles, 0 failed. The production home My Map (`mid=1vp_Rgh8UmlN7nZGFGHChh_rRy1t5GdOv`): 41 pins, 19 linked, every one typed (crags, camps, hut, summits, shops). 4 pin links match no article (`climbing_in_kazbegi_arsha_Gveleti`, `ice_climbing_in_ateny_valley`, `icw_climbing_in_gvelet`), 3 of them linked by name instead.

## API

Feature JSON (`MapGeometryService::feature_json`; `title` in `{lang}`, English fallback; numbers are JSON numbers):

```json
{ "id": 12, "kind": "point", "type": "parking", "title": "Parking 1", "note": "",
  "coords": [[42.0912, 44.7523]], "color": "#0288D1",
  "link": { "category": "outdoor", "url_title": "…", "title": "…", "image": "…{665354}.webp",
            "image_url": "https://climbing.ge/public/images/outdoor_img/…%7B665354%7D.webp?v=2026-10-19T12%3A59%3A24.000000Z",
            "updated_at": "2026-10-19T12:59:24.000000Z" } }
```

`link` is null without a published linked article. `image_url` = `{APP_URL}/public/images/{category}_img/{file}` (events: `event_img`), with `{`/`}` encoded and `?v=<rawurlencoded updated_at>`. That is exactly the app's `imgUri()`, so image cache keys match (`MapGeometryService::image_url`).

**Added to existing responses** (nothing renamed or removed):

| Endpoint | What |
|---|---|
| `get_article/get_locale_articles/{type}/{lang}`, `get_outdoor/get_spots_by_regions/{lang}` (articles), `get_mount_route/get_mount_routes_by_maunt/{lang}` | `latitude`, `longitude` on article / mount `global_data` (lists: no features) |
| `get_article/get_locale_article_on_page/{type}/{lang}/{url_title}` | + `global_data.map_features` |
| `get_outdoor/get_spots_by_regions/{lang}` regions, `get_region/get_local_regions/{lang}`, `get_region/get_local_region/{lang}/{id}` | region `latitude`, `longitude`, `map_features` |
| `get_mount/on_page/{lang}/{route_id}` | massif `global_data` + `map_features` |
| `get_event/get_event_on_site_page/{lang}/{url_title}` | `global_event` + `map_features` |
| `get_site_data/get_site_locale_data_for_site/{lang}` | the home map (`sites.map`): `global_data.latitude`, `longitude`, `map_features` (with `link` cards). The website's boot calls (`boot/core.js`, `WhatWeDoComponent`) send `?map_features=0` to skip them, because this response loads on every page and the home map reads `/api/map/site` |

**New** (`Api\Guide\MapController`, public, `Cache-Control: public, max-age=3600`):

- `GET /api/map/category/{outdoor|ice|indoor|mount_route|events}/{lang}`: one entry per published record with a pin: `id, category, url_title, title, image, image_url, updated_at, latitude, longitude, region_id`. Mount routes fall back to their massif's pin. Events: only upcoming (end, or start, ≥ now), plus `start_data` / `end_data`. An unknown category → JSON 404.
- `GET /api/map/regions/{lang}`: `{ regions: [{ id, name, map, latitude, longitude, map_features }], articles: [published outdoor + ice + indoor with a pin, same shape as category] }`. Regions without a map and without features are left out. Clients dedupe the same pin on several region maps (kind + title + coords to 5 decimals).
- `GET /api/map/site/{lang}`: `{ map, latitude, longitude, map_features, articles, summits }`. This is the site's general Google map (`sites.map`) with its imported geometry (without its summit-type pins and pins linked to mountaineering routes), every published **outdoor / ice / indoor** spot with a pin (`articles`, same shape as category) and every published **summit** with valid coordinates from the summits table (`summits`: `id, title, ka_title, url_title, height, latitude, longitude, image, mount`). Mountaineering routes are not in `articles`: they have no pin of their own (only their massif's), so they stacked on the massif; the summits stand for them. It feeds the guidebook home map ([climbing_map.md](climbing_map.md)). Not in the app spec.
- `GET /api/map/record/{article|region|mount|event}/{id}/{lang}`: `{ latitude, longitude, map_features }` of one public record. The website's mount "Show map" modal uses it. Not in the app spec.

**Admin** (`set_guide_routes.php`, `auth:sanctum`, `Admin\Guide\MapFeatureController`; permission = the record's own `edit`: `article`, `region`, `mount_massive`, `event`, `site_data` for `site`):

- `GET set_map/features/{model}/{id}` returns the pin, `map`, raw features (with `source`), the article list for the link select, and the types.
- `POST set_map/features/{model}/{id}` takes `{ latitude, longitude, features: [...] }`, the full list. It validates ranges, points per kind, colour and article. Rows that are left out are deleted. An imported row changed by hand becomes `manual`, so later imports keep it. It returns `warnings` for points outside Georgia.
- `POST set_map/import/{model}/{id}` (throttle 20/min) runs the import now and returns `import: { kind, found, linked, replaced, warnings, error }`.

## Admin editor

`user/items/maps/MapFeaturesEditorComponent.vue` (async chunk), under the map field of the article (outdoor, ice, indoor, mount route, other, spot project), region, mount massif, event and competition **edit** forms, and under the general map in admin → Site info (`model="site"`). Add forms have no id yet, so the import runs from the saved embed by itself. It saves **on its own** (its own Save button), not with the form.

- OSM / Topo / Satellite layers.
- **Main pin:** "Pin" + click on the map, or drag the marker, or type latitude / longitude, or paste Google's `42.2379, 43.3009`.
- **Add point / line / area:** click on the map to add vertices, then Finish / Undo / Cancel. A point finishes on the first click. Selecting a row (or clicking its shape) shows draggable vertices. ✏ redraws a feature.
- **Rows:** type, title en / ka, colour (reset = type colour), "links to article", note, ↑ ↓ order, delete, and a manual / imported badge.
- **Import from Google map** asks first, then shows found / linked or the error ("not public…").

## Website

Shared pieces in `global_components/maps/`:
- `MapBaseLayersComponent`: OSM / OpenTopoMap / Esri satellite layer switch.
- `MapFeaturesLayerComponent`: areas, lines (approach dashed) and points with popups, inside any `<l-map>`.
- `MapPopupCardComponent`: the card inside a pin popup: photo with a category / type badge, title, note, a big **Open** button and **Directions** (`google.com/maps/dir/?api=1&destination=lat,lng`). `MapSummitCardComponent` is the summit version (height badge, Summit page, Log ascent). Open is a router link on the guidebook and an absolute link from the other subdomains (`services/guide/mapLinks.js`).
- `OsmFeaturesMapComponent`: one record, main pin with its own photo, features, "Show all".
- `MapTabsComponent`: the Google Map / OpenStreetMap switch.

Which tab opens first (same rule as the app). With only one of the two there's no switch:

| Where | First | Component |
|---|---|---|
| Region "Show map" modal | OpenStreetMap | `RegionMapModalComponent` → `ClimbingMapComponent :region` (Google tab = the region's embed) |
| Massif "Show map" modal | OpenStreetMap | `MountSummitsMapModalComponent`: summits + massif features (`/api/map/record/mount/…`), layers |
| Guidebook home | OpenStreetMap | `ClimbingMapComponent` (see [climbing_map.md](climbing_map.md)): the site map's geometry + article pins with their cards in the popups; Google tab = `sites.map` |
| Article page "How to get there" | Google | `ArticleTextBlocksComponent` → `MapTabs` + `OsmFeaturesMap` (article features + main pin with the article photo) |
| Event page "Location" | Google | `EventPageComponent` (a plain place name with no geometry stays text) |
| Route page massif card | Google | `MountMassifCardComponent` / `MountMassifOsmMapComponent`: summits + massif features, layers |

Leaflet is loaded only with these async components.

### Navigation

Every OpenStreetMap on the site (`OsmFeaturesMapComponent` and the three summit maps) sits in `MapFrameComponent`. The frame wraps an `<l-map>` and is attached with `attach(map)` from `@ready`.

| | |
|---|---|
| Mouse wheel | The page scrolls over the map. A **click on the map** turns wheel zoom on until the mouse leaves (accent outline). **Ctrl / ⌘ + wheel** (and trackpad pinch) zooms right away. Otherwise a hint appears: "Click the map or hold Ctrl + scroll to zoom" |
| Touch | **One finger scrolls the page.** One-finger drag is off before the touch starts, so Leaflet's `touch-action: pan-x pan-y` leaves scrolling to the browser. **Two fingers move and zoom the map** (Leaflet's pinch also pans). A one-finger swipe shows "Use two fingers… or open it full screen". A mouse / pen (touch-screen laptops) gets normal dragging back on its first move |
| Full screen ⤢ | Browser Fullscreen API on the frame (it works inside modals). It falls back to a fixed layer (iPhone) and locks page scroll. In full screen, one-finger drag and the wheel work freely. Esc / ⤡ leaves |
| My location ⌖ | Geolocation: a blue dot + accuracy circle, then fly there |
| Show all ⤧ | Fit every pin (when there are 2 or more) |
| Find a spot 🔍 | With 6 or more named points (`MapSearchComponent`, top centre): accent-insensitive search over titles and categories, keyboard ↑ ↓ Enter Esc. Picking a result flies to the pin and opens its card |

Also: bigger zoom / layer buttons (34 px), half-step zoom (`zoomSnap: 0.5`), and a hovered pin grows. Popups auto-pan so the card stays clear of the controls and the search box.

## Pin signs

Points are drawn as the app's signs (`mapLinks.SIGNS` / `map_sign()`, same legend as the app's `utils/mapCategories.js`) on **teardrop pins** (`global_components/maps/mapPins.js` + `mapPins.css`, `pin_icon(sign, big)`): the sign's colour, a white outline and shadow, and a white glyph in the head. Glyphs are inline 24×24 SVG paths (evenodd): crag = carabiner, ice = icicles, gym = climbing wall with holds, summit = peaks with a snow line, transport = bus, camp = tent, water = drop, other = dot; parking is a bold **P**, food / shop are Font Awesome 4.7 (`fa-cutlery`, `fa-shopping-bag`). Pins with a card (article or summit) are bigger (34×45 vs 28×37); the tip is the exact spot. The home / region map legend lists the signs on the map (`global.map.signs.*`).

**Summit maps** use the same summit pin (`summit_icon()`): the summit pages (`SummitsMapComponent`, summit home + /summits/map), the massif "Show map" modal (`MountSummitsMapModalComponent`) and the route page massif card (`MountMassifOsmMapComponent`). Their tooltip shows the height.

| Sign | From `type` | From the linked article | From the name (no type) |
|---|---|---|---|
| Crags | `crag`, `sector` | outdoor | sector, climbing, boulder, via ferrata |
| Ice climbing | `crag` named ice / icefall / dry tooling | ice | ice, icefall, dry tooling |
| Climbing gyms | `crag` named gym | indoor | gym, bouldering club |
| Mountain routes / Summits | `summit`, and summits from the summits table (home map) | mountaineering | Mount …, Mt, massif, peak |
| Parking | `parking` (even when linked) | | parking |
| Bus & transport | `bus_stop` (even when linked) | | bus, cable car, station |
| Camps & huts | `camp`, `hut` | | camp, hut, guesthouse, hotel |
| Food & drinks | `food` | | bar, cafe, restaurant |
| Shops | `shop` | | shop, store, market |
| Water | `water` | | water, source, spring |
| Other places | `viewpoint`, `danger`, `approach`, `other` | | anything else |

A point's colour is its sign's colour; a feature's own `color` is used for lines and areas.

**Gotcha:** never put an HTML comment (or anything but `<l-tooltip>` / `<l-popup>`) inside an `<l-marker>` that has a custom `:icon`. vue-leaflet 0.10 checks the slot for `Symbol(Comment)`, but Vue 3.5's comment node is `Symbol(v-cmt)`, so it swaps the icon for an empty divIcon and the pins disappear (the legend still shows). A `v-if`'d tooltip is a comment node too, so `MapFeaturesLayerComponent` also calls `setIcon()` on `@ready`.

## Mobile app

No change is needed. The app prefers `latitude` / `longitude` / `map_features` when they're sent and otherwise falls back to its own derivation (pb centre / public KML / summits). The Google tab still uses `map`.

Tests: `tests/Feature/MapGeometryTest.php`: KML parsing, idempotent import keeping manual features, private map error, admin save + validation + JSON numbers, permission, queued import on save.
