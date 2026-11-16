<?php

namespace App\Models\Training;

use Illuminate\Database\Eloquent\Model;

/** Snapshot of the app's on-device profile, upserted with every feedback. */
class UserTrainingProfile extends Model
{
    protected $guarded = [];

    protected $table = 'user_training_profiles';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $casts = [
        'equipment' => 'array',
        'products' => 'array',
        'experience_years' => 'float',
        'weight_kg' => 'float',
    ];
}
