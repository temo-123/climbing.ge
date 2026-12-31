<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * This namespace is applied to your controller routes.
     *
     * In addition, it is set as the URL generator's root namespace.
     *
     * @var string
     */
    protected $namespace = 'App\Http\Controllers';

    /**
     * The path to the "home" route for your application.
     *
     * @var string
     */
    public const HOME = '/';

    /**
     * Define your route model bindings, pattern filters, etc.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        parent::boot();
    }

    protected function configureRateLimiting()
    {
        // https://stackoverflow.com/questions/65406206/laravel-8-rate-limiter-not-working-for-routes
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(1200)->by(optional($request->user())->id ?: $request->ip());
        });

        // Login / sign-up / password reset — brute force and mail-bombing guard.
        // Per address+IP (one account can't be hammered) and per IP (one client can't spray accounts).
        RateLimiter::for('auth_login', function (Request $request) {
            $email = strtolower((string) $request->input('email'));
            return [
                Limit::perMinute(5)->by('login|' . $email . '|' . $request->ip()),
                Limit::perMinute(20)->by('login_ip|' . $request->ip()),
            ];
        });
        RateLimiter::for('auth_register', function (Request $request) {
            return Limit::perHour(10)->by('register|' . $request->ip());
        });
        RateLimiter::for('auth_password', function (Request $request) {
            $email = strtolower((string) ($request->input('email') ?? $request->input('data.email')));
            return [
                Limit::perMinute(3)->by('password|' . $email),
                Limit::perMinute(10)->by('password_ip|' . $request->ip()),
            ];
        });
        // public forms that send mail or create rows (contact, comments, feedback, ascents…)
        RateLimiter::for('public_form', function (Request $request) {
            return Limit::perMinute(10)->by('form|' . (optional($request->user('sanctum'))->id ?: $request->ip()));
        });

        // site searches (suggestions are sent while typing)
        RateLimiter::for('search', function (Request $request) {
            return Limit::perMinute(120)->by('search|' . $request->ip());
        });

        // POST /api/content_report — 10 a minute per IP, logged in or not (content_reports.md)
        RateLimiter::for('content_report', function (Request $request) {
            return Limit::perMinute(10)->by('content_report|' . $request->ip());
        });
    }

    /**
     * Define the routes for the application.
     *
     * @return void
     */
    public function map()
    {
        $this->mapApiRoutes();

        $this->mapWebRoutes();

        //
    }

    /**
     * Define the "web" routes for the application.
     *
     * These routes all receive session state, CSRF protection, etc.
     *
     * @return void
     */
    protected function mapWebRoutes()
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/web.php'));
    }

    /**
     * Define the "api" routes for the application.
     *
     * These routes are typically stateless.
     *
     * @return void
     */
    protected function mapApiRoutes()
    {
        Route::prefix('api')
            ->middleware('api')
            ->namespace($this->namespace)
            ->group(function () {
                require base_path('routes/api/auth.php');
                require base_path('routes/api/meil.php');
                require base_path('routes/api/general.php');

                require base_path('routes/api/get_guide_routes.php');
                require base_path('routes/api/get_shop_routes.php');
                require base_path('routes/api/get_films_routes.php');
                require base_path('routes/api/get_blog_routes.php');
                require base_path('routes/api/get_user_routes.php');
                require base_path('routes/api/get_training_routes.php');

                require base_path('routes/api/admin/set_blog_routes.php');
                require base_path('routes/api/admin/set_films_routes.php');
                require base_path('routes/api/admin/set_guide_routes.php');
                require base_path('routes/api/admin/set_shop_routes.php');
                require base_path('routes/api/admin/set_user_routes.php');
                require base_path('routes/api/admin/set_summit_routes.php');
                require base_path('routes/api/admin/set_training_routes.php');
                require base_path('routes/api/admin/set_partner_organization_routes.php');

                require base_path('routes/api/summit_public_routes.php');
            });
    }
}
