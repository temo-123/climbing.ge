<?php

namespace App\Services;

use App\Models\Guide\Article;
use App\Models\Guide\Event;
use App\Models\Guide\MapFeature;
use App\Models\Guide\Mount;
use App\Models\Guide\Region;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Own map geometry for articles, events, mounts and regions:
 * import from the stored Google embed (My Maps KML / pb= pin) into
 * latitude/longitude + map_features, and the JSON shapes the API returns.
 * Coordinates are [lat, lng] everywhere (KML is lng,lat — swapped on import).
 * docs/FUNCTIONS_DOCS/guide/map_geometry.md
 */
class MapGeometryService
{
    const MODELS = [
        'article' => Article::class,
        'region'  => Region::class,
        'mount'   => Mount::class,
        'event'   => Event::class,
        // the general site map (guidebook home)
        'site'    => \App\Models\Site::class,
    ];

    // article URL segment => articles.category (inverse of Article::slugSegments())
    const SEGMENT_CATEGORIES = [
        'outdoor' => 'outdoor', 'ice' => 'ice', 'indoor' => 'indoor', 'mountaineering' => 'mount_route',
        'other' => 'other', 'spot_project' => 'spot_projects',
    ];

    // rough box around Georgia — a point outside usually means swapped lat/lng
    const GEORGIA = ['lat' => [41.0, 43.7], 'lng' => [39.9, 46.8]];

    const KML_NS = 'http://www.opengis.net/kml/2.2';

    /* ───────────────────────── import ───────────────────────── */

    /**
     * Re-import one record's Google map. Replaces only its non-manual features.
     * $force also overwrites latitude/longitude. Never throws: errors come back in 'error'.
     */
    public static function import_record(Model $model, bool $force = false, bool $dry_run = false): array
    {
        $result = [
            'model' => class_basename($model), 'id' => $model->id, 'kind' => null,
            'features' => [], 'latitude' => $model->latitude, 'longitude' => $model->longitude,
            'pin_changed' => false, 'replaced' => 0, 'warnings' => [], 'unresolved' => [], 'error' => null,
        ];

        try {
            $info = MapEmbedService::parse($model->map);
            $result['kind'] = $info['kind'] ?? null;
            $features = [];

            if (($info['kind'] ?? null) === 'my_maps') {
                $features = self::parse_kml(self::fetch_kml($info['mid']), $model instanceof Article,
                    $model instanceof Article ? (int) $model->id : null, $unresolved);
                $result['unresolved'] = $unresolved;
                foreach ($unresolved as $u) {
                    $result['warnings'][] = "\"{$u['title']}\" links {$u['url']}, which matches no article"
                        . ($u['by_name'] ? ' (linked by its name instead)' : '') . ' — fix the link in My Maps';
                }
            } elseif (($info['kind'] ?? null) === 'place' && $info['lat'] !== null) {
                $pb = [round($info['lat'], 7), round($info['lng'], 7)];
                $has_pin = $model->latitude !== null && $model->longitude !== null;
                $same = $has_pin && abs($model->latitude - $pb[0]) < 1e-6 && abs($model->longitude - $pb[1]) < 1e-6;
                if (!$has_pin || $force || $same) {
                    $result['latitude'] = $pb[0];
                    $result['longitude'] = $pb[1];
                } else {
                    // the record already has its own pin — keep the Google one as a feature
                    $features[] = [
                        'kind' => 'point', 'type' => $model instanceof Article ? 'crag' : 'other',
                        'title' => $info['place_name'], 'note' => null, 'coords' => [$pb],
                        'color' => null, 'link_article_id' => null, 'source' => 'google_pb',
                    ];
                }
            } elseif ($info === null || ($info['kind'] ?? null) === 'text') {
                // nothing to import (empty map / place name only) — imported features are removed below
            } else {
                $result['warnings'][] = 'Google pin link without coordinates';
            }

            // main pin when still empty: first crag (or first point) for articles / events,
            // centre of everything for regions / mounts
            if ($result['latitude'] === null || $force && $features && ($info['kind'] ?? null) === 'my_maps') {
                $pin = self::main_pin($features, $model instanceof Article || $model instanceof Event);
                if ($pin) [$result['latitude'], $result['longitude']] = $pin;
            }

            foreach ($features as $f) {
                foreach ($f['coords'] as [$lat, $lng]) {
                    if (!self::in_georgia($lat, $lng)) {
                        $result['warnings'][] = "\"{$f['title']}\" ($lat, $lng) is outside Georgia — swapped lat/lng?";
                        break;
                    }
                }
            }

            $result['features'] = $features;
            $result['pin_changed'] = $result['latitude'] !== $model->latitude || $result['longitude'] !== $model->longitude;

            if (!$dry_run) {
                DB::transaction(function () use ($model, $features, $result, &$replaced) {
                    $replaced = $model->map_features()->where('source', '!=', 'manual')->delete();
                    $sort = (int) $model->map_features()->where('source', 'manual')->max('sort');
                    foreach ($features as $f) {
                        $model->map_features()->create($f + ['sort' => ++$sort]);
                    }
                    if ($result['pin_changed']) {
                        // raw update: no model events (would queue another import) and no
                        // updated_at bump (it versions the article photo URL / last-modified)
                        DB::table($model->getTable())->where('id', $model->id)->update([
                            'latitude' => $result['latitude'], 'longitude' => $result['longitude'],
                        ]);
                        $model->latitude = $result['latitude'];
                        $model->longitude = $result['longitude'];
                    }
                });
                $result['replaced'] = $replaced;
            }
        } catch (\Throwable $e) {
            $result['error'] = $e->getMessage();
        }

        return $result;
    }

    public static function fetch_kml(string $mid): string
    {
        $response = Http::timeout(15)
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; map-import)'])
            ->get('https://www.google.com/maps/d/kml', ['mid' => $mid, 'forcekml' => 1]);

        $body = $response->body();
        if (!$response->successful() || !str_contains(substr($body, 0, 500), '<kml')) {
            throw new \RuntimeException("My Map {$mid} is not public or not found (HTTP {$response->status()})");
        }

        return $body;
    }

    /**
     * KML → feature rows (Point / LineString / Polygon outer ring, nested Folders + MultiGeometry).
     * $unresolved collects climbing.ge links that match no article, to fix in My Maps.
     */
    public static function parse_kml(string $kml, bool $for_article = false, ?int $self_article_id = null, ?array &$unresolved = null): array
    {
        $unresolved = [];
        $doc = new \DOMDocument();
        if (!@$doc->loadXML($kml, LIBXML_NONET | LIBXML_NOCDATA)) {
            throw new \RuntimeException('Invalid KML');
        }
        $xp = new \DOMXPath($doc);
        $xp->registerNamespace('k', self::KML_NS);

        $index = self::article_index();
        $features = [];
        $first_point = true;

        foreach ($xp->query('//k:Placemark') as $pm) {
            $name = trim(preg_replace('/\s+/u', ' ', $xp->evaluate('string(k:name)', $pm)));
            $folder = trim($xp->evaluate('string(ancestor::k:Folder[1]/k:name)', $pm));
            $raw_description = $xp->evaluate('string(k:description)', $pm);
            $style = $xp->evaluate('string(k:styleUrl)', $pm);

            $url = self::first_climbing_url($raw_description);
            $link = self::resolve_url($url, $index);
            $broken = $url && !$link && self::url_category($url);
            // no (working) link: the pin's name against article titles / slugs
            if (!$link) $link = self::resolve_name($name, $index);
            if ($broken) $unresolved[] = ['title' => $name, 'url' => $url, 'by_name' => $link !== null];
            if ($link === $self_article_id) $link = null;
            $link_category = $link ? ($index->firstWhere('id', $link)['category'] ?? null) : null;

            $note = self::clean_note($raw_description, $url);
            $color = preg_match('/([0-9A-Fa-f]{6})(?![0-9A-Fa-f])/', ltrim($style, '#'), $c) ? '#' . strtoupper($c[1]) : null;

            $geoms = [];
            foreach ($xp->query('.//k:Point/k:coordinates', $pm) as $n) $geoms[] = ['point', $n->textContent];
            foreach ($xp->query('.//k:LineString/k:coordinates', $pm) as $n) $geoms[] = ['line', $n->textContent];
            foreach ($xp->query('.//k:Polygon/k:outerBoundaryIs//k:coordinates', $pm) as $n) $geoms[] = ['area', $n->textContent];

            foreach ($geoms as [$kind, $text]) {
                $coords = self::parse_coords($text);
                if ($kind === 'area' && count($coords) > 1 && $coords[0] === end($coords)) array_pop($coords);
                $min = ['point' => 1, 'line' => 2, 'area' => 3][$kind];
                if (count($coords) < $min) continue;
                if ($kind === 'point') $coords = [$coords[0]];

                // the pin's own name first ("Betlemi hut" in a "Camping" folder is a hut), then its folder
                $type = self::guess_type($name, $kind) ?? ($folder !== '' ? self::guess_type($folder, $kind) : null);
                // a pin that links a climbing.ge page is that crag / gym / route, unless it's clearly transport
                if ($link && $kind === 'point' && !in_array($type, ['parking', 'bus_stop', 'sector'], true)) {
                    $type = $link_category === 'mount_route' ? 'summit' : 'crag';
                }
                if (!$type) {
                    $type = $kind === 'point' && ($link || ($for_article && $first_point)) ? 'crag' : ($kind === 'line' ? 'approach' : 'other');
                }
                if ($kind === 'point') $first_point = false;

                $features[] = [
                    'kind' => $kind, 'type' => $type,
                    'title' => $name !== '' ? mb_substr($name, 0, 255) : null,
                    'note' => $note, 'coords' => $coords, 'color' => $color,
                    'link_article_id' => $link, 'source' => 'google_kml',
                ];
            }
        }

        return $features;
    }

    /** "lng,lat[,alt] lng,lat …" → [[lat, lng], …] (invalid pairs dropped) */
    public static function parse_coords(string $text): array
    {
        $out = [];
        foreach (preg_split('/\s+/', trim($text)) as $tuple) {
            $p = explode(',', $tuple);
            if (count($p) < 2 || !is_numeric($p[0]) || !is_numeric($p[1])) continue;
            [$lng, $lat] = [(float) $p[0], (float) $p[1]];
            if (abs($lat) > 90 || abs($lng) > 180) continue;
            $out[] = [round($lat, 7), round($lng, 7)];
        }
        return $out;
    }

    /**
     * Feature type from a pin (or folder) name, en / ka / ru. The order matters:
     * "Parking under the crag" is parking, "Sector Fuel station" a sector, "Rock climbing at Caukhi camp" is a crag,
     * "Caukhi camp 1" is a camp. Words in /…/ are whole words.
     * Same signs as the app's legend (utils/mapCategories.js).
     */
    public static function guess_type(string $name, string $kind): ?string
    {
        $n = mb_strtolower($name);
        $rules = [
            'parking'   => ['parking', 'პარკინგ', 'ავტოსადგომ', 'стоянк', 'парковк'],
            'sector'    => ['sector', 'სექტორ', 'сектор'],
            'bus_stop'  => ['/bus/', 'marshrutka', 'cable car', 'cableway', 'ropeway', 'bus station', 'railway', 'train station', 'ავტობუს', 'გაჩერებ', 'მარშრუტკ', 'ბაგირ', 'სადგურ', 'остановк', 'канатн'],
            'crag'      => ['climbing', 'boulder', 'via ferrata', 'crag', '/ice/', 'icefall', 'dry tool', '/gym/', 'ცოცვ', 'ბოულდერ', 'ყინულ', 'დარბაზ', 'скалолаз', 'боулдер', 'ледопад'],
            'summit'    => ['/mount/', '/mt\.?/', 'peak', 'summit', 'massif', 'masiv', 'mountains', 'მწვერვალ', '/მთა/', 'მასივ', 'пик', 'вершин', '/гора/'],
            'hut'       => ['hut', 'shelter', 'refuge', 'ქოხ', 'თავშესაფ', 'хижин'],
            'camp'      => ['camp', 'guesthouse', 'guest house', 'hotel', 'hostel', '/haus/', 'კემპ', 'ბანაკ', 'სასტუმრ', 'лагер', 'гостиниц'],
            'food'      => ['/bar/', 'cafe', 'café', 'restaurant', 'კაფე', 'რესტორ', 'кафе', 'ресторан'],
            'shop'      => ['/shop/', 'store', 'market', 'მაღაზი', 'магазин'],
            'water'     => ['water', 'spring', 'source', 'წყარო', 'წყალ', 'родник'],
            'viewpoint' => ['viewpoint', 'view point', 'ხედ'],
            'danger'    => ['danger', 'საშიშ', 'опасн'],
            'approach'  => ['approach', 'trail', 'path', 'ბილიკ', 'тропа'],
        ];
        // a line is a path ("From camp 1 to camp 2" is not a camp); an area can't be a stop
        $allowed = [
            'line'  => ['approach', 'danger'],
            'area'  => ['parking', 'camp', 'water', 'danger', 'sector', 'crag'],
            'point' => array_keys($rules),
        ][$kind] ?? array_keys($rules);
        foreach ($rules as $type => $words) {
            if (!in_array($type, $allowed, true)) continue;
            foreach ($words as $w) {
                $hit = $w[0] === '/'
                    ? preg_match('/(?<![\p{L}\p{N}])' . trim($w, '/') . '(?![\p{L}\p{N}])/u', $n)
                    : str_contains($n, $w);
                if ($hit) return $type;
            }
        }
        return null;
    }

    private static function first_climbing_url(string $description): ?string
    {
        $text = html_entity_decode($description, ENT_QUOTES | ENT_HTML5);
        return preg_match('~https?://(?:www\.)?climbing\.ge/[^\s"\'<>]+~i', $text, $m) ? $m[0] : null;
    }

    private static function clean_note(string $description, ?string $url): ?string
    {
        $text = preg_replace('~<br\s*/?>~i', "\n", $description);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5);
        if ($url) $text = str_replace($url, '', $text);
        $text = trim(preg_replace("/[ \t]+/", ' ', preg_replace("/\n{3,}/", "\n\n", $text)));
        return $text !== '' ? $text : null;
    }

    /* ─────────────── pin → article (same order as the app's utils/articleCards.js) ─────────────── */

    /** lower-case letters and digits only (Latin, Georgian, Cyrillic): "Climbing_In_Katskhi_(Chiatura)" → "climbinginkatskhichiatura" */
    public static function norm(?string $s): string
    {
        return preg_replace('/[^\p{Latin}\p{Georgian}\p{Cyrillic}\p{N}]+/u', '', mb_strtolower((string) $s));
    }

    /** every article a pin can link to: id, category, url_title, published + normalized slug / titles */
    public static function article_index(): Collection
    {
        return Article::whereIn('category', array_values(self::SEGMENT_CATEGORIES))
            ->with(['global_article_us:id,title', 'global_article_ka:id,title'])
            ->get(['id', 'category', 'url_title', 'published', 'us_article_id', 'ka_article_id'])
            ->map(fn ($a) => [
                'id'        => (int) $a->id,
                'category'  => $a->category,
                'url_title' => (string) $a->url_title,
                'published' => (int) $a->published !== 0,
                'slug'      => self::norm($a->url_title),
                'titles'    => array_values(array_filter([
                    self::norm(optional($a->global_article_us)->title),
                    self::norm(optional($a->global_article_ka)->title),
                ])),
            ]);
    }

    /** articles.category of a climbing.ge article URL, or null */
    private static function url_category(string $url): ?string
    {
        [$segment] = self::url_parts($url);
        return self::SEGMENT_CATEGORIES[$segment] ?? null;
    }

    /** [segment, slug] of a climbing.ge URL (/ka prefix dropped, slug URL-decoded) */
    private static function url_parts(string $url): array
    {
        $path = rawurldecode(parse_url($url, PHP_URL_PATH) ?? '');
        $segments = array_values(array_filter(explode('/', $path), 'strlen'));
        if (($segments[0] ?? null) === 'ka') array_shift($segments);
        return [$segments[0] ?? null, $segments[1] ?? null];
    }

    /**
     * climbing.ge article URL → article id. Many pins link old slugs, so in order:
     * 1. exact url_title (case-insensitive), 2. url_redirects (renamed slugs),
     * 3. the same slug without punctuation, 4. one slug containing the other, when exactly
     * one published article of that category fits.
     */
    public static function resolve_url(?string $url, ?Collection $index = null): ?int
    {
        if (!$url) return null;
        [$segment, $slug] = self::url_parts($url);
        $category = self::SEGMENT_CATEGORIES[$segment] ?? null;
        if (!$category || $slug === null || $slug === '') return null;

        $cands = ($index ?? self::article_index())->where('category', $category);
        $lower = mb_strtolower($slug);

        if ($a = $cands->first(fn ($a) => mb_strtolower($a['url_title']) === $lower)) return $a['id'];

        if ($new = UrlRedirectService::find($segment, $slug)) {
            if ($a = $cands->first(fn ($a) => mb_strtolower($a['url_title']) === mb_strtolower($new))) return $a['id'];
        }

        $n = self::norm($slug);
        if (mb_strlen($n) < 4) return null;
        $live = $cands->where('published', true);

        if ($a = $live->firstWhere('slug', $n)) return $a['id'];

        $fit = $live->filter(function ($a) use ($n) {
            if (mb_strlen($a['slug']) < 4) return false;
            return str_contains($a['slug'], $n) || str_contains($n, $a['slug']);
        });
        return $fit->count() === 1 ? $fit->first()['id'] : null;
    }

    /**
     * A pin without a (working) link, by its name: the one published outdoor / ice / indoor /
     * mountaineering article whose title or slug is that name, else the only one where one starts
     * with the other ("Climbing in Kutaisi" → "Climbing In Kutaisi(Choma)").
     */
    public static function resolve_name(?string $name, ?Collection $index = null): ?int
    {
        $n = self::norm($name);
        if (mb_strlen($n) < 6) return null;

        $live = ($index ?? self::article_index())
            ->where('published', true)
            ->whereIn('category', ['outdoor', 'ice', 'indoor', 'mount_route']);

        $exact = $live->filter(fn ($a) => $a['slug'] === $n || in_array($n, $a['titles'], true));
        if ($exact->count() === 1) return $exact->first()['id'];
        if ($exact->count() > 1) return null;

        $prefix = $live->filter(function ($a) use ($n) {
            foreach (array_merge([$a['slug']], $a['titles']) as $s) {
                if (mb_strlen($s) >= 6 && (str_starts_with($s, $n) || str_starts_with($n, $s))) return true;
            }
            return false;
        });
        return $prefix->count() === 1 ? $prefix->first()['id'] : null;
    }

    /** climbing.ge article URL → article id, or null (kept for callers outside the import) */
    public static function match_article(?string $url): ?int
    {
        return self::resolve_url($url);
    }

    /** [lat, lng] for the record: first crag / point, or the bbox centre of everything */
    public static function main_pin(array $features, bool $first_point): ?array
    {
        if (!$features) return null;
        if ($first_point) {
            $points = array_values(array_filter($features, fn ($f) => $f['kind'] === 'point'));
            $crag = collect($points)->firstWhere('type', 'crag') ?? collect($points)->firstWhere('type', 'sector') ?? ($points[0] ?? null);
            if ($crag) return $crag['coords'][0];
        }
        $all = collect($features)->flatMap(fn ($f) => $f['coords']);
        return [
            round(($all->min(0) + $all->max(0)) / 2, 7),
            round(($all->min(1) + $all->max(1)) / 2, 7),
        ];
    }

    public static function in_georgia(float $lat, float $lng): bool
    {
        return $lat >= self::GEORGIA['lat'][0] && $lat <= self::GEORGIA['lat'][1]
            && $lng >= self::GEORGIA['lng'][0] && $lng <= self::GEORGIA['lng'][1];
    }

    /* ───────────────────────── JSON ───────────────────────── */

    /**
     * Public image URL exactly as the app builds it (imgUri): {APP_URL}/public/images/<dir>/<file>
     * with { } encoded, + ?v=<urlencoded updated_at>. null without an image.
     */
    public static function image_url(string $dir, ?string $image, $updated_at): ?string
    {
        if (!$image) return null;
        $file = str_replace(['{', '}'], ['%7B', '%7D'], $image);
        $url = rtrim(config('app.url'), '/') . '/public/images/' . $dir . '/' . $file;
        $v = self::json_date($updated_at);
        return $v ? $url . '?v=' . rawurlencode($v) : $url;
    }

    public static function json_date($date): ?string
    {
        return $date ? \Illuminate\Support\Carbon::parse($date)->toJSON() : null;
    }

    /** An article's card for map popups / category maps (title in $lang, English fallback). */
    public static function article_card(Article $a, string $lang): array
    {
        $ka = $lang === 'ka';
        $locale = $ka ? $a->global_article_ka : $a->global_article_us;
        $title = optional($locale)->title ?: optional($a->global_article_us)->title;

        return [
            'id'         => (int) $a->id,
            'category'   => $a->category,
            'url_title'  => $a->url_title,
            'title'      => $title,
            'image'      => $a->image,
            'image_url'  => self::image_url($a->category . '_img', $a->image, $a->updated_at),
            'updated_at' => self::json_date($a->updated_at),
        ];
    }

    public static function feature_json(MapFeature $f, string $lang): array
    {
        $a = $f->relationLoaded('linkArticle') ? $f->linkArticle : null;
        $card = $a && (int) $a->published === 1 ? self::article_card($a, $lang) : null;
        if ($card) unset($card['id']);

        return [
            'id'     => (int) $f->id,
            'kind'   => $f->kind,
            'type'   => $f->type,
            'title'  => ($lang === 'ka' ? $f->ka_title : null) ?: $f->title,
            'note'   => $f->note ?? '',
            'coords' => array_map(fn ($c) => [(float) $c[0], (float) $c[1]], $f->coords ?? []),
            'color'  => $f->color,
            'link'   => $card,
        ];
    }

    /** eager-load what feature_json needs on a features query / relation */
    public static function with_links(): array
    {
        return ['linkArticle' => fn ($q) => $q->select('id', 'category', 'url_title', 'image', 'published', 'updated_at', 'us_article_id', 'ka_article_id'),
                'linkArticle.global_article_us:id,title', 'linkArticle.global_article_ka:id,title'];
    }

    /** Localized feature list for one or more models (one query + links). */
    public static function features_for(Collection|Model $models, string $lang): Collection
    {
        $models = $models instanceof Model ? collect([$models]) : $models;
        if ($models->isEmpty()) return collect();

        $class = get_class($models->first());
        $rows = MapFeature::where('mappable_type', $class)
            ->whereIn('mappable_id', $models->pluck('id'))
            ->with(self::with_links())
            ->orderBy('sort')->orderBy('id')
            ->get();

        return $rows->groupBy('mappable_id')->map(fn ($g) => $g->map(fn ($f) => self::feature_json($f, $lang))->values());
    }

    /** Put `map_features` (localized arrays) on models so they serialize with them. */
    public static function attach(Collection|Model|null $models, string $lang): void
    {
        if (!$models) return;
        $list = $models instanceof Model ? collect([$models]) : $models->filter();
        if ($list->isEmpty()) return;
        $by_id = self::features_for($list, $lang);
        foreach ($list as $m) {
            $m->setRelation('map_features', $by_id[$m->id] ?? collect());
        }
    }
}
