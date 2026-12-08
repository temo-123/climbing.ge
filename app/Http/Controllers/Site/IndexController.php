<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\SeoService;

class IndexController extends Controller
{
    public function index(Request $request)
    {
        if (view()->exists('site.index')) {
            // 301 for moved / misspelt URLs, 404 for missing records and unknown paths (SeoService::respond)
            return SeoService::respond('site.index', (new SeoService())->forSite($request));
        }
        abort(404);
    }
}
