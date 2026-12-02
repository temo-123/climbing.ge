<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class VerificationController extends Controller
{
    /**
     * Verify user's email address.
     *
     * @param Request $request
     * @param int $user_id
     * @param string $hash
     * @return JsonResponse
     */
    public function verify(Request $request, int $user_id, string $hash): JsonResponse
    {
        $user = User::find($user_id);
        
        if (!$user) {
            return response()->json([
                'message' => 'User not found'
            ], 404);
        }

        $expectedHash = hash_hmac('sha256', $user->email . '|' . $user->id, config('app.key'));

        if (!hash_equals($expectedHash, $hash)) {
            return response()->json([
                'message' => 'Invalid verification link'
            ], 400);
        }

        if ($user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Email already verified'
            ], 200);
        }

        $user->markEmailAsVerified();
        // the address is proven now → attach what it did as a guest (donations, comments, ascents…)
        try {
            \App\Services\GuestDataLinkingService::link_all($user);
        } catch (\Throwable $e) {
            report($e);
        }
        self::send_welcome($user);

        return response()->json([
            'message' => 'Email verified successfully',
            'user' => $user
        ], 200);
    }

    /**
     * Resend verification email.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function resend(Request $request): JsonResponse
    {
        $user = $request->user();
        
        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 401);
        }

        if ($user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Email already verified'
            ], 200);
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            report($e);
            return response()->json([
                'message' => 'Could not send verification email. Please try again in a moment.'
            ], 500);
        }

        return response()->json([
            'message' => 'Verification email sent'
        ], 200);
    }

    /** First confirmation → welcome mail (queued). A mail problem must never break verification. */
    private static function send_welcome(User $user): void
    {
        try {
            $user->notify(new \App\Notifications\WelcomeEmailNotification());
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
