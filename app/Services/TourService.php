<?php

namespace App\Services;

use App\Models\Shop\Locale_tour;
use App\Models\Shop\Tour;
use App\Models\Shop\Tour_image;
use App\Models\User\User_tour;

use Carbon\Carbon;

use App\Services\Abstract\LocaleContentService;

class TourService extends LocaleContentService
{   
    public static function get_tours_use_locale($global_tour, $locale)
    {
        $respoince = array();

        $tours = (new static)->get_locale_content_use_locale($global_tour, Locale_tour::class, '_tour_id', $locale);
        
        // first image and schedule of every tour in one batch (was 3 queries per tour)
        $global_tours = array_column($tours, 'global_data');
        $first_images = Tour_image::whereIn('tour_id', array_column($global_tours, 'id'))->orderBy('id')->get()->unique('tour_id')->keyBy('tour_id');
        $schedules = TourScheduleService::summaries($global_tours);

        foreach ($tours as $tour) {
            $tour_images = $first_images->get($tour['global_data']['id']);
            $image = array();
            if ($tour_images != NULL) {
                $image = $tour_images->image;
            }
            array_push($respoince, [
                "global_data"=>$tour['global_data'],
                "locale_data"=>$tour['locale_data'],
                "image"=>$image,
                // season + duration from the Season & duration tab (TourScheduleService::summary)
                "schedule"=>$schedules[$tour['global_data']['id']],
            ]);
        }

        return $respoince;
    }

    public static function get_locale_tour_in_page($tour, $locale)
    {
        $locale_tour = [];

        $tour = (new static)->get_locale_content_in_page($tour, Locale_tour::class, '_tour_id', $locale);

        // guides with public fields only (no email / phone / address), general guide first
        $relations  = User_tour::where('tour_id', '=', $tour['global_data']['id'])->orderByDesc('is_main')->orderBy('id')->get();
        $tour_users = $relations->map(fn($r) => \App\Models\User::select(['id', 'name', 'surname', 'image'])->find($r->user_id))->filter()->values();

        array_push($locale_tour, [
            "locale_data"  => $tour['locale_data'],
            "global_data"  => $tour['global_data'],
            "users"        => $tour_users,
            "user"         => $tour_users->first(),
            "tour_images"  => $tour['global_data']->tour_images,
            "schedule"     => TourScheduleService::summary($tour['global_data']),
            // guest reviews: {count, average} or null (TourTripService; the list loads separately)
            "rating"       => \App\Services\TourTripService::rating_summary($tour['global_data']->id),
        ]);

        return $locale_tour[0];
    }
}