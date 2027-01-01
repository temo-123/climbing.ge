<?php

namespace App\Console\Commands;

use App\Services\IceWeatherService;
use Illuminate\Console\Command;

/** Weather history + forecast of the ice areas (docs/FUNCTIONS_DOCS/guide/ice_weather.md). */
class IceWeather extends Command
{
    protected $signature = 'app:ice-weather';
    protected $description = 'Save the daily weather (past days + 7-day forecast, earlier years back to 2022) of every ice climbing area';

    public function handle(): int
    {
        $n = IceWeatherService::sync();
        $this->info("Areas: {$n['articles']}, days saved: {$n['days']}, failed: {$n['failed']}");
        $old = IceWeatherService::backfill();
        if ($old['days'] || $old['failed']) $this->info("Earlier years: {$old['days']} days saved, failed: {$old['failed']}");
        return $n['failed'] + $old['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
