<?php

namespace App\Models\Training;

use Illuminate\Database\Eloquent\Model;

/** A sellable bundle of paid trainings (Pro, Elite…) — docs/FUNCTIONS_DOCS/training/paid_categories.md */
class TrainingCategoryGroup extends Model
{
    protected $guarded = [];

    protected $table = 'training_category_groups';

    public const PERIODS = ['month', 'quarter', 'year', 'lifetime'];

    protected $casts = [
        'us_features' => 'array',
        'ka_features' => 'array',
        'store_product_ids' => 'array',
        'includes_lower_tiers' => 'boolean',
        'is_published' => 'boolean',
        'tier' => 'integer',
        'trial_days' => 'integer',
        'price_month' => 'float',
        'price_quarter' => 'float',
        'price_year' => 'float',
        'price_lifetime' => 'float',
    ];

    public function trainings()
    {
        return $this->hasMany(Training::class, 'category_group_id');
    }

    public function price(string $period): ?float
    {
        return in_array($period, self::PERIODS, true) ? $this->{'price_' . $period} : null;
    }
}
