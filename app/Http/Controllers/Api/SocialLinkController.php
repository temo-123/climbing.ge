<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Site_social_link;
use Validator;
use App\Services\SiteDataService;
use App\Services\PermissionService;

class SocialLinkController extends Controller
{
    public function get_site_social_links()
    {
        return SiteDataService::getSocialLinks();
    }
    
    public function add_site_social_links(Request $request)
    {
        if ($auth = PermissionService::authorize('site_data', 'edit')) return $auth;
        $data = $request->data;
        if (is_string($data)) {
            $data = json_decode($data, true);
        }
        $validate = $this->site_social_links_validate($data);

        if ($validate != null) {
            return($validate);
        }
        else{
            return SiteDataService::addSocialLink($data);
        }
    }

    public function del_site_social_links(Request $request)
    {
        if ($auth = PermissionService::authorize('site_data', 'edit')) return $auth;
        return SiteDataService::deleteSocialLink($request->link_id);
    }

    private function site_social_links_validate($data)
    {
        $validator = Validator::make($data, [
            // rendered as <a href> in every footer: http(s) only
            'url' => ['required', 'string', 'max:255', 'url', 'regex:/^https?:\/\//i'],
        ]);
        if ($validator->fails()) {
            return $validator->messages();
        }
    }
}
