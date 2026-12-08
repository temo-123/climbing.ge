<?php

namespace App\Http\Controllers;

use App\Services\Seo\IndexNowService;
use App\Services\Seo\LlmsTxtService;
use Illuminate\Http\Request;

/** Plain-text files generated per host: /llms.txt and the IndexNow key file. */
class SeoFilesController extends Controller
{
    public function llms(Request $request, LlmsTxtService $llms)
    {
        $text = $llms->forHost($request->getHost());
        abort_if($text === null, 404);
        return response($text, 200, [
            'Content-Type'  => 'text/markdown; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'X-Robots-Tag'  => 'noindex',   // for AI tools, not a search result of its own
        ]);
    }

    public function indexnow_key(string $key)
    {
        abort_unless(IndexNowService::key() !== null && hash_equals(IndexNowService::key(), $key), 404);
        return response($key, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
