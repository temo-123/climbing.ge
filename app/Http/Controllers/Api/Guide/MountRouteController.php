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

        $routes_by_mount = [];
        foreach ($mount_systems as $i => $mount) {
            $routes_by_mount[$i] = $mount['global_data']->articles->where('published', '=', '1');
        }

        // texts and mountain names of all routes in one batch, then back to their mountain.
        // Keyed by object, not id: a route on two mountains is two rows with their own pivot.
        $localed = [];
        foreach (ArticlesService::get_locale_article_use_locale(collect($routes_by_mount)->flatten(1), $request->lang) as $route) {
            $localed[spl_object_id($route['global_data'])] = $route;
        }

        $shown_ids = [];
        foreach ($mount_systems as $i => $mount) {
            if ($routes_by_mount[$i]->isEmpty()) continue;

            $routes = [];
            foreach ($routes_by_mount[$i] as $article) {
                $route = $localed[spl_object_id($article)] ?? null;   // no text in this language
                if (!$route) continue;
                $routes[] = $route;
                $shown_ids[] = $article->id;
            }
            array_push($mounts_array, ['mount' => $mount, 'mount_route' => $routes]);
        }

        // routes without a (listed) mountain
        $others = Article::where('category', '=', 'mount_route')->where('published', '=', '1')->whereNotIn('id', $shown_ids)->orderBy('id')->get();
        $other_articles = ArticlesService::get_locale_article_use_locale($others, $request->lang);
        if(count($other_articles)){
            array_push($mounts_array, ['mount_route' => $other_articles]);
        }

        return $mounts_array;
    }

    public function get_filtred_mount_routes(Request $request)
    {
        // drafts (0) and everything (any other value) only for staff
        $published = \App\Services\PermissionService::sees_drafts('article', 'mount_route', 'sector', 'route', 'mtp', 'sector_local_image', 'live_camera') ? $request->published : 1;
        $articles = [];   // unknown mountain
        $mount_article_count = Mount::where('id', '=', $request->filter_id)->count();
        
        if($mount_article_count > 0){
            $filtred_articles_by_mount = Mount::where('id', '=', $request->filter_id)->first()->articles;
            if($published == 1){
                $articles = ArticlesService::get_locale_article_use_locale($filtred_articles_by_mount->where("published", "=", 1), $request->lang);
            }
            else if($published == 0){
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
