<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daily weather of an article's pin (ice areas): one row per day, past and forecast.
 * is_forecast = 1 until the day is over and was read again, so a missed update never
 * turns an old forecast into history. docs/FUNCTIONS_DOCS/guide/ice_weather.md
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_weather_days', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('article_id');
            $table->foreign('article_id')->references('id')->on('articles')->onDelete('cascade');
            $table->date('date');
            $table->decimal('t_min', 4, 1);
            $table->decimal('t_max', 4, 1);
            $table->decimal('t_mean', 4, 1);
            $table->decimal('snow_cm', 5, 1)->default(0);
            $table->decimal('rain_mm', 5, 1)->default(0);
            $table->boolean('is_forecast')->default(false);
            // the pin the row was read for: a moved pin is read again
            $table->decimal('latitude', 7, 4);
            $table->decimal('longitude', 7, 4);
            $table->timestamps();

            $table->unique(['article_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_weather_days');
    }
};
