<?php

namespace App\Models\Shop\Rental;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

// A safety check of one gear kind: ok / sent to repair / retired (retired pieces leave the stock)
class RentalGearInspection extends Model
{
    const RESULTS = ['ok', 'repair', 'retired'];

    protected $table = 'rental_gear_inspections';

    protected $fillable = ['rental_gear_id', 'rental_warehouse_id', 'inspected_at', 'result', 'pieces', 'note', 'user_id'];

    protected $casts = ['inspected_at' => 'date:Y-m-d', 'pieces' => 'integer'];

    public function gear()
    {
        return $this->belongsTo(RentalGear::class, 'rental_gear_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
