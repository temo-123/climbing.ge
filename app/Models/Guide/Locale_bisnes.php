<?php

namespace App\Models\Guide;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Locale_bisnes extends Model
{
    // rich text printed with v-html — docs/FUNCTIONS_DOCS/global/rich_text_sanitizer.md
    use \App\Models\Concerns\SanitizesHtml;
    const HTML_FIELDS = ['short_description', 'text'];

    public $table = 'locale_bisneses';

    protected $fillable = [
		'id',
		'title',
		'short_description',
		'text',
	];
    
    use HasFactory;
}
