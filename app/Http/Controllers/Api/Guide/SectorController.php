<?php

namespace App\Http\Controllers\Api\Guide;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Guide\Article;
use App\Models\Guide\Sector;
use App\Models\Guide\Route;
use App\Models\Guide\Mtp;
use App\Models\Guide\Mtp_pitch;
use App\Models\Guide\Sector_image;
use App\Models\Guide\Spot_rocks_image;
use App\Models\Guide\Sector_local_image;
use App\Models\Guide\Sector_local_image_sector;
use App\Models\Guide\ClimbingRoutesJson;
use App\Models\Guide\RouteAscent;
use App\Models\Guide\MtpAscent;

use App\Services\Abstract\ImageControllService;

use Validator;

class SectorController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function get_all_sectors()
    {
        return Sector::latest('id')->get();
    }

    public function get_sectors_by_article_category(Request $request)
    {
        $categoryed_articles = Article::where('category', '=', $request->article_category)->get();
        
        $sectors = [];
        foreach ($categoryed_articles as $categoryed_article) {
            foreach ($categoryed_article->sectors as $sector) {
                array_push($sectors, $sector);
            }
        }

        usort($sectors, function($a, $b) {
            return $b->id <=> $a->id;
        });

        return $sectors;
    }

    /**
     * Sector sequence modal: sectors grouped by sector local image, in the same
     * group order the public article page uses (first sector by num decides),
     * plus sectors with no local image.
     */
    public function get_spot_sectors_data_for_model(Request $request)
    {
        $sectors = Sector::where('article_id','=', $request->article_id)->orderBy('num')->get();

        $groups = [];
        $grouped_ids = [];
        foreach ($sectors as $sector) {
            $relation = Sector_local_image_sector::where('sector_id', '=', $sector->id)->first();
            if (!$relation || isset($groups[$relation->image_id])) continue;

            $image = Sector_local_image::where('id', '=', $relation->image_id)->first();
            if (!$image) continue;

            $image_sectors = $image->allSectors()->where('article_id', '=', $request->article_id)->get();
            $groups[$relation->image_id] = [
                'image' => $image->only(['id', 'title', 'image']),
                'sectors' => $image_sectors,
            ];
            $grouped_ids = array_merge($grouped_ids, $image_sectors->pluck('id')->all());
        }

        return [
            'groups' => array_values($groups),
            'ungrouped' => $sectors->whereNotIn('id', $grouped_ids)->values(),
        ];
    }

    public function add_sector(Request $request)
    {
        $data = json_decode($request->data, true );
        $validate = $this->sector_validate($data);

        if ($validate != null) {
            return response()->json($validate, 422);
        }
        else{
            $spot_sector_count = Sector::where('article_id', '=', $data['article_id'])->count();
            $new_sector = new Sector();

            $new_sector['num'] = $spot_sector_count++;
            $new_sector['published'] = $data['published'];
            $new_sector['article_id'] = $data['article_id'];
            $new_sector['name'] = $data['name'];
            $new_sector['text'] = $data['text'];
            $new_sector['all_day_in_shade'] = $data['all_day_in_shade'];
            $new_sector['all_day_in_sun'] = $data['all_day_in_sun'];
            $new_sector['in_the_shade_afternoon'] = $data['in_the_shade_afternoon'];
            $new_sector['in_the_shade_befornoon'] = $data['in_the_shade_befornoon'];
            $new_sector['in_shade_after_10'] = $data['in_shade_after_10'];
            $new_sector['in_shade_after_15'] = $data['in_shade_after_15'];
            $new_sector['slabby'] = $data['slabby'];
            $new_sector['vertical'] = $data['vertical'];
            $new_sector['overhang'] = $data['overhang'];
            $new_sector['roof'] = $data['roof'];

            $new_sector['for_family'] = $data['for_family'];
            $new_sector['for_kids'] = $data['for_kids'];
            $new_sector['wolking_time'] = $data['wolking_time'];
            $new_sector['is_helmet'] = $data['is_helmet'];

            $save_sector = $new_sector -> save();

            if($request->sector_images){
                if(!$save_sector){
                    App::abort(500, 'Saving error');
                }
                else{
                    $this->add_sector_images($request->sector_images, $new_sector->id);
                }
            }
        }
    }

    public function get_spot_rocks_images(Request $request)
    {
        // jsons.sector eager-loaded so the public page can overlay each
        // sector's drawing on the photo and click-to-scroll to that sector
        // (see SectorAndRoutesTabComponent.vue). has_original computed here —
        // it isn't a stored column, every other public controller serving
        // this flag (e.g. get_sector_data above) computes it the same way.
        $images = Spot_rocks_image::with('jsons.sector')->where('article_id','=', $request->article_id)->get();
        $images->each(function ($image) {
            $image->has_original = file_exists(public_path('images/spot_rocks_img/origin_img/' . $image->image));
        });
        return $images;
    }

    public function get_sector_and_routes(Request $request, $article_id)
    {
        $sectors = Sector::where('article_id','=', $article_id)->where('published', '=', 1)->orderBy('num')->get();
        $area_info = array();

        if(count($sectors)){

            $area_local_images = $this->get_area_local_images($sectors);

            if(count($area_local_images)){
                foreach ($area_local_images as $area_local_image) {
                    array_push($area_info, 
                        array(
                            "local_images" => [$area_local_image],
                            "sectors" => []
                        )
                    );
                    foreach ($area_local_image->sectors as $area_local_image_sectors) {
                        array_push($area_info[count($area_info)-1]["sectors"], 
                            $this->get_sector_data($area_local_image_sectors->id)
                        );
                    }
                }
                foreach($sectors as $sector){
                    $found = false;
                    foreach ($area_info as $area) {
                        if(isset($area["sectors"])){
                            foreach ($area["sectors"] as $area_sector) {
                                if ($sector->id == $area_sector['sector']['id']) {
                                    $found = true;
                                    break;
                                }
                            }
                        }
                    }
                    if (!$found) {
                        array_push($area_info, $this->get_sector_data($sector->id) );
                    }
                }
            }
            else{
                foreach($sectors as $sector){
                    array_push($area_info, 
                        $this->get_sector_data($sector->id)
                    );
                }
            }
        }

        return $area_info;
    }

    public function get_area_local_images($sector_model)
    {
        $area_local_images_relationes = array();
        $images = array();

        if(count($sector_model)){
            foreach($sector_model as $sector){
                $area_local_image = Sector_local_image_sector::where('sector_id', '=', $sector->id)->first();
                if($area_local_image){
                    array_push($area_local_images_relationes, 
                        $area_local_image
                    );
                }
            }
        }

        foreach ($area_local_images_relationes as $area_local_images_relatione) {
            if (count($images) == 0) {
                array_push($images, Sector_local_image::where('id', '=', $area_local_images_relatione->image_id)->first());
            }
            else if (count($images) != 0 && !in_array($area_local_images_relatione->image_id, array_column($images, 'id'))) {
                array_push($images, Sector_local_image::where('id', '=', $area_local_images_relatione->image_id)->first());
            }
        }

        // Mirrors the admin editor's own computed flag (see
        // Admin\Guide\SectorLocalImagesController@get_for_editor) — the
        // public guide page needs it too, to show the CLEAN original photo
        // (drawing shapes/legend live from JSON, see
        // SectorLocalImageCanvasComponent.vue) instead of the baked
        // composite file, which already has its own legend/shapes baked in
        // permanently by every admin save. Showing the composite AND
        // drawing the live overlay on top of it doubled every shape and
        // legend card (a real bug, fixed September 2026).
        foreach ($images as $image) {
            if ($image) {
                $image->has_original = file_exists(public_path('images/sector_local_img/origin_img/' . $image->image));
            }
        }

        return $images;
    }

    public function get_sector_data($sector_id)
    {
        $area_info = array();
        $sector_imgs = array();
        $sport_route_info = array();
        $boulder_route_info = array();
        $mtp_info = array();
        $mtp_pitch_info = array();

        $sector = Sector::where('id', '=', $sector_id)->orderBy('num')->first();
                
        $sector_imgs = $sector->images->take(6)->map(function ($img) {
            $img->has_original = file_exists(public_path('images/sector_img/origin_img/' . $img->image));
            return $img;
        });
        if (!$sector_imgs) $sector_imgs = array();

        $sport_routes = $sector->sport_routes()->with('review')->get();
        $boulder_routes = $sector->boulder_routes()->with('review')->get();

        // Which sector image each route's drawing actually lives on — a sector
        // can have several images with different routes drawn on each one, so
        // the modal needs this to switch to the right image when a route is
        // selected (see SectorCanvasModalComponent.vue::selectRoute).
        $route_drawings = ClimbingRoutesJson::whereIn(
            'route_id',
            $sport_routes->pluck('id')->merge($boulder_routes->pluck('id'))
        )->get(['route_id', 'sector_image_id'])->keyBy('route_id');

        // logged ascents per route, shown as "★★★★☆ (12)" next to the rating
        $ascent_counts = RouteAscent::whereIn('route_id', $sport_routes->pluck('id')->merge($boulder_routes->pluck('id')))
            ->selectRaw('route_id, COUNT(*) as n')->groupBy('route_id')->pluck('n', 'route_id');

        if ($sport_routes->isNotEmpty()) {
            $sport_route_info = $sport_routes->map(function ($route) use ($route_drawings, $ascent_counts) {
                $published = $route->review->where('published', 1);
                $count = $published->count();
                $route['reviews_count'] = $count;
                $route['reviews_stars'] = $count > 0 ? round($published->avg('stars'), 1) : null;
                $route['sector_image_id'] = optional($route_drawings->get($route->id))->sector_image_id;
                $route['ascents_count'] = (int) ($ascent_counts[$route->id] ?? 0);
                return $route;
            });
        }
        else $sport_route_info = array();

        if ($boulder_routes->isNotEmpty()) {
            $boulder_route_info = $boulder_routes->map(function ($route) use ($route_drawings, $ascent_counts) {
                $published = $route->review->where('published', 1);
                $count = $published->count();
                $route['reviews_count'] = $count;
                $route['reviews_stars'] = $count > 0 ? round($published->avg('stars'), 1) : null;
                $route['sector_image_id'] = optional($route_drawings->get($route->id))->sector_image_id;
                $route['ascents_count'] = (int) ($ascent_counts[$route->id] ?? 0);
                return $route;
            });
        }
        else $boulder_route_info = array();

        $mtps = $sector->mtps()->with('review')->get();
        $mtp_ascent_counts = MtpAscent::whereIn('mtp_id', $mtps->pluck('id'))
            ->selectRaw('mtp_id, COUNT(*) as n')->groupBy('mtp_id')->pluck('n', 'mtp_id');
        if ($mtps->isNotEmpty()){
            $mtp_info = array();
            foreach($mtps as $mtp){
                $mtp_pitchs = Mtp_pitch::where('mtp_id', '=', $mtp->id)->orderBy('num')->get();
                $mtp_pitchs_count = Mtp_pitch::where('mtp_id', '=', $mtp->id)->orderBy('num')->count();
                if ($mtp_pitchs_count > 0) {
                    $mtp_pitch_info = array();
                    foreach($mtp_pitchs as $mtp_pitch){
                        array_push($mtp_pitch_info,
                            $mtp_pitch
                        );
                    }
                }
                $published_reviews = $mtp->review->where('published', 1);
                $rev_count = $published_reviews->count();
                array_push($mtp_info,
                    [
                        "mtp_id"            => $mtp['id'],
                        "mtp_num"           => $mtp['num'],
                        "mtp_name"          => $mtp['name'],
                        "mtp_text"          => $mtp['text'],
                        "mtp_pitchs"        => $mtp_pitch_info,
                        "reviews_count"     => $rev_count,
                        "reviews_stars"     => $rev_count > 0 ? round($published_reviews->avg('stars'), 1) : null,
                        "ascents_count"     => (int) ($mtp_ascent_counts[$mtp->id] ?? 0),
                    ]
                );
            }
        }
        else $mtp_info = array();
        
        $sector_image_ids = collect($sector_imgs)->pluck('id')->toArray();
        $has_route_drawings = !empty($sector_image_ids)
            && ClimbingRoutesJson::whereIn('sector_image_id', $sector_image_ids)->exists();

        array_push($area_info,
            array(
                "sector" => $sector,
                'sector_imgs'=>$sector_imgs,
                "sport_routes" => $sport_route_info,
                "boulder_route"=>$boulder_route_info,
                "mtps" => $mtp_info,
                "has_route_drawings" => $has_route_drawings,
            )
        );

        return $area_info[0];
    }

    public function edit_sector(Request $request, )
    {
        $data = json_decode($request->data, true );
        $validate = $this->sector_validate($data);

        if ($validate != null) {
            return response()->json($validate, 422);
        }
        else{
            $edit_sector = Sector::where("id", "=", $request->sector_id)->first();

            $edit_sector['published'] = $data['published'];
            $edit_sector['article_id'] = $data['article_id'];
            $edit_sector['name'] = $data['name'];
            $edit_sector['text'] = $data['text'];
            $edit_sector['all_day_in_shade'] = $data['all_day_in_shade'];
            $edit_sector['all_day_in_sun'] = $data['all_day_in_sun'];
            $edit_sector['in_the_shade_afternoon'] = $data['in_the_shade_afternoon'];
            $edit_sector['in_the_shade_befornoon'] = $data['in_the_shade_befornoon'];
            $edit_sector['in_shade_after_10'] = $data['in_shade_after_10'];
            $edit_sector['in_shade_after_15'] = $data['in_shade_after_15'];
            $edit_sector['slabby'] = $data['slabby'];
            $edit_sector['vertical'] = $data['vertical'];
            $edit_sector['overhang'] = $data['overhang'];
            $edit_sector['roof'] = $data['roof'];

            $edit_sector['for_family'] = $data['for_family'];
            $edit_sector['for_kids'] = $data['for_kids'];
            $edit_sector['wolking_time'] = $data['wolking_time'];
            $edit_sector['is_helmet'] = $data['is_helmet'];

            $save_sector = $edit_sector -> save();
            
            if($request->sector_new_images){
                if(!$save_sector){
                    App::abort(500, 'Saving error');
                }
                else{
                    $this->add_sector_images($request->sector_new_images, $edit_sector->id);
                }
            }
        }
    }

    public function get_region_sectors(Request $request)
    {
        return Sector::where('article_id', '=', $request->region_id)->get();
    }

    public function routes_sequence(Request $request)
    {
        // dd($request);
        if($request->routes_sequence){
            $route_num = 0;
            foreach ($request->routes_sequence as $route) {
                $route_id = $route['id'];
                $route = Route::where('id',strip_tags($route_id))->first();
                $route_num++;
                $route['num'] = $route_num;
                $route->update();
            }
        }

        if($request->mtp_sequence){
            $mtp_num=0;
            foreach ($request->mtp_sequence as $mtp) {
                $mtp_id = $mtp['id'];
                $mtp = mtp::where('id',strip_tags($mtp_id))->first();
                $mtp_num++;
                $mtp['num'] = $mtp_num;
                $mtp->update();
            }
        }

        if($request->sector_images_sequence){
            $image_num=0;
            foreach ($request->sector_images_sequence as $image) {
                $image_id = $image['id'];
                // dd($image_id);
                $image = Sector_image::where('id',strip_tags($image_id))->first();
                $image_num++;
                $image['num'] = $image_num;
                $image->update();
            }
        }
    }

    public function get_sectors_and_routes_quantity()
    {
        $data = [
            'sectors' => Sector::count(),
            'mtps' => MTP::count(),
            'sport_routes' => Route::where("category","=","sport climbing")->orWhere("category","=","top")->count(),
            'boulder_routes' => Route::where("category","=","bouldering")->count(),
        ];

        return $data;
    }

    public function sectors_and_routes_quantity_by_categories(Request $request)
    {
        // Map frontend category values to database categories
        $categoryMap = [
            'sport' => [
                'db_category' => ['sport climbing', 'top'],
                'label' => 'sport',
                'route_label' => 'sport_routes'
            ],
            'boulder' => [
                'db_category' => ['bouldering'],
                'label' => 'boulder',
                'route_label' => 'boulder_routes'
            ],
            'ice' => [
                'db_category' => ['ice climbing'],
                'label' => 'ice',
                'route_label' => 'ice_routes'
            ],
            'dry' => [
                'db_category' => ['dry tooling'],
                'label' => 'dry',
                'route_label' => 'dry_routes'
            ],
            'mtp' => [
                'db_category' => null,
                'label' => 'mtp',
                'route_label' => 'mtps'
            ],
        ];
        
        // Get route_categories from request body (POST) or query parameters
        $routeCategories = $request->input('route_categories');
        
        // If not in body, check query parameters
        if ($routeCategories === null) {
            $routeCategories = $request->query('route_categories');
        }
        
        // If still null, check for 'categories' parameter
        if ($routeCategories === null) {
            $routeCategories = $request->query('categories');
        }
        
        // If still null, return all data (fallback to original method)
        if ($routeCategories === null) {
            return $this->get_sectors_and_routes_quantity();
        }
        
        // Ensure it's an array
        if (!is_array($routeCategories)) {
            $routeCategories = [$routeCategories];
        }
        
        $categoryData = [];
        
        foreach ($routeCategories as $category) {
            if (!isset($categoryMap[$category])) {
                continue;
            }
            
            $config = $categoryMap[$category];
            
            // Count routes for this category
            $routeCount = 0;
            if ($config['db_category'] !== null) {
                $query = Route::query();
                foreach ($config['db_category'] as $dbCat) {
                    $query->orWhere("category", "=", $dbCat);
                }
                $routeCount = $query->count();
            }
            
            // For mtp, count mtps
            if ($config['label'] === 'mtp') {
                $routeCount = MTP::count();
            }
            
            // Count sectors that have routes of this category
            $sectorCount = 0;
            if ($config['db_category'] !== null) {
                $sectorIds = Route::where(function($q) use ($config) {
                    foreach ($config['db_category'] as $dbCat) {
                        $q->orWhere("category", "=", $dbCat);
                    }
                })->distinct('sector_id')->pluck('sector_id');
                $sectorCount = count($sectorIds);
            }
            
            // For mtp, count sectors that have mtps
            if ($config['label'] === 'mtp') {
                $sectorIds = MTP::distinct('sector_id')->pluck('sector_id');
                $sectorCount = count($sectorIds);
            }
            
            $categoryData[$category] = [
                'sectors' => $sectorCount,
                $config['route_label'] => $routeCount
            ];
        }
        
        return [
            'categories' => $categoryData
        ];
    }

    public function get_routes_for_model(Request $request)
    {
        $routes = Route::where('sector_id',strip_tags($request->sector_id))->orderBy('num')->get();
        return( $routes );
    }

	public function get_mtp_for_model(Request $request)
    {
        $mtps = Mtp::where('sector_id',strip_tags($request->sector_id))->orderBy('num')->get();
        return( $mtps );
    }

	public function get_mtp_pitchs_for_model(Request $request)
    {
        $mtp_pitchs = Mtp_pitch::where('mtp_id',strip_tags($request->mtp_id))->orderBy('num')->get();
        return( $mtp_pitchs );
    }

	public function get_sector_data_for_model(Request $request)
    {
        $sector = Sector::where('id', '=', $request->sector_id)->firstOrFail();
                
        $images = $sector->images->take(6)->map(function ($img) {
            $img->has_original = file_exists(public_path('images/sector_img/origin_img/' . $img->image));
            return $img;
        });
        if (!$images) $images = [];

        $routes = $sector->routes;
        if ($routes){
            $sport_route_info = $routes;
        }
        else $sport_route_info = array();

        $mtps = $sector->mtps;
        if ($mtps){
            $mtps = $mtps;
        }

        $data = [
            'images' => $images,
            'routes' => $routes,
            'mtps' => $mtps,
        ];
        
        return( $data );
    }

    public function get_sector_images(Request $request)
    {
        $sector = Sector::where('id',strip_tags($request->sector_id))->firstOrFail();
        return $sector->images->map(function ($img) {
            $img->has_original = file_exists(public_path('images/sector_img/origin_img/' . $img->image));
            return $img;
        });
    }
}
