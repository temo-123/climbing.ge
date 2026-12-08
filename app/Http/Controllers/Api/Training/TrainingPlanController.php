<?php

namespace App\Http\Controllers\Api\Training;

use App\Http\Controllers\Controller;
use App\Models\Training\TrainingPlan;
use App\Services\Training\TrainingEntitlementService;
use Illuminate\Http\Request;

class TrainingPlanController extends Controller
{
    // ?sort=name|id (default id). docs/TRAINING.md
    function get_all_plans(Request $request)
    {
        $plans = TrainingPlan::with(['translations', 'categoryGroups:id', 'sessions.planSessionTrainings.training.steps', 'sessions.planSessionTrainings.training.translations', 'sessions.planSessionTrainings.training.products', 'sessions.planSessionTrainings.training.categoryGroups:id'])
            ->where('is_published', 1)
            ->when($request->query('sort') === 'name', fn($q) => $q->orderBy('name'))
            ->orderBy('id')
            ->get();

        $entitled = TrainingEntitlementService::groupIds(auth('sanctum')->user());

        return $plans->map(fn($plan) => self::format($plan, $entitled))->values();
    }

    function get_plan_data($id)
    {
        $plan = TrainingPlan::with(['translations', 'categoryGroups:id', 'sessions.planSessionTrainings.training.steps', 'sessions.planSessionTrainings.training.translations', 'sessions.planSessionTrainings.training.products', 'sessions.planSessionTrainings.training.categoryGroups:id'])
            ->where('slug', strip_tags($id))
            ->where('is_published', 1)
            ->first();

        if (!$plan) {
            return response()->json(['error' => 'Not found'], 404);
        }

        return self::format($plan, TrainingEntitlementService::groupIds(auth('sanctum')->user()));
    }

    /**
     * A paid plan (linked to one or more categories) the caller holds none of keeps its name and
     * schedule for the paywall, but every workout in it comes back locked (no steps).
     * docs/FUNCTIONS_DOCS/training/paid_categories.md
     */
    public static function format(TrainingPlan $plan, array $entitledGroupIds = []): array
    {
        $locked = !TrainingEntitlementService::canOpen($plan->category_group_ids, $entitledGroupIds);

        return [
            'id' => $plan->slug,
            'name' => $plan->name,
            'emoji' => $plan->emoji,
            'level' => $plan->level,
            'tagline' => $plan->tagline,
            'description' => $plan->description,
            'coachNote' => $plan->coach_note,
            'daysPerWeek' => $plan->days_per_week,
            'weeks' => $plan->weeks,
            'isPreset' => true,
            'categoryGroupId' => $plan->category_group_id,   // lowest tier, older app builds
            'categoryGroupIds' => $plan->category_group_ids,
            'isLocked' => $locked,
            'sessions' => $plan->sessions->map(fn($session) => [
                'dayIndex' => $session->day_index,
                'dayLabel' => $session->day_label,
                // workouts = the main block only (older app builds read just this list);
                // warmups / cooldowns are optional and may be empty. docs/FUNCTIONS_DOCS/training/warmup_cooldown.md
                'workouts' => $session->block_rows('main')->map(
                    fn($pst) => TrainingController::format($pst->training, $entitledGroupIds, $locked)
                )->values(),
                'warmups' => $session->block_rows('warmup')->map(
                    fn($pst) => TrainingController::format($pst->training, $entitledGroupIds, $locked)
                )->values(),
                'cooldowns' => $session->block_rows('cooldown')->map(
                    fn($pst) => TrainingController::format($pst->training, $entitledGroupIds, $locked)
                )->values(),
            ])->values(),
            'translations' => $plan->translations->mapWithKeys(fn($t) => [
                $t->locale => [
                    'name' => $t->name,
                    'tagline' => $t->tagline,
                    'description' => $t->description,
                    'coachNote' => $t->coach_note,
                ],
            ]),
        ];
    }
}
