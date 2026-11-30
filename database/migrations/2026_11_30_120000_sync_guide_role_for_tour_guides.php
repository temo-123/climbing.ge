<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tour guides (docs/FUNCTIONS_DOCS/shop/tour_guides.md#guide-role--guide-page): the Guide page
 * needs `tour_guide › show`. Tour creators and users placed through the old "change user"
 * modal became guides without getting that permission, so their Guide page refused them.
 *
 * Gives the Guide role to everyone who guides a tour (user_tours) or is in charge of a
 * reservation (tour_reservations.guide_id) and has no `tour_guide › show` yet, directly or
 * via a role. Banned users are skipped. Idempotent; from now on TourGuideService::add_guide
 * and change_user_relation grant the role themselves (ensure_guide_role).
 */
return new class extends Migration
{
    public function up(): void
    {
        $guideRoleId = DB::table('roles')->where('slug', 'guide')->value('id');
        $permissionId = DB::table('permissions')->where('subject', 'tour_guide')->where('action', 'show')->value('id');
        // created by 2026_11_12_100000_sync_tour_guide_permission_and_guide_role
        if (!$guideRoleId || !$permissionId) return;

        $hasPermission = DB::table('user_role')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'user_role.role_id')
            ->where('role_permissions.permission_id', $permissionId)
            ->pluck('user_role.user_id')
            ->merge(DB::table('user_permissions')->where('permission_id', $permissionId)->pluck('user_id'));

        $banned = DB::table('user_role')->join('roles', 'roles.id', '=', 'user_role.role_id')
            ->where('roles.slug', 'ban')->pluck('user_role.user_id');

        $guides = DB::table('user_tours')->distinct()->pluck('user_id')
            ->merge(DB::table('tour_reservations')->whereNotNull('guide_id')->distinct()->pluck('guide_id'))
            ->map(fn ($id) => (int) $id)->unique()
            ->diff($hasPermission->map(fn ($id) => (int) $id))
            ->diff($banned->map(fn ($id) => (int) $id));

        // only users that still exist
        $userIds = DB::table('users')->whereIn('id', $guides->values())->pluck('id');

        $now = now();
        foreach ($userIds as $userId) {
            $has = DB::table('user_role')->where('user_id', $userId)->where('role_id', $guideRoleId)->exists();
            if (!$has) {
                DB::table('user_role')->insert(['user_id' => $userId, 'role_id' => $guideRoleId, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    /** Data repair: the granted roles can't be told apart from ones given by hand, so they stay. */
    public function down(): void
    {
    }
};
