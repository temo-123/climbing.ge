<?php

namespace App\Http\Controllers\Api\User\Training;

use App\Http\Controllers\Controller;
use App\Http\Requests\Training\StoreTrainingFeedbackRequest;
use App\Models\Training\TrainingFeedback;
use App\Models\Training\TrainingRecommendation;
use App\Models\Training\UserTrainingProfile;
use App\Services\Training\PlannerStateLoader;
use App\Services\Training\TrainingFeedbackService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Training app: post-session feedback and the adaptive next-session recommendation.
 * auth:sanctum + banned (routes/api/get_user_routes.php → user_training).
 * Docs: docs/FUNCTIONS_DOCS/training/adaptive_planner.md
 */
class TrainingFeedbackController extends Controller
{
    // POST /api/user_training/feedback
    public function store(StoreTrainingFeedbackRequest $request)
    {
        $user = $request->user();
        $data = $request->normalized();

        $result = TrainingFeedbackService::store($user, $data);

        return response()->json([
            'feedback' => ['id' => $result['feedback']->id, 'clientId' => $result['feedback']->client_id],
            'recommendation' => TrainingFeedbackService::present($result['recommendation'], $user, $data['lang'] ?? 'en'),
        ], $result['created'] ? 201 : 200);
    }

    // GET /api/user_training/next_recommendation?lang=&active_plan_id=&plan_start_date=&tz=
    public function next(Request $request)
    {
        $request->validate([
            'lang' => 'nullable|in:en,ka',
            'active_plan_id' => 'nullable|string|max:191',
            'plan_start_date' => 'nullable|date_format:Y-m-d',
            'tz' => 'nullable|timezone',
        ]);
        $user = $request->user();

        $tz = PlannerStateLoader::timezone($request->query('tz'), UserTrainingProfile::find($user->id));
        $ctx = TrainingFeedbackService::context([
            'active_plan_id' => $request->query('active_plan_id') ?: $request->query('activePlanId'),
            'plan_start_date' => $request->query('plan_start_date') ?: $request->query('planStartDate'),
        ], $tz);

        $rec = TrainingFeedbackService::next($user, $ctx);
        if (!$rec) return response()->noContent();

        return response()->json(['recommendation' => TrainingFeedbackService::present($rec, $user, $request->query('lang', 'en'))]);
    }

    // POST /api/user_training/recommendations/{id}/status  {status: started|dismissed}
    public function status(Request $request, $id)
    {
        $data = $request->validate(['status' => 'required|in:started,dismissed']);

        $rec = TrainingRecommendation::where('user_id', $request->user()->id)->where('id', (int) $id)->first();
        if (!$rec) return response()->json(['error' => 'Not found'], 404);

        if ($data['status'] === 'started') {
            $rec->update(['status' => 'started', 'started_at' => $rec->started_at ?? now()]);
        } else {
            $rec->update(['status' => 'dismissed']);
        }

        return response()->json(['id' => (string) $rec->id, 'status' => $rec->status]);
    }

    // GET /api/user_training/feedback?since=<ISO>&per_page=  — newest first (multi-device)
    public function index(Request $request)
    {
        $request->validate(['since' => 'nullable|date', 'per_page' => 'nullable|integer|min:1|max:100']);

        $q = TrainingFeedback::where('user_id', $request->user()->id)->orderByDesc('completed_at')->orderByDesc('id');
        if ($request->filled('since')) {
            $q->where('updated_at', '>=', CarbonImmutable::parse($request->query('since'))->setTimezone(config('app.timezone')));
        }
        $page = $q->paginate((int) $request->query('per_page', 50));

        return response()->json([
            'data' => collect($page->items())->map(fn(TrainingFeedback $f) => [
                'id' => $f->id, 'clientId' => $f->client_id, 'trainingId' => $f->training_id,
                'trainingType' => $f->training_type, 'trainingName' => $f->training_name, 'isCustom' => (bool) $f->is_custom,
                'planId' => $f->plan_id, 'recommendationId' => $f->recommendation_id ? (string) $f->recommendation_id : null,
                'status' => $f->status,
                'startedAt' => $f->started_at?->utc()->toIso8601ZuluString(),
                'completedAt' => $f->completed_at->utc()->toIso8601ZuluString(),
                'durationSeconds' => $f->duration_seconds, 'repsCompleted' => $f->reps_completed, 'setsCompleted' => $f->sets_completed,
                'stepsCompleted' => $f->steps_completed, 'stepsTotal' => $f->steps_total, 'params' => (object) ($f->params ?? []),
                'rpe' => $f->rpe, 'difficulty' => $f->difficulty, 'painLevel' => $f->pain_level, 'painAreas' => $f->pain_areas ?? [],
                'energy' => $f->energy, 'enjoyment' => $f->enjoyment, 'stopReason' => $f->stop_reason, 'note' => $f->note,
                'sessionLoad' => $f->session_load,
                'updatedAt' => $f->updated_at?->utc()->toIso8601ZuluString(),
            ])->values(),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
