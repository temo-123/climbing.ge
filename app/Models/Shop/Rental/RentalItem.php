<?php

namespace App\Models\Shop\Rental;

use Illuminate\Database\Eloquent\Model;

class RentalItem extends Model
{
    protected $table = 'rental_items';

    protected $fillable = ['rental_id', 'rental_gear_id', 'gear_name', 'quantity', 'returned_quantity', 'lost_quantity', 'unit_price', 'line_total', 'damage_note'];

    protected $casts = ['quantity' => 'integer', 'returned_quantity' => 'integer', 'lost_quantity' => 'integer', 'unit_price' => 'float', 'line_total' => 'float'];

    protected $appends = ['outstanding'];

    // pieces still out (not back, not lost)
    public function getOutstandingAttribute(): int
    {
        return max(0, (int) ($this->attributes['quantity'] ?? 0) - (int) ($this->attributes['returned_quantity'] ?? 0) - (int) ($this->attributes['lost_quantity'] ?? 0));
    }

    public function rental()
    {
        return $this->belongsTo(Rental::class, 'rental_id');
    }

    public function gear()
    {
        return $this->belongsTo(RentalGear::class, 'rental_gear_id');
    }
}
