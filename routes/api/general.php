<?php

use Illuminate\Support\Facades\Route;

/*
*   Guidbook and Ploducts Search routes
*/

/*
*   Login verify routes
*/
Route::middleware(['auth:sanctum', 'banned'])->group(function () {
    Route::post('/upload/editor-image', 'Api\EditorImageController@upload');
});

// One-click "unsubscribe from all notification e-mails" (link + List-Unsubscribe in every notification mail;
// public, the HMAC identifies the user) — docs/FUNCTIONS_DOCS/user/notification_mute.md
Route::get('/notifications/unsubscribe/{user_id}/{hash}', 'Api\User\UnsubscribeController@show')->whereNumber('user_id')->middleware('throttle:30,1');
Route::post('/notifications/unsubscribe/{user_id}/{hash}', 'Api\User\UnsubscribeController@update')->whereNumber('user_id')->middleware('throttle:30,1');

// Report user-generated content (App Store 1.2; public — guests too, sanctum user resolved optionally)
// docs/FUNCTIONS_DOCS/user/content_reports.md
Route::post('/content_report', 'Api\ContentReportController@store')->middleware('throttle:content_report');

// Strava OAuth return (public: the browser arrives without a token; `state` identifies the user)
Route::get('/strava/callback', 'Api\StravaCallbackController@callback')->middleware('throttle:20,1');

/*
*   Editing routes
*/
// Legacy search endpoints (backward compatibility)
Route::post('/productSearch/{query_request}', 'Api\SearchController@productSearch')->middleware('throttle:search');
Route::post('/articleSearch/{query_request}', 'Api\SearchController@articleSearch')->middleware('throttle:search');
Route::post('/filmSearch/{query_request}', 'Api\SearchController@filmSearch')->middleware('throttle:search');

// Unified search endpoints with locale + fuzzy "maybe you mean" support
Route::post('/search/suggest', 'Api\SearchController@suggest')->middleware('throttle:search');
Route::post('/guide/search', 'Api\SearchController@guideSearch')->middleware('throttle:search');
Route::post('/shop/search', 'Api\SearchController@shopSearch')->middleware('throttle:search');
Route::post('/blog/search', 'Api\SearchController@blogSearch')->middleware('throttle:search');
Route::post('/summit/search', 'Api\SearchController@summitSearch')->middleware('throttle:search');

// Canvas image save route
// signed-in, verified users only (was public: anyone could fill the disk with 10 MB uploads)
Route::post('/save-canvas-image', 'Api\CanvasController@saveImage')->middleware(['auth:sanctum', 'banned', 'throttle:20,1']);

// Payment gateway availability (whether TBC credentials are set in .env)
Route::get('/payment/status', 'Api\PaymentStatusController@status');

// Public routes - no authentication required for viewing content
Route::group(['namespace'=>'Api'], function() {

    Route::controller(ServiceFollowing::class)->prefix('set_follow')->group( function() {
        Route::post('/{service_id}', 'follow')->middleware('throttle:public_form');
        Route::delete('/del_follower/{id}', 'del_follower');
    });

    // site social links: admins only (site_data:edit, checked in the controller) — these used to be public
    Route::controller(SocialLinkController::class)->prefix('set_site_social_links')->middleware(['auth:sanctum', 'banned'])->group( function() {
        Route::post('/add_site_social_links', 'add_site_social_links');
        Route::delete('/del_site_social_links/{link_id}', 'del_site_social_links');
    });

    Route::controller(SocialLinkController::class)->prefix('get_site_social_links')->group( function() {
        Route::get('/get_site_social_links', 'get_site_social_links');
    });

    Route::controller(AppsLinkController::class)->prefix('get_apps_links')->group( function() {
        Route::get('/get_all', 'get_all');
    });

    Route::controller(SiteDataController::class)->prefix('get_site_data')->group( function() {

        Route::get('/get_site_global_data', 'get_site_global_data');
        Route::get('/get_site_locale_data/{lang}', 'get_site_locale_data');

        Route::get('get_site_locale_data_for_site/{leng}', 'get_site_locale_data_for_site');
    });

    // admin only — these used to be public (anyone could rewrite the site's contacts / texts)
    Route::controller(SiteDataController::class)->prefix('set_site_data')->middleware(['auth:sanctum', 'banned'])->group( function() {
        Route::post('/edit_site_global_data', 'edit_site_global_data');

        Route::post('/add_site_local_data', 'add_site_local_data');
        Route::post('/edit_site_local_data/{id}/{leng}', 'edit_site_local_data');

        Route::get('/site_data_counts', 'site_data_counts');
    });
});