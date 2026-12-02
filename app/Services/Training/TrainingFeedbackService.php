<?php

namespace App\Services\Training;

use App\Http\Controllers\Api\Training\TrainingController;
use App\Models\Training\Training;
use App\Models\Training\TrainingFeedback;
use App\Models\Training\TrainingRecommendation;
use App\Models\Training\UserTrainingProfile;
use App\Models\Training\UserTrainingProgression;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Post-training feedback → progression update → next recommendation (persisted).
 * The decisions themselves are in NextSessionPlanner (pure); this class only
 * reads / writes rows around it. Docs: docs/FUNCTIONS_DOCS/training/adaptive_planner.md
 */
class TrainingFeedbackService
{
    public const STALE_HOURS = 6;

    /**
     * Stores one feedback (idempotent on client_id) and returns the recommendation.
     *
     * @param array $in validated, snake_case (see StoreTrainingFeedbackRequest::normalized())
     * @return array{feedback: TrainingFeedback, recommendation: TrainingRecommendation, created: bool}
     */
    public static function store(User $user, array $in, ?CarbonImmutable $now = null): array
    {
        $now = $now ?? CarbonImmutable::now('UTC');

        return DB::transaction(function () use ($user, $in, $now) {
            $profile = self::upsertProfile($user, $in['context'] ?? []);
            $tz = PlannerStateLoader::timezone($in['context']['timezone'] ?? null, $profile);
            $ctx = self::context($in['context'] ?? [], $tz);

            $attrs = self::feedbackAttributes($in);
            $existing = TrainingFeedback::where('user_id', $user->id)->where('client_id', $in['client_id'])->lockForUpdate()->first();

            if ($existing) {
                $existing->fill($attrs);
                if (!self::reallyDirty($existing)) {
                    // Exact repeat (offline queue retry): same answer, nothing recomputed
                    $rec = TrainingRecommendation::where('user_id', $user->id)->where('based_on_feedback_id', $existing->id)
                        ->orderByDesc('id')->first()
                        ?? self::recommend($user, $ctx, $now, $existing->id);
                    return ['feedback' => $existing, 'recommendation' => $rec, 'created' => false];
                }
                // Edited answers: store them and re-plan, but don't apply the progression step twice
                $existing->save();
                $rec = self::recommend($user, $ctx + self::previousChange($user, $existing->id), $now, $existing->id);
                return ['feedback' => $existing, 'recommendation' => $rec, 'created' => false];
            }

            $feedback = TrainingFeedback::create($attrs + ['user_id' => $user->id, 'client_id' => $in['client_id']]);

            if (!empty($in['session']['recommendation_id'])) {
                TrainingRecommendation::where('user_id', $user->id)->where('id', (int) $in['session']['recommendation_id'])
                    ->update(['status' => 'completed', 'completed_feedback_id' => $feedback->id]);
            }

            $change = self::updateProgression($user, $feedback);

            $rec = self::recommend($user, $ctx + $change, $now, $feedback->id);
            return ['feedback' => $feedback, 'recommendation' => $rec, 'created' => true];
        });
    }

    /**
     * isDirty(), but JSON columns compared without key order — MySQL stores JSON
     * objects with its own key order, so a byte-identical retry would look changed.
     */
    private static function reallyDirty(TrainingFeedback $f): bool
    {
        $canon = function ($v) use (&$canon) {
            if (is_string($v)) { $d = json_decode($v, true); if (is_array($d)) $v = $d; }
            if (!is_array($v)) return $v;
            ksort($v);
            return array_map($canon, $v);
        };
        foreach (array_keys($f->getDirty()) as $key) {
            if (in_array($key, ['params', 'pain_areas'], true)
                && $canon($f->getAttributes()[$key] ?? null) == $canon($f->getRawOriginal($key))) {
                continue;
            }
            return true;
        }
        return false;
    }

    private static function upsertProfile(User $user, array $context): UserTrainingProfile
    {
        $p = $context['profile'] ?? [];
        $values = array_filter([
            'age'              => isset($p['age']) ? (int) $p['age'] : null,
            'sex'              => $p['sex'] ?? null,
            'weight_kg'        => $p['weight'] ?? $p['weight_kg'] ?? null,
            'height_cm'        => isset($p['height']) || isset($p['height_cm']) ? (int) ($p['height'] ?? $p['height_cm']) : null,
            'experience_years' => $p['experience_years'] ?? null,
            'climbing_grade'   => $p['climbing_grade'] ?? null,
            'timezone'         => $context['timezone'] ?? null,
        ], fn($v) => $v !== null && $v !== '');
        // lists: an empty array is a real answer ("no equipment"), so keep it
        if (array_key_exists('equipment', $p)) $values['equipment'] = array_values((array) $p['equipment']);
        if (array_key_exists('products', $p)) $values['products'] = array_values(array_map('intval', (array) $p['products']));

        $profile = UserTrainingProfile::firstOrNew(['user_id' => $user->id]);
        $profile->fill($values)->save();
        return $profile;
    }

    /** Planner context from the request's context block. */
    public static function context(array $c, string $tz): array
    {
        return [
            'tz' => $tz,
            'active_plan_id' => $c['active_plan_id'] ?? null,
            'plan_start_date' => $c['plan_start_date'] ?? null,
        ];
    }

    public static function contextHash(array $ctx): string
    {
        return md5(json_encode([$ctx['tz'] ?? null, $ctx['active_plan_id'] ?? null, $ctx['plan_start_date'] ?? null]));
    }

    private static function feedbackAttributes(array $in): array
    {
        $s = $in['session'];
        $params = self::params($s['params'] ?? []);

        $fb = [
            'training_id'      => !empty($s['is_custom']) ? null : ($s['training_id'] ?? null),
            'training_type'    => $s['training_type'],
            'training_name'    => mb_substr((string) $s['training_name'], 0, 255),
            'is_custom'        => (bool) ($s['is_custom'] ?? false),
            'plan_id'          => $s['plan_id'] ?? null,
            'recommendation_id'=> !empty($s['recommendation_id']) ? (int) $s['recommendation_id'] : null,
            'status'           => $s['status'],
            'started_at'       => self::time($s['started_at'] ?? null),
            'completed_at'     => self::time($s['completed_at']),
            'duration_seconds' => (int) ($s['duration_seconds'] ?? 0),
            'reps_completed'   => (int) ($s['reps_completed'] ?? 0),
            'sets_completed'   => (int) ($s['sets_completed'] ?? 0),
            'steps_completed'  => isset($s['steps_completed']) ? (int) $s['steps_completed'] : null,
            'steps_total'      => isset($s['steps_total']) ? (int) $s['steps_total'] : null,
            'params'           => $params,
            'rpe'              => (int) $in['rpe'],
            'difficulty'       => $in['difficulty'],
            'pain_level'       => $in['pain_level'] ?? 'none',
            'pain_areas'       => array_values(array_unique($in['pain_areas'] ?? [])),
            'energy'           => $in['energy'] ?? 'ok',
            'enjoyment'        => isset($in['enjoyment']) ? (int) $in['enjoyment'] : null,
            'stop_reason'      => $s['status'] === 'stopped' ? ($in['stop_reason'] ?? null) : null,
            'note'             => $in['note'] ?? null,
            'app_version'      => $in['app_version'] ?? null,
        ];
        $fb['session_load'] = NextSessionPlanner::sessionLoad($fb);
        return $fb;
    }

    /** params as the app names them (camelCase), integers only */
    private static function params(array $p): array
    {
        $out = [];
        foreach (['hangTime' => 'hang_time', 'restTime' => 'rest_time', 'reps' => 'reps', 'sets' => 'sets', 'recoverTime' => 'recover_time'] as $camel => $snake) {
            if (isset($p[$camel]) || isset($p[$snake])) $out[$camel] = (int) ($p[$camel] ?? $p[$snake]);
        }
        return $out;
    }

    private static function time($v): ?Carbon
    {
        return $v ? Carbon::parse($v)->setTimezone(config('app.timezone')) : null;
    }

    /** §4.4: one progression step for the training just done. @return array{last_change:int, last_rule:?string} */
    private static function updateProgression(User $user, TrainingFeedback $f): array
    {
        if ($f->is_custom || !$f->training_id) return ['last_change' => 0, 'last_rule' => null];

        $training = Training::with('steps')->where('slug', $f->training_id)->first();
        if (!$training) return ['last_change' => 0, 'last_rule' => null];

        $meta = NextSessionPlanner::trainingMeta(PlannerStateLoader::trainingRow($training->load('products:id')));
        $prog = UserTrainingProgression::firstOrNew(['user_id' => $user->id, 'training_id' => $f->training_id]);
        $cold = TrainingFeedback::where('user_id', $user->id)->count() < NextSessionPlanner::COLD_START_FEEDBACKS;

        $next = NextSessionPlanner::updateProgression(
            ['level' => (int) ($prog->level ?? 0), 'consecutive_ok' => (int) ($prog->consecutive_ok ?? 0)],
            PlannerStateLoader::feedbackRow($f), $cold
        );

        $prog->fill([
            'level' => $next['level'],
            'consecutive_ok' => $next['consecutive_ok'],
            'params' => NextSessionPlanner::paramsForLevel($meta, $next['level']),
            'step_scale' => $meta['steps'] ? NextSessionPlanner::stepScale($next['level']) : 1.0,
            'last_feedback_id' => $f->id,
        ])->save();

        return ['last_change' => $next['change'], 'last_rule' => $next['rule']];
    }

    /** What the last feedback did to its training's level (kept in the latest recommendation's inputs). */
    private static function previousChange(User $user, int $feedbackId): array
    {
        $inputs = TrainingRecommendation::where('user_id', $user->id)->where('based_on_feedback_id', $feedbackId)
            ->orderByDesc('id')->value('inputs');
        $inputs = is_string($inputs) ? json_decode($inputs, true) : ($inputs ?? []);
        return ['last_change' => (int) ($inputs['lastLevelChange'] ?? 0), 'last_rule' => $inputs['progressionRule'] ?? null];
    }

    /** Runs the planner and stores the result as the user's only active recommendation. */
    public static function recommend(User $user, array $ctx, CarbonImmutable $now, ?int $basedOnFeedbackId = null): TrainingRecommendation
    {
        $state = PlannerStateLoader::load($user, $ctx, $now);
        $out = NextSessionPlanner::decide($state);

        TrainingRecommendation::where('user_id', $user->id)->where('status', 'active')->update(['status' => 'superseded']);

        return TrainingRecommendation::create([
            'user_id' => $user->id,
            'based_on_feedback_id' => $basedOnFeedbackId ?? ($state['feedbacks'][0]['id'] ?? null),
            'training_id' => $out['training_id'],
            'action' => $out['action'],
            'recommended_date' => $out['recommended_date'],
            'rest_days' => min(255, $out['rest_days']),
            'readiness' => $out['readiness'],
            'adjustments' => $out['adjustments'] ?: null,
            'adjusted_params' => $out['params'] ? array_filter(['params' => $out['params'], 'steps' => $out['steps'], 'level' => $out['level']], fn($v) => $v !== null) : null,
            'step_scale' => $out['step_scale'],
            'reason_code' => $out['reason_code'],
            'warnings' => $out['warnings'] ?: null,
            'inputs' => $out['inputs'] + ['reasonParams' => $out['reason_params']],
            'algorithm_version' => NextSessionPlanner::ALGORITHM_VERSION,
            'status' => 'active',
            'context_hash' => self::contextHash($ctx),
        ]);
    }

    /**
     * GET next_recommendation: the stored active one, recomputed when it is older
     * than 6 h, its date has passed, or the plan / timezone context changed.
     * null = no feedback yet.
     */
    public static function next(User $user, array $ctx, ?CarbonImmutable $now = null): ?TrainingRecommendation
    {
        $now = $now ?? CarbonImmutable::now('UTC');
        $latestFeedbackId = TrainingFeedback::where('user_id', $user->id)->orderByDesc('completed_at')->orderByDesc('id')->value('id');
        if (!$latestFeedbackId) return null;

        $active = TrainingRecommendation::where('user_id', $user->id)->where('status', 'active')->orderByDesc('id')->first();
        $today = $now->setTimezone($ctx['tz'])->toDateString();

        $fresh = $active
            && CarbonImmutable::instance($active->created_at)->gt($now->subHours(self::STALE_HOURS))
            && $active->recommended_date->toDateString() >= $today
            && $active->context_hash === self::contextHash($ctx);
        if ($fresh) return $active;

        // keep the last progression change for the action label while recomputing
        $prev = $active && $active->based_on_feedback_id === $latestFeedbackId
            ? ['last_change' => (int) ($active->inputs['lastLevelChange'] ?? 0), 'last_rule' => $active->inputs['progressionRule'] ?? null]
            : self::previousChange($user, $latestFeedbackId);
        if ($active && $active->recommended_date->toDateString() < $today) $active->update(['status' => 'expired']);

        return self::recommend($user, $ctx + $prev, $now, $latestFeedbackId);
    }

    // ───────────── response ─────────────

    public static function reasonText(string $code, string $lang, array $params = []): ?string
    {
        static $texts = [];
        $lang = $lang === 'ka' ? 'ka' : 'en';
        $texts[$lang] ??= json_decode((string) @file_get_contents(resource_path("lang/training/{$lang}.json")), true) ?: [];
        $text = $texts[$lang][$code] ?? null;
        if ($text === null) return null;
        foreach ($params as $k => $v) $text = str_replace('{{' . $k . '}}', (string) $v, $text);
        return $text;
    }

    /** Recommendation JSON — §2.1. The training is the public Workout object with personal params. */
    public static function present(TrainingRecommendation $rec, User $user, string $lang): array
    {
        $training = null;
        if ($rec->training_id) {
            $t = Training::with(['steps', 'translations', 'products', 'categoryGroups:id'])->where('slug', $rec->training_id)->where('is_published', 1)->first();
            $entitled = TrainingEntitlementService::groupIds($user);
            // never hand out a paid training the user can't open (e.g. the subscription ran out meanwhile)
            if ($t && TrainingEntitlementService::canOpen($t->category_group_ids, $entitled)) {
                $training = TrainingController::format($t, $entitled);
                $adj = $rec->adjusted_params ?? [];
                foreach ($adj['params'] ?? [] as $k => $v) $training[$k] = $v;
                $training['steps'] = collect($training['steps'])->values()->all();
                if (!empty($adj['steps'])) {
                    foreach ($training['steps'] as $i => $step) {
                        if (isset($adj['steps'][$i]['duration_seconds'])) $training['steps'][$i]['durationSeconds'] = $adj['steps'][$i]['duration_seconds'];
                    }
                }
            }
        }

        return [
            'id' => (string) $rec->id,
            'action' => $rec->action,
            'recommendedDate' => $rec->recommended_date->toDateString(),
            'restDays' => (int) $rec->rest_days,
            'readiness' => (int) $rec->readiness,
            'training' => $training,
            'adjustments' => (object) ($rec->adjustments ?? []),
            'stepScale' => $rec->step_scale,
            'reasonCode' => $rec->reason_code,
            'reason' => self::reasonText($rec->reason_code, $lang, $rec->inputs['reasonParams'] ?? []),
            'warnings' => $rec->warnings ?? [],
            'algorithmVersion' => $rec->algorithm_version,
            'generatedAt' => CarbonImmutable::instance($rec->created_at)->utc()->toIso8601ZuluString(),
        ];
    }
}
