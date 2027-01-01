<?php

namespace App\Models\Guide;

use Illuminate\Database\Eloquent\Model;

class Route extends Model
{
    // rich text printed with v-html — docs/FUNCTIONS_DOCS/global/rich_text_sanitizer.md
    use \App\Models\Concerns\SanitizesHtml;
    const HTML_FIELDS = ['text_us', 'text_ka', 'author', 'creation_data', 'first_ascent', 'anchor_type', 'bolts_type'];

    public $table = 'routes';

    protected $fillable = [
        "sector_id",
        "category",

        "grade",
        "or_grade",

        "name",
        "text_us",
        "text_ka",

        "height",
        "bolts",
        "bolts_type",
        "anchor_type",

        "author",
        "creation_data",

        "first_ascent",
        "first_ascent_date",
    ];


    public function review()
    {
        return $this->hasMany(Sport_route_review::class);
    }

    public function ascents()
    {
        return $this->hasMany(RouteAscent::class, 'route_id');
    }

    public function sector()
    {
        return $this->belongsTo(Sector::class);
    }
}
