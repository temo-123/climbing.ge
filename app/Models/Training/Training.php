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
        'suits' => 'array',
    ];

    // Warm-up / cool-down — docs/FUNCTIONS_DOCS/training/warmup_cooldown.md
    // role: what the training is used as; 'both' = warm-up and cool-down.
    const ROLES = ['workout', 'warmup', 'cooldown', 'both'];
    // suits: categories a warm-up / cool-down fits (the training types + yoga + climbing). Empty = general.
    const SUITS = ['fingerboard', 'campus', 'strength', 'endurance', 'flexibility', 'yoga', 'climbing'];
    // plan_session_trainings.block, in the order a day runs
    const BLOCKS = ['warmup', 'main', 'cooldown'];

    /** Fits as a warm-up ('warmup') or cool-down ('cooldown') by its role. */
    public static function role_fits(?string $role, string $block): bool
    {
        return $role === 'both' || $role === $block;
    }

    /** Only a warm-up / cool-down, not a workout: the planner never picks it as a session. */
    public static function is_extra_role(?string $role): bool
    {
        return in_array($role, ['warmup', 'cooldown', 'both'], true);
    }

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
