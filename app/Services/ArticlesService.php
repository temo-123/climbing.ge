<?php

namespace App\Services;

use App\Models\Guide\Article;
use App\Models\Guide\Locale_article;
use App\Models\Guide\General_info;
use App\Models\Guide\General_info_article;
use App\Models\Guide\Mount;
use App\Models\Guide\Sector;
use App\Models\Guide\Route;
use App\Models\Guide\Mtp;

use Carbon\Carbon;
use App\Services\Abstract\LocaleContentService;
use App\Services\GeneralInfoService;
use App\Services\MountSystemService;

class ArticlesService extends LocaleContentService
{
    /**
     * Sector/route/multi-pitch counts per outdoor Article, for the
     * "X Sectors / Y Routes / Z Multi-pitch" badge shown on outdoor-area
     * cards. Returns one entry per article: ['article_id', 'sectors',
     * 'routes', 'mtps'].
     *
     * $publicOnly restricts to Sectors flagged `published` — Route/Mtp have
     * no publish flag of their own, so an unpublished Sector's routes/mtps
     * are implicitly hidden from guests right along with it, even though the
     * containing Article itself is published. Public/guest-facing callers
     * (Api\Guide\OutdoorController) must pass true; the admin-only caller
     * (Api\User\Admin\Guide\OutdoorController, permission-gated) passes
     * false to see the real totals regardless of each Sector's publish
     * state.
     *
     * Replaces a version of this loop that used to be duplicated 4x across
     * those two controllers and also had a real counting bug: it compared a
     * `$route_num` counter against the current article's `$sector_count`,
     * but `$route_num` was declared OUTSIDE the outer per-article loop and
     * so kept accumulating across every previous article in the batch — the
     * comparison only ever came out true "by accident" for the first article
     * processed, silently dropping every other article's quantity from the
     * result.
     */
    public static function get_route_quantity_for_outdoors($global_outdoors, bool $publicOnly = false)
    {
        // three grouped queries for the whole list (was 3 queries per area)
        $article_ids = collect($global_outdoors)->pluck('id')->all();
        if (!$article_ids) return [];

        $sectors = Sector::whereIn('article_id', $article_ids)
            ->when($publicOnly, fn ($q) => $q->where('published', '=', 1))
            ->get(['id', 'article_id']);
        $sector_ids = $sectors->pluck('id')->all();
        $routes = $sector_ids ? Route::whereIn('sector_id', $sector_ids)->selectRaw('sector_id, count(*) as n')->groupBy('sector_id')->pluck('n', 'sector_id') : collect();
        $mtps = $sector_ids ? Mtp::whereIn('sector_id', $sector_ids)->selectRaw('sector_id, count(*) as n')->groupBy('sector_id')->pluck('n', 'sector_id') : collect();
        $sectors_by_article = $sectors->groupBy('article_id');

        $route_quantity = [];
        foreach ($global_outdoors as $outdoor) {
            $ids = $sectors_by_article->get($outdoor->id, collect())->pluck('id');
            $route_quantity[] = [
                "article_id" => $outdoor->id,
                "sectors" => $ids->count(),
                "routes" => (int) $ids->sum(fn ($id) => $routes[$id] ?? 0),
                "mtps" => (int) $ids->sum(fn ($id) => $mtps[$id] ?? 0),
            ];
        }

        return $route_quantity;
    }

    public static function get_locale_article_use_locale($global_article, $locale='en'){
        $localed_articles = (new static)->get_locale_content_use_locale($global_article, Locale_article::class, '_article_id', $locale);

        $articles = (new static)->get_article_additional_content($localed_articles, $locale);
        
        return $articles;
    }



    private static function get_article_additional_content($localed_articles, $locale = 'en') {
        $new_arr = [];
        $looped = 0;
        // the routes' mountains in one query, each mountain's title read once (was 3 queries per route)
        $route_ids = collect($localed_articles)->pluck('global_data')->filter(fn ($g) => $g && $g['category'] == 'mount_route')->pluck('id');
        $with_mounts = $route_ids->isEmpty() ? collect() : Article::whereIn('id', $route_ids)->with('mount_masiv')->get()->keyBy('id');
        $mount_titles = [];   // mount id => title, only mounts with a text in this language
        foreach (MountSystemService::get_local_mounts_use_locale($with_mounts->pluck('mount_masiv')->flatten(1)->unique('id'), $locale) as $mount) {
            $mount_titles[$mount['global_data']['id']] = $mount['locale_data']['title'];
        }
        
        foreach ($localed_articles as $article) {
            if(isset($article['global_data']) && $article['global_data']['category'] == "mount_route"){
                $looped++;
                $mount = $with_mounts[$article['global_data']['id']]->mount_masiv->first(fn ($m) => array_key_exists($m->id, $mount_titles));
                if($mount){
                    array_push($new_arr, [
                        "locale_data"=>$article['locale_data'], 
                        "global_data"=>$article['global_data'], 
                        // 'mount_masive'=>$local_mount['locale_data']['title']
                        'mount_masive'=>$mount_titles[$mount->id]
                    ]);
                }
                else{
                    array_push($new_arr, [
                        "locale_data"=>$article['locale_data'], 
                        "global_data"=>$article['global_data'], 
                        // 'mount_masive'=>$local_mount['locale_data']['title']
                        // 'mount_masive'=>$local_mount[0]['locale_data']['title']
                    ]);
                }
            } else {
                // For non-mount_route articles, ensure they have the proper structure
                array_push($new_arr, [
                    "locale_data"=>$article['locale_data'] ?? null, 
                    "global_data"=>$article['global_data'] ?? $article
                ]);
            }
        }

        if($looped > 0){
            return $new_arr;
        }
        else{
            return $localed_articles;
        }
    }

    public static function get_locale_article_in_page($article, $locale = 'en')
    {
        $locale_article = (new static)->get_locale_content_in_page($article, Locale_article::class, '_article_id', $locale);

        $general_data = GeneralInfoService::getGeneralInfoForArticle($article, $locale);

        // Page "updated" date = latest edit across the general, us and ka rows;
        // "created" stays the general article's own created_at
        $locale_rows = Locale_article::whereIn('id', [$article->us_article_id, $article->ka_article_id]);
        $last_update = (clone $locale_rows)->max('updated_at');
        $first_create = (clone $locale_rows)->min('created_at');

        if ($last_update && (!$article->updated_at || Carbon::parse($last_update)->gt($article->updated_at))) {
            $locale_article['global_data']->updated_at = Carbon::parse($last_update);
        }
        if (!$article->created_at && $first_create) {
            $locale_article['global_data']->created_at = Carbon::parse($first_create);
        }

        $art_array = [
            "locale_data"=>$locale_article['locale_data'], 
            "global_data"=>$locale_article['global_data'], 

            "gallery_images"=>$article->gallery_images, 

            "general_info"=>[
                "info_block" => [],
                "what_need_info" => [],
                "best_time" => [],
                "routes_info" => [],
            ]
        ];

        if(isset($general_data['info_block'])){
            $art_array['general_info']['info_block'] = $general_data['info_block'];
        }
        if(isset($general_data['what_need_info'])){
            $art_array['general_info']['what_need_info'] = $general_data['what_need_info'];
        }
        if(isset($general_data['best_time'])){
            $art_array['general_info']['best_time'] = $general_data['best_time'];
        }
        if(isset($general_data['routes_info'])){
            $art_array['general_info']['routes_info'] = $general_data['routes_info'];
        }

        return $art_array;
    }
}