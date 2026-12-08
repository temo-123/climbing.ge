<?php

namespace App\Services\Training;

use App\Models\Training\Training;
use App\Models\Training\TrainingFeedback;
use App\Models\Training\TrainingPlan;
use App\Models\Training\UserTrainingProfile;
use App\Models\Training\UserTrainingProgression;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Reads everything NextSessionPlanner::decide() needs from the database into
 * plain arrays. No decisions here — only loading and shaping.
 */
class PlannerStateLoader
{
    /** Newest feedbacks loaded per planning run (covers the 28-day window at any realistic volume). */
    public const FEEDBACK_WINDOW = 200;

    /** @return array<string, array> slug → NextSessionPlanner::trainingMeta() — published trainings only */
    public static function trainings(): array
    {
        $out = [];
        Training::with(['steps', 'products:id', 'categoryGroups:id'])->where('is_published', 1)->orderBy('slug')->get()
            ->each(function (Training $t) use (&$out) {
                $out[$t->slug] = NextSessionPlanner::trainingMeta(self::trainingRow($t));
            });
        return $out;
    }

    public static function trainingRow(Training $t): array
    {
        return [
            'slug' => $t->slug, 'type' => $t->type, 'role' => $t->role ?: 'workout', 'difficulty' => $t->difficulty,
            'intensity' => $t->intensity, 'stress_areas' => $t->stress_areas, 'min_rest_hours' => $t->min_rest_hours,
            'progression' => $t->progression, 'min_experience_years' => $t->min_experience_years,
            'hang_time' => $t->hang_time, 'rest_time' => $t->rest_time, 'reps' => $t->reps, 'sets' => $t->sets,
            'recover_time' => $t->recover_time, 'category_group_id' => $t->category_group_id, 'category_group_ids' => $t->category_group_ids,
            'product_ids' => $t->products->pluck('id')->all(),
            'steps' => $t->steps->map(fn($s) => ['phase' => $s->phase, 'duration_seconds' => (int) $s->duration_seconds])->all(),
        ];
    }

    public static function feedbackRow(TrainingFeedback $f): array
    {
        return [
            'id' => $f->id, 'training_id' => $f->training_id, 'training_type' => $f->training_type,
            'is_custom' => (bool) $f->is_custom, 'status' => $f->status,
            'completed_at' => CarbonImmutable::instance($f->completed_at)->utc(),
            'rpe' => (int) $f->rpe, 'difficulty' => $f->difficulty, 'pain_level' => $f->pain_level,
            'pain_areas' => $f->pain_areas ?? [], 'energy' => $f->energy,
            'enjoyment' => $f->enjoyment !== null ? (int) $f->enjoyment : null,
            'stop_reason' => $f->stop_reason, 'session_load' => (int) $f->session_load,
        ];
    }

    /** User's timezone: request → stored profile → Asia/Tbilisi. */
    public static function timezone(?string $requested, ?UserTrainingProfile $profile): string
    {
        foreach ([$requested, $profile?->timezone] as $tz) {
            if ($tz && in_array($tz, \DateTimeZone::listIdentifiers(), true)) return $tz;
        }
        return NextSessionPlanner::DEFAULT_TZ;
    }

    /**
     * @param array $ctx tz, active_plan_id, plan_start_date, last_change, last_rule
     */
    public static function load(User $user, array $ctx, CarbonImmutable $now): array
    {
        $profile = UserTrainingProfile::find($user->id);

        $feedbacks = TrainingFeedback::where('user_id', $user->id)
            ->orderByDesc('completed_at')->orderByDesc('id')
            ->limit(self::FEEDBACK_WINDOW)->get()
            ->map(fn($f) => self::feedbackRow($f))->all();

        $progressions = UserTrainingProgression::where('user_id', $user->id)->get()
            ->mapWithKeys(fn($p) => [$p->training_id => ['level' => (int) $p->level, 'consecutive_ok' => (int) $p->consecutive_ok]])
            ->all();

        $plan = null;
        if (!empty($ctx['active_plan_id']) && !empty($ctx['plan_start_date'])) {
            $p = TrainingPlan::with(['categoryGroups:id', 'sessions.planSessionTrainings.training'])
                ->where('slug', $ctx['active_plan_id'])->where('is_published', 1)->first();
            // a paid plan the user doesn't hold (expired, refunded) is ignored, like a locked training
            if ($p && !TrainingEntitlementService::canOpen($p->category_group_ids, TrainingEntitlementService::groupIds($user))) $p = null;
            if ($p) {
                $plan = [
                    'id' => $p->slug, 'start_date' => $ctx['plan_start_date'], 'weeks' => (int) $p->weeks,
                    'sessions' => $p->sessions->map(fn($s) => [
                        'day_index' => (int) $s->day_index,
                        // main block only — a day's warm-up / cool-down is never the planned session
                        'training_ids' => $s->block_rows('main')
                            ->map(fn($pst) => $pst->training?->slug)->filter()->values()->all(),
                    ])->all(),
                ];
            }
        }

        return [
            'now' => $now,
            'tz' => $ctx['tz'] ?? self::timezone(null, $profile),
            'feedbacks' => $feedbacks,
            'feedback_total' => TrainingFeedback::where('user_id', $user->id)->count(),
            'trainings' => self::trainings(),
            'entitled' => TrainingEntitlementService::groupIds($user),
            'profile' => [
                'experience_years' => $profile?->experience_years,
                'equipment' => $profile?->equipment,
                'products' => $profile?->products ?? [],
            ],
            'progressions' => $progressions,
            'last_change' => (int) ($ctx['last_change'] ?? 0),
            'last_rule' => $ctx['last_rule'] ?? null,
            'plan' => $plan,
        ];
    }
}
