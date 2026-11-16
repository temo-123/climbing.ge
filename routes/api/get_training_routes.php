<?php

use Illuminate\Support\Facades\Route;

// Public routes - no authentication required for viewing content
Route::group(['namespace'=>'Api\Training'], function() {
    Route::controller(TrainingController::class)->prefix('get_training')->group( function() {
        Route::get('/get_all_trainings', 'get_all_trainings');
        Route::get('/get_training_data/{id}', 'get_training_data');
    });

    // Paid training categories — public price list
    Route::get('/get_training/get_category_groups', [\App\Http\Controllers\Api\Training\TrainingCategoryGroupController::class, 'get_category_groups']);

    Route::controller(TrainingPlanController::class)->prefix('get_training_plan')->group( function() {
        Route::get('/get_all_plans', 'get_all_plans');
        Route::get('/get_plan_data/{id}', 'get_plan_data');
    });
});

// Training subscription payments — called by the gateway server / the payer's browser (no token)
Route::controller(\App\Http\Controllers\Api\User\Training\TrainingSubscriptionController::class)->prefix('user_training/payments')->group(function () {
    Route::post('/callback', 'callback');
    Route::post('/google_play/rtdn', 'google_play_rtdn');   // Cloud Pub/Sub push (Google Play RTDN)
    Route::get('/return', 'return_page');
});
