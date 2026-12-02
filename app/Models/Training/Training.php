<?php

namespace App\Models\Training;

use Illuminate\Database\Eloquent\Model;

class Training extends Model
{
    protected $guarded = [];

    protected $table = 'trainings';

    protected $casts = [
        'stress_areas' => 'array',
        'progression' => 'array',
        'min_experience_years' => 'float',
    ];

    // Mirror: lowest-tier linked category (NULL = free), kept for older app builds — docs/FUNCTIONS_DOCS/training/paid_categories.md
    public function categoryGroup()
    {
        return $this->belongsTo(TrainingCategoryGroup::class, 'category_group_id');
    }

    // Every paid category it belongs to (any one opens it; none = free).
    // category_group_id above is only the mirror for older app builds.
    public function categoryGroups()
    {
        return $this->belongsToMany(TrainingCategoryGroup::class, 'training_category_group_training', 'training_id', 'category_group_id')->withTimestamps();
    }

    /** @return int[] linked category ids (eager-load categoryGroups for lists) */
    public function getCategoryGroupIdsAttribute(): array
    {
        return $this->categoryGroups->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    }

    public function steps()
    {
        return $this->hasMany(TrainingStep::class, 'training_id')->orderBy('step_order');
    }

    public function translations()
    {
        return $this->hasMany(TrainingTranslation::class, 'training_id');
    }

    public function product()
    {
        return $this->belongsTo(\App\Models\Shop\Product::class, 'product_id');
    }

    public function products()
    {
        return $this->belongsToMany(\App\Models\Shop\Product::class, 'training_products', 'training_id', 'product_id');
    }
}
