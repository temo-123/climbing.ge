<?php

namespace App\Http\Controllers\Summit;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\SeoService;

class IndexController extends Controller
{
    public function index(Request $request, $any = null)
    {
        // 301 for moved / misspelt URLs, 404 for missing records and unknown paths (SeoService::respond)
            return SeoService::respond('summit.index', (new SeoService())->forSummit($request));
    }
}
