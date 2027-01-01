<?php

namespace App\Models\Guide;

use Illuminate\Database\Eloquent\Model;

class Mtp extends Model
{
    // rich text printed with v-html — docs/FUNCTIONS_DOCS/global/rich_text_sanitizer.md
    use \App\Models\Concerns\SanitizesHtml;
    const HTML_FIELDS = ['text_us', 'text_ka', 'author', 'first_ascent'];

    public $table = 'mtps';

    protected $fillable = [
        "sector_id",
        "name",
        "text_us",
        "text_ka",
        "last_carabin",
        "height",
        "author",
        "first_ascent",
        "first_ascent_date",
    ];

    public function pitchs()
    {
        return $this->hasMany(Mtp_pitch::class);
    }

    public function review()
    {
        return $this->hasMany(Mtp_review::class);
    }

    public function ascents()
    {
        return $this->hasMany(MtpAscent::class, 'mtp_id');
    }
}
