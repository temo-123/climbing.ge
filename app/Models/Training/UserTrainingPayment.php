<?php

namespace App\Models\Training;

use Illuminate\Database\Eloquent\Model;

/** One purchase / renewal / trial of a training category group. */
class UserTrainingPayment extends Model
{
    protected $guarded = [];

    protected $table = 'user_training_payments';

    protected $casts = [
        'meta' => 'array',
        'auto_renew' => 'boolean',
        'amount' => 'float',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
        'canceled_at' => 'datetime',
    ];

    public function group()
    {
        return $this->belongsTo(TrainingCategoryGroup::class, 'category_group_id');
    }

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }
}
