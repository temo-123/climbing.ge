<?php

namespace App\Models\Guide;


use Illuminate\Database\Eloquent\Model;

use Spatie\Searchable\Searchable;
use Spatie\Searchable\SearchResult;
use Illuminate\Notifications\Notifiable;

// Import related models for relationships
use App\Models\Guide\Comment;
use App\Models\Guide\Sector;
use App\Models\Guide\Spot_rocks_image;
use App\Models\Guide\Suport_local_bisnes;
use App\Models\Guide\General_info;
use App\Models\Guide\Article_image;
use App\Models\Guide\Mount;
use App\Models\Guide\Region;

// use App\Models\Guide\Article_image;
// use App\Models\Guide\Suport_local_bisnes;

class Article extends Model
{
    // rich text printed with v-html — docs/FUNCTIONS_DOCS/global/rich_text_sanitizer.md
    use \App\Models\Concerns\SanitizesHtml;
    const HTML_FIELDS = ['map', 'weather'];

    // main pin (latitude / longitude) + map_features — docs/FUNCTIONS_DOCS/guide/map_geometry.md
    use \App\Models\Concerns\HasMapFeatures;

    // map_info for the mobile app (parsed `map` embed) — docs/FUNCTIONS_DOCS/guide/map_info.md
    use \App\Models\Concerns\HasMapInfo;

    // old URL keeps working (301) when url_title changes — see RecordsSlugRedirects
    use \App\Models\Concerns\RecordsSlugRedirects;

    /** URL segment per category (same map as SeoService::ARTICLE_PATHS; news is also on blog /news/) */
    public function slugSegments(): array
    {
        $paths = [
            'outdoor' => 'outdoor', 'mount_route' => 'mountaineering', 'indoor' => 'indoor', 'ice' => 'ice',
            'other' => 'other', 'spot_projects' => 'spot_project', 'partners' => 'partner',
            'special' => 'special_article', 'news' => 'news', 'tech_tip' => 'tech_tip',
        ];
        return isset($paths[$this->category]) ? [$paths[$this->category]] : [];
    }

    use Notifiable;

    public $table = 'articles';

    protected $fillable = [
	    'published',
		'show_donation',
		'url_title',
		'map',
		'parking',
		'weather',

		'image',

		'mount_route',
		'mount_grade',

		'price_from',
		'price_status',

		'open_time',
		'closed_time',
		'work_status',

		'tech_tip_category_id'
	];

	// tech tips only (category = 'tech_tip') — docs/FUNCTIONS_DOCS/guide/tech_tip_categories.md
	public function tech_tip_category()
	{
		return $this->belongsTo(Tech_tip_category::class, 'tech_tip_category_id');
	}

	// Indoor gyms whose hours differ by weekday (empty = same hours every day)
	public function working_hours()
	{
		return $this->hasMany(ArticleWorkingHour::class, 'article_id')->orderBy('weekday');
	}

	public function global_article_us()
	{
		return $this->hasOne(Locale_article::class, 'id', 'us_article_id');
	}

	public function global_article_ka()
	{
		return $this->hasOne(Locale_article::class, 'id', 'ka_article_id');
	}

	// public function global_article_ru()
	// {
	// 	return $this->hasOne(Locale_article::class, 'id', 'ru_article_id');
	// }


	public function comments()
	{
		return $this->hasMany(Comment::class, 'article_id');
	}

	public function sectors()
	{
		return $this->hasMany(Sector::class, 'article_id');
	}

	public function spot_rock_images()
	{
		return $this->hasMany(Spot_rocks_image::class, 'article_id');
	}


	public function businesses()
	{
        return $this->belongsToMany(Suport_local_bisnes::class, 'suport_local_bisnes_articles', 'article_id', 'bisnes_id');
	}


	public function general_info()
	{
        return $this->belongsToMany(General_info::class, 'general_info_article', 'article_id', 'info_id')->withPivot('block', 'block_action');
	}

	public function gallery_images()
	{
		return $this->hasMany(Article_image::class, 'article_id', 'id');
	}


	public function mount_masiv()
	{
        return $this->belongsToMany(Mount::class, 'article_mount', 'article_id', 'mount_id')->orderBy('article_mount.id');   // pages show the first one
	}

	public function outdoor_region()
	{
        return $this->belongsToMany(Region::class, 'article_region', 'article_id', 'region_id')->orderBy('article_region.id');   // pages show the first one
	}
}
