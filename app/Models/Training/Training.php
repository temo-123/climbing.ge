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

    // Paid category (NULL = free) — docs/FUNCTIONS_DOCS/training/paid_categories.md
    public function categoryGroup()
    {
        return $this->belongsTo(TrainingCategoryGroup::class, 'category_group_id');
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
