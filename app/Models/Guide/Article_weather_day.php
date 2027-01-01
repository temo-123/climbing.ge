<?php

namespace App\Models\Guide;

use Illuminate\Database\Eloquent\Model;

/** One day of weather at an article's pin — see IceWeatherService. */
class Article_weather_day extends Model
{
    protected $table = 'article_weather_days';

    protected $guarded = ['id'];

    protected $casts = [
        't_min' => 'float',
        't_max' => 'float',
        't_mean' => 'float',
        'snow_cm' => 'float',
        'rain_mm' => 'float',
        'is_forecast' => 'boolean',
        'latitude' => 'float',
        'longitude' => 'float',
    ];
}
