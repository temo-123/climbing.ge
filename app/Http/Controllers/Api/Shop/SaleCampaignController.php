<?php

namespace App\Http\Controllers\Api\Shop;

use App\Http\Controllers\Controller;
use App\Models\Shop\SaleCampaign;
use App\Services\SaleCampaignService;

/**
 * Public: big-sale banners for the shop (running sales + sales starting within 7 days).
 * Docs: docs/FUNCTIONS_DOCS/shop/sale_campaigns.md
 */
class SaleCampaignController extends Controller
{
    public function banners($lang)
    {
        $loc = $lang === 'ka' ? 'ka' : 'us';
        $soon = now()->addDays(SaleCampaignService::ANNOUNCE_DAYS_BEFORE);

        return SaleCampaign::with('groups:id,sale_campaign_id,discount')
            ->where('published', 1)
            ->where('show_banner', 1)
            ->where('end_at', '>', now())
            ->where('start_at', '<=', $soon)
            ->orderBy('start_at')
            ->limit(3)
            ->get()
            ->map(fn (SaleCampaign $c) => [
                'id'           => $c->id,
                'title'        => $c->title($loc),
                'description'  => $c->description($loc),
                'color'        => $c->color,
                'start_at'     => $c->start_at->toIso8601String(),
                'end_at'       => $c->end_at->toIso8601String(),
                'running'      => $c->start_at->isPast(),
                'max_discount' => SaleCampaignService::max_discount($c),
            ]);
    }
}
