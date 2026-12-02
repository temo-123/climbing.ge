<?php

namespace App\Models\Training;

use Illuminate\Database\Eloquent\Model;

class TrainingPlan extends Model
{
    protected $guarded = [];

    protected $table = 'training_plans';

    public function sessions()
    {
        return $this->hasMany(PlanSession::class, 'plan_id')->orderBy('day_index');
    }

    // Every paid category the plan belongs to (any one opens it; none = free).
    // docs/FUNCTIONS_DOCS/training/paid_categories.md#several-categories
    public function categoryGroups()
    {
        return $this->belongsToMany(TrainingCategoryGroup::class, 'training_category_group_training_plan', 'training_plan_id', 'category_group_id')->withTimestamps();
    }

    /** @return int[] */
    public function getCategoryGroupIdsAttribute(): array
    {
        return $this->categoryGroups->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    }

    public function translations()
    {
        return $this->hasMany(PlanTranslation::class, 'plan_id');
    }
}
