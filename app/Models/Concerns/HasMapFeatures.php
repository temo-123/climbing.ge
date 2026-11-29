<?php

namespace App\Models\Concerns;

use App\Jobs\ImportGoogleMapJob;
use App\Models\Guide\MapFeature;

/**
 * Main pin (latitude / longitude columns, cast to numbers) + map_features()
 * for Article, Region, Mount, Event. When `map` (the Google embed) changes,
 * its geometry is re-imported in the background — manual features are kept.
 * docs/FUNCTIONS_DOCS/guide/map_geometry.md
 */
trait HasMapFeatures
{
    public static function bootHasMapFeatures(): void
    {
        static::saved(function ($model) {
            if (($model->wasRecentlyCreated || $model->wasChanged('map')) && trim((string) $model->map) !== '') {
                ImportGoogleMapJob::dispatch(static::class, $model->id)->afterCommit();
            }
        });

        static::deleted(function ($model) {
            if (!method_exists($model, 'isForceDeleting') || $model->isForceDeleting()) {
                $model->map_features()->delete();
            }
        });
    }

    public function initializeHasMapFeatures(): void
    {
        $this->mergeCasts(['latitude' => 'float', 'longitude' => 'float']);
    }

    public function map_features()
    {
        return $this->morphMany(MapFeature::class, 'mappable')->orderBy('sort')->orderBy('id');
    }
}
