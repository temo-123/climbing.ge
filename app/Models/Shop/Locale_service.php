<?php

namespace App\Models\Shop;

use Illuminate\Database\Eloquent\Model;

class Locale_service extends Model
{
    // rich text printed with v-html — docs/FUNCTIONS_DOCS/global/rich_text_sanitizer.md
    use \App\Models\Concerns\SanitizesHtml;
    const HTML_FIELDS = ['short_description', 'text'];

    // public $table = 'locale_services';

    protected $fillable = [
        'title',
        'short_description',
        'text',
        'meta_keyword'
    ];

	public function global_service_us()
	{
		return $this->hasOne(Service::class, 'us_service_id');
	}

	public function global_service_ka()
	{
		return $this->hasOne(Service::class, 'ka_service_id');
	}

	// public function global_service_ru()
	// {
	// 	return $this->hasOne(Service::class, 'ru_service_id');
	// }
}
