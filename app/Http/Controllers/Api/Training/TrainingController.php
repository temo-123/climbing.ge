<?php

namespace App\Http\Controllers\Api\Training;

use App\Http\Controllers\Controller;
use App\Models\Training\Training;
use App\Services\Training\TrainingEntitlementService;
use Illuminate\Http\Request;

class TrainingController extends Controller
{
    function get_all_trainings(Request $request)
    {
        $query = Training::with(['steps', 'translations', 'products', 'categoryGroups:id'])->where('is_published', 1);

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        // ?role=workout|warmup|cooldown — warmup / cooldown also return 'both'; ?suits=fingerboard → that category + general ones
        if (in_array($request->query('role'), ['warmup', 'cooldown'], true)) {
            $query->whereIn('role', [$request->query('role'), 'both']);
        } elseif ($request->query('role') === 'workout') {
            $query->where('role', 'workout');
        }
        if ($request->filled('suits') && in_array($request->query('suits'), Training::SUITS, true)) {
            $suits = $request->query('suits');
            $query->where(fn($q) => $q->whereNull('suits')->orWhereJsonLength('suits', 0)->orWhereJsonContains('suits', $suits));
        }

        if ($request->filled('product_id')) {
            $query->where('product_id', $request->product_id);
        }

        // Dual-flow: guests see paid trainings locked; auth('sanctum') because this route has no auth middleware
        $entitled = TrainingEntitlementService::groupIds(auth('sanctum')->user());

        return $query->get()->map(fn($training) => self::format($training, $entitled))->values();
    }

    function get_training_data($id)
    {
        $training = Training::with(['steps', 'translations', 'products', 'categoryGroups:id'])
            ->where('slug', strip_tags($id))
            ->where('is_published', 1)
            ->first();

        if (!$training) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $entitled = TrainingEntitlementService::groupIds(auth('sanctum')->user());
        // the full training (steps) only for callers who can open it — lists / plans show it locked instead
        if (!TrainingEntitlementService::canOpen($training->category_group_ids, $entitled)) {
            return response()->json(['message' => 'subscription_required', 'categoryGroupId' => $training->category_group_id,
                'categoryGroupIds' => $training->category_group_ids], 403);
        }

        return self::format($training, $entitled);
    }

    /**
     * Public Workout object. Paid trainings (linked to one or more categories) the caller holds none of
     * entitled to come back with isLocked: true and no steps —
     * docs/FUNCTIONS_DOCS/training/paid_categories.md
     *
     * @param int[] $entitledGroupIds TrainingEntitlementService::groupIds() of the caller
     * @param bool  $forceLock        the training sits in a paid plan the caller can't open
     */
    public static function format(Training $training, array $entitledGroupIds = [], bool $forceLock = false): array
    {
        $locked = $forceLock || !TrainingEntitlementService::canOpen($training->category_group_ids, $entitledGroupIds);

        return [
            'id' => $training->slug,
            'name' => $training->name,
            'description' => $training->description,
            'type' => $training->type,
            // workout | warmup | cooldown | both, and the categories a warm-up / cool-down suits ([] = general)
            'role' => $training->role ?: 'workout',
            'suits' => array_values($training->suits ?? []),
            'difficulty' => $training->difficulty,
            'targetMuscle' => $training->target_muscle,
            'coachTip' => $training->coach_tip,
            'imageUrl' => $training->image_url,
            'productId' => $training->product_id,
            'productIds' => $training->products->pluck('id')->values(),
            'hangTime' => $training->hang_time,
            'restTime' => $training->rest_time,
            'reps' => $training->reps,
            'sets' => $training->sets,
            'recoverTime' => $training->recover_time,
            // every paid category that opens it (any one is enough); categoryGroupId = the
            // lowest tier of them, kept for older app builds
            'categoryGroupId' => $training->category_group_id,
            'categoryGroupIds' => $training->category_group_ids,
            'isLocked' => $locked,
            'steps' => $locked ? [] : $training->steps->map(fn($step) => [
                'order' => $step->step_order,
                'phase' => $step->phase,
                'label' => $step->label,
                'durationSeconds' => $step->duration_seconds,
                'imageUrl' => $step->image_url,
                'instructions' => $step->instructions,
            ])->values(),
            'translations' => $training->translations->mapWithKeys(fn($t) => [
                $t->locale => [
                    'name' => $t->name,
                    'description' => $t->description,
                    'coachTip' => $t->coach_tip,
                    'targetMuscle' => $t->target_muscle,
                ],
            ]),
        ];
    }
}
