<?php

namespace App\Http\Controllers\Api\User\Admin\Guide;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Guide\Tech_tip_category;
use App\Services\PermissionService;

/**
 * Add / edit / delete tech tip categories. Uses the `article` permissions,
 * the same ones that manage the tips themselves.
 * See docs/FUNCTIONS_DOCS/guide/tech_tip_categories.md
 */
class TechTipCategoryController extends Controller
{
    public function get_editing_category($category_id)
    {
        $auth = PermissionService::authorize('article', 'show');
        if ($auth) return $auth;

        return Tech_tip_category::findOrFail($category_id);
    }

    public function add_category(Request $request)
    {
        $auth = PermissionService::authorize('article', 'add');
        if ($auth) return $auth;

        $validate = $this->validation($request);
        if ($validate != null) return $validate;

        $category = Tech_tip_category::create($this->form_values($request));

        return response()->json(['success' => true, 'id' => $category->id]);
    }

    public function edit_category(Request $request, $category_id)
    {
        $auth = PermissionService::authorize('article', 'edit');
        if ($auth) return $auth;

        $validate = $this->validation($request);
        if ($validate != null) return $validate;

        Tech_tip_category::findOrFail($category_id)->update($this->form_values($request));

        return response()->json(['success' => true]);
    }

    /**
     * Tips of a deleted category become uncategorised (FK is ON DELETE SET NULL).
     */
    public function del_category($category_id)
    {
        $auth = PermissionService::authorize('article', 'del');
        if ($auth) return $auth;

        Tech_tip_category::findOrFail($category_id)->delete();

        return response()->json(['success' => true]);
    }

    public function bulk_delete(Request $request)
    {
        $auth = PermissionService::authorize('article', 'del');
        if ($auth) return $auth;

        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        $deleted_count = Tech_tip_category::destroy($request->ids);

        return response()->json(['success' => true, 'count' => $deleted_count]);
    }

    private function form_values(Request $request): array
    {
        return [
            'us_name' => strip_tags($request->data['us_name']),
            'ka_name' => strip_tags($request->data['ka_name']),
            'sort_num' => (int) ($request->data['sort_num'] ?? 0),
        ];
    }

    private function validation(Request $request)
    {
        $validator = validator($request->data ?? [], [
            'us_name' => 'required|string|max:191',
            'ka_name' => 'required|string|max:191',
            'sort_num' => 'nullable|integer|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->messages(),
            ], 422);
        }
    }
}
