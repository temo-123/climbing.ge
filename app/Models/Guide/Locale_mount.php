<?php

namespace App\Models\Guide;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Locale_mount extends Model
{
    // rich text printed with v-html — docs/FUNCTIONS_DOCS/global/rich_text_sanitizer.md
    use \App\Models\Concerns\SanitizesHtml;
    const HTML_FIELDS = ['short_description', 'text', 'how_get', 'best_time', 'what_need'];

    use HasFactory;

    public $table = 'locale_mounts';

    protected $fillable = [
        'title',
        'short_description',
        'text',
        'meta_keyword'
    ];


	public function global_mount_us()
	{
		return $this->hasOne(Mount::class, 'us_mount_id');
	}

	public function global_mount_ka()
	{
		return $this->hasOne(Mount::class, 'ka_mount_id');
	}

	// public function global_mount_ru()
	// {
	// 	return $this->hasOne(Mount::class, 'ru_mount_id');
	// }
}
