<?php

namespace App\Http\Controllers\Api\User\Admin\Guide;

use App\Http\Controllers\Controller;
use App\Models\Guide\Article;
use App\Models\Guide\MapFeature;
use App\Services\MapGeometryService;
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Admin map editor (MapFeaturesEditorComponent): main pin + features of an
 * article / region / mount / event, and "Import from Google map".
 * docs/FUNCTIONS_DOCS/guide/map_geometry.md
 */
class MapFeatureController extends Controller
{
    // editor model => permission subject (same as the record's own edit form)
    const SUBJECTS = ['article' => 'article', 'region' => 'region', 'mount' => 'mount_massive', 'event' => 'event', 'site' => 'site_data'];

    // fields that make an imported feature "edited by hand"
    const EDITABLE = ['kind', 'type', 'title', 'ka_title', 'note', 'coords', 'color', 'link_article_id'];

    public function show($model, $id)
    {
        [$record, $error] = $this->record($model, $id);
        if ($error) return $error;

        return $this->payload($record);
    }

    public function save(Request $request, $model, $id)
    {
        [$record, $error] = $this->record($model, $id);
        if ($error) return $error;

        $validator = Validator::make($request->all(), [
            'latitude'                   => 'nullable|numeric|between:-90,90|required_with:longitude',
            'longitude'                  => 'nullable|numeric|between:-180,180|required_with:latitude',
            'features'                   => 'present|array|max:500',
            'features.*.id'              => 'nullable|integer',
            'features.*.kind'            => 'required|in:' . implode(',', MapFeature::KINDS),
            'features.*.type'            => 'nullable|in:' . implode(',', MapFeature::TYPES),
            'features.*.title'           => 'nullable|string|max:255',
            'features.*.ka_title'        => 'nullable|string|max:255',
            'features.*.note'            => 'nullable|string|max:5000',
            'features.*.coords'          => 'required|array|min:1|max:2000',
            'features.*.coords.*'        => 'array|size:2',
            'features.*.coords.*.0'      => 'numeric|between:-90,90',
            'features.*.coords.*.1'      => 'numeric|between:-180,180',
            'features.*.color'           => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'features.*.link_article_id' => 'nullable|integer|exists:articles,id',
        ]);
        $validator->after(function ($v) use ($request) {
            foreach ((array) $request->input('features', []) as $i => $f) {
                $min = ['point' => 1, 'line' => 2, 'area' => 3][$f['kind'] ?? 'point'] ?? 1;
                if (count((array) ($f['coords'] ?? [])) < $min) {
                    $v->errors()->add("features.$i.coords", "A {$f['kind']} needs at least $min points.");
                }
            }
        });
        if ($validator->fails()) {
            return response()->json(['validation' => $validator->errors()], 422);
        }

        $warnings = [];
        DB::transaction(function () use ($request, $record, &$warnings) {
            $lat = $request->input('latitude');
            $lng = $request->input('longitude');
            // raw update: no saved event (no re-import), no updated_at bump
            DB::table($record->getTable())->where('id', $record->id)->update([
                'latitude'  => $lat !== null ? round((float) $lat, 7) : null,
                'longitude' => $lng !== null ? round((float) $lng, 7) : null,
            ]);
            if ($lat !== null && !MapGeometryService::in_georgia((float) $lat, (float) $lng)) {
                $warnings[] = 'The main pin is outside Georgia — are latitude and longitude swapped?';
            }

            $existing = $record->map_features()->get()->keyBy('id');
            $keep = [];

            foreach (array_values($request->input('features', [])) as $sort => $f) {
                $row = [
                    'kind'            => $f['kind'],
                    'type'            => $f['type'] ?? null,
                    'title'           => $f['title'] ?? null,
                    'ka_title'        => $f['ka_title'] ?? null,
                    'note'            => $f['note'] ?? null,
                    'coords'          => array_map(fn ($c) => [round((float) $c[0], 7), round((float) $c[1], 7)],
                                            $f['kind'] === 'point' ? [$f['coords'][0]] : $f['coords']),
                    'color'           => isset($f['color']) ? strtoupper($f['color']) : null,
                    'link_article_id' => $f['link_article_id'] ?? null,
                    'sort'            => $sort + 1,
                ];
                foreach ($row['coords'] as [$a, $b]) {
                    if (!MapGeometryService::in_georgia($a, $b)) {
                        $warnings[] = '"' . ($row['title'] ?: $row['kind']) . '" is outside Georgia — swapped lat/lng?';
                        break;
                    }
                }

                $current = isset($f['id']) ? $existing->get((int) $f['id']) : null;
                if ($current) {
                    // an imported feature changed by hand becomes manual, so a re-import keeps it
                    $changed = collect(self::EDITABLE)->contains(fn ($k) => json_encode($current->$k) !== json_encode($row[$k]));
                    if ($changed) $row['source'] = 'manual';
                    $current->update($row);
                    $keep[] = $current->id;
                } else {
                    $keep[] = $record->map_features()->create($row + ['source' => 'manual'])->id;
                }
            }

            $record->map_features()->whereNotIn('id', $keep)->delete();
        });

        return $this->payload($record->fresh()) + ['warnings' => array_values(array_unique($warnings))];
    }

    public function import(Request $request, $model, $id)
    {
        [$record, $error] = $this->record($model, $id);
        if ($error) return $error;

        $result = MapGeometryService::import_record($record, (bool) $request->input('force'));

        return $this->payload($record->fresh()) + [
            'import' => [
                'kind'     => $result['kind'],
                'found'    => count($result['features']),
                'linked'   => count(array_filter($result['features'], fn ($f) => $f['link_article_id'])),
                'replaced' => $result['replaced'],
                'warnings' => $result['warnings'],
                'error'    => $result['error'],
            ],
        ];
    }

    /** [record, null] or [null, error response] */
    private function record($model, $id): array
    {
        $class = MapGeometryService::MODELS[$model] ?? null;
        if (!$class) return [null, response()->json(['message' => 'Unknown model'], 404)];

        $auth = PermissionService::authorize(self::SUBJECTS[$model], 'edit');
        if ($auth) return [null, $auth];

        $record = $class::find((int) $id);
        return $record ? [$record, null] : [null, response()->json(['message' => 'Not found'], 404)];
    }

    private function payload($record): array
    {
        return [
            'latitude'  => $record->latitude,
            'longitude' => $record->longitude,
            'map'       => $record->map,
            'features'  => $record->map_features()->get()->map(fn ($f) => [
                'id'              => $f->id,
                'kind'            => $f->kind,
                'type'            => $f->type,
                'title'           => $f->title,
                'ka_title'        => $f->ka_title,
                'note'            => $f->note,
                'coords'          => $f->coords,
                'color'           => $f->color,
                'link_article_id' => $f->link_article_id,
                'source'          => $f->source,
            ])->values(),
            // "links to article" select
            'articles'  => Article::whereIn('category', array_values(MapGeometryService::SEGMENT_CATEGORIES))
                ->with('global_article_us:id,title')
                ->orderBy('category')->orderBy('id')
                ->get(['id', 'category', 'url_title', 'us_article_id'])
                ->map(fn ($a) => ['id' => $a->id, 'category' => $a->category, 'title' => optional($a->global_article_us)->title ?: $a->url_title])
                ->values(),
            'types'     => MapFeature::TYPES,
        ];
    }
}
