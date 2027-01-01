<?php

namespace App\Http\Controllers\Api\Guide;

use App\Http\Controllers\Controller;
use App\Services\IceWeatherService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class IceWeatherController extends Controller
{
    // weather history, forecast and ice trend of one ice area (docs/FUNCTIONS_DOCS/guide/ice_weather.md)
    // ?from=Y-m-d&to=Y-m-d = the totals and days of that period only
    public function get_ice_weather(Request $request, $article_id)
    {
        $article = IceWeatherService::articles()->find((int) $article_id);
        if (!$article) return ['available' => false];

        if ($request->hasAny(['from', 'to'])) {
            $today = Carbon::now(IceWeatherService::TZ);
            $data = $request->validate([
                'from' => 'required|date_format:Y-m-d|after_or_equal:' . IceWeatherService::HISTORY_FROM . '|before:' . $today->toDateString(),
                'to'   => 'required|date_format:Y-m-d|after:from|before:' . $today->copy()->addDays(IceWeatherService::FORECAST_DAYS)->toDateString(),
            ]);
            if (Carbon::parse($data['from'])->diffInDays(Carbon::parse($data['to'])) >= IceWeatherService::MAX_PERIOD) {
                return response()->json(['message' => 'The period is too long.', 'errors' => ['to' => ['At most ' . IceWeatherService::MAX_PERIOD . ' days.']]], 422);
            }
            return IceWeatherService::for_period($article, $data['from'], $data['to']);
        }

        IceWeatherService::refresh_if_needed($article);
        return IceWeatherService::for_article($article);
    }
}
