# Map info (`map_info`) for the mobile app

> Our own stored geometry (`latitude` / `longitude` + `map_features`) is in [map_geometry.md](map_geometry.md). `map_info` stays as the parsed embed, a fallback for records without it.

The `map` column on articles, mounts and events holds a pasted Google embed `<iframe>` (sometimes only a place name on events). The web renders that HTML directly. The Expo mobile app can't use the raw HTML well, so every Article / Mount / Event JSON also carries a read-only **`map_info`**, parsed by `App\Services\MapEmbedService::parse()` (added through the `App\Models\Concerns\HasMapInfo` trait). `map` itself is unchanged, so the web is not affected.

| `kind` | Source | Fields set |
|---|---|---|
| `place` | Google Maps embed `…/maps/embed?pb=…` | `map_type` (`roadmap` from `!5e0`, `satellite` from `!5e1`), `lat`, `lng`, `zoom` (approximate, from the view distance `!1d` and width `!1i`), `place_name` (when the embed is a named place), `embed_url`, `open_url` (`google.com/maps/search/?api=1&query=lat,lng`) |
| `my_maps` | Google My Maps `…/maps/d/[u/0/]embed?mid=…` (custom layers / markers, no coordinates in the link) | `mid`, `embed_url`, `open_url` (`…/maps/d/viewer?mid=…`) |
| `text` | A place name instead of an embed (some events) | `text`, `open_url` (Google Maps search) |

Every object has all keys: `provider` (`google`), `kind`, `map_type`, `lat`, `lng`, `zoom`, `place_name`, `mid`, `embed_url`, `open_url`, `text` (unused ones are `null`). `map_info` is `null` when the map is empty, junk (e.g. `"1"`), or the query didn't select the `map` column.

Suggested app use: `place` → a native map at `lat`/`lng`/`zoom` with `map_type` (satellite vs standard), or a WebView of `embed_url`. `my_maps` → a WebView of `embed_url` (the layers only exist there). `text` → an "Open in Maps" button to `open_url`.

Rules: `map_info` is not a column. The models keep `$fillable` (Article, Mount), or assign fields one by one (Event admin), so a `map_info` posted back by an admin form is never saved. Don't add `HasMapInfo` to a model with `$guarded = []`.

Data in November 2026: articles 13 `place` (1 satellite) / 19 `my_maps`; mounts 2 / 7; events 2 / 2 / 4 `text`.
