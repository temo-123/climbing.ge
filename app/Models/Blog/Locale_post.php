<?php

namespace App\Models\Blog;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Locale_post extends Model
{
    // rich text printed with v-html — docs/FUNCTIONS_DOCS/global/rich_text_sanitizer.md
    use \App\Models\Concerns\SanitizesHtml;
    const HTML_FIELDS = ['short_description', 'text'];

    use HasFactory;

    protected $fillable = [
        'locale',
        'title',
        'short_description',
        'text',
    ];

    protected $table = 'locale_posts';

    public function global_post_us()
    {
        return $this->hasOne(Post::class, 'us_post_id');
    }

    public function global_post_ka()
    {
        return $this->hasOne(Post::class, 'ka_post_id');
    }
}
