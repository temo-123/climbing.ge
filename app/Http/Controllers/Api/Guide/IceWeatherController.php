<?php

namespace App\Http\Controllers\Api\Guide;

use App\Http\Controllers\Controller;
use App\Services\IceWeatherService;

class IceWeatherController extends Controller
{
    // weather history, forecast and ice trend of one ice area (docs/FUNCTIONS_DOCS/guide/ice_weather.md)
    public function get_ice_weather($article_id)
    {
        $article = IceWeatherService::articles()->find((int) $article_id);
        return $article ? IceWeatherService::for_article($article) : ['available' => false];
    }
}
