<?php

namespace App\Http\Controllers\Films;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\SeoService;

class IndexController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        if (view()->exists('films.index')) {
            // 301 for moved / misspelt URLs, 404 for missing records and unknown paths (SeoService::respond)
            return SeoService::respond('films.index', (new SeoService())->forFilms($request));
    	}
    	abort(404);
    }
}
