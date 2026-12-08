<?php

namespace App\Http\Controllers\Api\User\Admin\Training;

use App\Http\Controllers\Controller;
use App\Models\Training\Training;
use App\Services\Abstract\ImageControllService;
use App\Services\PermissionService;
use App\Services\Training\TrainingAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TrainingController extends Controller
{
    // Planner metadata + paid category (docs/FUNCTIONS_DOCS/training/adaptive_planner.md, paid_categories.md).
    // All optional: empty = the planner's default for the training's type / free.
    const PLANNER_RULES = [
        'intensity' => 'nullable|integer|min:1|max:5',
        'stress_areas' => 'nullable|array',
        'stress_areas.*' => 'in:fingers,wrist,elbow,shoulder,back,skin',
        'min_rest_hours' => 'nullable|integer|min:0|max:720',
        'min_experience_years' => 'nullable|numeric|min:0|max:50',
        'progression' => 'nullable|array',
        'progression.maxHangTime' => 'nullable|integer|min:1|max:600',
        'progression.maxReps' => 'nullable|integer|min:1|max:100',
        'progression.maxSets' => 'nullable|integer|min:1|max:50',
        'progression.minRestTime' => 'nullable|integer|min:0|max:600',
        'category_group_id' => 'nullable|integer|exists:training_category_groups,id',
    ];

    // Warm-up / cool-down use (docs/FUNCTIONS_DOCS/training/warmup_cooldown.md). Not sent = unchanged.
    private static function role_rules(): array
    {
        return [
            'role' => 'nullable|in:' . implode(',', Training::ROLES),
            'suits' => 'nullable|array',
            'suits.*' => 'in:' . implode(',', Training::SUITS),
        ];
    }

    private static function roleAttributes(Request $request, array $data): array
    {
        $out = [];
        if ($request->exists('role')) $out['role'] = $data['role'] ?? 'workout';
        if ($request->exists('suits') || $request->exists('role')) {
            // a normal workout has no "suits"; empty = general warm-up / cool-down
            $suits = array_values(array_unique($data['suits'] ?? []));
            $out['suits'] = (($out['role'] ?? 'workout') !== 'workout' && $suits) ? $suits : null;
        }
        return $out;
    }

    /** Paid categories from the form (several allowed); not sent = unchanged. */
    private static function sync_groups(Request $request, int $id): void
    {
        $groups = TrainingAccessService::requested($request);
        if ($groups !== null) TrainingAccessService::apply('training', [$id], 'set', $groups);
    }

    /** Only the planner keys the request actually sent, so older clients can't wipe them. */
    private static function plannerAttributes(Request $request, array $data): array
    {
        $out = [];
        // category_group_id is the mirror written by TrainingAccessService (see sync_groups)
        foreach (['intensity', 'min_rest_hours', 'min_experience_years'] as $k) {
            if ($request->exists($k)) $out[$k] = $data[$k] ?? null;
        }
        if ($request->exists('stress_areas')) {
            $areas = array_values(array_unique($data['stress_areas'] ?? []));
            $out['stress_areas'] = $areas ?: null;
        }
        if ($request->exists('progression')) {
            $caps = array_map('intval', array_filter($data['progression'] ?? [], fn($v) => $v !== null && $v !== ''));
            $out['progression'] = $caps ?: null;
        }
        return $out;
    }

    /**
     * Linked (compatible) products always include the main shop product: the planner's
     * "user owns a compatible product" check and the app's productIds read only the pivot.
     */
    private static function linkedProductIds(array $data): array
    {
        $ids = array_map('intval', $data['product_ids'] ?? []);
        if (!empty($data['product_id'])) $ids[] = (int) $data['product_id'];
        return array_values(array_unique($ids));
    }

    // GET set_training/get_category_groups — paid categories for the training form's select
    function get_category_groups()
    {
        $auth = PermissionService::authorize('training', 'show');
        if ($auth) return $auth;

        return \App\Models\Training\TrainingCategoryGroup::orderBy('sort_order')->orderBy('id')
            ->get(['id', 'slug', 'us_name', 'ka_name', 'tier', 'is_published']);
    }

    // GET set_training/get_training_feedback/{id} — read-only feedback stats for the Feedback tab
    function get_training_feedback($id)
    {
        $auth = PermissionService::authorize('training', 'show');
        if ($auth) return $auth;

        $training = Training::where('id', strip_tags($id))->first();
        if (!$training) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $q = DB::table('training_feedback')->where('training_id', $training->slug);
        $total = (clone $q)->count();
        $pct = fn($n) => $total ? round(100 * $n / $total, 1) : 0;
        $byDifficulty = (clone $q)->groupBy('difficulty')->selectRaw('difficulty, COUNT(*) c')->pluck('c', 'difficulty');
        $byPain = (clone $q)->groupBy('pain_level')->selectRaw('pain_level, COUNT(*) c')->pluck('c', 'pain_level');

        $areas = [];
        (clone $q)->where('pain_level', '!=', 'none')->pluck('pain_areas')->each(function ($json) use (&$areas) {
            foreach ((array) json_decode((string) $json, true) as $a) $areas[$a] = ($areas[$a] ?? 0) + 1;
        });
        arsort($areas);

        return response()->json([
            'total' => $total,
            'last_30_days' => (clone $q)->where('completed_at', '>=', now()->subDays(30))->count(),
            'users' => (clone $q)->distinct()->count('user_id'),
            'avg_rpe' => $total ? round((float) (clone $q)->avg('rpe'), 1) : null,
            'avg_enjoyment' => ($e = (clone $q)->whereNotNull('enjoyment')->avg('enjoyment')) !== null ? round((float) $e, 1) : null,
            'too_hard_pct' => $pct($byDifficulty['too_hard'] ?? 0),
            'just_right_pct' => $pct($byDifficulty['just_right'] ?? 0),
            'too_easy_pct' => $pct($byDifficulty['too_easy'] ?? 0),
            'stopped' => (clone $q)->where('status', 'stopped')->count(),
            'pain_mild' => (int) ($byPain['mild'] ?? 0),
            'pain_sharp' => (int) ($byPain['sharp'] ?? 0),
            'pain_areas' => $areas,
            // no user identity — only what helps tune the training
            'recent_pain' => (clone $q)->where('pain_level', '!=', 'none')->orderByDesc('completed_at')->limit(10)
                ->get(['completed_at', 'pain_level', 'pain_areas', 'rpe', 'difficulty', 'note'])
                ->map(fn($r) => [
                    'date' => substr((string) $r->completed_at, 0, 10), 'pain_level' => $r->pain_level,
                    'pain_areas' => json_decode((string) $r->pain_areas, true) ?: [], 'rpe' => $r->rpe,
                    'difficulty' => $r->difficulty, 'note' => $r->note,
                ])->values(),
        ]);
    }

    function get_all_trainings()
    {
        $auth = PermissionService::authorize('training', 'show');
        if ($auth) return $auth;

        return Training::with(['steps', 'translations', 'product.us_product', 'product.product_subcategory', 'products.us_product'])->orderByDesc('created_at')->get();
    }

    function get_training_data($id)
    {
        $auth = PermissionService::authorize('training', 'show');
        if ($auth) return $auth;

        $training = Training::with(['steps', 'translations', 'product.us_product', 'product.product_subcategory', 'products.us_product', 'categoryGroups:id'])->where('id', strip_tags($id))->first();
        if (!$training) {
            return response()->json(['error' => 'Not found'], 404);
        }

        return $training;
    }

    function search_products(Request $request)
    {
        $auth = PermissionService::authorize('training', 'show');
        if ($auth) return $auth;

        $query = $request->query('query', '');
        $subcategory_id = $request->query('subcategory_id');

        $products = \App\Models\Shop\Product::with('us_product')
            ->when($subcategory_id, function ($q) use ($subcategory_id) {
                $q->where('subcategory_id', $subcategory_id);
            })
            ->when($query, function ($q) use ($query) {
                $q->whereHas('us_product', function ($sq) use ($query) {
                    $sq->where('title', 'like', '%' . $query . '%');
                });
            })
            ->limit($subcategory_id ? 500 : 40)
            ->get()
            ->map(function ($p) {
                return [
                    'id' => $p->id,
                    'title' => optional($p->us_product)->title ?? 'Product #' . $p->id,
                ];
            });

        return response()->json(['products' => $products]);
    }

    function create_training(Request $request)
    {
        $auth = PermissionService::authorize('training', 'add');
        if ($auth) return $auth;

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'description' => 'nullable|string',
            'type' => 'required|in:fingerboard,campus,flexibility,strength,endurance',
            'difficulty' => 'nullable|in:easy,medium,hard',
            'target_muscle' => 'nullable|string|max:160',
            'coach_tip' => 'nullable|string',
            'image_url' => 'nullable|string|max:500',
            'image' => 'nullable|image|mimes:jpeg,jpg,png,gif,webp|max:30720',
            'product_id' => 'nullable|exists:products,id',
            'hang_time' => 'nullable|integer',
            'rest_time' => 'nullable|integer',
            'reps' => 'nullable|integer',
            'sets' => 'nullable|integer',
            'recover_time' => 'nullable|integer',
            'is_published' => 'nullable|boolean',
            'steps' => 'nullable|array',
            'steps.*.phase' => 'required_with:steps|in:prepare,hang,rest,recover,work,stretch',
            'steps.*.duration_seconds' => 'required_with:steps|integer|min:0',
            // validate() returns only keys that have rules — without these the step
            // label / instructions / kept image_url were silently dropped on every save
            'steps.*.label' => 'nullable|string|max:120',
            'steps.*.instructions' => 'nullable|string',
            'steps.*.image_url' => 'nullable|string|max:500',
            'steps.*.image' => 'nullable|image|mimes:jpeg,jpg,png,gif,webp|max:30720',
            // index of an earlier step in this request whose uploaded image this step reuses
            // (the form sends a file shared by several steps only once)
            'steps.*.image_from' => 'nullable|integer|min:0',
            'translations' => 'nullable|array',
            'product_ids' => 'nullable|array',
            'product_ids.*' => 'integer|exists:products,id',
        ] + self::PLANNER_RULES + self::role_rules() + TrainingAccessService::form_rules());

        $image_url = $data['image_url'] ?? null;
        if ($request->hasFile('image')) {
            $uploaded = ImageControllService::animated_image_upload('/images/training_img/', $request, 'image', 2);
            if ($uploaded) {
                $image_url = url('/images/training_img/' . $uploaded);
            }
        }

        $training = DB::transaction(function () use ($data, $request, $image_url) {
            $training = Training::create([
                'slug' => $this->generateId($data['name']),
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'type' => $data['type'],
                'difficulty' => $data['difficulty'] ?? 'medium',
                'target_muscle' => $data['target_muscle'] ?? null,
                'coach_tip' => $data['coach_tip'] ?? null,
                'image_url' => $image_url,
                'product_id' => $data['product_id'] ?? null,
                'hang_time' => $data['hang_time'] ?? 7,
                'rest_time' => $data['rest_time'] ?? 3,
                'reps' => $data['reps'] ?? 6,
                'sets' => $data['sets'] ?? 4,
                'recover_time' => $data['recover_time'] ?? 180,
                'is_published' => $data['is_published'] ?? 1,
            ] + self::plannerAttributes($request, $data) + self::roleAttributes($request, $data));

            $this->syncSteps($training, $data['steps'] ?? [], $request);
            $this->syncTranslations($training, $data['translations'] ?? []);
            $training->products()->sync(self::linkedProductIds($data));
            self::sync_groups($request, $training->id);

            return $training;
        });

        return $training->load(['steps', 'translations', 'products', 'categoryGroups:id']);
    }

    function update_training(Request $request, $id)
    {
        $auth = PermissionService::authorize('training', 'edit');
        if ($auth) return $auth;

        $training = Training::where('id', strip_tags($id))->first();
        if (!$training) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'description' => 'nullable|string',
            'type' => 'required|in:fingerboard,campus,flexibility,strength,endurance',
            'difficulty' => 'nullable|in:easy,medium,hard',
            'target_muscle' => 'nullable|string|max:160',
            'coach_tip' => 'nullable|string',
            'image_url' => 'nullable|string|max:500',
            'image' => 'nullable|image|mimes:jpeg,jpg,png,gif,webp|max:30720',
            'product_id' => 'nullable|exists:products,id',
            'hang_time' => 'nullable|integer',
            'rest_time' => 'nullable|integer',
            'reps' => 'nullable|integer',
            'sets' => 'nullable|integer',
            'recover_time' => 'nullable|integer',
            'is_published' => 'nullable|boolean',
            'steps' => 'nullable|array',
            'steps.*.phase' => 'required_with:steps|in:prepare,hang,rest,recover,work,stretch',
            'steps.*.duration_seconds' => 'required_with:steps|integer|min:0',
            // validate() returns only keys that have rules — without these the step
            // label / instructions / kept image_url were silently dropped on every save
            'steps.*.label' => 'nullable|string|max:120',
            'steps.*.instructions' => 'nullable|string',
            'steps.*.image_url' => 'nullable|string|max:500',
            'steps.*.image' => 'nullable|image|mimes:jpeg,jpg,png,gif,webp|max:30720',
            // index of an earlier step in this request whose uploaded image this step reuses
            // (the form sends a file shared by several steps only once)
            'steps.*.image_from' => 'nullable|integer|min:0',
            'translations' => 'nullable|array',
            'product_ids' => 'nullable|array',
            'product_ids.*' => 'integer|exists:products,id',
        ] + self::PLANNER_RULES + self::role_rules() + TrainingAccessService::form_rules());

        $image_url = $data['image_url'] ?? null;
        if ($request->hasFile('image')) {
            $uploaded = ImageControllService::animated_image_upload('/images/training_img/', $request, 'image', 2);
            if ($uploaded) {
                $image_url = url('/images/training_img/' . $uploaded);
            }
        }

        DB::transaction(function () use ($training, $data, $request, $image_url) {
            $training->update([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'type' => $data['type'],
                'difficulty' => $data['difficulty'] ?? 'medium',
                'target_muscle' => $data['target_muscle'] ?? null,
                'coach_tip' => $data['coach_tip'] ?? null,
                'image_url' => $image_url,
                'product_id' => $data['product_id'] ?? null,
                'hang_time' => $data['hang_time'] ?? 7,
                'rest_time' => $data['rest_time'] ?? 3,
                'reps' => $data['reps'] ?? 6,
                'sets' => $data['sets'] ?? 4,
                'recover_time' => $data['recover_time'] ?? 180,
                'is_published' => $data['is_published'] ?? $training->is_published,
            ] + self::plannerAttributes($request, $data) + self::roleAttributes($request, $data));

            $this->syncSteps($training, $data['steps'] ?? [], $request);
            $this->syncTranslations($training, $data['translations'] ?? []);
            $training->products()->sync(self::linkedProductIds($data));
            self::sync_groups($request, $training->id);
        });

        return $training->fresh(['steps', 'translations', 'products', 'categoryGroups:id']);
    }

    function del_training($id)
    {
        $auth = PermissionService::authorize('training', 'del');
        if ($auth) return $auth;

        $training = Training::where('id', strip_tags($id))->first();
        if (!$training) {
            return response()->json(['error' => 'Not found'], 404);
        }

        if (DB::table('plan_session_trainings')->where('training_id', $training->id)->exists()) {
            return response()->json(['error' => 'Cannot delete a training that is used in a training plan'], 422);
        }

        // cover + step images (a URL a copied workout still uses is kept)
        \App\Services\DeletionService::training_files($training->id);
        $training->delete();

        return response()->json(['success' => true]);
    }

    function bulk_delete(Request $request)
    {
        $auth = PermissionService::authorize('training', 'del');
        if ($auth) return $auth;

        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        $blocked = DB::table('plan_session_trainings')->whereIn('training_id', $request->ids)->pluck('training_id')->unique()->values();
        $deletable = array_diff($request->ids, $blocked->all());

        if (!empty($deletable)) {
            foreach ($deletable as $id) {
                \App\Services\DeletionService::training_files((int) $id);
            }
            Training::whereIn('id', $deletable)->delete();
        }

        return response()->json(['success' => true, 'count' => count($deletable), 'skipped' => $blocked]);
    }

    function bulk_publish(Request $request)
    {
        $auth = PermissionService::authorize('training', 'edit');
        if ($auth) return $auth;

        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        Training::whereIn('id', $request->ids)->update(['is_published' => 1]);

        return response()->json(['success' => true, 'count' => count($request->ids)]);
    }

    function bulk_unpublish(Request $request)
    {
        $auth = PermissionService::authorize('training', 'edit');
        if ($auth) return $auth;

        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        Training::whereIn('id', $request->ids)->update(['is_published' => 0]);

        return response()->json(['success' => true, 'count' => count($request->ids)]);
    }

    protected function syncSteps(Training $training, array $steps, ?Request $request = null): void
    {
        $training->steps()->delete();
        $uploaded_urls = [];
        foreach (array_values($steps) as $index => $step) {
            $image_url = $step['image_url'] ?? null;

            if ($request && $request->hasFile("steps.$index.image")) {
                $uploaded = ImageControllService::animated_image_upload('/images/training_step_img/', $request, "steps.$index.image", 2);
                if ($uploaded) {
                    $image_url = url('/images/training_step_img/' . $uploaded);
                    $uploaded_urls[$index] = $image_url;
                }
            } elseif (isset($step['image_from']) && isset($uploaded_urls[(int) $step['image_from']])) {
                $image_url = $uploaded_urls[(int) $step['image_from']];
            }

            $training->steps()->create([
                'step_order' => $index + 1,
                'phase' => $step['phase'],
                'label' => $step['label'] ?? null,
                'duration_seconds' => $step['duration_seconds'],
                'image_url' => $image_url,
                'instructions' => $step['instructions'] ?? null,
            ]);
        }
    }

    protected function syncTranslations(Training $training, array $translations): void
    {
        $training->translations()->delete();
        foreach ($translations as $locale => $translation) {
            if (empty(array_filter($translation ?? []))) continue;
            $training->translations()->create([
                'locale' => $locale,
                'name' => $translation['name'] ?? null,
                'description' => $translation['description'] ?? null,
                'coach_tip' => $translation['coach_tip'] ?? null,
                'target_muscle' => $translation['target_muscle'] ?? null,
            ]);
        }
    }

    protected function generateId(string $name): string
    {
        $base = Str::slug($name) ?: 'training';
        $id = $base;
        while (Training::where('slug', $id)->exists()) {
            $id = $base . '-' . Str::lower(Str::random(6));
        }
        return $id;
    }
}
