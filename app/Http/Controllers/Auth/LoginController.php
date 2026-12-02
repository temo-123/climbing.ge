<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use App\Notifications\LoginEmailNotification;
use App\Services\ReCaptchaV3Service;
use Illuminate\Http\Request;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = RouteServiceProvider::HOME;


    /**
     * Handle encrypted password login for API
     */
    /** GET /api/login/public_key — the RSA key clients encrypt the password with. */
    public function public_key()
    {
        $key = \App\Services\Auth\LoginRsaService::public_key();
        if (!$key) return response()->json(['message' => 'Server configuration error'], 500);
        return response()->json(['public_key' => $key])->header('Cache-Control', 'public, max-age=3600');
    }

    public function apiLogin(Request $request)
    {
        // Force JSON response for API requests
        $request->headers->set('Accept', 'application/json');

        // Ensure proper HTTPS handling - detect if request is from HTTPS
        $isHttps = $request->getScheme() === 'https' || 
                   $request->header('X-Forwarded-Proto') === 'https' ||
                   $request->header('X-Forwarded-Ssl') === 'on';

        // Log for debugging mixed content issues
        \Log::info('API Login request', [
            'ip' => $request->getClientIp(),
            'scheme' => $request->getScheme(),
            'x-forwarded-proto' => $request->header('X-Forwarded-Proto'),
            'is_https' => $isHttps,
            'user_agent' => $request->userAgent(),
            'referer' => $request->header('Referer'),
        ]);

        $captcha = new ReCaptchaV3Service();
        if ($captcha->isConfigured()) {
            $token = $request->input('recaptcha_token');
            if (!$token || !$captcha->verifySmart($token, $request->ip())) {
                return response()->json(['message' => 'reCAPTCHA verification failed. Please try again.'], 422);
            }
        }

        $validator = \Validator::make($request->all(), [
            'email' => 'required|email',
            'password' => 'required|string',
            'remember' => 'boolean'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        // Decrypt the encrypted password (current key, then the legacy one — LoginRsaService)
        if (!\App\Services\Auth\LoginRsaService::configured()) {
            \Log::error('Login RSA key missing or unreadable — run php artisan auth:login-keys');
            return response()->json(['message' => 'Server configuration error'], 500);
        }

        $decryptedPassword = \App\Services\Auth\LoginRsaService::decrypt($request->password);

        if ($decryptedPassword === null) {
            return response()->json(['message' => 'Invalid encrypted password'], 400);
        }

        // Attempt login with decrypted password
        $credentials = [
            'email' => $request->email,
            'password' => $decryptedPassword
        ];

        try {
            // Always "remember" the shared web session. Every subdomain's Bearer token lives
            // for days (localStorage), but the session cookie that lets shop / guide / blog …
            // recover their own token (GET /api/token) died after SESSION_LIFETIME (120 min)
            // when "remember me" was off — the login modal always sent false. Result: logged in
            // on user.climbing.ge, logged out everywhere else. The remember cookie shares the
            // session domain; logout clears it. Social login already does login($user, true).
            if (auth()->attempt($credentials, true)) {
                $user = auth()->user();

                if ($user->isBanned()) {
                    auth()->logout();
                    return response()->json([
                        'alert' => [
                            'type' => 'error',
                            'title' => 'Account Banned',
                            'message' => 'Your account has been banned. Please contact support.',
                            'icon' => 'ban'
                        ],
                        'is_banned' => true,
                        'message' => 'Your account has been banned. Please contact support.',
                    ], 403);
                }

                $user->tokens()->delete();
                $token = $user->createToken('authToken')->plainTextToken;

                \Log::info('Login successful for user: ' . $user->email);

                return response()->json([
                    'token' => $token,
                    'user' => $user,
                    'is_underage' => $user->isUnderage(),   // under 13 → only the age alert (docs/FUNCTIONS_DOCS/global/age_restriction.md)
                    'message' => 'Login successful'
                ], 200);
            }

            \Log::warning('Login failed for email: ' . $request->email);
            return response()->json(['message' => 'auth.failed'], 422);

        } catch (\Throwable $e) {
            \Log::error('Login exception for ' . $request->email . ': ' . $e->getMessage(), [
                'exception' => get_class($e),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            return response()->json(['message' => 'Login failed due to a server error. Please try again later.'], 500);
        }
    }
}
