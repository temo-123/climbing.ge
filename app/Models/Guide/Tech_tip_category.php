<?php

namespace App\Models\Guide;

use Illuminate\Database\Eloquent\Model;

/**
 * Category of a tech tip (articles.category = 'tech_tip').
 * See docs/FUNCTIONS_DOCS/guide/tech_tip_categories.md
 */
class Tech_tip_category extends Model
{
    public $table = 'tech_tip_categories';

    protected $fillable = [
        'us_name',
        'ka_name',
        'sort_num',
    ];

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_num')->orderBy('id');
    }

    public function articles()
    {
        return $this->hasMany(Article::class, 'tech_tip_category_id');
    }
}
