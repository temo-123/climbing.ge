<?php

use Illuminate\Support\Facades\Route;

Route::group(['namespace'=>'Api\User\Admin\Training', 'middleware'=>['auth:sanctum', 'banned']], function() {
    Route::controller(TrainingController::class)->prefix('set_training')->group( function() {
        Route::get('/get_all_trainings', 'get_all_trainings');
        Route::get('/get_training_data/{id}', 'get_training_data');
        Route::get('/search_products', 'search_products');
        Route::get('/get_category_groups', 'get_category_groups');
        Route::get('/get_training_feedback/{id}', 'get_training_feedback');
        Route::post('/create_training', 'create_training');
        Route::post('/update_training/{id}', 'update_training');
        Route::delete('/del_training/{id}', 'del_training');
        Route::post('/bulk_delete', 'bulk_delete');
        Route::post('/bulk_publish', 'bulk_publish');
        Route::post('/bulk_unpublish', 'bulk_unpublish');
    });

    // Paid training categories (prices, trial, SKUs) — permission training_category
    Route::controller(TrainingCategoryGroupController::class)->prefix('set_training_category')->group( function() {
        Route::get('/get_all_category_groups', 'get_all_category_groups');
        Route::get('/get_category_group/{id}', 'get_category_group');
        Route::post('/create_category_group', 'create_category_group');
        Route::post('/update_category_group/{id}', 'update_category_group');
        Route::delete('/del_category_group/{id}', 'del_category_group');
        Route::get('/get_trainings_access', 'get_trainings_access');
        Route::post('/set_trainings_access', 'set_trainings_access');
        Route::get('/get_plans_access', 'get_plans_access');
        Route::post('/set_plans_access', 'set_plans_access');
    });

    // Training subscriptions: list, manual grant, refund / cancel — permission training_payment
    Route::controller(TrainingPaymentController::class)->prefix('set_training_payment')->group( function() {
        Route::get('/get_all_payments', 'get_all_payments');
        Route::post('/grant', 'grant');
        Route::post('/set_status/{id}', 'set_status');
    });

    Route::controller(TrainingPlanController::class)->prefix('set_training_plan')->group( function() {
        Route::get('/get_all_plans', 'get_all_plans');
        Route::get('/get_plan_data/{id}', 'get_plan_data');
        Route::post('/create_plan', 'create_plan');
        Route::post('/update_plan/{id}', 'update_plan');
        Route::delete('/del_plan/{id}', 'del_plan');
        Route::post('/bulk_delete', 'bulk_delete');
        Route::post('/bulk_publish', 'bulk_publish');
        Route::post('/bulk_unpublish', 'bulk_unpublish');
    });
});
