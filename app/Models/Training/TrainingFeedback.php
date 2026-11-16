<?php

namespace App\Models\Training;

use Illuminate\Database\Eloquent\Model;

/** Post-session feedback from the training app — docs/FUNCTIONS_DOCS/training/adaptive_planner.md */
class TrainingFeedback extends Model
{
    protected $guarded = [];

    protected $table = 'training_feedback';

    protected $casts = [
        'params' => 'array',
        'pain_areas' => 'array',
        'is_custom' => 'boolean',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];
}
