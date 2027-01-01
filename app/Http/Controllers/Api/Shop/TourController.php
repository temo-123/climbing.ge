<?php

namespace App\Http\Controllers\Api\Shop;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Shop\Tour;
use App\Models\Shop\Locale_tour;
use App\Models\User\User_tour;

use App\Services\TourService;
use App\Services\URLTitleService;
use App\Services\Abstract\ImageControllService;
use App\Services\GalleryService;

use Validator;
use Auth;

class TourController extends Controller
{
    // public guide profile (UserModalComponent) — only the public fields, like team members
    function get_guide($user_id){
        if (!User_tour::where('user_id', '=', $user_id)->exists()) return abort(404);
        return \App\Models\User::select(['id', 'name', 'surname', 'image', 'member_status', 'city', 'country', 'my_bio', 'email'])
            ->with('sites')->find($user_id) ?? abort(404);
    }
    
    function get_tours(Request $request){
        $locale = $request->lang ?? 'us';

        $tours = Tour::latest('id')
            ->where('published', 1)
            ->with(['us_tour', 'ka_tour', 'tour_images', 'user' => fn ($q) => $q->select(\App\Services\TourGuideService::PUBLIC_USER)->orderByDesc('user_tours.is_main')->orderBy('user_tours.id')])
            ->get();

        $returned_array = [];
        $schedules = \App\Services\TourScheduleService::summaries($tours);   // one batch for the list

        foreach ($tours as $tour) {
            $localeData = ($locale === 'ka') ? $tour->ka_tour : $tour->us_tour;
            $firstImage = $tour->tour_images->first();
            $users = $tour->user;
            array_push($returned_array, [
                'id'          => $tour->id,
                'global_data' => $tour,
                'locale_data' => $localeData,
                'image'       => $firstImage ? $firstImage->image : '',
                'users'       => $users,
                'user'        => $users->first() ?? null,
                'schedule'    => $schedules[$tour->id],
            ]);
        }
        return $returned_array;
    }

    public function get_all_tours($lang = null)
    {
        $locale = $lang ?? 'us';

        $tours = Tour::latest('id')
            ->with(['us_tour', 'ka_tour', 'tour_images', 'user' => fn ($q) => $q->select(\App\Services\TourGuideService::PUBLIC_USER)->orderByDesc('user_tours.is_main')->orderBy('user_tours.id')])
            ->when(!\App\Services\PermissionService::sees_drafts('tour'), fn ($q) => $q->where('published', 1))
            ->get();

        $returned_array = [];
        $schedules = \App\Services\TourScheduleService::summaries($tours);   // one batch for the list

        foreach ($tours as $tour) {
            $localeData = ($locale === 'ka') ? $tour->ka_tour : $tour->us_tour;
            $firstImage = $tour->tour_images->first();
            $users = $tour->user;
            array_push($returned_array, [
                'id'          => $tour->id,
                'global_data' => $tour,
                'locale_data' => $localeData,
                'image'       => $firstImage ? $firstImage->image : '',
                'users'       => $users,
                'user'        => $users->first() ?? null,
                'schedule'    => $schedules[$tour->id],
            ]);
        }
        return $returned_array;
    }

    // guidebook article category => tour_categories ids shown on that article page
    // (ice articles cover ice + mixed climbing)
    const ARTICLE_TOUR_CATEGORIES = [
        'outdoor'     => [1], // Rock Climbing
        'ice'         => [4], // Ice Climbing
        'mount_route' => [3], // Mountain Climbing
    ];

    // ?article_category=outdoor|ice|mount_route narrows the list to matching tours;
    // if that category has no published tours (or none is given) all published tours are returned
    public function get_tours_for_index(Request $request){
        $category_ids = self::ARTICLE_TOUR_CATEGORIES[$request->query('article_category')] ?? null;

        $global_tours = collect();
        if ($category_ids) {
            $global_tours = Tour::where("published", "=", 1)->whereIn('category_id', $category_ids)->get();
        }
        if ($global_tours->isEmpty()) {
            $global_tours = Tour::where("published", "=", 1)->get();
        }

        return TourService::get_tours_use_locale($global_tours, $request->lang);
    }

    function get_user_tours(){
        return auth('sanctum')->user()->tours;
    }

    function get_similar_tours(Request $request) {
        $tour = Tour::where('id','=', $request->tour_id)->where("published", "=", 1)->firstOrFail();

        $global_tours_count = Tour::where('category_id',strip_tags($tour->category_id))->count();

        if($global_tours_count > 0){
            $global_tours = Tour::where('id','!=', $request->tour_id)->where('category_id',strip_tags($tour->category_id))->where("published", "=", 1)->limit(3)->get();
            return $tour = TourService::get_tours_use_locale($global_tours, $request->lang);    
        }
    }

    function get_tour(Request $request){
        $global_tour_count = Tour::where('url_title',strip_tags($request->url_title))->count();

        if($global_tour_count > 0){
            $global_tour = Tour::where('url_title',strip_tags($request->url_title))->first();
            if ((int) $global_tour->published === 0 && !\App\Services\PermissionService::sees_drafts('tour')) abort(404);   // draft
            return $tour = TourService::get_locale_tour_in_page($global_tour, $request->lang);    
        }
        return abort(404);
    }

    // price calculator data for the tour page form
    public function get_tour_prices(Request $request)
    {
        $tour = Tour::where('id', (int) $request->tour_id)->first();
        if (!$tour) return abort(404);
        return response()->json(\App\Services\TourPriceService::public_prices($tour));
    }

    public function get_editing_tour(Request $request)
    {
        $tour = Tour::where('id', '=', $request->tour_id)->first();
        
        if (!$tour) {
            return abort(404);
        }
        
        $data = [
            'global_tour' => $tour,
            'us_tour' => $tour->us_tour,
            'ka_tour' => $tour->ka_tour,
            // 'ru_tour' => $tour->ru_tour,

            'tour_images' => $tour->tour_images,
        ];

        return $data;
    }

    function get_tour_images(Request $request) {
        $tour = Tour::where('id', '=', $request->tour_id)->first();
        
        if (!$tour) {
            return abort(404);
        }
        
        if($tour->tour_images->count() > 0){
            return $tour->tour_images;
        }
        return [];
    }
}
