<?php

use Illuminate\Support\Facades\Route;

Route::group(['namespace'=>'Api\User\Admin\Guide', 'middleware'=>['auth:sanctum', 'banned']], function() {

    // map editor: main pin + features of an article / region / mount / event (map_geometry.md)
    Route::controller(MapFeatureController::class)->prefix('set_map')->group( function() {
        Route::get('/features/{model}/{id}', 'show')->where('model', 'article|region|mount|event|site');
        Route::post('/features/{model}/{id}', 'save')->where('model', 'article|region|mount|event|site');
        Route::post('/import/{model}/{id}', 'import')->where('model', 'article|region|mount|event|site')->middleware('throttle:20,1');
    });

    Route::controller(ArticleController::class)->prefix('set_article')->group( function() {
        Route::post('/add_article/{category}', 'add_article');
        Route::post('/edit_article/{article_id}', 'edit_article');
        Route::delete('/del_article/{article_id}', 'del_article');
        Route::post('/bulk_delete', 'bulk_delete');
        Route::post('/bulk_publish', 'bulk_publish');
        Route::post('/bulk_unpublish', 'bulk_unpublish');
        Route::get('/get_editing_data/{id}', 'get_editing_data');


        Route::controller(ArticleGalleryController::class)->prefix('set_gallery_image')->group( function() {
            Route::get('/get_editing_images/{article_id}', 'get_editing_images');

            Route::delete('/del_image/{image_id}', 'del_image');
        });

        Route::controller(CommentController::class)->prefix('set_guide_comment')->group( function() {
            Route::get('/get_all_comments', 'get_all_comments');
            Route::get('/get_user_comments', 'get_user_comments');
            Route::get('/get_article_comments/{article_id}', 'get_article_comments');

            Route::get('/get_comments_complaints', 'get_comments_complaints');
            Route::get('/get_actyve_comment/{comment_id}', 'get_actyve_comment');

            // Route::post('/create_comment/{article_id}', 'create_comment');
            Route::post('/confirm_email/{email}', 'confirm_email');
            Route::post('/add_comment_complaint', 'add_comment_complaint');
            Route::post('/make_decision', 'make_decision');

            Route::post('/hide_comment/{comment_id}', 'hide_comment');
            Route::post('/admin_hide_comment/{comment_id}', 'admin_hide_comment');
            Route::post('/user_hide_comment/{comment_id}', 'user_hide_comment');
            Route::post('/user_show_comment/{comment_id}', 'user_show_comment');
            Route::post('/user_edit_comment/{comment_id}', 'user_edit_comment');
            Route::delete('/user_del_comment/{comment_id}', 'user_del_comment');
            Route::post('/user_bulk_del_comment', 'user_bulk_del_comment');

            Route::delete('/del_comment/{comment_id}', 'del_comment');
        });
    });

    Route::controller(OutdoorController::class)->prefix('set_outdoor')->group( function() {
        Route::get('/get_filtred_outdoor_spots_for_admin/{filter_id}', 'get_filtred_outdoor_spots_for_admin');
        Route::get('/get_filtred_outdoor_spots/{lang}/{filter_id}/{published}', 'get_filtred_outdoor_spots');

    });

    // tech tip categories (docs/FUNCTIONS_DOCS/guide/tech_tip_categories.md)
    Route::controller(TechTipCategoryController::class)->prefix('set_tech_tip_category')->group( function() {
        Route::get('/get_editing_category/{category_id}', 'get_editing_category');
        Route::post('/add_category', 'add_category');
        Route::post('/edit_category/{category_id}', 'edit_category');
        Route::delete('/del_category/{category_id}', 'del_category');
        Route::post('/bulk_delete', 'bulk_delete');
    });

    Route::controller(RegionController::class)->prefix('set_region')->group( function() {
        Route::post('/add_region', 'add_region');
        Route::get('/get_editing_region_data/{id}', 'get_editing_region_data');
        Route::post('/edit_region/{id}', 'edit_region');
        Route::delete('/del_region/{id}', 'del_region');
        Route::post('/bulk_delete', 'bulk_delete');
    });

    Route::controller(TeamMemberController::class)->prefix('set_team')->group( function() {
        Route::post('/edit_member_status/{id}', 'edit_member_status');
    });
    
    Route::controller(NonRegisteredCommenterController::class)->prefix('set_non_registered_commenter')->group(function() {
        Route::get('get_non_registered_commenter', 'get_non_registered_commenter');
        Route::delete('/del_non_registered_commenter/{id}', 'del_non_registered_commenter');
        Route::post('/bulk_delete', 'bulk_delete');
    });

    Route::controller(GeneralInfoController::class)->prefix('set_general_info')->group( function() {
        Route::post('/add_general_info', 'add_general_info');
        Route::get('/get_editing_general_info/{id}', 'get_editing_general_info');
        Route::post('/edit_general_info/{id}', 'edit_general_info');
        Route::delete('/del_general_info/{id}', 'del_general_info');

        // Action tracking routes
        Route::post('/track_action', 'track_action');
        Route::get('/get_action_stats', 'get_action_stats');
    });

    Route::controller(EventController::class)->prefix('set_event')->group( function() {
        Route::post('/add_event', 'add_event');
        Route::get('/get_editing_event/{event_id}', 'get_editing_event');
        Route::post('/edit_event/{event_id}', 'edit_event');
        Route::delete('/del_event/{event_id}', 'del_event');
        Route::post('/bulk_delete', 'bulk_delete');
        Route::post('/bulk_publish', 'bulk_publish');
        Route::post('/bulk_unpublish', 'bulk_unpublish');
    });

    Route::controller(MountController::class)->prefix('set_mount')->group( function() {
        Route::post('/edit_mount_massive/{mount_id}', 'edit_mount_massive');
        Route::post('/add_mount_massive', 'add_mount_massive');

        Route::get('/get_filtred_mount_route_for_admin/{filter_id}', 'get_filtred_mount_route_for_admin');

        Route::get('/get_editing_mount_massive_data/{mount_id}', 'get_editing_mount_massive_data');
        Route::delete('/del_mount_massive/{mount_id}', 'del_mount_massive');
        Route::post('/bulk_delete', 'bulk_delete');
        Route::post('/bulk_publish', 'bulk_publish');
        Route::post('/bulk_unpublish', 'bulk_unpublish');
    });

    Route::controller(MountRouteController::class)->prefix('set_mount_route')->group( function() {
        Route::delete('/del_mount_route_image/{image_id}', 'del_mount_route_image');
    });


    Route::get('/set_bisnes/get_bisnes_stats/{bisnes_id}', [\App\Http\Controllers\Api\User\Admin\Guide\BusinessStatsController::class, 'get_bisnes_stats']);

    Route::controller(LocalBisnesController::class)->prefix('set_bisnes')->group( function() {
        Route::post('/edit_local_bisnes/{bisnes_id}', 'edit_local_bisnes');

        Route::get('/get_editing_local_bisnes_info/{bisnes_id}', 'get_editing_local_bisnes_info');
        Route::get('/get_bisnes_article_relations/{bisnes_id}', 'get_bisnes_article_relations');
        Route::post('/add_local_bisnes', 'add_local_bisnes');
        Route::delete('/del_local_bisnes/{bisnes_id}', 'del_local_bisnes');
        Route::post('/bulk_delete', 'bulk_delete');
        Route::post('/bulk_publish', 'bulk_publish');
        Route::post('/bulk_unpublish', 'bulk_unpublish');
        Route::delete('/del_bisnes_article_relation/{article_id}/{bisnes_id}', 'del_bisnes_article_relation');
        Route::delete('/del_local_bisnes_image/{image_id}', 'del_local_bisnes_image');
        Route::get('/get_article_categories', 'get_article_categories');
        Route::post('/check_article_relation_capacity', 'check_article_relation_capacity');
        Route::post('/get_article_relations_overview', 'get_article_relations_overview');
        Route::get('/get_local_bisneses_list', 'get_local_bisneses_list');
        Route::get('/get_article_bisnes_relations/{article_id}', 'get_article_bisnes_relations');
        Route::post('/set_article_bisnes_relations', 'set_article_bisnes_relations');
    });

    Route::controller(DonationController::class)->prefix('set_donation_admin')->group( function() {
        Route::get('/get_all_donations', 'get_all_donations');
        Route::get('/get_donation/{id}', 'get_donation');
        Route::post('/update_status/{id}', 'update_status');
        Route::delete('/del_donation/{id}', 'del_donation');
        Route::post('/bulk_delete', 'bulk_delete');
    });

    Route::controller(HeadSliderController::class)->prefix('set_head_slider')->group( function() {
        Route::post('/add_slide', 'add_slide');
        Route::post('/edit_slide/{slide_id}', 'edit_slide');
        Route::get('/get_editing_slide/{slide_id}', 'get_editing_slide');
        Route::post('/reorder_slides', 'reorder_slides');
        Route::delete('/del_slide/{slide_id}', 'del_slide');
    });

    Route::controller(SectorController::class)->prefix('set_sector')->group( function() {
        Route::post('/add_sector', 'add_sector');
        Route::post('/edit_sector/{sector_id}', 'edit_sector');
        Route::delete('/del_sector/{sector_id}', 'del_sector');
        Route::post('/bulk_delete', 'bulk_delete');
        Route::post('/bulk_publish', 'bulk_publish');
        Route::post('/bulk_unpublish', 'bulk_unpublish');
        Route::delete('/del_sector_image_from_db/{image_id}', 'del_sector_image_from_db');
        Route::post('/replace_sector_image/{image_id}', 'replace_sector_image');
        Route::post('/routes_sequence', 'routes_sequence');
        Route::post('/save_sector_sequence', 'save_sector_sequence');
        Route::get('/get_sector_editing_data/{sector_id}', 'get_sector_editing_data');
        Route::get('/get_filtred_ice_sectors_for_admin/{filter_id}', 'get_filtred_ice_sectors_for_admin');

        Route::controller(SectorLocalImagesController::class)->prefix('set_sector_local_images')->group( function() {
            Route::post('/add_sector_local_image', 'add_sector_local_image');
            Route::post('/update_image/{image_id}', 'update_image');
            Route::get('/get_editing_locale_image/{image_id}', 'get_editing_locale_image');
            Route::get('/get_for_editor/{id}', 'get_for_editor');
            Route::delete('/del_image_sector_from_db/{image_id}/{sector_id}', 'del_image_sector_from_db');
            Route::delete('/del_locale_image/{image_id}', 'del_locale_image');
            Route::post('/bulk_delete', 'bulk_delete');
            Route::post('/save_canvas_data/{image_id}', 'save_canvas_data');
            Route::delete('/del_layout/{layout_id}', 'del_layout');
            Route::get('/get_editing_sectors/{image_id}', 'get_editing_sectors');
        });

        Route::controller(SpotRockController::class)->prefix('set_spot_rock_images')->group( function() {
            Route::delete('/del_spot_rock_image/{image_id}', 'del_spot_rock_image');
            // Canvas drawing on an existing spot rock image (no new image entity)
            Route::get('/get_for_editor/{id}', 'get_for_editor');
            Route::post('/save_drawing/{image_id}', 'save_drawing');
            Route::delete('/del_layout/{layout_id}', 'del_layout');
        });

        Route::controller(SpotRocksImageExtraDrawingController::class)->prefix('set_spot_rocks_image_extra_drawing')->group( function() {
            Route::get('/get_for_editor/{spot_rocks_image_id}', 'get_for_editor');
            Route::post('/save/{spot_rocks_image_id}', 'save');
            Route::delete('/delete/{spot_rocks_image_id}', 'delete');
        });

        Route::controller(SectorImageExtraDrawingController::class)->prefix('set_sector_image_extra_drawing')->group( function() {
            Route::get('/get_for_editor/{sector_image_id}', 'get_for_editor');
            Route::post('/save/{sector_image_id}', 'save');
            Route::delete('/delete/{sector_image_id}', 'delete');
        });

        Route::controller(SectorLocalImageExtraDrawingController::class)->prefix('set_sector_local_image_extra_drawing')->group( function() {
            Route::get('/get_for_editor/{sector_local_image_id}', 'get_for_editor');
            Route::post('/save/{sector_local_image_id}', 'save');
            Route::delete('/delete/{sector_local_image_id}', 'delete');
        });
    });

    Route::controller(RouteController::class)->prefix('set_route')->group( function() {
        Route::post('/add_route', 'add_route');
        Route::get('/get_route_editing_data/{route_id}', 'get_route_editing_data');
        Route::get('/get_sector_routes_drawing_data/{sector_id}', 'get_sector_routes_drawing_data');
        Route::post('/edit_route/{route_id}', 'edit_route');
        Route::post('/save_route_drawing', 'save_route_drawing');
        Route::delete('/del_sector_image_drawing/{sector_image_id}', 'del_sector_image_drawing');
        Route::delete('/del_route/{route_id}', 'del_route');
        Route::post('/bulk_delete', 'bulk_delete');

        Route::controller(RouteJsonController::class)->prefix('set_route_json')->group( function() {
            Route::post('/add_route_json', 'add_route_json');
            Route::post('/edit_route_json/{route_id}', 'edit_route_json');
            Route::delete('/del_route_json/{route_id}', 'del_route_json');
        });

        Route::controller(RoutesReitingController::class)->prefix('set_route_review')->group( function() {
            Route::get('/get_user_review', 'get_user_review');
            Route::get('/get_all_review', 'get_all_review');
            Route::get('/get_actyve_review/{review_id}', 'get_actyve_review');
            Route::get('/get_all_route_reviews/{route_id}', 'get_all_route_reviews');

            Route::post('/create_route_review/{route_id}', 'create_route_review');
            Route::post('/edit_route_review/{review_id}', 'edit_route_review');
            Route::post('/hide_route_review/{review_id}', 'hide_route_review');
            Route::post('/user_hide_review/{review_id}', 'user_hide_review');
            Route::post('/user_show_review/{review_id}', 'user_show_review');

            Route::delete('/del_route_review/{review_id}', 'del_route_review');
            Route::post('/bulk_del_route_review', 'bulk_del_route_review');
        });
    });

    Route::controller(PartnerPostController::class)->prefix('set_partner_post')->group(function () {
        Route::post('/create_partner_post', 'create_partner_post')->middleware('throttle:10,1');
        Route::get('/get_my_partner_posts', 'get_my_partner_posts');
        Route::delete('/del_my_partner_post/{post_id}', 'del_my_partner_post');
        Route::post('/hide_partner_post_admin/{post_id}', 'hide_partner_post_admin');
        Route::get('/get_partner_posts_admin', 'get_partner_posts_admin');
    });

    Route::controller(AreaConditionReportController::class)->prefix('set_area_report')->group(function () {
        Route::post('/create_area_report/{article_id}', 'create_area_report')->middleware('throttle:10,1');
        Route::delete('/del_my_area_report/{report_id}', 'del_my_area_report');
        Route::post('/hide_area_report_admin/{report_id}', 'hide_area_report_admin');
        Route::get('/get_area_reports_admin', 'get_area_reports_admin');
    });

    Route::controller(RouteAscentController::class)->prefix('set_route_ascent')->group(function () {
        Route::post('/create_route_ascent/{route_id}', 'create_route_ascent');
        Route::get('/get_my_route_ascents', 'get_my_route_ascents');
        Route::delete('/del_my_route_ascent/{ascent_id}', 'del_my_route_ascent');
        Route::get('/get_all_route_ascents_admin', 'get_all_route_ascents_admin');
        Route::delete('/del_route_ascent_admin/{ascent_id}', 'del_route_ascent_admin');
    });

    Route::controller(MtpAscentController::class)->prefix('set_mtp_ascent')->group(function () {
        Route::post('/create_mtp_ascent/{mtp_id}', 'create_mtp_ascent');
        Route::get('/get_my_mtp_ascents', 'get_my_mtp_ascents');
        Route::delete('/del_my_mtp_ascent/{ascent_id}', 'del_my_mtp_ascent');
        Route::get('/get_all_mtp_ascents_admin', 'get_all_mtp_ascents_admin');
        Route::delete('/del_mtp_ascent_admin/{ascent_id}', 'del_mtp_ascent_admin');
    });

    Route::controller(MtpReitingController::class)->prefix('set_mtp_review')->group(function () {
        Route::get('/get_all_mtp_reviews_admin', 'get_all_mtp_reviews_admin');
        Route::get('/get_actyve_mtp_review/{review_id}', 'get_actyve_mtp_review');
        Route::post('/create_mtp_review/{mtp_id}', 'create_mtp_review');
        Route::post('/edit_mtp_review/{review_id}', 'edit_mtp_review');
        Route::post('/hide_mtp_review/{review_id}', 'hide_mtp_review');
        Route::post('/user_hide_mtp_review/{review_id}', 'user_hide_mtp_review');
        Route::post('/user_show_mtp_review/{review_id}', 'user_show_mtp_review');
        Route::delete('/del_mtp_review/{review_id}', 'del_mtp_review');
        Route::post('/bulk_del_mtp_review', 'bulk_del_mtp_review');
    });

    Route::controller(MTPController::class)->prefix('set_mtp')->group( function() {
        Route::post('/mtp_add', 'mtp_add');
        Route::get('/get_editing_mtp/{mtp_id}', 'get_editing_mtp');
        Route::get('/get_mtps_for_sector/{sector_id}', 'get_mtps_for_sector');
        Route::post('/mtp_edit/{mtp_id}', 'mtp_edit');
        Route::delete('/del_mtp/{mtp_id}', 'del_mtp');
        Route::post('/bulk_delete', 'bulk_delete');

        Route::controller(MTPPitchController::class)->prefix('set_mtp_pitch')->group( function() {
            Route::post('/mtp_pitch_add', 'mtp_pitch_add');
            Route::get('/get_editin_pitch/{pitch_id}', 'get_editin_pitch');
            Route::get('get_mtp_pitchs_for_model/{mtp_id}', 'get_mtp_pitchs_for_model');
            Route::post('/mtp_pitch_edit/{pitch_id}', 'mtp_pitch_edit');
            Route::post('/pitchs_sequence', 'pitchs_sequence');
            Route::delete('/del_pitch/{pitch_id}', 'del_pitch');
            // Canvas drawing
            Route::post('/save_pitch_drawing', 'save_pitch_drawing');
            Route::delete('/del_pitch_drawing/{pitch_id}', 'del_pitch_drawing');
            Route::get('/get_pitch_jsons_for_sector_image', 'get_pitch_jsons_for_sector_image');
        });
    });

    Route::controller(LiveCameraController::class)->prefix('set_live_camera')->group( function() {
        // Route::get('/get_live_cameras', 'get_live_cameras');
        Route::get('/get_editing_live_camera/{id}', 'get_editing_live_camera');
        Route::get('/get_editing_live_camera_photos/{live_camera_id}', 'get_editing_live_camera_photos');
        // Route::get('/get_activ_live_camera/{id}', 'get_activ_live_camera');
        Route::post('/add_live_camera', 'add_live_camera');
        Route::post('/edit_live_camera/{id}', 'edit_live_camera');
        Route::delete('/del_live_camera/{id}', 'del_live_camera');
        Route::post('/preview_ubia_camera', 'preview_ubia_camera');
        Route::post('/get_camera_gallery', 'get_camera_gallery');
        Route::post('/upload_live_camera_photos', 'upload_live_camera_photos');
        Route::delete('/delete_live_camera_photo/{id}', 'delete_live_camera_photo');
        Route::post('/bulk_delete', 'bulk_delete');
        Route::post('/bulk_publish', 'bulk_publish');
        Route::post('/bulk_unpublish', 'bulk_unpublish');
    });
});
