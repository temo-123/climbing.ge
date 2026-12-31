<?php

namespace App\Http\Controllers\Api\User\Admin\Guide;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

use App\Services\MountSystemService;
use App\Services\PermissionService;

use App\Models\Guide\Mount;
use App\Models\Guide\Locale_mount;

use App\Models\Guide\Article_mount;
use App\Models\Guide\Article;

use Auth;
use Validator;

class MountController extends Controller
{
    public function add_mount_massive(Request $request)
    {
        $auth = PermissionService::authorize('mount_massive', 'add');
        if ($auth) return $auth;
        $validation_issets = [];

        $ka_validate = $this->local_mount_validate($request['data']['ka_data']);
        if ($ka_validate != null) {
            $validation_issets['ka_info_validation'] = $ka_validate;
        }
        else{
            $validation_issets['ka_info_validation'] = false;
        }

        $us_validate = $this->local_mount_validate($request['data']['us_data']);
        if ($us_validate != null) {
            $validation_issets['us_info_validation'] = $us_validate;
        }
        else{
            $validation_issets['us_info_validation'] = false;
        }

        $global_validate = $this->global_mount_validate($request['data']['global_data']);
        if ($global_validate != null) {
            $validation_issets['global_info_validation'] = $global_validate;
        }
        else{
            $validation_issets['global_info_validation'] = false;
        }

        if (
            !$validation_issets['global_info_validation'] && 
            // !$validation_issets['ru_info_validation'] && 
            !$validation_issets['ka_info_validation'] && 
            !$validation_issets['us_info_validation']
        ) {
            
            $saiving_issets['ka_info_status'] = $this->add_locale_mount($request['data']['ka_data'], 'ka');
            // $saiving_issets['ru_info_status'] = $this->add_locale_mount($request['data']['ru_data'], 'ru');
            $saiving_issets['us_info_status'] = $this->add_locale_mount($request['data']['us_data'], 'us');

            if (
                $saiving_issets['ka_info_status'] != 'Error' &&
                // $saiving_issets['ru_info_status'] != 'Error' &&
                $saiving_issets['us_info_status'] != 'Error'
            ) {
                $action_mount_id = $this->add_global_mount(
                    $request['data']['global_data'], 

                    $saiving_issets['ka_info_status'],
                    // $saiving_issets['ru_info_status'],
                    $saiving_issets['us_info_status']                    
                );
            }
        }
        else{            
            return response()->json([
                'validation' => $validation_issets
            ], 422);
        }
    }

    public function add_locale_mount($data, $locale)
    {
        $article = new Locale_mount;
        
        $article['title']=$data["title"];
        $article['short_description']=$data["short_description"];
        $article['text']=$data["text"];
        $article['how_get']=$data["how_get"];
        $article['best_time']=$data["best_time"];

        $article['locale']=$locale;

        $saved = $article->save();

        if(!$saved){
            App::abort(500, 'Error');
        }
        else{
            return $article->id;
        }
    }

    public function add_global_mount($global_data, $ka_info_id, $us_info_id)
    {
        $article = new Mount;

        $article['map']=$global_data["map"];
        $article['weather']=$global_data["weather"];
        if (array_key_exists('published', $global_data)) {
            $article['published'] = (int) $global_data['published'];
        }

        $article['name'] = $global_data["name"];

        $article['us_mount_id'] = $us_info_id;
        $article['ka_mount_id'] = $ka_info_id;
        // $article['ru_mount_id'] = $ru_info_id;
        
        $article -> save();
    }
    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    // public function show($id)
    // {
    //     $mounts_system = Mount::where('id', '=', $id)->first();
    //     $mounts_system = MountSystemService::get_locale_mount_system_in_page($mounts_system);
    //     return $mounts_system;
    // }

    public function get_editing_mount_massive_data(Request $request)
    {
        if ($auth = PermissionService::authorize('mount_massive', 'show')) return $auth;
        $mounts_system = Mount::where('id', '=', $request->mount_id)->firstOrFail();

        $data = [
            "global_data" => $mounts_system,
            "us_data" => $mounts_system->us_mount,
            "ka_data" => $mounts_system->ka_mount,
            // "ru_data" => $mounts_system->ru_mount,
        ];

        return $data;
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit_mount_massive(Request $request)
    {
        $auth = PermissionService::authorize('mount_massive', 'edit');
        if ($auth) return $auth;
        $validation_issets = [];

        $ka_validate = $this->local_mount_validate($request['data']['ka_data']);
        if ($ka_validate != null) {
            $validation_issets['ka_info_validation'] = $ka_validate;
        }
        else{
            $validation_issets['ka_info_validation'] = false;
        }

        $us_validate = $this->local_mount_validate($request['data']['us_data']);
        if ($us_validate != null) {
            $validation_issets['us_info_validation'] = $us_validate;
        }
        else{
            $validation_issets['us_info_validation'] = false;
        }

        // $ru_validate = $this->local_mount_validate($request['data']['ru_data']);
        // if ($ru_validate != null) {
        //     $validation_issets['ru_info_validation'] = $ru_validate;
        // }
        // else{
        //     $validation_issets['ru_info_validation'] = false;
        // }

        $global_validate = $this->global_mount_validate($request['data']['global_data']);
        if ($global_validate != null) {
            $validation_issets['global_info_validation'] = $global_validate;
        }
        else{
            $validation_issets['global_info_validation'] = false;
        }

        if (
            !$validation_issets['global_info_validation'] && 
            // !$validation_issets['ru_info_validation'] && 
            !$validation_issets['ka_info_validation'] && 
            !$validation_issets['us_info_validation']
        ) {
            $local_mounts = $this->edit_global_mount(
                $request['data']['global_data'],
                $request->input('notify_mode', 'none'),
            );
            
            if (
                $local_mounts['ka_info_status'] != 'Error'
            ) {
                $saiving_issets['ka_info_status'] = $this->edit_locale_mount($request['data']['ka_data'], $local_mounts['ka_mount_id']);
                // $saiving_issets['ru_info_status'] = $this->edit_locale_mount($request['data']['ru_data'], $local_mounts['ru_mount_id']);
                $saiving_issets['us_info_status'] = $this->edit_locale_mount($request['data']['us_data'], $local_mounts['us_mount_id']);
            }
        }
        else{            
            return response()->json([
                'validation' => $validation_issets
            ], 422);
        }
    }

    public function edit_locale_mount($data, $locale_mount_id)
    {
        $edit_local_data = Locale_mount::where('id', '=', $locale_mount_id)->first();
        
        $edit_local_data['title']=$data["title"];
        $edit_local_data['short_description']=$data["short_description"];
        $edit_local_data['text']=$data["text"];
        $edit_local_data['how_get']=$data["how_get"];
        $edit_local_data['best_time']=$data["best_time"];

        $saved = $edit_local_data->save();

        if(!$saved){
            App::abort(500, 'Error');
        }
    }

    public function edit_global_mount($global_data, $notifyMode = 'none')
    {
        // dd($global_data['id']);
        $editing_global_mount = Mount::where('id', '=', $global_data['id'])->first();

        $editing_global_mount['map']=$global_data["map"];
        $editing_global_mount['weather']=$global_data["weather"];
        if (array_key_exists('published', $global_data)) {
            $editing_global_mount['published'] = (int) $global_data['published'];
        }

        $editing_global_mount['name'] = $global_data["name"];

        $editing_global_mount->notifyMode = $notifyMode;
        $saved = $editing_global_mount -> save();

        if(!$saved){
            App::abort(500, 'Error');
        }
        else{
            return $editing_global_mount;

            $locale_mount = [
                'us_mount_id' => $editing_article['us_mount_id'],
                'ka_mount_id' => $editing_article['ka_mount_id'],
                // 'ru_mount_id' => $editing_article['ru_mount_id'],
            ];
    
            return $locale_mount;
        }
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $auth = PermissionService::authorize('mount_massive', 'edit');
        if ($auth) return $auth;
        $editing_product_category = Mount::where("id", "=", $id)->first();

        $editing_product_category['map'] = $request->editing_data['map'];

        $editing_product_category -> save();
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function del_mount_massive($id)
    {
        $auth = PermissionService::authorize('mount_massive', 'del');
        if ($auth) return $auth;
        $mount = Mount::where("id", "=", $id)->first();
        if (!$mount) return response()->json(['error' => 'Not found'], 404);
        self::delete_mount($mount);
    }

    // the mount + its en/ka text rows (they were left behind); article links cascade
    private static function delete_mount(Mount $mount): void
    {
        $locale_ids = array_filter([$mount->us_mount_id, $mount->ka_mount_id]);
        $mount->delete();
        if ($locale_ids) \App\Models\Guide\Locale_mount::whereIn('id', $locale_ids)->delete();
    }

    public function bulk_delete(Request $request)
    {
        $auth = PermissionService::authorize('mount_massive', 'del');
        if ($auth) return $auth;

        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        $mounts = Mount::whereIn('id', $request->ids)->get();
        DB::transaction(fn () => $mounts->each(fn ($m) => self::delete_mount($m)));

        return response()->json(['success' => true, 'count' => $mounts->count()]);
    }

    public function bulk_publish(Request $request)
    {
        $auth = PermissionService::authorize('mount_massive', 'edit');
        if ($auth) return $auth;

        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        Mount::whereIn('id', $request->ids)->update(['published' => 1]);

        return response()->json(['success' => true, 'count' => count($request->ids)]);
    }

    public function bulk_unpublish(Request $request)
    {
        $auth = PermissionService::authorize('mount_massive', 'edit');
        if ($auth) return $auth;

        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        Mount::whereIn('id', $request->ids)->update(['published' => 0]);

        return response()->json(['success' => true, 'count' => count($request->ids)]);
    }

    public function global_mount_validate($data)
    {
        $validator = Validator::make($data, [
            'name' => 'required',
            'published' => 'nullable|integer|in:0,1,2',
        ]);
        if ($validator->fails()) {
            return $validator->messages();
        }
    }

    public function get_filtred_mount_route_for_admin(Request $request)
    {
        if ($auth = PermissionService::authorize('mount_massive', 'show')) return $auth;

        $mount_id = $request->filter_id;
        
        // Get articles through the article_mount pivot table
        $filtred_articles_by_mount = \App\Models\Guide\Article::whereHas('mount_masiv', function ($query) use ($mount_id) {
                $query->where('mounts.id', '=', $mount_id);
            })
            ->where('category', '=', 'mount_route')
            ->get();
        
        return $filtred_articles_by_mount;
    }

    public function local_mount_validate($data)
    {
        $validator = Validator::make($data, [
            'text' => 'required',
            'title' => 'required',
            'short_description' => 'required | max:190',
        ]);
        if ($validator->fails()) {
            return $validator->messages();
        }
    }
}
