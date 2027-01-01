<?php

namespace App\Models\Films;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Locale_film extends Model
{
    // rich text printed with v-html — docs/FUNCTIONS_DOCS/global/rich_text_sanitizer.md
    use \App\Models\Concerns\SanitizesHtml;
    const HTML_FIELDS = ['short_description', 'text'];

    use HasFactory;

    protected $fillable = [
	    'title',
      'short_description',
      'text',
    ];

    public function global_film_us()
    {
      return $this->hasOne(Film::class, 'us_film_id');
    }
  
    public function global_film_ka()
    {
      return $this->hasOne(Film::class, 'ka_film_id');
    }
  
    // public function global_film_ru()
    // {
    //   return $this->hasOne(Film::class, 'ru_film_id');
    // }

    // public function global_film()
    // {
		//   return $this->hasOne(Film::class, 'id');
    // }
}
