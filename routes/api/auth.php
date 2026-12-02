<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\VerificationController;
use App\Http\Controllers\Auth\AuthenticationController;

// Protected routes - authentication required
Route::middleware(['auth:sanctum', 'banned'])->group(function () {
    Route::get('token', function () {
        return auth()->user()->createToken('authToken')->plainTextToken;
    });
});

// Public authentication routes (login, password reset, social auth)
Route::group(['namespace'=>'Auth'], function() {
    Route::controller(VerificationController::class)->prefix('email')->group( function() {
        Route::get('/verify/{user_id}/{hash}', 'verify');
    });

    Route::post('/register', 'RegisterController@apiRegister')->middleware('throttle:auth_register');
    // POST login route for encrypted password authentication
    Route::post('/login', 'LoginController@apiLogin')->middleware('throttle:auth_login');
    // RSA public key the password is encrypted with (before /login/{provider}, which would swallow it)
    Route::get('/login/public_key', 'LoginController@public_key');

    Route::controller(SocialController::class)->prefix('login')->group( function() {
        Route::get('/status', 'status');
        Route::get('/{provider}/callback','Callback');
        // mobile app: native Google / Facebook SDK token → login (docs/AUTH.md#mobile-social-login)
        Route::post('/{provider}/mobile', 'mobile')->middleware('throttle:20,1');
        // mobile app: browser-redirect flow (?mobile=1&nonce= on /{provider}) — docs/AUTH.md#mobile-browser-login
        Route::post('/mobile/exchange', 'mobile_exchange')->middleware('throttle:20,1');
        Route::get('/{provider}/mobile_callback', 'mobile_callback')->middleware('throttle:30,1');
        Route::get('/{provider}', 'redirect');
        Route::post('/social/create_password/{email}', 'create_password');
    });

    Route::controller(ForgotPasswordController::class)->prefix('password')->group( function() {
        Route::post('/send_forget_mail', 'send_forget_mail')->middleware('throttle:auth_password');
    });

    Route::controller(ResetPasswordController::class)->prefix('password')->group( function() {
        Route::post('/reset_password', 'reset_password')->middleware('throttle:auth_password');
    });
});

// Protected routes - authentication required for user-specific operations
Route::middleware(['auth:sanctum', 'banned'])->group(function () {
    Route::group(['namespace'=>'Auth'], function() {
        Route::get('email/resend', 'VerificationController@resend')->name('verification.resend');
        Route::get('auth_user', 'AuthenticationController@user')->name('auth_user');
        Route::post('logout', 'AuthenticationController@logout')->name('logout');
        Route::post('account/delete', 'AuthenticationController@deleteAccount')->name('account.delete');
    });
});
