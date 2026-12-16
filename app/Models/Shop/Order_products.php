<?php

namespace App\Models\Shop;

use Illuminate\Database\Eloquent\Model;
use App\Models\Shop\Product_option;

class Order_products extends Model
{
    protected $fillable = [
        'order_id',
        'product_id',
        'product_option_id',
        'quantity',
        'item_price',
        'total_price',
        'list_price',
        'item_discount',
        'sale_campaign_id',
        'stock_warehouse_id',
        'combination_id',
        'combination_options',
        // snapshot kept when the product / option is deleted (OrderService::line_snapshot)
        'product_title',
        'product_title_ka',
        'option_name',
        'currency',
        'sale_type',
    ];

    protected $casts = [
        // what this (combination) line took: [{id, qty per combination}] (older lines: bare option ids, 1 each)
        'combination_options' => 'array',
    ];

    public function option()
    {
        return $this->belongsTo(Product_option::class, 'product_option_id');
    }

    // set when the line is an option combination (product_option_id is then null)
    public function combination()
    {
        return $this->belongsTo(ProductOptionCombination::class, 'combination_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
