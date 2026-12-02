<?php

namespace App\Services\Training;

use App\Models\Training\TrainingCategoryGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Which paid training category groups a user can open right now.
 *
 *   a workout / plan with no linked categories → free for everyone
 *   linked to one or more (Pro, Gold…)        → needs an active paid / trial payment for
 *                                               ANY of them, or for a higher tier whose group
 *                                               has includes_lower_tiers = 1 (Elite ⇒ Pro)
 *   (links: training_category_group_training / _training_plan — TrainingAccessService)
 *
 * Docs: docs/FUNCTIONS_DOCS/training/paid_categories.md
 */
class TrainingEntitlementService
{
    /**
     * One row per accessible published group, with the latest expiry (null = forever).
     * @return array<int, array{category_group_id:int, slug:string, expires_at:?string}>
     */
    public static function entitlements(?User $user): array
    {
        if (!$user) return [];

        $rows = DB::table('user_training_payments as p')
            ->join('training_category_groups as pg', 'pg.id', '=', 'p.category_group_id')
            ->join('training_category_groups as g', function ($j) {
                $j->where('g.is_published', 1)->where(function ($q) {
                    $q->whereColumn('g.id', 'pg.id')
                      ->orWhere(fn($q2) => $q2->where('pg.includes_lower_tiers', 1)->whereColumn('g.tier', '<', 'pg.tier'));
                });
            })
            ->where('p.user_id', $user->id)
            ->where('p.status', 'paid')
            ->where(fn($q) => $q->whereNull('p.expires_at')->orWhere('p.expires_at', '>', now()))
            ->groupBy('g.id', 'g.slug')
            // access needs a payment running NOW; already-paid renewals that start later
            // (stacked periods) still extend the reported expiry
            ->havingRaw('SUM(p.starts_at IS NULL OR p.starts_at <= ?) > 0', [now()])
            ->orderBy('g.id')
            ->selectRaw('g.id as category_group_id, g.slug, CASE WHEN SUM(p.expires_at IS NULL) > 0 THEN NULL ELSE MAX(p.expires_at) END as expires_at')
            ->get();

        return $rows->map(fn($r) => [
            'category_group_id' => (int) $r->category_group_id,
            'slug'              => $r->slug,
            'expires_at'        => $r->expires_at ? \Carbon\Carbon::parse($r->expires_at)->toIso8601ZuluString() : null,
        ])->all();
    }

    /** @return int[] */
    public static function groupIds(?User $user): array
    {
        return array_map(fn($e) => $e['category_group_id'], self::entitlements($user));
    }

    /**
     * Free (no category), or the user holds ANY of the item's categories.
     * @param int|int[]|null $categoryGroupIds the item's linked categories (category_group_ids)
     */
    public static function canOpen(int|array|null $categoryGroupIds, array $entitledGroupIds): bool
    {
        $ids = array_map('intval', array_filter((array) $categoryGroupIds, fn ($v) => $v !== null));
        return !$ids || (bool) array_intersect($ids, $entitledGroupIds);
    }

    /** Group ids whose free trial this user has already used (any status). */
    public static function usedTrialGroupIds(?User $user): array
    {
        if (!$user) return [];
        return DB::table('user_training_payments')->where('user_id', $user->id)->where('period', 'trial')
            ->pluck('category_group_id')->map(fn($id) => (int) $id)->unique()->values()->all();
    }

    /** Published group for checkout / trial, or null. */
    public static function publishedGroup($id): ?TrainingCategoryGroup
    {
        return TrainingCategoryGroup::where('is_published', 1)->find((int) $id);
    }
}
