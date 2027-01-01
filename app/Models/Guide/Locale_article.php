<?php

namespace App\Models\Guide;

use Illuminate\Database\Eloquent\Model;

class Locale_article extends Model
{
    // rich text printed with v-html — docs/FUNCTIONS_DOCS/global/rich_text_sanitizer.md
    use \App\Models\Concerns\SanitizesHtml;
    const HTML_FIELDS = ['short_description', 'text', 'route', 'how_get', 'best_time', 'what_need', 'info', 'price_text', 'address'];

    public $table = 'locale_articles';

    protected $fillable = [
	    'title',
		'short_description',
		'text',
		'route',
		'how_get',
		'best_time',
		'what_need',
		'info',
		'price_text',
		'address',
		'meta_keyword',
	];

	public function global_article_us()
	{
		return $this->hasOne(Article::class, 'us_article_id');
	}

	public function global_article_ka()
	{
		return $this->hasOne(Article::class, 'ka_article_id');
	}

	// public function global_article_ru()
	// {
	// 	return $this->hasOne(Article::class, 'ru_article_id');
	// }

	// public function global_article()
	// {
	// 	return $this->hasOne(Article::class, 'id');
	// }
}
