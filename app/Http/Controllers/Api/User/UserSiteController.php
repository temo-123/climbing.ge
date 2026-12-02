<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\User\User_site;

/**
 * Website links on the signed-in user's own profile. Every action is scoped to
 * the caller's rows — another user's link can't be read, changed or deleted here.
 */
class UserSiteController extends Controller
{
    // http(s) only: the links are rendered as <a href> on public profiles,
    // so javascript: / data: URLs must never be stored
    const URL_RULES = ['required', 'string', 'max:255', 'url', 'regex:/^https?:\/\//i'];

    private function own($id)
    {
        return User_site::where('id', $id)->where('user_id', auth()->id())->first();
    }

    public function index()
    {
        return User_site::where('user_id', auth()->id())->get();
    }

    public function store(Request $request)
    {
        $request->validate(['data.url' => self::URL_RULES]);

        $new_site = new User_site;
        $new_site['url'] = $request->data['url'];
        $new_site['user_id'] = auth()->id();
        $new_site->save();
    }

    public function show($id)
    {
        return $this->own($id) ?? response()->json(['message' => 'Not found'], 404);
    }

    public function update(Request $request, $id)
    {
        $request->validate(['editing_data.url' => self::URL_RULES]);

        $site = $this->own($id);
        if (!$site) return response()->json(['message' => 'Not found'], 404);

        $site['url'] = $request->editing_data['url'];
        $site->save();
    }

    public function destroy($id)
    {
        $site = $this->own($id);
        if (!$site) return response()->json(['message' => 'Not found'], 404);
        $site->delete();
    }
}
