<?php

use Illuminate\Support\Facades\Route;

Route::group(['namespace'=>'Api\User\Admin\User', 'middleware'=>['auth:sanctum', 'banned']], function() {

    Route::prefix('set_task')->group( function() {
        Route::controller(TaskController::class)->group( function() {
            Route::post('/create_task', 'create_task');
            Route::post('/update_task/{task_id}', 'update_task');
            Route::post('/update_task_status/{task_id}', 'update_task_status');

            Route::delete('/del_task/{task_id}', 'del_task');
        });

        Route::controller(TaskCategoryController::class)->prefix('set_task_category')->group( function() {
            Route::post('/create_task_category', 'create_task_category');
            Route::post('/update_task_category/{task_category_id}', 'update_task_category');

            Route::delete('/del_task_category/{task_category_id}', 'del_task_category');
        });
    });

    // Content reports (App Store 1.2) — docs/FUNCTIONS_DOCS/user/content_reports.md
    Route::controller(\App\Http\Controllers\Api\User\Admin\User\ContentReportAdminController::class)->prefix('set_content_report')->group(function() {
        Route::get('/list', 'list');
        Route::post('/handle/{report_id}', 'handle')->whereNumber('report_id');
    });

    // Mail page → Supervisor test — docs/FUNCTIONS_DOCS/user/mail_queue_test.md
    Route::controller(MailQueueTestController::class)->prefix('set_mail_queue_test')->group(function() {
        Route::post('/run', 'run')->middleware('throttle:6,1');
    });

    Route::controller(BanController::class)->prefix('set_user')->group(function() {
        Route::get('/get_ban_status/{user_id}', 'get_ban_status');
        Route::post('/create_ban/{user_id}', 'create_ban');
        Route::delete('/remove_ban/{user_id}', 'remove_ban');
    });

    Route::controller(AppsLinkController::class)->prefix('set_apps_links')->group(function() {
        Route::get('/get_all', 'get_all');
        Route::post('/create', 'create');
        Route::post('/update/{id}', 'update');
        Route::delete('/del/{id}', 'delete');
    });

    Route::controller(CoefficientController::class)->prefix('set_coefficient')->group(function() {
        Route::get('/get_all', 'get_all');
        Route::get('/get_coefficient/{id}', 'get_coefficient');
        Route::post('/create', 'create');
        Route::post('/update/{id}', 'update');
        Route::delete('/del/{id}', 'delete');
    });

    Route::controller(UsersController::class)->prefix('set_user')->group( function() {
        Route::get('/get_auth_user_permissions', 'get_auth_user_permissions');
        Route::get('/get_auth_user_data', 'get_auth_user_data');
        Route::get('/get_user_data/{user_id}', 'get_user_data');
        Route::get('/get_user_overview/{user_id}', 'get_user_overview');
        Route::get('/get_user_stats', 'get_user_stats');   // guidebook dashboard → Users
        Route::get('/get_all_users', 'get_all_users');
        Route::post('/create_user', 'create_user_by_admin');

        Route::get('/get_worker_users', 'get_worker_users');
        Route::post('/reset_password/{user_id}', 'reset_password');
        Route::post('/verify_user/{user_id}', 'verify_user');
        Route::post('/resend_verification/{user_id}', 'resend_verification');
        Route::post('/update_user_info/{user_id}', 'update_user_info');

        Route::get('/post_user/{user_id}', 'get_post_user');
        Route::delete('/del_user/{user_id}', 'del_user');
        Route::post('/bulk_delete', 'bulk_delete');

        Route::controller(UserNotificationsController::class)->prefix('set_notifications')->group( function() {
            Route::get('/get_notification_items/{category}', 'get_notification_items');
            Route::get('/get_notification_preview/{category}', 'get_notification_preview');
            Route::post('/send_user_favorites_notification/{category}', 'send_user_favorites_notification')->middleware('throttle:10,1');
        });
    });

    Route::controller(MultimediaController::class)->prefix('set_multimedia')->group( function() {
        Route::get('/get_images_folder_structure', 'getImagesFolderStructure');
        Route::post('/upload_images', 'uploadImages');
        Route::delete('/delete_items', 'deleteItems');
        Route::post('/create_folder', 'createFolder');
        Route::get('/get_file_metadata', 'getFileMetadata');
        Route::get('/search', 'search');
    });

    // Admin SEO dashboard — Search Console data + content quality (docs/FUNCTIONS_DOCS/user/seo_dashboard.md)
    // Notifications → Seasonal campaigns (docs/FUNCTIONS_DOCS/user/seasonal_campaigns.md)
    Route::controller(SeasonalCampaignController::class)->prefix('set_seasonal_campaign')->group(function () {
        Route::get('/list', 'index');
        Route::post('/store', 'store');
        Route::post('/update/{id}', 'update');
        Route::post('/toggle/{id}', 'toggle');
        Route::delete('/delete/{id}', 'destroy');
        Route::get('/preview/{id}', 'preview');
        Route::get('/candidates', 'candidates');
        Route::post('/send_test/{id}', 'send_test')->middleware('throttle:10,1');
        Route::post('/run/{id}', 'run')->middleware('throttle:10,1');
    });

    Route::controller(SeoDashboardController::class)->prefix('set_seo')->group(function () {
        Route::get('/status', 'status');
        Route::get('/overview', 'overview');
        Route::get('/pages', 'pages');
        Route::get('/page_queries/{url_hash}', 'page_queries');
        Route::get('/content_quality', 'content_quality');
        Route::post('/sync', 'sync');
    });

    Route::controller(DatabaseController::class)->prefix('set_database')->group(function () {
        Route::get('/table_stats', 'getTableStats');
        Route::post('/fix_issue', 'fixIssue');
        Route::post('/fix_all_issues', 'fixAllIssues');
        Route::get('/issue_rows/{key}', 'getIssueRows');
    });

    Route::controller(AdminAlertsController::class)->prefix('set_admin_alerts')->group(function () {
        Route::get('/summary', 'summary');
        Route::post('/mark_viewed', 'mark_viewed');
    });

    Route::controller(NotificationAnalyticsController::class)->prefix('set_notification_analytics')->group(function () {
        Route::get('/summary', 'get_summary');
        Route::get('/volume_over_time/{period}', 'get_volume_over_time');
        Route::get('/breakdown_by_key', 'get_breakdown_by_key');
        Route::get('/breakdown_by_content_type', 'get_breakdown_by_content_type');
        Route::get('/preference_adoption', 'get_preference_adoption');
        Route::get('/recent', 'get_recent');
        Route::get('/registered_subscribers', 'get_registered_subscribers');
        Route::get('/guest_followers', 'get_guest_followers');
        Route::delete('/guest_followers/{id}', 'del_guest_follower');
        Route::post('/guest_followers/bulk_delete', 'bulk_delete_guest_followers');
        Route::post('/subscribers/{user_id}/verify', 'verify_subscriber');
        Route::post('/subscribers/{user_id}/subscribe_all', 'subscribe_all');
        Route::get('/failed_jobs', 'get_failed_jobs');
        Route::post('/failed_jobs/retry_all', 'retry_all_failed_jobs');
        Route::post('/failed_jobs/{id}/retry', 'retry_failed_job');
        Route::delete('/failed_jobs/{id}', 'del_failed_job');
        Route::post('/failed_jobs/bulk_delete', 'bulk_delete_failed_jobs');
    });

    Route::controller(RolesController::class)->prefix('set_role')->group( function() {
        Route::apiResource('/', 'RolesController')->only(['index']);

        Route::get('get_editing_role/{role_id}', 'get_editing_role');
        Route::get('get_editing_role_permissions/{role_id}', 'get_editing_role_permissions');

        Route::get('get_user_permissions/{user_id}', 'get_user_permissions');
        Route::post('/create_role', 'create_role');
        Route::post('/edit_role/{role_id}', 'edit_role');
        Route::delete('/del_role/{role_id}', 'del_role');
        Route::post('/edit_permissions_and_role/{user_id}', 'edit_permissions_and_role');
        Route::delete('/del_user_pemisino/{permission_id}/{user_id}', 'del_user_pemisino');
        Route::post('/sync_admin_permissions', 'sync_admin_permissions');
        Route::post('/bulk_delete', 'bulk_delete');
    });
    Route::get('/parmisions_list', 'RolesController@get_parmisions_list');

    Route::controller(PermissionsController::class)->prefix('set_permission')->group(function() {
        Route::get('get_parmisions_for_role/{role_id}', 'get_parmisions_for_role');
        Route::post('store', 'store');
        Route::delete('destroy/{id}', 'destroy');
        Route::post('bulk_delete', 'bulk_delete');
    });

    Route::controller(ExportController::class)->prefix('set_export')->group(function() {
        Route::get('/categories', 'getUniqueCategories');
        Route::get('/articles/{category}', 'getArticlesByCategory');
        Route::post('/articles_pdf', 'exportArticlesPdf');
        Route::post('/articles_csv', 'exportArticlesCsv');
        Route::post('/routes_csv', 'exportRoutesCsv');
    });
});

Route::group(['namespace'=>'Api\User', 'middleware'=>['auth:sanctum', 'banned']], function() {
    Route::controller(SummitController::class)->prefix('get_user_ascents')->group(function() {
        Route::get('/get_all_my_ascents', 'get_all_my_ascents');
        Route::post('/update_ascent/{id}', 'update_ascent');
        Route::delete('/del_ascent/{id}', 'del_ascent');
        Route::post('/bulk_delete', 'bulk_delete');
    });

    // GPS track of an own summit ascent (GPX upload / Strava import) — docs/SUMMIT.md
    Route::controller(SummitTrackController::class)->prefix('summit_track')->group(function() {
        Route::get('/{ascent_id}', 'get_track');
        Route::post('/gpx/{ascent_id}', 'upload_gpx')->middleware('throttle:20,1');
        Route::post('/strava/{ascent_id}', 'import_strava')->middleware('throttle:20,1');
        Route::delete('/{ascent_id}', 'delete_track');
    });

    Route::controller(StravaController::class)->prefix('strava')->group(function() {
        Route::get('/status', 'status');
        Route::get('/connect_url', 'connect_url');
        Route::get('/activities', 'activities')->middleware('throttle:30,1');
        Route::delete('/disconnect', 'disconnect');
    });

    Route::controller(UserDonationController::class)->prefix('get_user_donations')->group(function() {
        Route::get('/my_donations', 'my_donations');
    });
});

Route::group(['namespace'=>'Api\User\Admin\Guide', 'middleware'=>['auth:sanctum', 'banned']], function() {
    Route::controller(TeamMemberController::class)->prefix('set_user/team')->group(function() {
        Route::post('/edit_member_status/{id}', 'edit_member_status');
    });
});
