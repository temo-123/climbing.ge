<?php

namespace App\Models\Guide;

use Illuminate\Database\Eloquent\Model;

class Mtp_pitch extends Model
{
    // rich text printed with v-html — docs/FUNCTIONS_DOCS/global/rich_text_sanitizer.md
    use \App\Models\Concerns\SanitizesHtml;
    const HTML_FIELDS = ['text_us', 'text_ka', 'author', 'creation_data', 'first_ascent', 'bolts_type'];

    public $table = 'mtp_pitchs';

    protected $fillable = [
        "mtp_id",
        "grade",
        "or_grade",
        "title",
        "text_us",
        "text_ka",
        "last_carabin",
        "height",
        "bolts",
        "bolts_type",
        "bolter",
        "first_ascent",
        "first_ascent_date",
    ];

    public function json()
    {
        return $this->hasOne(MtpPitchJson::class, 'mtp_pitch_id');
    }
}
