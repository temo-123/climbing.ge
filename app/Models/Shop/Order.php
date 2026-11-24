<?php

namespace App\Models\Shop;

use Illuminate\Database\Eloquent\Model;
use App\Models\Shop\Product;
use App\Models\Shop\CustomOrderAddress;
use App\Models\User;
use App\Models\User\User_adreses;

class Order extends Model
{
    protected $fillable = [
        'user_id',
        'adres_id',
        'confirm',
        'payment',
        'discount',
        'shiping',
        'delivery_price',
        'is_custom',
        'warehouse_id',
        'status',
        'status_updating_data',
        'payment_gateway',
        'tbc_pay_id',
        'tbc_pay_status',
        'payment_amount',
    ];

    public function products()
    {
        return $this->belongsToMany(Product::class, 'order_products', 'order_id', 'product_id');
    }

    public function orderProducts()
    {
        return $this->hasMany(Order_products::class, 'order_id');
    }

    public function buyerAddress()
    {
        return $this->belongsToMany(CustomOrderAddress::class, 'custom_order_addresses_order', 'order_id', 'custom_order_address_id');
    }

    public function relatedUsers()
    {
        return $this->belongsToMany(User::class, 'orders_user', 'order_id', 'user_id');
    }

    public function userAdres()
    {
        return $this->belongsTo(User_adreses::class, 'adres_id');
    }

    // buyer's donation details (orders with donation products) — docs/FUNCTIONS_DOCS/shop/donation_products.md
    public function donation_info()
    {
        return $this->hasOne(OrderDonationInfo::class, 'order_id');
    }

    public function review()
    {
        return $this->hasOne(Order_review::class, 'order_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(\App\Models\User\Warehouse::class, 'warehouse_id');
    }
}
