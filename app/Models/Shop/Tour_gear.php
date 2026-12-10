<?php

namespace App\Models\Shop;

use Illuminate\Database\Eloquent\Model;

/**
 * Gear catalogue item for tours (shared: one item can be on many tours).
 * TourGearService — docs/FUNCTIONS_DOCS/shop/tour_gear.md
 */
class Tour_gear extends Model
{
    protected $table = 'tour_gears';

    protected $fillable = ['us_name', 'ka_name', 'us_description', 'ka_description', 'rentable', 'rent_price'];

    protected $casts = [
        'rentable' => 'boolean',
        // per person per day, NULL = free / included (TourGearService::gear_price)
        'rent_price' => 'float',
    ];

    public function tours()
    {
        return $this->belongsToMany(Tour::class, 'tour_gear_relations', 'tour_gear_id', 'tour_id')
            ->withPivot('required', 'sort_order')->withTimestamps();
    }
}
