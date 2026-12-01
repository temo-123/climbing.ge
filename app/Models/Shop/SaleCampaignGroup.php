<?php

namespace App\Models\Shop;

use Illuminate\Database\Eloquent\Model;

/**
 * One discount group of a sale campaign: `discount` % off for `target_type` + `target_ids`.
 * target_type: all | category | subcategory | brand | products | options
 * (options: product option ids and "c<id>" for option combinations).
 */
class SaleCampaignGroup extends Model
{
    protected $table = 'sale_campaign_groups';

    protected $fillable = ['sale_campaign_id', 'name', 'discount', 'target_type', 'target_ids', 'sort'];

    protected $casts = [
        'target_ids' => 'array',
        'discount'   => 'integer',
    ];

    public function campaign()
    {
        return $this->belongsTo(SaleCampaign::class, 'sale_campaign_id');
    }
}
