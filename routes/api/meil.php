<?php

use Illuminate\Support\Facades\Route;

Route::group(['namespace'=>'Api\Meil'], function() {
    /*
    *   Mails routes
    */
    Route::apiResource('/message', 'MessageController')->only(['store'])->middleware('throttle:public_form');

    /*
    *   Editing routes
    */
    // FollowingNotification removed: public, unused and a spam relay to the site admins' inbox
});
