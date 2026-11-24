<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserBlockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Block / unblock users — routes/api/get_user_routes.php (auth:sanctum + banned).
 * Docs: docs/FUNCTIONS_DOCS/user/user_blocks.md
 */
class UserBlockController extends Controller
{
    public function list(Request $request): JsonResponse
    {
        return response()->json(UserBlockService::list($request->user()));
    }

    public function block(Request $request, $user_id): JsonResponse
    {
        $user = $request->user();

        if ((int) $user_id === (int) $user->id) {
            return response()->json(['message' => "You can't block yourself"], 422);
        }

        if (!User::whereKey($user_id)->exists()) {
            return response()->json(['message' => 'User not found'], 404);
        }

        UserBlockService::block($user, (int) $user_id);

        return response()->json(['status' => 'blocked']);
    }

    public function unblock(Request $request, $user_id): JsonResponse
    {
        UserBlockService::unblock($request->user(), (int) $user_id);

        return response()->json(['status' => 'unblocked']);
    }
}
