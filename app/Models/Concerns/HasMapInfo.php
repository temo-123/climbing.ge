<?php

namespace App\Models\Concerns;

use App\Services\MapEmbedService;

/**
 * Adds a read-only `map_info` (MapEmbedService::parse of the `map` column) to
 * the model's JSON, for the mobile app. `map` itself is unchanged, so the web
 * is not affected. Not a column: models using this must keep `$fillable` (or
 * assign fields one by one) so a posted-back `map_info` is never saved.
 */
trait HasMapInfo
{
    public function initializeHasMapInfo(): void
    {
        $this->append('map_info');
    }

    public function getMapInfoAttribute(): ?array
    {
        // selects without the map column → no info (never an error)
        return array_key_exists('map', $this->attributes)
            ? MapEmbedService::parse($this->attributes['map'])
            : null;
    }
}
