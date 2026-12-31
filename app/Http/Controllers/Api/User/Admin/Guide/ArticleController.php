<?php

namespace App\Http\Controllers\Api\User\Admin\Guide;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Services\Abstract\ImageControllService;
use App\Services\GalleryService;
use App\Services\ArticlesService;
use App\Services\GeneralInfoService;
use App\Services\GymHoursService;
use App\Services\PermissionService;

use App\Models\Guide\Article_image;

use App\Models\Guide\Article;
use App\Models\Guide\Tech_tip_category;
use App\Models\Guide\Locale_article;

use App\Models\Guide\Comment;

use App\Models\Guide\Spot_rocks_image;
use App\Models\Guide\Mount_route_image;

use App\Models\Guide\Sector;

use App\Models\Guide\Route;
use App\Models\Guide\Mtp;
use App\Models\Guide\Mtp_pitch;
use App\Models\Guide\Sector_local_image_sector;

use App\Models\Guide\Mount;
use App\Models\Guide\Locale_mount;

use App\Models\Guide\General_info_article;
use App\Models\Guide\General_info;

use App\Models\Guide\Region;

use App\Models\Guide\Article_mount;
use App\Models\Guide\Article_region;

use App\Models\Guide\Suport_local_bisnes;

use App\Models\Guide\Comment_complaint;
use App\Models\Guide\Live_camera;
use App\Models\Guide\Spots_rocks_image;

use Auth;
use File;
use Validator;
use Illuminate\Support\Facades\DB;

class ArticleController extends Controller
{
    // Mount routes can be graded in either scale; whichever the admin picks in the
    // form, we always persist the French alpine grade so every display location has
    // one canonical value to convert from.
    private const RUSSIAN_TO_FRENCH_GRADE = [
        '1А' => 'F',   '1Б' => 'F',
        '2А' => 'PD-', '2Б' => 'PD+',
        '3А' => 'AD-', '3Б' => 'AD+',
        '4А' => 'D-',  '4Б' => 'D+',
        '5А' => 'TD-', '5Б' => 'TD+',
        '6А' => 'ED1', '6Б' => 'ED3',
    ];

    private function normalize_mount_grade(array $data): array
    {
        if (($data['global_article']['category'] ?? null) === 'mount_route' && !empty($data['global_article']['mount_grade'])) {
            $grade = $data['global_article']['mount_grade'];
            $data['global_article']['mount_grade'] = self::RUSSIAN_TO_FRENCH_GRADE[$grade] ?? $grade;
        }

        return $data;
    }

    // Working time option "Different hours on different days" — form-only, never stored as work_status
    const PER_DAY_HOURS = 'per_day';

    /**
     * Indoor Working time select: normal hours (null) = open / close time every day;
     * PER_DAY_HOURS = global_article.weekly_hours ({ mon: { open, close } | { closed: true }, … });
     * any other work_status (closed / coming soon / no info) replaces the hours,
     * so both are cleared.
     */
    // tech_tip_category_id: only tech tips have one; '' / 0 / unknown id → null
    private function normalize_tech_tip_category(array $data): array
    {
        if (!isset($data['global_article']) || !is_array($data['global_article'])) return $data;
        $id = $data['global_article']['tech_tip_category_id'] ?? null;
        $is_tip = ($data['global_article']['category'] ?? null) === 'tech_tip';
        $data['global_article']['tech_tip_category_id'] =
            ($is_tip && $id && Tech_tip_category::whereKey((int) $id)->exists()) ? (int) $id : null;
        return $data;
    }

    private function normalize_work_status(array $data): array
    {
        $status = $data['global_article']['work_status'] ?? null;
        if ($status === self::PER_DAY_HOURS) {
            $data['global_article']['work_status'] = null;
            return $data;
        }
        $data['global_article']['weekly_hours'] = null;
        if (!empty($status)) {
            $data['global_article']['open_time'] = null;
            $data['global_article']['closed_time'] = null;
        }
        return $data;
    }

    // Indoor price select: null = price_from as entered; a status replaces the price
    const PRICE_STATUSES = ['no_info'];

    private function normalize_price_status(array $data): array
    {
        $status = $data['global_article']['price_status'] ?? null;
        if (!in_array($status, self::PRICE_STATUSES, true)) {
            $data['global_article']['price_status'] = null;
        }
        else {
            $data['global_article']['price_from'] = null;
        }
        return $data;
    }

    // indoor gyms: per-day hours (article_working_hours); no week removes them
    private function save_weekly_hours($article_id, array $data): void
    {
        if (($data['global_article']['category'] ?? null) !== 'indoor') return;
        $article = Article::find($article_id);
        if (!$article) return;
        GymHoursService::save($article, GymHoursService::days_from_week($data['global_article']['weekly_hours'] ?? null));
    }


    public function add_article(Request $request)
    {
        $auth = PermissionService::authorize('article', 'add');
        if ($auth) return $auth;
        $data = json_decode($request->data, true );
        $data = $this->normalize_tech_tip_category($this->normalize_price_status($this->normalize_work_status($this->normalize_mount_grade($data))));
        $global_blocks = json_decode($request->global_blocks, true );

        $image_path = 'images/'.$data['global_article']['category'].'_img/';

        $article_adding = ArticlesService::add_content($data, Article::class, Locale_article::class, '_article', $request, $image_path);
        
        if(1==2){
            return $article_adding;
        }
        if (!array_key_exists('validation', $article_adding->original)) {
            GalleryService::add_gallery_images(
                $request->gallery_images, 
                $article_adding->original['global_article_id'], 
                Article_image::class,
                'image',
                'article_id',
                '/images/article_gallery_img/',
                Article::class
            );

            GeneralInfoService::add_general_info_relatione($global_blocks, $article_adding->original['global_article_id'], 'article');

            $this->description_img($article_adding->original['global_article_id'], $global_blocks, $data, $request);

            $this->save_weekly_hours($article_adding->original['global_article_id'], $data);
        }
        else {
            return $article_adding;
        }
        
    }


    public function edit_article(Request $request)
    {
        $auth = PermissionService::authorize('article', 'edit');
        if ($auth) return $auth;
        $data = json_decode($request->data, true );
        $data = $this->normalize_tech_tip_category($this->normalize_price_status($this->normalize_work_status($this->normalize_mount_grade($data))));
        // edit_content() re-reads $request->data itself — hand it the normalized version
        $request->merge(['data' => json_encode($data)]);
        $global_blocks = json_decode($request->global_blocks, true );

        $image_path = 'images/'.$data['global_article']['category'].'_img/';

        $article_editing = ArticlesService::edit_content(Article::class, Locale_article::class, '_article', $request, $image_path);

        if(!array_key_exists('validation', $article_editing->original)){
            GalleryService::add_gallery_images(
                $request->gallery_images, 
                $article_editing->original['global_article_id'], 
                Article_image::class,
                'image',
                'article_id',
                '/images/article_gallery_img/',
                Article::class
            );

            GeneralInfoService::edit_general_info_relatione($global_blocks, $article_editing->original['global_article_id'], 'article');

            $this->description_img($article_editing->original['global_article_id'], $global_blocks, $data, $request);

            $this->save_weekly_hours($article_editing->original['global_article_id'], $data);
        }
        else{
            return $article_editing;
        }
    }


    private function description_img($actyve_id, $global_blocks, $data, $request) 
    {
        // Spot rock / area images gallery — originally outdoor-only, opened up
        // to ice and spot_projects articles too (same upload flow, field name
        // kept as-is since it's internal-only).
        if(in_array($data['global_article']["category"], ['outdoor', 'ice', 'spot_projects'])){
            if($request->hasFile('outdoor_area_images')){
                $this->add_outdoor_area_images($request->outdoor_area_images, $actyve_id);
            }
        }
        else if($data['global_article']["category"] == 'mount_route'){
            if($request->hasFile('mount_route_images')){
                $this->add_mount_route_images($request->mount_route_images, $actyve_id);
            }
        }

        if(in_array($data['global_article']["category"], ['outdoor', 'indoor', 'ice'])){
            if(isset($data['global_article']['region_id'])){
                $article_region = Article_region::where('article_id', '=', $actyve_id)->first();
                if($article_region){
                    if($article_region['region_id'] != $data['global_article']['region_id']){
                        $article_region['article_id'] = $actyve_id;
                        $article_region['region_id'] = $data['global_article']['region_id'];
                        $article_region -> save();
                    }
                }
                else{
                    $new_mount = new Article_region;
                    $new_mount['article_id'] = $actyve_id;
                    $new_mount['region_id'] = $data['global_article']['region_id'];
                    $new_mount -> save();
                }
            }
            else if(!isset($data['global_article']['region_id'])){
                $deliting_article_region = Article_region::where('article_id', '=', $actyve_id)->first();
                if($deliting_article_region){
                    $deliting_article_region -> delete();
                }
            }
        }
        
        if($data['global_article']["category"] == 'mount_route'){
            if(isset($data['global_article']['mount_id'])){
                $article_mount = Article_mount::where('article_id', '=', $actyve_id)->first();
                if($article_mount){
                    if($article_mount['mount_id'] != $data['global_article']['mount_id']){
                        $article_mount['article_id'] = $actyve_id;
                        $article_mount['mount_id'] = $data['global_article']['mount_id'];
                        $article_mount -> save();
                    }
                }
                else{
                    $new_mount = new Article_mount;
                    $new_mount['article_id'] = $actyve_id;
                    $new_mount['mount_id'] = $data['global_article']['mount_id'];
                    $new_mount -> save();
                }
            }
            else if(!isset($data['global_article']['mount_id'])){
                $deliting_article_mount = Article_mount::where('article_id', '=', $actyve_id)->first();
                if($deliting_article_mount){
                    $deliting_article_mount -> delete();
                }
            }
        }
    }


    public function add_outdoor_area_images($images, $article_id)
    {
        $any_saved = false;

        foreach ($images as $image) {
            $file_new_name = ImageControllService::upload_loop_image('images/spot_rocks_img/', $image);

            if(file_exists(public_path('images/spot_rocks_img/') . '/' . $file_new_name)){
                $add_outdoor_area_image = new Spot_rocks_image;

                $add_outdoor_area_image['image'] = $file_new_name;
                $add_outdoor_area_image['article_id'] = $article_id;

                $saiving = $add_outdoor_area_image -> save();

                if($saiving){
                    $any_saved = true;
                    echo 'Spot rocks image Upload socsesful';
                }
            }
            else{
                // return 'Upload error';
                echo 'Spot rocks image Upload error';
            }
        }

        if($any_saved){
            Article::where('id', $article_id)->update(['updated_at' => now()]);
        }
    }


    public function add_mount_route_images($images, $article_id)
    {
        $any_saved = false;

        foreach ($images as $image) {
            $file_new_name = ImageControllService::upload_loop_image('images/mount_route_description_img/', $image, 0);

            if(file_exists(public_path('images/mount_route_description_img/') . '/' . $file_new_name)){
                $add_mount_route_image = new Mount_route_image;

                $add_mount_route_image['image'] = $file_new_name;
                $add_mount_route_image['article_id'] = $article_id;

                $saiving = $add_mount_route_image -> save();

                if($saiving){
                    $any_saved = true;
                    echo 'Mount route image Upload successful';
                }
            }
            else{
                // return 'Upload error';
                echo 'Mount route image Upload error';
            }
        }

        if($any_saved){
            Article::where('id', $article_id)->update(['updated_at' => now()]);
        }
    }


    public function add_regioin_articles($region_id, $article_id){
        $article = new Article_region;
        
        $article['region_id'] = $region_id;
        $article['article_id'] = $article_id;

        $article -> save();
    }

    public function add_mount_articles($mount_id, $article_id){
        $article = new Article_mount;
        
        $article['mount_id'] = $mount_id;
        $article['article_id'] = $article_id;

        $article -> save();
    }

    public function get_editing_data(Request $request)
    {
        if ($auth = PermissionService::authorize('article', 'show')) return $auth;
        
        $global_article = Article::where('id',strip_tags($request->id))->firstOrFail();
        $us_article = Locale_article::where('id',strip_tags($global_article->us_article_id))->first();
        $ka_article = Locale_article::where('id',strip_tags($global_article->ka_article_id))->first();
        // $ru_article = Locale_article::where('id',strip_tags($global_article->ru_article_id))->first();

        $blobal_data = [];

        if($global_article->general_info){
            foreach ($global_article->general_info as $info) {
                
                // read block / action from this pivot row itself — the same general info
                // can be attached to several blocks of one article
                array_push($blobal_data, [
                    'data' => $info,
                    'position' => [
                        'block' => $info->pivot->block,
                        'block_action' => $info->pivot->block_action,
                    ],
                ]);
            }
        }

        $data = [
            "global_article" => $global_article,
            "gallery_images" => $global_article->gallery_images,
            "general_data" => $blobal_data,
            "us_article" => $us_article,
            "ka_article" => $ka_article,
            // "ru_article" => $ru_article,
        ];
        
        // indoor: per-day hours → the Working time select shows "Different hours on different days"
        if($global_article['category'] == 'indoor'){
            $data['global_article']['weekly_hours'] = GymHoursService::week_for($global_article->id);
        }

        if(in_array($global_article['category'], ['outdoor', 'indoor', 'ice'])){
            if(isset($global_article->outdoor_region[0]->id)){
                $data['global_article']['region_id'] = $global_article->outdoor_region[0]->id;
            }
        }
        else if($global_article['category'] == 'mount_route'){
            if(isset($global_article->mount_masiv[0]->id)){
                $data['global_article']['mount_id'] = $global_article->mount_masiv[0]->id;
            }
        }
        
        return $data;
    }



    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function del_article(Request $request)
    {
        $auth = PermissionService::authorize('article', 'del');
        if ($auth) return $auth;

        if (!Article::where('id', (int) $request->article_id)->exists()) {
            return response()->json(['error' => 'Not found'], 404);
        }
        DB::transaction(fn () => $this->deleteOneArticle($request->article_id));
    }

    /**
     * Deletes a single article and its cascading related records (general info
     * relations, locale content, gallery/description images). Extracted from
     * del_article so bulk_delete can reuse the exact same cascade per id.
     * Preserves the original method's behavior of not guarding against a
     * missing article — callers that need graceful skipping (bulk_delete)
     * check existence before calling this.
     */
    private function deleteOneArticle($global_id)
    {
        $global_article = Article::where('id',strip_tags($global_id))->first();
        if (!$global_article) return;

        $image_path = 'images/'.$global_article->category.'_img/';

        if ($global_article->general_info->count() > 0) {
            foreach ($global_article->general_info as $del_info) {
                $deliting_info = General_info_article::
                                                    where('article_id',strip_tags($del_info->pivot->article_id))->
                                                    where('info_id',strip_tags($del_info->pivot->info_id))->
                                                    first();
                $deliting_info -> delete();
            }
        }

        // Note: Child record deletion is now handled in LocaleContentControllService::del_content()
        // This prevents foreign key constraint violations by ensuring proper deletion order

        ArticlesService::del_content($global_id, Article::class, Locale_article::class, '_article', 'image', $image_path);

        ImageControllService::image_delete('images/region_sectors_img/', $global_article, 'climbing_area_image');
    }

    public function bulk_delete(Request $request)
    {
        $auth = PermissionService::authorize('article', 'del');
        if ($auth) return $auth;

        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        DB::transaction(function () use ($request) {
            foreach ($request->ids as $id) {
                if (!Article::where('id', $id)->exists()) continue;
                $this->deleteOneArticle($id);
            }
        });

        return response()->json(['success' => true, 'count' => count($request->ids)]);
    }

    public function bulk_publish(Request $request)
    {
        $auth = PermissionService::authorize('article', 'edit');
        if ($auth) return $auth;

        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        Article::whereIn('id', $request->ids)->update(['published' => 1]);

        return response()->json(['success' => true, 'count' => count($request->ids)]);
    }

    public function bulk_unpublish(Request $request)
    {
        $auth = PermissionService::authorize('article', 'edit');
        if ($auth) return $auth;

        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        Article::whereIn('id', $request->ids)->update(['published' => 0]);

        return response()->json(['success' => true, 'count' => count($request->ids)]);
    }
}