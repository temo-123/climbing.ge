<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Blog\Post;
use App\Services\AccountDeletionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthenticationController extends Controller
{
    /**
     * Get the authenticated user.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user) {
            $user->tokens()->delete();
        }

        // Log out the web (session) guard — this removes the auth identity from
        // the session so any subdomain sharing the parent-domain session cookie
        // immediately loses authentication.
        try {
            \Illuminate\Support\Facades\Auth::guard('web')->logout();
        } catch (\Throwable) {}

        // Belt-and-suspenders: also flush + invalidate the session directly.
        if ($request->hasSession()) {
            $request->session()->flush();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Logged out']);
    }

    /**
     * Self-healing cross-subdomain login. A request authenticated by a Bearer token
     * from one of our sites (stateful origin → has a session) whose shared web session
     * has expired or never existed (logins before this fix, old "remember me = off"
     * sessions) logs the web guard in again, with the remember cookie. Every site calls
     * auth_user on load, so opening any page where you're logged in makes the other
     * subdomains recognise you again via GET /api/token. Tokens are deleted on logout,
     * so a logged-out browser can't bring the session back.
     */
    private static function heal_shared_session(Request $request, $user): void
    {
        try {
            $token = $user->currentAccessToken();
            if (!$request->hasSession() || !($token instanceof \Laravel\Sanctum\PersonalAccessToken)) return;
            $web = \Illuminate\Support\Facades\Auth::guard('web');
            if ($web->check() && (int) $web->id() === (int) $user->id) return;
            $web->login($user, true);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function user(Request $request): JsonResponse
    {
        $user = $request->user();
        
        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated',
                'user' => null
            ], 401);
        }

        // Check if user is banned
        if (!$user->isBanned()) {
            self::heal_shared_session($request, $user);
        }
        if ($user->isBanned()) {
            return response()->json([
                'alert' => [
                    'type' => 'error',
                    'title' => 'Account Banned',
                    'message' => 'Your account has been banned.',
                    'icon' => 'ban'
                ],
                'user' => null,
                'is_banned' => true,
                'message' => 'Your account has been banned.',
            ], 403);
        }

        // under 13: no functions at all — the frontend shows only the age alert
        $is_underage = $user->isUnderage();

        $allPermissions = $is_underage ? collect() : $user->getAllPermissions()->map(fn($p) => [
            'action'  => $p->action,
            'subject' => $p->subject,
        ])->values();

        return response()->json(array_merge($user->toArray(), [
            'casl_permissions' => $allPermissions,
            'is_underage'      => $is_underage,
            'min_age'          => \App\Models\User::MIN_AGE,
            'has_password'     => !$user->password_is_random,   // false → account/delete takes no password
            // "complete your profile": empty required fields; required → web shows the form until filled
            'profile_missing'  => \App\Services\ProfileCompletionService::missing($user),
            'profile_required' => \App\Services\ProfileCompletionService::required($user),
        ]));
    }

    /**
     * Self-service account deletion (Google Play User Data policy).
     * Used by the user page /delete-account and the mobile app.
     */
    public function deleteAccount(Request $request): JsonResponse
    {
        $user = $request->user();

        // Password required, except for a Google / Facebook sign-up that never set one
        // (users.password_is_random) — they have no password to type (App Store 5.1.1(v)).
        // Accounts created before that flag existed keep needing it ("Forgot password").
        $needs_password = !$user->password_is_random;

        $request->validate([
            'confirm'  => 'required|in:DELETE',
            'password' => ($needs_password ? 'required' : 'nullable') . '|string',
            'keep'     => 'nullable|array',
            'keep.*'   => 'in:' . implode(',', AccountDeletionService::KEEPABLE),
        ]);

        if ($needs_password && !Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Validation failed',
                'errors'  => ['password' => ['The password is incorrect.']],
            ], 422);
        }

        // posts.user_id is NOT NULL — staff who authored blog posts are deleted by an admin
        if (Post::where('user_id', $user->id)->exists()) {
            return response()->json(['message' => 'This account owns blog posts. Please contact support to delete it.'], 409);
        }

        AccountDeletionService::delete($user, $request->input('keep', []));

        return response()->json(['message' => 'Account deleted']);
    }
}
