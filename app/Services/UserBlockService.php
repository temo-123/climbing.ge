<?php

namespace App\Services;

use App\Models\User;
use App\Models\User\UserBlock;
use App\Models\User\UserFollow;
use Illuminate\Support\Facades\DB;

/**
 * Blocking users (App Store guideline 1.2).
 *
 * A blocks B → B's content (comments + answers, route / multi-pitch reviews and
 * ascents, summit ascents, partner posts, climber list) is left out of every
 * public list A loads with a token; follows between A and B are removed in
 * both directions; B can't follow A or answer A's comments.
 *
 * Public list endpoints are dual-flow (guest or user) → the viewer is always
 * resolved with the sanctum guard here, never auth().
 * Docs: docs/FUNCTIONS_DOCS/user/user_blocks.md
 */
class UserBlockService
{
    /** The user behind the request's Bearer token, or null for guests. */
    public static function viewer(): ?User
    {
        return auth('sanctum')->user();
    }

    /**
     * Ids of users $user (default: the request's viewer) blocked.
     * Empty for guests, so callers can always `whereNotIn(..., $ids)`.
     */
    public static function blocked_ids(?User $user = null): array
    {
        $user = $user ?? self::viewer();
        if (!$user) return [];

        // cached on the request (one query per request, never shared between requests / tests)
        $key = 'cg_blocked_ids:' . $user->id;
        $attrs = request()->attributes;
        if (!$attrs->has($key)) {
            $attrs->set($key, UserBlock::where('user_id', $user->id)
                ->pluck('blocked_user_id')
                ->map(fn ($id) => (int) $id)
                ->all());
        }

        return $attrs->get($key);
    }

    /**
     * Leave out rows authored by users the viewer blocked. NULL authors (guests,
     * "Deleted user" content kept anonymously) stay — a plain `NOT IN` would drop them.
     */
    public static function exclude_blocked($query, string $column = 'user_id', ?User $viewer = null)
    {
        $ids = self::blocked_ids($viewer);
        if (!$ids) return $query;

        return $query->where(fn ($q) => $q->whereNull($column)->orWhereNotIn($column, $ids));
    }

    /** Did $blocker block $blocked? */
    public static function has_blocked($blocker_id, $blocked_id): bool
    {
        if (!$blocker_id || !$blocked_id) return false;

        return UserBlock::where('user_id', $blocker_id)->where('blocked_user_id', $blocked_id)->exists();
    }

    /** Either of the two blocked the other. */
    public static function blocked_between($a_id, $b_id): bool
    {
        if (!$a_id || !$b_id) return false;

        return UserBlock::where(fn ($q) => $q->where('user_id', $a_id)->where('blocked_user_id', $b_id))
            ->orWhere(fn ($q) => $q->where('user_id', $b_id)->where('blocked_user_id', $a_id))
            ->exists();
    }

    /** Idempotent. Removes follows in both directions. */
    public static function block(User $user, int $blocked_id): void
    {
        DB::transaction(function () use ($user, $blocked_id) {
            UserBlock::firstOrCreate(['user_id' => $user->id, 'blocked_user_id' => $blocked_id]);

            UserFollow::where(fn ($q) => $q->where('follower_id', $user->id)->where('followed_id', $blocked_id))
                ->orWhere(fn ($q) => $q->where('follower_id', $blocked_id)->where('followed_id', $user->id))
                ->delete();
        });

        request()->attributes->remove('cg_blocked_ids:' . $user->id);
    }

    /** Idempotent. */
    public static function unblock(User $user, int $blocked_id): void
    {
        UserBlock::where('user_id', $user->id)->where('blocked_user_id', $blocked_id)->delete();

        request()->attributes->remove('cg_blocked_ids:' . $user->id);
    }

    /** Users $user blocked, newest block first — only public-safe columns. */
    public static function list(User $user)
    {
        return User::query()
            ->join('user_blocks', 'user_blocks.blocked_user_id', '=', 'users.id')
            ->where('user_blocks.user_id', $user->id)
            ->orderByDesc('user_blocks.updated_at')
            ->orderByDesc('user_blocks.id')
            ->get(['users.id', 'users.name', 'users.surname', 'users.image', 'user_blocks.updated_at'])
            ->map(fn ($u) => [
                'id'         => $u->id,
                'name'       => $u->name,
                'surname'    => $u->surname,
                'image'      => $u->image,
                'updated_at' => $u->updated_at,
            ])
            ->values();
    }
}
