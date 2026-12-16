<?php

namespace App\Models\Shop;

use Illuminate\Database\Eloquent\Model;

class ProductOptionCombination extends Model
{
    protected $table = 'product_option_combinations';

    protected $fillable = [
        'product_id',
        'name',
        'price',
        'currency',
        'discount',
        'barcode',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function options()
    {
        return $this->belongsToMany(
            Product_option::class,
            'product_option_combination_items',
            'combination_id',
            'product_option_id'
        )->withPivot('quantity');   // how many of this option one combination holds
    }

    /** How many of a component option one combination holds (pivot quantity, at least 1). */
    public static function per_unit($option): int
    {
        return max(1, (int) ($option->pivot->quantity ?? 1));
    }

    public function images()
    {
        return $this->hasMany(CombinateProductOptionImage::class, 'combination_id');
    }
}
