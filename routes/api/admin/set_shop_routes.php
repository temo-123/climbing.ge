<?php

use Illuminate\Support\Facades\Route;
// use App\Http\Controllers\Api\User\Admin\Shop\ProductImageController;

Route::group(['namespace'=>'Api\User\Admin\Shop', 'middleware'=>['auth:sanctum', 'banned']], function() {
    /*
    *   Product and product categories routes
    */
    Route::controller(ProductController::class)->prefix('set_product')->group( function() {
        // Route::apiResource('/', 'ProductController');
        Route::get('/get_all_products', 'get_all_products');   // admin products table (was public under get_product/)
        Route::get('/get_product_editing_data/{product_id}', 'get_product_editing_data');
        // Route::get('/add_product', 'add_product');

        Route::post('/edit_product/{product_id}', 'edit_product');
        Route::post('/add_product', 'add_product');

        Route::post('/change_user_relation', 'change_user_relation');
        Route::get('/get_product_user_relation/{product_id}', 'get_product_user_relation');
        Route::post('/fix_product_user_relation/{product_id}', 'fix_product_user_relation');
        Route::delete('/del_product/{product_id}', 'del_product');
        Route::post('/bulk_delete', 'bulk_delete');
        Route::post('/bulk_publish', 'bulk_publish');
        Route::post('/bulk_unpublish', 'bulk_unpublish');

        // });
        // Route::controller(ProductController::class)->group( function() {

        // Route::apiResource('/product', 'ProductController');
        // Route::get('/donation_products/{lang}', 'get_donation_products');
        Route::get('/get_quick_product/{lang}/{product_id}', 'get_quick_product');
        // Implemented as custom_order/get_products (CustomOrderController::get_products_for_order) below.


        Route::controller(ProductImageController::class)->prefix('set_product_img')->group(function () {
            Route::get('/get_images/{product_id}', 'get_images');
            Route::post('/add_images/{product_id}', 'add_images');
            Route::delete('/del_image/{image_id}', 'del_image');
        });

        Route::controller(ProductOptionController::class)->prefix('set_product_option')->group( function() {

            Route::get('/get_product_options_for_editing/{product_id}', 'get_product_options');

            Route::get('/get_editing_product_option/{option_id}', 'get_editing_product_option');
            Route::get('/get_option_images/{option_id}', 'get_option_images');
            // Route::get('/get_editing_option/{option_id}', 'get_editing_option');
            Route::post('/add_option', 'add_option');
            Route::post('/edit_option/{option_id}', 'edit_option');
            Route::delete('/del_option/{option_id}', 'del_option');
            Route::delete('/del_option_image/{image_id}', 'del_option_image');
            Route::get('/find_by_barcode/{barcode}', 'find_by_barcode');
        });

        Route::controller(ProductCombinationController::class)->prefix('set_product_combination')->group(function () {
            Route::get('/get_combinations/{product_id}', 'get_combinations');
            Route::get('/get_editing_combination/{id}', 'get_editing_combination');
            Route::get('/search_products', 'search_products');
            Route::get('/get_product_options/{product_id}', 'get_product_options_for_combination');
            Route::post('/add_combination', 'add_combination');
            Route::post('/edit_combination/{id}', 'edit_combination');
            Route::delete('/del_combination/{id}', 'del_combination');
            Route::delete('/del_combination_image/{image_id}', 'del_combination_image');
        });

        Route::controller(ProductCategoryController::class)->prefix('set_product_category')->group( function() {
            Route::get('/get_editing_product_category/{id}', 'get_editing_product_category');
            Route::post('/add_product_category', 'add_product_category');
            Route::post('/edit_product_category/{id}', 'edit_product_category');
            Route::delete('/del_product_category/{id}', 'del_product_category');
            Route::post('/bulk_delete', 'bulk_delete');

            Route::controller(ProductSubcategoryController::class)->prefix('set_subcategory')->group( function() {
                // Route::get('/get_all_subcategories', 'get_all_subcategories');
                Route::get('/get_subcategories_for_category/{category_id}', 'get_subcategories_for_category');
                Route::get('/get_editing_subcategory/{id}', 'get_editing_subcategory');
                Route::post('/add_subcategory/{id}', 'add_subcategory');
                Route::post('/edit_subcategory/{id}', 'edit_subcategory');
                Route::delete('/del_subcategory/{id}', 'del_subcategory');
            });
        });

        Route::controller(ProductBrandController::class)->prefix('set_brand')->group( function() {
            // Route::get('/get_all_brands', 'get_all_brands');
            Route::get('/get_editing_brand/{id}', 'get_editing_brand');
            Route::post('/create_brand', 'create_brand');
            Route::post('/edit_brand/{id}', 'edit_brand');
            Route::delete('/del_brand/{id}', 'del_brand');
            Route::post('/bulk_delete', 'bulk_delete');
        });

        /*
        *   Product Coments routes
        */
        Route::controller(ProductFeedbackController::class)->prefix('set_product_feedback')->group( function() {
            // Route::apiResource('/feedback', 'feedbackController');
            Route::get('/get_all_feedbacks', 'get_all_feedbacks');
            Route::get('/get_user_feedbacks', 'get_user_feedbacks');
            Route::get('/get_product_feedbacks/{product_id}', 'get_product_feedbacks');

            Route::get('/get_feedbacks_complaints', 'get_feedbacks_complaints');
            Route::get('/get_actyve_feedback/{feedback_id}', 'get_actyve_feedback');

            // Route::post('/create_feedback/{product_id}', 'create_feedback');
            // Route::post('/confirm_email/{email}', 'confirm_email');

            // Route::post('/add_feedback_complaint', 'add_feedback_complaint');
            Route::post('/make_decision', 'make_decision');

            Route::post('/hide_feedback/{feedback_id}', 'hide_feedback');
            Route::post('/admin_hide_feedback/{feedback_id}', 'admin_hide_feedback');
            Route::post('/user_hide_feedback/{feedback_id}', 'user_hide_feedback');
            Route::post('/user_show_feedback/{feedback_id}', 'user_show_feedback');
            Route::post('/edit_feedback/{feedback_id}', 'edit_feedback');

            Route::delete('/del_feedback/{feedback_id}', 'del_feedback');
            Route::post('/bulk_delete', 'bulk_delete');
        });

        // big sales — docs/FUNCTIONS_DOCS/shop/sale_campaigns.md
        Route::controller(SaleCampaignController::class)->prefix('set_sale_campaign')->group( function() {
            Route::get('/list', 'list');
            Route::get('/get/{id}', 'get');
            Route::get('/picker_data', 'picker_data');
            Route::post('/preview', 'preview');
            Route::post('/store', 'store');
            Route::post('/update/{id}', 'update');
            Route::post('/toggle/{id}', 'toggle');
            Route::delete('/delete/{id}', 'delete');
            Route::post('/bulk_delete', 'bulk_delete');
            Route::post('/send_test/{id}', 'send_test')->middleware('throttle:10,1');
            Route::post('/announce/{id}', 'announce')->middleware('throttle:10,1');
        });

        Route::controller(SaleCodeController::class)->prefix('set_sale_code')->group( function() {
            // Route::get('/get_all_sale_code', 'get_all_sale_code');
            Route::post('/add_sale_code', 'add_sale_code');
            Route::get('/get_editing_sale_code/{sale_code_id}', 'get_editing_sale_code');
            Route::post('/edit_sale_code/{sale_code_id}', 'edit_sale_code');
            Route::delete('/del_sale_code/{sale_code_id}', 'del_sale_code');
            Route::post('/bulk_delete', 'bulk_delete');
        });
    });
    /*
    *   Warehouse
    */
    Route::controller(WarehouseController::class)->prefix('get_warehouse')->group( function() {
        Route::get('/get_warehouses', 'get_warehouses');
        Route::get('/get_warehouse_data/{id}', 'get_warehouse_data');
        Route::get('/get_editing_warehouse/{id}', 'get_editing_warehouse');
        Route::get('/get_activ_warehouse/{id}', 'get_activ_warehouse');
        Route::get('/get_warehouse_product_options/{id}', 'get_warehouse_product_options');
        Route::get('/get_warehouse_product_options_grouped/{id}', 'get_warehouse_product_options_grouped_by_product');
        Route::get('/get_warehouse_combinations/{id}', 'get_warehouse_combinations');
        Route::get('/stock_overview/{id}', 'stock_overview');               // warehouse page rows (docs/FUNCTIONS_DOCS/shop/warehouse_stock.md)
        Route::get('/product_stock/{product_id}', 'product_stock');         // one product: options × warehouses   // option combinations: sets this warehouse can make
        Route::get('/get_product_option_details/{id}/{product_option_id}', 'get_product_option_details');
        Route::get('/get_sale_point_warehouses', 'get_sale_point_warehouses');
        Route::get('/get_user_warehouse/{user_id}', 'get_user_warehouse');
    });

    Route::controller(WarehouseController::class)->prefix('set_warehouse')->group( function() {
        // Product option management in warehouses
        Route::post('/add_warehouse', 'add_warehouse');
        Route::post('/edit_warehouse/{id}', 'edit_warehouse');
        Route::delete('/del_warehouse/{id}', 'del_warehouse');
        Route::post('/bulk_delete', 'bulk_delete');
        Route::post('/add_product_option_to_warehouse/{id}', 'add_product_option_to_warehouse');
        Route::post('/edit_product_option_quantity/{id}/{product_option_id}', 'edit_product_option_quantity');
        Route::delete('/delete_product_option_from_warehouse/{id}/{product_option_id}', 'delete_product_option_from_warehouse');
        Route::post('/migrate_product_option/{id}/{product_option_id}', 'migrate_product_option');
        Route::post('/scan_barcode/{id}', 'scan_barcode_to_warehouse');
        Route::post('/product_stock/{product_id}', 'save_product_stock');   // set / add stock for a product's options
        Route::post('/assign_user_warehouse/{user_id}', 'assign_user_warehouse');
    });
    
    Route::controller(TourController::class)->prefix('set_tour')->group( function() {
        // Route::get('/get_all_tours', 'get_all_tours');
        // Route::get('/get_tour/{id}', 'get_tour');
        // Route::get('/get_tour_images/{id}', 'get_tour_images');
        Route::get('/get_editing_tour/{tour_id}', 'get_editing_tour');
        Route::post('/add_tour', 'add_tour');
        Route::post('/edit_tour/{tour_id}', 'edit_tour');
        Route::post('/change_user_relation', 'change_user_relation');
        Route::get('/get_tour_users/{tour_id}', 'get_tour_users');
        // price calculator rules (Prices tab)
        Route::get('/get_tour_prices/{tour_id}', 'get_tour_prices');
        Route::post('/save_tour_prices/{tour_id}', 'save_tour_prices');
        // season & duration tab
        Route::get('/get_tour_schedule/{tour_id}', 'get_tour_schedule');
        Route::post('/save_tour_schedule/{tour_id}', 'save_tour_schedule');
        // gear tab (shared gear catalogue — TourGearService)
        Route::get('/get_tour_gear/{tour_id}', 'get_tour_gear');
        Route::post('/save_tour_gear/{tour_id}', 'save_tour_gear');
        Route::post('/add_gear', 'add_gear');
        Route::post('/edit_gear/{gear_id}', 'edit_gear');
        Route::delete('/del_gear/{gear_id}', 'del_gear');
        Route::post('/add_tour_user/{tour_id}', 'add_tour_user');
        Route::delete('/remove_tour_user/{tour_id}/{user_id}', 'remove_tour_user');
        // general guide + handover ("Manage tour & guides" modal)
        Route::post('/set_main_guide/{tour_id}', 'set_main_guide');
        Route::get('/get_guide_candidates', 'get_guide_candidates');
        Route::get('/get_guide_panel', 'get_guide_panel');
        Route::get('/get_guide_badge', 'get_guide_badge');
        Route::get('/get_guide_tour/{tour_id}', 'get_guide_tour');
        Route::post('/handover_tour/{tour_id}', 'handover_tour');
        Route::get('/get_tour_open_reservations/{tour_id}', 'get_tour_open_reservations');
        Route::delete('/del_tour_image/{image_id}', 'del_tour_image');
        Route::delete('/del_tour/{tour_id}', 'del_tour');
        Route::post('/bulk_delete', 'bulk_delete');
        Route::post('/bulk_publish', 'bulk_publish');
        Route::post('/bulk_unpublish', 'bulk_unpublish');

        Route::controller(TourCategoryController::class)->prefix('set_category')->group( function() {
            // Route::get('/get_all_categories', 'get_all_categories');
            // Route::get('/get_category/{id}', 'get_category');
            Route::post('/add_category', 'add_category');
            Route::post('/edit_category/{category_id}', 'edit_category');
            Route::delete('/del_category/{category_id}', 'del_category');
            Route::post('/bulk_delete', 'bulk_delete');
            Route::get('/get_editing_category/{category_id}', 'get_editing_category');
        });

        Route::controller(TourReservationController::class)->prefix('set_reservation')->group( function() {
            // Route::get('/get_all_reservations', 'get_all_reservations');
            // Route::get('/get_reservation/{id}', 'get_reservation');
            // create_reservation → manual_reservation/add (TourManualReservationController)
            Route::post('/verifiation_reservation/{reservation_id}', 'verifiation_reservation');
            Route::post('/resend_verification/{reservation_id}', 'resend_verification');
            Route::post('/assign_guide/{reservation_id}', 'assign_guide');
            Route::post('/set_status/{reservation_id}', 'set_status');
            Route::delete('/del_reservation/{reservation_id}', 'del_reservation');
            Route::post('/bulk_delete', 'bulk_delete');

            // Google Calendar Sync Routes
            Route::prefix('google-calendar')->group( function() {
                Route::post('/init-auth', 'initGoogleAuth');
                Route::post('/handle-callback', 'handleGoogleCallback');
                Route::post('/disconnect', 'disconnectGoogleCalendar');
                Route::post('/sync', 'syncToGoogleCalendar');
                Route::get('/status', 'getGoogleCalendarStatus');
            });
        });


        // trip tools: states, guest requests, trip sheet, days off, fee statement, reviews (docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md)
        Route::controller(\App\Http\Controllers\Api\User\Admin\Shop\TourTripController::class)->prefix('trip')->group( function() {
            Route::post('/set_state/{reservation_id}', 'set_state');
            Route::post('/handle_request/{request_id}', 'handle_request');
            Route::get('/open_requests', 'open_requests');
            Route::get('/trip_sheet', 'trip_sheet');
            Route::get('/days_off', 'days_off');
            Route::post('/days_off', 'add_day_off');
            Route::delete('/days_off/{id}', 'del_day_off');
            Route::get('/fee_statement', 'fee_statement');
            Route::get('/reviews', 'reviews');
            Route::post('/reviews/{id}', 'set_review');
            Route::delete('/reviews/{id}', 'del_review');
        });

        // manual (custom) reservations: guests who booked by phone / WhatsApp / Facebook…
        Route::controller(TourManualReservationController::class)->prefix('manual_reservation')->group( function() {
            Route::get('/form_data', 'form_data');
            Route::post('/add/{tour_id}', 'add')->whereNumber('tour_id');
            Route::post('/edit/{reservation_id}', 'edit')->whereNumber('reservation_id');
        });

        Route::controller(TourReservationController::class)->prefix('get_reservation')->group( function() {
            Route::get('/get_user_reservations', 'get_user_reservations');
            Route::get('/get_guide_reservation/{id}', 'get_guide_reservation');
            Route::get('/get_guide_reservation_stats', 'get_guide_reservation_stats');

            Route::get('/get_all_reservations', 'get_all_reservations');
            Route::get('/get_declarations', 'get_declarations');
            Route::get('/get_reservation_stats', 'get_reservation_stats');
            Route::get('/get_reservation/{id}', 'get_reservation');

            // Editing routes moved to adminAction.php
        });
    });

    Route::controller(ServicesController::class)->prefix('set_service')->group( function() {
        // Route::apiResource('/', 'ServicesController');
        Route::get('/get_editing_service/{service_id}', 'get_editing_service');
        Route::get('/get_link_targets', 'get_link_targets');
        // Route::get('/get_service_images/{service_id}', 'get_service_images');
        // Route::get('/get_service/{service_id}', 'get_service');
        Route::post('/add_service', 'add_service');
        Route::post('/edit_service/{service_id}', 'edit_service');
        Route::delete('/del_service/{service_id}', 'del_service');
        Route::delete('/del_service_image/{image_id}', 'del_service_image');
        Route::post('/bulk_delete', 'bulk_delete');
        Route::post('/bulk_publish', 'bulk_publish');
        Route::post('/bulk_unpublish', 'bulk_unpublish');

        // Route::get('/{lang}/{url_title}', 'get_local_service_in_page');
    });
    // Route::get('/services/{lang}', 'ServicesController@get_local_services');

    /*
    *   Cart and orders routes
    */
    Route::controller(CartController::class)->group( function() {
        Route::apiResource('/cart', 'CartController')->only(['index', 'update', 'destroy']);
        Route::post('/cart/update_quantity/{item_id}', 'update_quantity');

        /*
        *   Favorites control
        */
        Route::post('/add_to_favorite/{product_id}', 'add_to_favorite');
        Route::post('/del_from_favorite/{product_id}', 'del_from_favorite');
        Route::get('/get_favorite_product_ids', 'get_favorite_product_ids');
    });

    // "notify me when back in stock" (app:send-back-in-stock sends the emails)
    Route::controller(StockNotificationController::class)->prefix('stock_notification')->group(function () {
        Route::get('/get_my/{product_id}', 'get_my_stock_notifications');
        Route::post('/subscribe/{option_id}', 'subscribe');
        Route::delete('/unsubscribe/{option_id}', 'unsubscribe');
    });

    Route::controller(CustomOrderController::class)->prefix('custom_order')->group(function () {
        Route::post('/store', 'store');
        // Existing accounts matching the buyer fields being typed (OrderPlacementService::search_buyers).
        Route::get('/search_buyers', 'search_buyers');
        Route::get('/index', 'index');
        Route::get('/show/{order_id}', 'show');
        Route::post('/export_invoice_pdf', 'exportInvoicePdf');
        // Warehouse-scoped product listing for the order-creation modal — see
        // the CustomOrderController::store() warehouse-scoping this mirrors.
        Route::get('/get_products', 'get_products_for_order');
        Route::get('/get_product_options/{product_id}', 'get_options_for_order');
        // Live partner-organization lookup while the admin fills in buyer info -
        // store()/exportInvoicePdf() re-resolve this themselves server-side
        // rather than trust whatever this preview returned.
        Route::get('/check_partner_discount', 'check_partner_discount');
        // Partner organizations for the "For an organization" picker (id, name, discount).
        Route::get('/get_organizations', 'get_organizations');
        // Companies that ordered before (name / ID code) — fills the organization fields.
        Route::get('/search_organizations', 'search_organizations');
    });

    // stock alerts + pick list (docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md)
    Route::controller(\App\Http\Controllers\Api\User\Admin\Shop\ShopToolsController::class)->prefix('shop_tools')->group( function() {
        Route::get('/stock_alerts', 'stock_alerts');
        Route::post('/set_min/{option_id}', 'set_min');
        Route::get('/pick_list', 'pick_list');
        Route::post('/set_packed/{order_id}', 'set_packed');
        Route::get('/today', 'today');
    });

    Route::controller(OrderController::class)->prefix('set_order')->group( function() {
        // Route::get('/get_all_orders', 'get_all_orders');
        Route::post('/create_order', 'create_order');
        Route::post('/checkout_quote', 'checkout_quote');
        Route::post('/add_custom_order', 'add_custom_order');
        Route::post('/edit_order_status/{order_id}', 'edit_order_status');
        Route::get('/is_order_confirm/{order_id}', 'is_order_confirm');

        Route::post('/order_is_confirm/{order_id}', 'order_is_confirm');
        Route::post('/resend_order_confirm/{order_id}', 'resend_order_confirm');
        Route::post('/check_sale_code', 'check_sale_code');
        Route::post('/castam_prodaction_message/{product_id}', 'castam_prodaction_message');
    });

    // donation products: details after checkout + admin list (docs/FUNCTIONS_DOCS/shop/donation_products.md)
    Route::controller(OrderDonationController::class)->group( function() {
        Route::get('/get_order/my_donation_info/{order_id}', 'my_info')->whereNumber('order_id');
        Route::post('/set_order/donation_info/{order_id}', 'save')->whereNumber('order_id');
        Route::get('/get_order/get_donation_infos', 'admin_list');
    });

    Route::controller(OrderController::class)->prefix('get_order')->group( function() {
        Route::get('/get_all_orders', 'get_all_orders');
        Route::get('/get_order_status/{order_id}', 'get_order_status');
        Route::get('/get_user_orders', 'get_user_orders');
        Route::get('/get_user_purchules', 'get_user_purchules');
        Route::get('/get_activ_order/{order_id}', 'get_activ_order');
        Route::get('/get_order_detals/{order_id}', 'get_order_detals');
        Route::get('/get_order_products/{order_id}', 'get_order_products');
        Route::get('/get_my_purchase_detail/{order_id}', 'get_my_purchase_detail');
        // Invoice PDF of a saved order (OrderService::invoice_data) — admin any order / buyer own order.
        Route::get('/invoice_pdf/{order_id}', 'invoice_pdf');
        Route::get('/my_invoice_pdf/{order_id}', 'my_invoice_pdf');

        Route::get('/get_order_statistics/{period}', 'get_order_statistics');
        Route::get('/get_order_finance_statistics/{period}', 'get_order_finance_statistics');
        Route::get('/get_order_dashboard/{period}', 'get_order_dashboard');
        Route::get('/get_paid_dashboard/{period}', 'get_paid_dashboard');
        Route::get('/get_shop_overview', 'get_shop_overview');
    });
    // Route::apiResource('/sale_code', 'SaleCodeController');

    /*
    *   Cart and orders routes
    */
    Route::controller(ShipedRegionController::class)->prefix('set_shiped_region')->group( function() {
        Route::get('/get_activ_region/{region_id}', 'get_activ_region');
        Route::post('/add_region', 'add_region');
        Route::post('/edit_region/{region_id}', 'edit_region');
        Route::delete('/del_region/{region_id}', 'del_region');
        Route::post('/bulk_delete', 'bulk_delete');
    });

    /*
    *   Wall calculator PDF export (admin only, 'wall_calculator' > 'export' permission)
    */
    Route::controller(WallCalculatorExportController::class)->prefix('set_wall_calculator')->group( function() {
        Route::post('/export_pdf', 'exportWallPdf');
    });

    /*
    *   Gear rental (admin only, `gear_rental` permission) — docs/FUNCTIONS_DOCS/shop/gear_rental.md
    */
    // the user's own gear rentals, read-only (own rows only — no permission needed)
    Route::get('/get_gear_rental/my_rentals', [\App\Http\Controllers\Api\User\MyRentalController::class, 'index']);

    Route::controller(GearRentalController::class)->prefix('set_gear_rental')->group( function() {
        Route::get('/summary', 'summary');

        Route::get('/warehouses', 'get_warehouses');
        Route::post('/add_warehouse', 'save_warehouse');
        Route::post('/edit_warehouse/{id}', 'save_warehouse');
        Route::delete('/del_warehouse/{id}', 'del_warehouse');

        Route::get('/gear', 'get_gear');
        Route::post('/add_gear', 'save_gear');
        Route::post('/edit_gear/{id}', 'save_gear');
        Route::delete('/del_gear/{id}', 'del_gear');

        Route::get('/rentals', 'get_rentals');
        Route::get('/rental/{id}', 'get_rental');
        Route::post('/quote', 'quote');
        Route::post('/add_rental', 'save_rental');
        Route::post('/edit_rental/{id}', 'save_rental');
        Route::post('/return_rental/{id}', 'return_rental');
        Route::post('/cancel_rental/{id}', 'cancel_rental');
        Route::post('/set_paid/{id}', 'set_paid');
        Route::delete('/del_rental/{id}', 'del_rental');
        Route::post('/bulk_delete', 'bulk_delete');

        Route::get('/id_card/{id}', 'id_card');
        Route::post('/upload_id_card/{id}', 'upload_id_card');
        Route::delete('/del_id_card/{id}', 'del_id_card');

        Route::get('/search_users', 'search_users');
        Route::get('/search_renters', 'search_renters');
        Route::post('/send_receipt/{id}', 'send_receipt');
        Route::get('/gear_stats', 'gear_stats');
        Route::get('/inspections/{gear_id}', 'get_inspections');
        Route::post('/add_inspection/{gear_id}', 'add_inspection');
        Route::delete('/del_inspection/{id}', 'del_inspection');
    });

});
