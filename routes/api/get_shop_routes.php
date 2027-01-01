<?php

use Illuminate\Support\Facades\Route;

// Public routes - no authentication required for viewing content
Route::group(['namespace'=>'Api\Shop'], function() {
    Route::controller(ProductController::class)->prefix('get_product')->group( function() {
        Route::get('/get_products_for_index/{lang}', 'get_products_for_index');
        // all products incl. unpublished + sellers: admin only → set_product/get_all_products
        Route::get('/get_user_products', 'get_user_products')->middleware('auth:sanctum');

        Route::get('/get_product_options/{product_id}', 'get_product_options');
        Route::get('/get_current_products', 'get_current_products');
        
        Route::get('/get_products_by_ids', 'get_products_by_ids');
        Route::get('/get_local_products/{lang}', 'get_local_products');
        Route::get('/get_trainable_products/{lang}', 'get_trainable_products');
        Route::get('/get_donation_products/{lang}', 'get_donation_products');
        Route::get('/get_outlet_products/{lang}', 'get_outlet_products');
        Route::get('/get_local_product_in_page/{lang}/{url_title}', 'get_local_product_in_page');
        Route::get('/get_similar_product/{lang}/{product_id}', 'get_similar_product');
        Route::get('/get_product_price_interval', 'get_product_price_interval');
        Route::get('/get_user_favorite_products', 'get_user_favorite_products')->middleware('auth:sanctum');
        Route::get('/get_quick_product/{lang}/{product_id}', 'get_quick_product');

        Route::get('/get_local_saled_products/{lang}', 'get_local_saled_products');
        Route::get('/gallery/{product_id}', 'get_product_gallery');

        Route::controller(ProductBrandController::class)->prefix('get_brand')->group( function() {
            Route::get('/get_all_brands', 'get_all_brands');
            Route::get('/get_brand/{id}', 'get_brand');
        });

        Route::controller(ProductOptionController::class)->prefix('get_product_option')->group( function() {
            Route::get('/get_activ_product_options/{product_id}', 'get_activ_product_options');
        });

        Route::controller(ProductCategoryController::class)->prefix('get_product_category')->group( function() {
            Route::get('/get_all_product_category', 'get_all_product_category');
            Route::get('/get_category_menu', 'get_category_menu');

            Route::controller(ProductSubcategoryController::class)->prefix('get_subcategory')->group( function() {
                Route::get('/get_all_subcategories', 'get_all_subcategories');
                Route::get('/get_subcategories_for_category/{category_id}', 'get_subcategories_for_category');
                Route::get('/get_subcategory/{id}', 'get_subcategory');
            });
        });

        Route::controller(ProductFeedbackController::class)->prefix('get_product_feedback')->group( function() {
            Route::get('/get_product_feedbacks/{product_id}', 'get_product_feedbacks');
        });
    });

    Route::controller(ProductFeedbackController::class)->prefix('set_product_feedback_by_gest')->group( function() {
        Route::post('/create_feedback/{product_id}', 'create_feedback')->middleware('throttle:10,1');
        // the e-mail link of both reviews and comments confirms through set_guide_comment/confirm_email (signed)
    });

    // review page from the "order complete" email (shop /order_review/{id}/{token}); token = access
    Route::controller(OrderReviewController::class)->prefix('order_review')->group( function() {
        Route::get('/get/{order_id}', 'show')->middleware('throttle:30,1');
        Route::post('/save/{order_id}', 'save')->middleware('throttle:10,1');
    });

    Route::controller(UserTourReservationController::class)->prefix('set_user_reservation')->group( function() {
        Route::post('/create_reservation/{tour_id}', 'create_reservation')->middleware('throttle:10,1');
        // email confirmation page (shop /confirm_reservation/{id}/{token}); token in the body
        Route::post('/reservation_status/{reservation_id}', 'reservation_status')->middleware('throttle:30,1');
        Route::post('/verify_reservation/{reservation_id}', 'verify_reservation')->middleware('throttle:10,1');
    });
    // guest pages of a tour reservation — token = access (docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md)
    Route::controller(\App\Http\Controllers\Api\Shop\TourGuestController::class)->prefix('tour_guest')->group( function() {
        Route::get('/manage/{id}', 'manage')->middleware('throttle:30,1');
        Route::post('/request/{id}', 'add_request')->middleware('throttle:6,1');
        Route::get('/review/{id}', 'review_form')->middleware('throttle:30,1');
        Route::post('/review/{id}', 'save_review')->middleware('throttle:10,1');
        Route::get('/tour_reviews/{tour_id}', 'tour_reviews')->whereNumber('tour_id');
    });
    /*
    *   Tours and tour categories routes
    */
    Route::controller(TourController::class)->prefix('get_tour')->group( function() {
        Route::get('/get_tours_for_index/{lang}', 'get_tours_for_index');
        Route::get('/get_tours/{lang}', 'get_tours');
        Route::get('/get_all_tours/{lang}', 'get_all_tours'); // get_tours
        Route::get('/get_all_tours', 'get_all_tours');
        Route::get('/get_user_tours', 'get_user_tours')->middleware('auth:sanctum');
        Route::get('/get_similar_tours/{lang}/{tour_id}', 'get_similar_tours');
        Route::get('/get_tour/{lang}/{url_title}', 'get_tour');

        // Route::get('/get_editing_tour/{tour_id}', 'get_editing_tour');
        Route::get('/get_tour_images/{tour_id}', 'get_tour_images');
        Route::get('/get_tour_prices/{tour_id}', 'get_tour_prices'); // price calculator

        Route::get('/get_guide/{user_id}', 'get_guide');

        Route::controller(TourCategoryController::class)->prefix('get_category')->group( function() {
            Route::get('/get_all_categories', 'get_all_categories');
            Route::get('/get_category/{id}', 'get_category');
        });
    });

    Route::controller(ServicesController::class)->prefix('get_service')->group( function() {
        // Route::apiResource('/', 'ServicesController');
        Route::get('/get_services_for_index/{lang}', 'get_services_for_index');
        Route::get('/get_all_services', 'get_all_services');
        Route::get('/get_service_images/{service_id}', 'get_service_images');

        Route::get('/get_local_services/{lang}', 'get_local_services');
        Route::get('/get_similar_services/{lang}/{id}', 'get_similar_service');

        Route::get('/get_local_service_in_page/{lang}/{url_title}', 'get_local_service_in_page');
    });
    // Cart/favorite routes for this domain live in admin/set_shop_routes.php
    // (Api\User\Admin\Shop\CartController) — that file loads after this one,
    // so registering the same '/cart' apiResource here would only ever be
    // dead, silently-shadowed routes.

    // big-sale banners (running + starting within 7 days)
    Route::controller(SaleCampaignController::class)->prefix('get_sale_campaign')->group( function() {
        Route::get('/banners/{lang}', 'banners');
    });

    Route::controller(SaleCodeController::class)->prefix('get_sale_code')->group( function() {
        Route::get('/get_all_sale_code', 'get_all_sale_code')->middleware(['auth:sanctum', 'banned']);   // admin table only
    });

    Route::controller(ShipedRegionController::class)->prefix('get_shiped_region')->group( function() {
        Route::get('/get_all_shiped_regions', 'get_all_shiped_regions');
        Route::get('/get_activ_region/{region_id}', 'get_activ_region');
    });

    // TBC Pay — shop orders (public callback, no auth)
    Route::post('/payment/shop/callback', [\App\Http\Controllers\Api\Shop\Payment\OrderPaymentController::class, 'callback'])
        ->name('shop.payment.callback');

    // TBC Pay — shop orders (require auth)
    Route::middleware(['auth:sanctum', 'banned'])->group(function () {
        Route::post('/payment/shop/initiate/{order_id}', [\App\Http\Controllers\Api\Shop\Payment\OrderPaymentController::class, 'initiate']);
        Route::get('/payment/shop/status/{order_id}',   [\App\Http\Controllers\Api\Shop\Payment\OrderPaymentController::class, 'status']);
    });

});
