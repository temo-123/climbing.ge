<?php

namespace App\Models\Guide;

use Illuminate\Database\Eloquent\Model;

// point / line / area on a record's map — docs/FUNCTIONS_DOCS/guide/map_geometry.md
class MapFeature extends Model
{
    protected $table = 'map_features';

    const KINDS = ['point', 'line', 'area'];
    // same list as the mobile app (utils/mapCategories.js), which draws one sign per type
    const TYPES = ['crag', 'sector', 'parking', 'bus_stop', 'approach', 'camp', 'water', 'hut', 'viewpoint', 'danger', 'summit', 'shop', 'food', 'other'];

    protected $fillable = [
        'kind', 'type', 'title', 'ka_title', 'note', 'coords', 'color', 'link_article_id', 'sort', 'source',
    ];

    protected $casts = [
        'coords' => 'array',
        'sort' => 'integer',
        'link_article_id' => 'integer',
    ];

    public function mappable()
    {
        return $this->morphTo();
    }

    public function linkArticle()
    {
        return $this->belongsTo(Article::class, 'link_article_id');
    }
}
