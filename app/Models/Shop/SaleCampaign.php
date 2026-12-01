<?php

namespace App\Models\Shop;

use Illuminate\Database\Eloquent\Model;

/**
 * A shop "big sale": date range + banner + discount groups.
 * Pricing: App\Services\SaleCampaignService. Docs: docs/FUNCTIONS_DOCS/shop/sale_campaigns.md
 */
class SaleCampaign extends Model
{
    protected $table = 'sale_campaigns';

    protected $fillable = [
        'us_title', 'ka_title', 'us_description', 'ka_description', 'color',
        'start_at', 'end_at', 'published', 'show_banner', 'notify_subscribers', 'user_id',
    ];

    protected $casts = [
        'start_at'           => 'datetime',
        'end_at'             => 'datetime',
        'announced_at'       => 'datetime',
        'published'          => 'boolean',
        'show_banner'        => 'boolean',
        'notify_subscribers' => 'boolean',
    ];

    public function groups()
    {
        return $this->hasMany(SaleCampaignGroup::class, 'sale_campaign_id')->orderBy('sort')->orderBy('id');
    }

    /** published and inside its date range right now */
    public function scopeRunning($query)
    {
        return $query->where('published', 1)->where('start_at', '<=', now())->where('end_at', '>', now());
    }

    /** published and not started yet */
    public function scopeUpcoming($query)
    {
        return $query->where('published', 1)->where('start_at', '>', now());
    }

    /** draft | scheduled | running | ended */
    public function status(): string
    {
        if (!$this->published) return 'draft';
        if ($this->start_at && $this->start_at->isFuture()) return 'scheduled';
        if ($this->end_at && $this->end_at->isPast()) return 'ended';
        return 'running';
    }

    public function title(string $locale): string
    {
        return ($locale === 'ka' && $this->ka_title) ? $this->ka_title : (string) $this->us_title;
    }

    public function description(string $locale): string
    {
        return ($locale === 'ka' && $this->ka_description) ? $this->ka_description : (string) $this->us_description;
    }
}
