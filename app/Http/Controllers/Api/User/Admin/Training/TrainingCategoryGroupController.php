<?php

namespace App\Http\Controllers\Api\User\Admin\Training;

use App\Http\Controllers\Controller;
use App\Models\Training\TrainingCategoryGroup;
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Admin CMS → Training → Price categories: CRUD for training_category_groups
 * (paid training bundles, their prices per period, trial, store SKUs).
 * Permission subject `training_category`. docs/FUNCTIONS_DOCS/training/paid_categories.md#admin
 */
class TrainingCategoryGroupController extends Controller
{
    function get_all_category_groups()
    {
        $auth = PermissionService::authorize('training_category', 'show');
        if ($auth) return $auth;

        $trainings = DB::table('trainings')->whereNotNull('category_group_id')->groupBy('category_group_id')
            ->selectRaw('category_group_id, COUNT(*) c')->pluck('c', 'category_group_id');
        $active = DB::table('user_training_payments')->where('status', 'paid')
            ->where(fn($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->groupBy('category_group_id')->selectRaw('category_group_id, COUNT(DISTINCT user_id) c')->pluck('c', 'category_group_id');

        return TrainingCategoryGroup::orderBy('sort_order')->orderBy('id')->get()->map(fn($g) => $g->toArray() + [
            'trainings_count' => (int) ($trainings[$g->id] ?? 0),
            'active_users' => (int) ($active[$g->id] ?? 0),
        ])->values();
    }

    function get_category_group($id)
    {
        $auth = PermissionService::authorize('training_category', 'show');
        if ($auth) return $auth;

        $group = TrainingCategoryGroup::find((int) $id);
        return $group ?: response()->json(['error' => 'Not found'], 404);
    }

    function create_category_group(Request $request)
    {
        $auth = PermissionService::authorize('training_category', 'add');
        if ($auth) return $auth;

        $group = TrainingCategoryGroup::create(self::attributes($request->validate(self::rules())));
        return response()->json($group, 201);
    }

    function update_category_group(Request $request, $id)
    {
        $auth = PermissionService::authorize('training_category', 'edit');
        if ($auth) return $auth;

        $group = TrainingCategoryGroup::find((int) $id);
        if (!$group) return response()->json(['error' => 'Not found'], 404);

        $group->update(self::attributes($request->validate(self::rules($group->id))));
        return $group->fresh();
    }

    // Blocked while trainings or payments use it: deleting must never silently free paid trainings.
    function del_category_group($id)
    {
        $auth = PermissionService::authorize('training_category', 'del');
        if ($auth) return $auth;

        $group = TrainingCategoryGroup::find((int) $id);
        if (!$group) return response()->json(['error' => 'Not found'], 404);

        if (DB::table('trainings')->where('category_group_id', $group->id)->exists()) {
            return response()->json(['error' => 'trainings_in_use', 'message' => 'Move its trainings to another category (or to free) first.'], 422);
        }
        if (DB::table('user_training_payments')->where('category_group_id', $group->id)->exists()) {
            return response()->json(['error' => 'payments_exist', 'message' => 'This category has payments — unpublish it instead.'], 422);
        }

        $group->delete();
        return response()->json(['success' => true]);
    }

    private static function rules(?int $ignoreId = null): array
    {
        $price = 'nullable|numeric|min:0|max:99999999';
        return [
            'slug' => ['required', 'string', 'max:64', 'alpha_dash', Rule::unique('training_category_groups', 'slug')->ignore($ignoreId)],
            'us_name' => 'required|string|max:255',
            'ka_name' => 'nullable|string|max:255',
            'us_description' => 'nullable|string|max:5000',
            'ka_description' => 'nullable|string|max:5000',
            'us_features' => 'nullable|array|max:20',
            'us_features.*' => 'nullable|string|max:255',
            'ka_features' => 'nullable|array|max:20',
            'ka_features.*' => 'nullable|string|max:255',
            'tier' => 'required|integer|min:1|max:255',
            'includes_lower_tiers' => 'nullable|boolean',
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'icon' => 'nullable|string|max:64',
            'currency' => 'nullable|string|size:3',
            'price_month' => $price, 'price_quarter' => $price, 'price_year' => $price, 'price_lifetime' => $price,
            'store_product_ids' => 'nullable|array',
            'store_product_ids.month' => 'nullable|string|max:255',
            'store_product_ids.quarter' => 'nullable|string|max:255',
            'store_product_ids.year' => 'nullable|string|max:255',
            'store_product_ids.lifetime' => 'nullable|string|max:255',
            'trial_days' => 'nullable|integer|min:0|max:255',
            'sort_order' => 'nullable|integer',
            'is_published' => 'nullable|boolean',
        ];
    }

    private static function attributes(array $d): array
    {
        $list = fn($v) => array_values(array_filter(array_map('trim', (array) ($v ?? [])), fn($s) => $s !== '')) ?: null;
        $skus = array_filter(array_intersect_key((array) ($d['store_product_ids'] ?? []), array_flip(TrainingCategoryGroup::PERIODS)), fn($v) => $v !== null && $v !== '');

        return [
            'slug' => $d['slug'],
            'us_name' => $d['us_name'],
            'ka_name' => $d['ka_name'] ?? null,
            'us_description' => $d['us_description'] ?? null,
            'ka_description' => $d['ka_description'] ?? null,
            'us_features' => $list($d['us_features'] ?? null),
            'ka_features' => $list($d['ka_features'] ?? null),
            'tier' => (int) $d['tier'],
            'includes_lower_tiers' => (bool) ($d['includes_lower_tiers'] ?? true),
            'color' => $d['color'] ?? null,
            'icon' => $d['icon'] ?? null,
            'currency' => strtoupper($d['currency'] ?? 'GEL'),
            'price_month' => $d['price_month'] ?? null,
            'price_quarter' => $d['price_quarter'] ?? null,
            'price_year' => $d['price_year'] ?? null,
            'price_lifetime' => $d['price_lifetime'] ?? null,
            'store_product_ids' => $skus ?: null,
            'trial_days' => (int) ($d['trial_days'] ?? 0),
            'sort_order' => (int) ($d['sort_order'] ?? 0),
            'is_published' => (bool) ($d['is_published'] ?? false),
        ];
    }
}
