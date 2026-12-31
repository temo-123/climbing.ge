<?php

namespace App\Http\Controllers\Api\Guide;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Guide\Article;
use App\Models\Guide\Mount;
use App\Models\Guide\Mount_route_image;

use App\Services\ArticlesService;
use App\Services\MountSystemService;
use App\Services\Abstract\ImageControllService;

class MountRouteController extends Controller
{   

    public function get_mount_routes_by_maunt(Request $request)
    {
        $mounts_array = [];
        // every mount's routes in one query (was one per mount)
        $mount_systems = MountSystemService::get_local_mounts_use_locale(Mount::listed()->latest('id')->with('articles')->get(), $request->lang);

        foreach($mount_systems as $mount){
            $global_mount_routes = $mount['global_data']->articles->where('published', '=', '1');
            if($global_mount_routes->count() > 0){
                array_push($mounts_array, ['mount' => $mount, 'mount_route' =>  ArticlesService::get_locale_article_use_locale($global_mount_routes, $request->lang)]);
            }
        }

        $all_mount_routes = json_decode(json_encode(Article::where('category', '=', 'mount_route')->where('published', '=', '1')->get()), true);
        $route_array = [];
        // dd($mounts_array);

        foreach ($mounts_array as $mount) {
            foreach ($mount['mount_route'] as $route) {
                array_push($route_array, $route);

                $route_array = json_decode(json_encode($route_array), true);
            }
        }
        
        $results = array_diff(
            array_column($all_mount_routes, 'id'), 
            array_column(
                array_column($route_array, 'global_data'), 'id'
            )
        );
        

        $other_articles = [];
        $others = $results ? Article::whereIn('id', $results)->where('published', '=', '1')->get()->keyBy('id') : collect();   // one query
        foreach($results as $result){
            $other_article = $others->has($result) ? collect([$others[$result]]) : collect();

            if($other_article->count() > 0){
                $art = ArticlesService::get_locale_article_use_locale($other_article, $request->lang);
                if ($art) array_push($other_articles, $art[0]);
            }
        }
        if(count($other_articles)){
            array_push($mounts_array, ['mount_route' => $other_articles]);
        }

        // dd($mounts_array);

        return $mounts_array;
    }

    public function get_filtred_mount_routes(Request $request)
    {
        $articles = [];   // unknown mountain
        $mount_article_count = Mount::where('id', '=', $request->filter_id)->count();
        
        if($mount_article_count > 0){
            $filtred_articles_by_mount = Mount::where('id', '=', $request->filter_id)->first()->articles;
            if($request->published == 1){
                $articles = ArticlesService::get_locale_article_use_locale($filtred_articles_by_mount->where("published", "=", 1), $request->lang);
            }
            else if($request->published == 0){
                $articles = ArticlesService::get_locale_article_use_locale($filtred_articles_by_mount->where("published", "=", 0), $request->lang);
            }
            else{
                $articles = ArticlesService::get_locale_article_use_locale($filtred_articles_by_mount, $request->lang);
            }
        }
        return $articles;
    }

    public function get_filtred_mount_route_for_admin(Request $request)
    {
        $mount_article_count = Mount::where('id', '=', $request->filter_id)->count();
        if($mount_article_count > 0){
            $filtred_articles_by_mount = Mount::where('id', '=', $request->filter_id)->first()->articles;
            return $filtred_articles_by_mount;
        }
    }

    public function get_mount_routes_images(Request $request)
    {
        return Mount_route_image::where('article_id', '=', $request->article_id)->get();
    }
}
