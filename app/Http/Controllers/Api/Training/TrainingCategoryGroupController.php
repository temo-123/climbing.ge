<?php

namespace App\Http\Controllers\Api\Training;

use App\Http\Controllers\Controller;
use App\Models\Training\TrainingCategoryGroup;
use Illuminate\Support\Facades\DB;

/** GET /api/get_training/get_category_groups — public price list of paid training categories. */
class TrainingCategoryGroupController extends Controller
{
    function get_category_groups()
    {
        $counts = DB::table('trainings')->where('is_published', 1)->whereNotNull('category_group_id')
            ->groupBy('category_group_id')->selectRaw('category_group_id, COUNT(*) c')->pluck('c', 'category_group_id');

        return TrainingCategoryGroup::where('is_published', 1)->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn($g) => self::format($g, (int) ($counts[$g->id] ?? 0)))->values();
    }

    public static function format(TrainingCategoryGroup $g, int $trainingCount = 0): array
    {
        return [
            'id' => $g->id,
            'slug' => $g->slug,
            'tier' => $g->tier,
            'includesLowerTiers' => (bool) $g->includes_lower_tiers,
            'name' => $g->us_name,
            'description' => $g->us_description,
            'features' => $g->us_features ?? [],
            'translations' => [
                'ka' => ['name' => $g->ka_name, 'description' => $g->ka_description, 'features' => $g->ka_features ?? []],
            ],
            'color' => $g->color,
            'icon' => $g->icon,
            'currency' => $g->currency,
            'prices' => [
                'month' => $g->price_month, 'quarter' => $g->price_quarter,
                'year' => $g->price_year, 'lifetime' => $g->price_lifetime,
            ],
            'storeProductIds' => (object) ($g->store_product_ids ?? []),
            'trialDays' => $g->trial_days,
            'trainingCount' => $trainingCount,
            'sortOrder' => $g->sort_order,
        ];
    }
}
