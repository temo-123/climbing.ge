<?php

use Illuminate\Support\Facades\Route;

Route::group(['namespace'=>'Api\User\Admin\Films', 'middleware'=>['auth:sanctum', 'banned']], function() {
    /*
    *   Films routes
    */
    Route::apiResource('/set_films', 'FilmsController')->only(['index']);
    // public film reads live in get_films/* (the unprotected admin copies were removed)
    Route::get('/set_films/get_films_categories/{locale}', 'FilmsController@get_films_categories');

    Route::apiResource('film_tags', 'FilmTagsController')->only(['index', 'store', 'show', 'update', 'destroy']);
    // Route::apiResource('film_categories', 'FilmCategoryController');

    Route::get('/set_films/get_faworite_film_list', 'FilmsController@get_faworite_film_list');

    /*
    *   Editing routes
    */
    Route::post('/set_films/add_to_faworite', 'FilmsController@add_to_faworite');
    Route::delete('/set_films/del_from_faworite/{film_id}', 'FilmsController@del_from_faworite');
});
