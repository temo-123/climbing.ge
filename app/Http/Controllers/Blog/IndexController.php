<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\SeoService;

class IndexController extends Controller
{
    public function index(Request $request)
    {
        if (view()->exists('blog.index')) {
            // 301 for moved / misspelt URLs, 404 for missing records and unknown paths (SeoService::respond)
            return SeoService::respond('blog.index', (new SeoService())->forBlog($request));
        }
        abort(404);
    }
}
