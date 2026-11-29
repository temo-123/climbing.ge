<?php

namespace App\Http\Controllers\Api\Guide;

use App\Http\Controllers\Controller;
use App\Models\Guide\Article;
use App\Models\Guide\Event;
use App\Models\Guide\Region;
use App\Services\MapGeometryService;

/**
 * Public map data from our own geometry (docs/FUNCTIONS_DOCS/guide/map_geometry.md):
 *  GET /api/map/category/{outdoor|ice|indoor|mount_route|events}/{lang}  — one pin per published record
 *  GET /api/map/regions/{lang}  — every region's map + all outdoor / ice / indoor pins (home page map)
 */
class MapController extends Controller
{
    const CACHE = ['Cache-Control' => 'public, max-age=3600'];

    public function category($category, $lang)
    {
        if (!in_array($category, ['outdoor', 'ice', 'indoor', 'mount_route', 'events'], true)) {
            return response()->json(['message' => 'Unknown map category'], 404);
        }
        $lang = $lang === 'ka' ? 'ka' : 'en';

        $data = $category === 'events'
            ? $this->event_pins($lang)
            : $this->article_pins([$category], $lang);

        return response()->json($data, 200, self::CACHE);
    }

    public function regions($lang)
    {
        $lang = $lang === 'ka' ? 'ka' : 'en';
        $ka = $lang === 'ka';

        $regions = Region::orderBy('id')->get(['id', 'us_name', 'ka_name', 'map', 'latitude', 'longitude']);
        $features = MapGeometryService::features_for($regions, $lang);

        $out = $regions
            ->filter(fn ($r) => trim((string) $r->map) !== '' || isset($features[$r->id]))
            ->map(fn ($r) => [
                'id'           => (int) $r->id,
                'name'         => ($ka ? $r->ka_name : $r->us_name) ?: $r->us_name,
                'map'          => $r->map,
                'latitude'     => $r->latitude,
                'longitude'    => $r->longitude,
                'map_features' => $features[$r->id] ?? [],
            ])->values();

        return response()->json([
            'regions'  => $out,
            'articles' => $this->article_pins(['outdoor', 'ice', 'indoor'], $lang),
        ], 200, self::CACHE);
    }

    /**
     * Guidebook home "Climbing map of Georgia": the site's general Google map (sites.map —
     * the same as $globalSiteData.data.map) with its imported geometry, every published
     * outdoor / ice / indoor spot (article cards) and every published summit (summit cards).
     * Mountaineering routes are left out: they have no pin of their own (only their massif's),
     * the summits stand for them.
     */
    public function site($lang)
    {
        $lang = $lang === 'ka' ? 'ka' : 'en';
        $site = \App\Models\Site::first(['id', 'map', 'latitude', 'longitude']);

        return response()->json([
            'map'          => optional($site)->map,
            'latitude'     => optional($site)->latitude,
            'longitude'    => optional($site)->longitude,
            // summits come only from the summits table (below): the Google map's own summit pins
            // and pins linked to mountaineering routes are left out
            'map_features' => $site ? collect(MapGeometryService::features_for($site, $lang)[$site->id] ?? [])
                ->reject(fn ($f) => $f['type'] === 'summit' || ($f['link']['category'] ?? null) === 'mount_route')
                ->values() : [],
            'articles'     => $this->article_pins(['outdoor', 'ice', 'indoor'], $lang),
            'summits'      => $this->summit_pins($lang),
        ], 200, self::CACHE);
    }

    /** { latitude, longitude, map_features } of one public record */
    public function record($model, $id, $lang)
    {
        $class = MapGeometryService::MODELS[$model];
        $query = $class::whereKey((int) $id);
        if ($model === 'article') $query->whereIn('published', [1, 2]);
        if ($model === 'event') $query->where('published', 1);
        if ($model === 'mount') $query->viewable();
        $record = $query->first(['id', 'latitude', 'longitude']);
        if (!$record) return response()->json(['message' => 'Not found'], 404);

        return response()->json([
            'latitude'     => $record->latitude,
            'longitude'    => $record->longitude,
            'map_features' => MapGeometryService::features_for($record, $lang === 'ka' ? 'ka' : 'en')[$record->id] ?? [],
        ], 200, self::CACHE);
    }

    /** published articles of these categories with a pin (mount routes fall back to their massif's) */
    private function article_pins(array $categories, string $lang): array
    {
        $articles = Article::whereIn('category', $categories)
            ->where('published', 1)
            ->with([
                'global_article_us:id,title', 'global_article_ka:id,title',
                'outdoor_region:regions.id',
                'mount_masiv:mounts.id,mounts.latitude,mounts.longitude',
            ])
            ->orderBy('id')
            ->get(['id', 'category', 'url_title', 'image', 'latitude', 'longitude', 'updated_at', 'us_article_id', 'ka_article_id']);

        return $articles->map(function ($a) use ($lang) {
            $lat = $a->latitude;
            $lng = $a->longitude;
            if ($lat === null && $a->category === 'mount_route' && ($m = $a->mount_masiv->first())) {
                $lat = $m->latitude;
                $lng = $m->longitude;
            }
            if ($lat === null || $lng === null) return null;

            return MapGeometryService::article_card($a, $lang) + [
                'latitude'  => (float) $lat,
                'longitude' => (float) $lng,
                'region_id' => optional($a->outdoor_region->first())->id,
            ];
        })->filter()->unique('id')->values()->all();
    }

    /** published summits with valid coordinates (summit card shape + massif name) */
    private function summit_pins(string $lang): array
    {
        $ka = $lang === 'ka';
        $masivs = \App\Models\Guide\Mount::pluck('name', 'id');

        return \App\Models\Summit\Summit::where('published', 1)
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->whereBetween('latitude', [-90, 90])->whereBetween('longitude', [-180, 180])
            ->orderByDesc('height')
            ->get(['id', 'title', 'ka_title', 'url_title', 'height', 'latitude', 'longitude', 'image', 'mount_id'])
            ->map(fn ($s) => [
                'id'        => (int) $s->id,
                'title'     => $s->title,
                'ka_title'  => $ka ? ($s->ka_title ?: null) : null,
                'url_title' => $s->url_title,
                'height'    => $s->height !== null ? (int) $s->height : null,
                'latitude'  => (float) $s->latitude,
                'longitude' => (float) $s->longitude,
                'image'     => $s->image,
                'mount'     => $masivs[$s->mount_id] ?? null,
            ])->values()->all();
    }

    /** upcoming published events with a pin */
    private function event_pins(string $lang): array
    {
        $now = now();

        return Event::where('published', 1)
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->where(fn ($q) => $q->where('end_data', '>=', $now)
                ->orWhere(fn ($q) => $q->whereNull('end_data')->where('start_data', '>=', $now)))
            ->with(['us_event:id,title', 'ka_event:id,title'])
            ->orderBy('start_data')
            ->get(['id', 'category', 'url_title', 'image', 'latitude', 'longitude', 'start_data', 'end_data', 'updated_at', 'us_event_id', 'ka_event_id'])
            ->map(fn ($e) => [
                'id'         => (int) $e->id,
                'category'   => 'events',
                'url_title'  => $e->url_title,
                'title'      => optional($lang === 'ka' ? $e->ka_event : $e->us_event)->title ?: optional($e->us_event)->title,
                'image'      => $e->image,
                'image_url'  => MapGeometryService::image_url('event_img', $e->image, $e->updated_at),
                'updated_at' => MapGeometryService::json_date($e->updated_at),
                'latitude'   => $e->latitude,
                'longitude'  => $e->longitude,
                'region_id'  => null,
                'start_data' => $e->start_data,
                'end_data'   => $e->end_data,
            ])->values()->all();
    }
}
