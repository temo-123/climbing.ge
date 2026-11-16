<?php

namespace App\Models\Training;

use Illuminate\Database\Eloquent\Model;

/** The user's personal load level on one training (planner state). */
class UserTrainingProgression extends Model
{
    protected $guarded = [];

    protected $table = 'user_training_progressions';

    protected $casts = [
        'params' => 'array',
        'step_scale' => 'float',
        'level' => 'integer',
        'consecutive_ok' => 'integer',
    ];
}
