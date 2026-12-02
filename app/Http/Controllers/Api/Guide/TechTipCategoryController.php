<?php

namespace App\Http\Controllers\Api\Guide;

use App\Http\Controllers\Controller;

use App\Models\Guide\Tech_tip_category;

class TechTipCategoryController extends Controller
{
    /**
     * Public list (admin table, article form select, filter chips on the tips block).
     * tips_count = published tips only, so the public block can hide empty categories.
     */
    public function get_all_categories()
    {
        return Tech_tip_category::ordered()
            ->withCount([
                'articles as tips_count' => function ($query) {
                    $query->where('category', 'tech_tip')->where('published', 1);
                },
            ])
            ->get(['id', 'us_name', 'ka_name', 'sort_num']);
    }
}
