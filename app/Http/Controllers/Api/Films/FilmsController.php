<?php

namespace App\Http\Controllers\Api\Films;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Films\Film;
use App\Models\Films\Film_category;
use App\Models\Films\Favorite_film;

use App\Services\FilmService;
use Auth;

class FilmsController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        return Film::get();
    }

    public function get_films(Request $request)
    {
        $films = Film::where('published', '=', 1)->get();
        return FilmService::get_films_list_use_locale($films, $request->locale);
    }

    public function get_same_films(Request $request){
        // films have no category / tag link in the DB (films.category_id never existed → this was
        // a 500 on every film page): show other published films instead. {category_id} is ignored.
        $films = Film::where('published', '=', 1)->where('id', '!=', $request->film_id)->inRandomOrder()->limit(4)->get();
        return FilmService::get_films_list_use_locale($films, $request->locale);
    }

    public function get_film(Request $request){
        $film = Film::where('published', '=', 1)->where('url_title', '=', $request->url_title)->first();
        return FilmService::get_film_on_page_use_locale($film, $request->locale);
    }

    public function get_films_categories(Request $request){
        return Film_category::get();
    }

    public function get_films_top(Request $request)
    {
        if($request->top_film_type == 'get_most_liked_films'){
            $films_likes = [];
            
            foreach (Film::where('published', '=', 1)->get() as $film) {
                $likes_count = Favorite_film::where('film_id', '=', $film->id)->count();
                array_push(
                    $films_likes,
                    [
                        'film_lokes_count' => $likes_count,
                        'film_id' => $film->id,
                    ]
                );
            }
            // dd($films_likes);

            // $mostly_likes = array_search(max($films_likes), $films_likes);
            $mostly_likes = max($films_likes);
            // dd($mostly_likes);

            $bigest_film_id = 1;

            foreach ($films_likes as $l_film) {
                if($l_film['film_lokes_count'] == $mostly_likes){
                    $bigest_film_id = $l_film['film_id'];
                }
            }

            // return Film::where('published', '=', 1)->where('id', '=', $bigest_film_id)->first();

            $film = Film::where('published', '=', 1)->where('id', '=', $bigest_film_id)->get();
            return FilmService::get_films_list_use_locale($film, $request->locale);

        }
    }

    public function get_faworite_film_list(Request $request)
    {
        if (auth('sanctum')->user()) {
            $fav_film = Favorite_film::where('user_id', '=', auth('sanctum')->id())->get();
            $films = [];
            foreach ($fav_film as $film) {
                $global_films = Film::where('id', '=', $film->film_id)->where('published', '=', 1)->get();
                if ($global_films->isEmpty()) continue;
                $f_film = FilmService::get_films_list_use_locale($global_films, $request->lang);
                array_push($films, $f_film[0]);
            }
            return $films;
        }
        else{
            return 'Plees login!';
        }
    }

    public function films_search(Request $request)
    {
        if ($query != "") {
            $count_articles = 0;
            // $count_articles = Film::where('published', '=', 1)->Where('url_title', 'LIKE', '%'.$query.'%')->count();
            // dd($count_articles);
            if ($count_articles > 0) {
                // $global_articles = Article::
                //                             where('published', '=', 1)->
                //                             where('category', '!=', 'news')->
                //                             where('category', '!=', 'security')->
                //                             where('category', '!=', 'event')->
                //                             where('category', '!=', 'partner')->
                //                             Where('url_title', 'LIKE', '%'.$query.'%')->
                //                             get();
                // $articles = GetArticlesService::get_locale_article($global_articles);
                // return $articles;
            }
            else {
                return '0 articles is fined. Try to search again !';
            }
        }
        else {
            return 'No Details found. Try to search again !';
        }
    }
}
