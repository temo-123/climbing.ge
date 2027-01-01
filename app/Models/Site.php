<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;

class Site extends Model
{
    // rich text printed with v-html — docs/FUNCTIONS_DOCS/global/rich_text_sanitizer.md
    use \App\Models\Concerns\SanitizesHtml;
    const HTML_FIELDS = ['map', 'guide_map', 'shop_map', 'blog_map', 'summit_map', 'films_map'];

    use Notifiable;

    // `map` (home "Climbing map of Georgia") → main pin + map_features — docs/FUNCTIONS_DOCS/guide/map_geometry.md
    use \App\Models\Concerns\HasMapFeatures;

    // map = the old general map (left as is); *_map = one embed per service,
    // shown on that service's About us page
    const SERVICE_MAPS = ['guide_map', 'shop_map', 'blog_map', 'summit_map', 'films_map'];

    protected $fillable = ['us_info_id', 'ka_info_id', 'email', 'number', 'map', 'guide_map', 'shop_map', 'blog_map', 'summit_map', 'films_map'];

    public function getLocaleData($locale)
    {
        $localeData = [];
        $localeRecords = Locale_site::all();

        // Map locale codes to database column names
        $localeMap = [
            'en' => 'us_data',
            'ka' => 'ka_data',
            'us' => 'us_data',
        ];

        // Get the actual column name, default to 'us_data' for unknown locales
        $columnName = $localeMap[$locale] ?? ($locale . '_data');

        // Check if the column exists to avoid errors
        $schema = Schema::getColumnListing('locale_sites');
        if (!in_array($columnName, $schema)) {
            $columnName = 'us_data'; // Fallback to us_data
        }

        foreach ($localeRecords as $record) {
            $localeData[$record->slug] = $record->{$columnName};
        }

        return $localeData;
    }

    public function getUsSite()
    {
        return $this->getLocaleData('us');
    }

    public function getKaSite()
    {
        return $this->getLocaleData('ka');
    }
}
