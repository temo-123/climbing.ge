<?php

namespace App\Models\Shop;

use Illuminate\Database\Eloquent\Model;

class Cart extends Model
{
    public $table = 'carts';

    protected $fillable = [
        'user_id',
        'opton_id',
        'quantity',
    ];

    // a cart row is a product option OR an option combination (docs/FUNCTIONS_DOCS/shop/option_combinations.md)
    public function combination()
    {
        return $this->belongsTo(ProductOptionCombination::class, 'combination_id');
    }
}
