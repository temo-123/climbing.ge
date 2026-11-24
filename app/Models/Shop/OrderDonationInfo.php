<?php

namespace App\Models\Shop;

use Illuminate\Database\Eloquent\Model;

/**
 * Donation details of an order with donation products — docs/FUNCTIONS_DOCS/shop/donation_products.md
 */
class OrderDonationInfo extends Model
{
    protected $table = 'order_donation_infos';

    const FIELDS = ['display_name', 'is_anonymous', 'dedication', 'message', 'wants_receipt'];

    protected $fillable = ['order_id', 'display_name', 'is_anonymous', 'dedication', 'message', 'wants_receipt'];

    protected $casts = [
        'is_anonymous'  => 'boolean',
        'wants_receipt' => 'boolean',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
