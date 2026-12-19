<?php

namespace App\Models\Shop;

use Illuminate\Database\Eloquent\Model;

class CustomOrderAddress extends Model
{
    protected $table = 'custom_order_addresses';

    protected $fillable = [
        'name',
        'surname',
        'phone',
        'email',
        'country',
        'city',
        'state',
        'zip',
        'address',
        'map',
        'region_id',
        // order for an organization (custom-order modal); name/surname = its contact person
        'organization_name',
        'organization_code',
        'organization_address',
        'organization_bank_account',
        'partner_organization_id',
    ];

    public function orders()
    {
        return $this->belongsToMany(Order::class, 'custom_order_addresses_order', 'custom_order_address_id', 'order_id');
    }

    public function partner_organization()
    {
        return $this->belongsTo(\App\Models\PartnerOrganization\PartnerOrganization::class, 'partner_organization_id');
    }

    public function region()
    {
        return $this->belongsTo(Shiped_region::class, 'region_id');
    }
}
