<?php

namespace App\Http\Controllers\Api\User\Admin\Films;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Films\Film;
use App\Models\Films\Film_category;
use App\Models\Films\Favorite_film;

use App\Services\FilmService;
use App\Services\PermissionService;
use Auth;

class FilmsController extends Controller
{
    public function index()
    {
        if ($auth = PermissionService::authorize('film', 'show')) return $auth;
        return Film::get();
    }

    public function get_films_categories(Request $request){
        return Film_category::get();
    }

    public function add_to_faworite(Request $request)
    {
        // dd(Auth::user());
        if (Auth::user()) {
            if(Favorite_film::where('user_id', '=', Auth::user()->id)->where('film_id', '=', $request->film_id)->count() > 0){
                return 'this film are in faworite';
            }
            else{
                $faworit = new Favorite_film();
            
                $faworit['user_id'] = Auth::user()->id;
                $faworit['film_id'] = $request->film_id;
                
                $faworit -> save();

                return 'film eded socsesful';
            }
        }
        else{
            return 'Plees login!';
        }
    }

    public function get_faworite_film_list(Request $request)
    {
        if (Auth::user()) {
            $fav_film = Favorite_film::where('user_id', '=', Auth::user()->id)->get();
            $films = [];
            foreach ($fav_film as $film) {
                $global_films = Film::where('id', '=', $film->film_id)->get();
                $f_film = FilmService::get_films_list_use_locale($global_films, $request->lang);
                array_push($films, $f_film[0]);
            }
            return $films;
        }
        else{
            return 'Plees login!';
        }
    }

    public function del_from_faworite(Request $request)
    {
        if (Auth::user()) {
            $fav_film = Favorite_film::where('user_id', '=', Auth::user()->id)->where('film_id', '=', $request->film_id)->first();
            $fav_film ->delete();
        }
        else{
            return 'Plees login!';
        }
    }

}
