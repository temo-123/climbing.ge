<?php

use Illuminate\Support\Facades\Route;

// Error-page helper: serves the SPA shell with the correct HTTP status code.
// Must be registered BEFORE each domain's catch-all so these specific paths win.
if (!function_exists('spaError')) {
    function spaError(string $view, int $status): \Illuminate\Http\Response
    {
        return response(view($view), $status);
    }
}

    // Generated per host, before the SPA catch-alls (registered first, so they win on every subdomain):
    // /llms.txt — site map for AI assistants; /<key>.txt — IndexNow key file (404 unless it is the key)
    Route::get('/llms.txt', [\App\Http\Controllers\SeoFilesController::class, 'llms'])->name('llms_txt');
    Route::get('/{indexnow_key}.txt', [\App\Http\Controllers\SeoFilesController::class, 'indexnow_key'])
        ->where('indexnow_key', '[A-Za-z0-9-]{8,128}')->name('indexnow_key');

    Route::domain(config('app.site_url'))->group(function () {
        Route::get('/404',    fn() => spaError('site.index', 404));
        Route::get('/403',    fn() => spaError('site.index', 403));
        Route::get('/500',    fn() => spaError('site.index', 500));
        Route::get('/banned', fn() => spaError('site.index', 403));

        // Static challenge page the mobile app's WebView loads to mint a v3
        // reCAPTCHA token against a real registered domain (v3 site keys are
        // domain-bound; a data:/inline HTML WebView source won't validate).
        Route::get('/recaptcha-mobile.html', fn() => response()->view('site.recaptcha-mobile', [
            'siteKey' => config('services.recaptcha_v3.mobile_site_key', ''),
        ]))->name('recaptcha_mobile');

        Route::group(['namespace'=>'Site'], function() {
            Route::get('/{any}', 'IndexController@index')->where('any', '(.*)')->name('index');
        });
    });

    Route::domain(config('app.films_url'))->group(function () {
        Route::get('/404',    fn() => spaError('films.index', 404));
        Route::get('/403',    fn() => spaError('films.index', 403));
        Route::get('/500',    fn() => spaError('films.index', 500));

        Route::group(['namespace'=>'Films'], function() {
            Route::get('/{any}', 'IndexController@index')->where('any', '(.*)')->name('films_index');
        });
    });

    Route::domain(config('app.shop_url'))->group(function () {
        Route::get('/404',    fn() => spaError('shop.index', 404));
        Route::get('/403',    fn() => spaError('shop.index', 403));
        Route::get('/500',    fn() => spaError('shop.index', 500));

        Route::group(['namespace'=>'Shop'], function() {
            Route::get('/{any}', 'IndexController@index')->where('any', '(.*)')->name('shop_index');
        });
    });

    Route::domain(config('app.blog_url'))->group(function () {
        Route::get('/404',    fn() => spaError('blog.index', 404));
        Route::get('/403',    fn() => spaError('blog.index', 403));
        Route::get('/500',    fn() => spaError('blog.index', 500));

        Route::group(['namespace'=>'Blog'], function() {
            Route::get('/{any}', 'IndexController@index')->where('any', '(.*)')->name('blog_index');
        });
    });

    Route::domain(config('app.summit_url'))->group(function () {
        Route::get('/404',    fn() => spaError('summit.index', 404));
        Route::get('/403',    fn() => spaError('summit.index', 403));
        Route::get('/500',    fn() => spaError('summit.index', 500));

        Route::group(['namespace'=>'Summit'], function() {
            Route::get('/{any}', 'IndexController@index')->where('any', '(.*)')->name('summit_index');
        });
    });

    Route::domain(config('app.user_page_url'))->group(function () {
        Route::get('/404',    fn() => spaError('user.home', 404));
        Route::get('/403',    fn() => spaError('user.home', 403));
        Route::get('/500',    fn() => spaError('user.home', 500));
        Route::get('/banned', fn() => spaError('user.home', 403));

        Route::group(['namespace'=>'User'], function() {
            Route::get('/{any}', 'IndexController@index')->where('any', '(.*)')->name('user_index');
        });
    });

// Login, sign-up, logout and password reset are the API's (routes/api/auth.php). The old
// Auth::routes() copies answered without captcha or the ban check. Only the name is still used
// (error pages).
Route::redirect('/login', rtrim(config('app.app_ssh', 'http://') . config('app.user_page_url'), '/') . '/login')->name('login');
