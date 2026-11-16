<?php

namespace App\Models\Training;

use Illuminate\Database\Eloquent\Model;

/** One planner output; exactly one 'active' row per user. */
class TrainingRecommendation extends Model
{
    protected $guarded = [];

    protected $table = 'training_recommendations';

    protected $casts = [
        'adjustments' => 'array',
        'adjusted_params' => 'array',
        'warnings' => 'array',
        'inputs' => 'array',
        'step_scale' => 'float',
        'recommended_date' => 'date:Y-m-d',
        'started_at' => 'datetime',
    ];
}
