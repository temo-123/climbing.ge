<?php

use Illuminate\Support\Facades\Route;

Route::group(['namespace'=>'Api\User', 'middleware'=>['auth:sanctum', 'banned']], function() {

    Route::prefix('get_task')->group( function() {
        Route::controller(TaskController::class)->group( function() {
            Route::get('/get_all_tasks', 'get_all_tasks');
            Route::get('/get_user_tasks', 'get_user_tasks');
            Route::get('/get_task_data/{task_id}', 'get_task_data');
        });
    });

    Route::apiResource('/user_site', 'UserSiteController');

    Route::controller(UsersController::class)->prefix('user')->group( function() {
        Route::post('/user_image_update/{user_id}', 'user_image_update');
        Route::post('/update_password', 'update_password');
    });

    Route::controller(UsersController::class)->prefix('get_user')->group( function() {
        Route::get('/get_auth_user_permissions', 'get_auth_user_permissions');
        Route::get('/get_auth_user_data', 'get_auth_user_data');
        Route::get('/get_user_data/{user_id}', 'get_user_data');
        Route::get('/get_all_users', 'get_all_users');

        Route::get('/get_worker_users', 'get_worker_users');

        Route::get('/post_user/{user_id}', 'get_post_user');

        Route::controller(UserNotificationsController::class)->prefix('get_notifications')->group( function() {
            // Editing routes moved to adminAction.php
        });

        Route::controller(TeamMemberController::class)->prefix('get_team')->group( function() {
            Route::get('/get_member_status/{id}', 'get_member_status');
            
            Route::get('/get_team_members', 'get_team_members');
            // Route::get('/get_team_member/{id}', 'get_team_member');
        });
    });

    Route::controller(FaworitesController::class)->prefix('get_faworite')->group( function() {
        Route::get('/get_faworite_outdoor_region', 'get_faworite_outdoor_region');
        Route::get('/get_interested_events', 'get_interested_events');
        Route::get('/get_interested_event_ids', 'get_interested_event_ids');
        Route::get('/check_interested_status/{event_id}', 'check_interested_status');
        Route::get('/check_favorite_status/{article_id}', 'check_favorite_status');
        Route::get('/get_favorite_article_ids', 'get_favorite_article_ids');
        Route::get('/get_favorite_articles', 'get_favorite_articles');
    });

    Route::controller(FaworitesController::class)->prefix('set_faworite_by_user')->group( function() {
        Route::post('/add_to_interested_events', 'add_to_interested_events');
        Route::post('/add_to_favorite_outdoor_area/{article_id}', 'add_to_favorite_outdoor_area');
    });

    Route::controller(FaworitesController::class)->prefix('set_faworite')->group( function() {
        Route::delete('/del_interested_event/{favoryte_ivent_if}', 'del_interested_event');
        Route::delete('/del_favorite_outdoor_area/{favorite_outdoor_id}', 'del_favorite_outdoor_area');
    });


    Route::controller(DashboardOverviewController::class)->prefix('get_dashboard')->group( function() {
        Route::get('/get_my_overview', 'get_my_overview');
        Route::get('/get_admin_overview', 'get_admin_overview');
    });

    Route::controller(UserOptionController::class)->prefix('get_options')->group( function() {
        Route::get('/get_selected_user_data/{user_id}', 'get_selected_user_data');
        Route::get('/get_user_notification_data', 'get_user_notification_data');
        Route::post('/user_info_update/{user_id}', 'user_info_update');
        Route::post('/complete_profile', 'complete_profile');   // docs/FUNCTIONS_DOCS/user/profile_completion.md
        Route::post('/update_user_notification_data', 'update_user_notification_data');
        Route::get('/get_preferences', 'get_preferences');
        Route::post('/update_preferences', 'update_preferences');
        // mobile app: last offline-guidebook download time (server sets it) / clear it
        Route::post('/offline_download', 'set_offline_download');
        Route::delete('/offline_download', 'clear_offline_download');
    });

    Route::get('/get_countries', [\App\Http\Controllers\Api\Shop\ShipedRegionController::class, 'get_all_shiped_regions']);

    Route::controller(UserAdresesController::class)->group( function() {
        Route::get('/get_user_adreses', 'get_user_adreses');
        Route::post('/get_editing_adres/{adres_id}', 'get_editing_adres');
        Route::get('/get_activ_adres/{adres_id}', 'get_activ_adres');
        Route::post('/add_user_adreses', 'add_user_adreses');
        Route::post('/edit_adres/{adres_id}', 'edit_adres');
        Route::post('/set_default_adres/{adres_id}', 'set_default_adres');
        Route::delete('/del_user_adreses/{adres_id}', 'del_user_adreses');
    });

    Route::controller(\App\Http\Controllers\Api\User\MailCheckController::class)->group(function () {
        Route::get('/mail/unread_count', 'get_unread_count');
        Route::get('/mail/recent_messages', 'get_recent_messages');
        Route::get('/mail/folders', 'get_folders');
        Route::get('/mail/accounts', 'get_accounts');
        Route::get('/mail/message/{uid}', 'get_message');
    });

    Route::controller(\App\Http\Controllers\Api\User\UserFollowController::class)->prefix('set_user_follow')->group(function () {
        Route::post('/follow/{user_id}', 'follow');
        Route::delete('/unfollow/{user_id}', 'unfollow');
        Route::get('/follow_status/{user_id}', 'follow_status');
    });

    // Blocking users (App Store 1.2) — docs/FUNCTIONS_DOCS/user/user_blocks.md
    Route::controller(\App\Http\Controllers\Api\User\UserBlockController::class)->prefix('user_block')->group(function () {
        Route::get('/list', 'list');
        Route::post('/block/{user_id}', 'block')->whereNumber('user_id');
        Route::delete('/unblock/{user_id}', 'unblock')->whereNumber('user_id');
    });

    Route::controller(\App\Http\Controllers\Api\User\UserTrainingSyncController::class)->prefix('user_training')->group(function () {
        Route::post('/sync', 'sync');
        Route::get('/summary', 'summary');
    });

    // Training app: feedback → adaptive next session (docs/FUNCTIONS_DOCS/training/adaptive_planner.md)
    Route::controller(\App\Http\Controllers\Api\User\Training\TrainingFeedbackController::class)->prefix('user_training')->group(function () {
        Route::post('/feedback', 'store');
        Route::get('/feedback', 'index');
        Route::get('/next_recommendation', 'next');
        Route::post('/recommendations/{id}/status', 'status')->whereNumber('id');
    });

    // Training app: paid categories (docs/FUNCTIONS_DOCS/training/paid_categories.md)
    Route::controller(\App\Http\Controllers\Api\User\Training\TrainingSubscriptionController::class)->prefix('user_training')->group(function () {
        Route::get('/entitlements', 'entitlements');
        Route::post('/payments/checkout', 'checkout');
        Route::post('/payments/trial', 'trial');
        Route::post('/payments/google_play/verify', 'google_play_verify');
        Route::get('/payments/{id}/status', 'status')->whereNumber('id');
    });

    Route::controller(\App\Http\Controllers\Api\User\PartnerOrganizationController::class)->prefix('partner_organization')->group(function () {
        Route::get('/my_status', 'my_status');
    });
});
