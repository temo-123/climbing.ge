<?php

namespace App\Http\Controllers\Api\Guide;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Guide\Region;
use App\Models\Guide\Article_region;

class RegionController extends Controller
{
    public function get_all_outdoor_regions()
    {
        return Region::get();
    }

    public function get_local_regions(Request $request)
    {
        return $this->local_regions(Region::query(), $request->lang);
    }

    public function get_local_region(Request $request)
    {
        return $this->local_regions(Region::where('id', (int) strip_tags($request->region_id)), $request->lang);
    }

    // map: the region's Google embed (list "Show map" button); latitude / longitude /
    // map_features: own geometry (docs/FUNCTIONS_DOCS/guide/map_geometry.md)
    private function local_regions($query, $lang)
    {
        $ka = $lang == 'ka';
        $regions = $query->select('id', 'us_name', 'ka_name', 'us_text', 'ka_text', 'map', 'latitude', 'longitude')->get();
        $features = \App\Services\MapGeometryService::features_for($regions, $ka ? 'ka' : 'en');

        return $regions->map(fn ($region) => [
            'id'           => $region->id,
            'name'         => $ka ? $region->ka_name : $region->us_name,
            'text'         => $ka ? $region->ka_text : $region->us_text,
            'map'          => $region->map,
            'latitude'     => $region->latitude,
            'longitude'    => $region->longitude,
            'map_features' => $features[$region->id] ?? [],
        ])->values()->all();
    }
}
