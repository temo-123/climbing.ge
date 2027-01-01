<?php

namespace App\Models\Guide;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    // rich text printed with v-html — docs/FUNCTIONS_DOCS/global/rich_text_sanitizer.md
    use \App\Models\Concerns\SanitizesHtml;
    const HTML_FIELDS = ['map'];

    // main pin (latitude / longitude) + map_features — docs/FUNCTIONS_DOCS/guide/map_geometry.md
    use \App\Models\Concerns\HasMapFeatures;

    // map_info for the mobile app (parsed `map` embed) — docs/FUNCTIONS_DOCS/guide/map_info.md
    use \App\Models\Concerns\HasMapInfo;

    // old URL keeps working (301) when url_title changes — see RecordsSlugRedirects
    use \App\Models\Concerns\RecordsSlugRedirects;

    public function slugSegments(): array { return ['event']; }

    use HasFactory;

    public $table = 'events';


	public function us_event()
	{
		return $this->hasOne(Locale_event::class, 'id', 'us_event_id');
	}

	public function ka_event()
	{
		return $this->hasOne(Locale_event::class, 'id', 'ka_event_id');
	}

	// public function ru_event()
	// {
	// 	return $this->hasOne(Locale_event::class, 'id', 'ru_event_id');
	// }

	public function general_info()
	{
        return $this->belongsToMany(General_info::class, 'general_info_event', 'event_id', 'info_id');
	}
}
