<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Controller;
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Auth;
use App\Models\User\Task;

/**
 * Staff tasks. Everyone sees the tasks assigned to them; the full task board
 * needs a task-panel permission. Only public user columns are returned.
 */
class TaskController extends Controller
{
    const USER_COLUMNS = 'id,name,surname,image';

    // the permissions that open a task board (guide / shop task panels, task admin)
    const BOARD_PERMISSIONS = [['task', 'show'], ['task', 'add'], ['task', 'edit'], ['guide_task', 'show'], ['shop_task', 'show']];

    private function with_users()
    {
        return Task::with(['from_user:' . self::USER_COLUMNS, 'for_user:' . self::USER_COLUMNS]);
    }

    public function get_all_tasks(Request $request)
    {
        if ($auth = PermissionService::authorizeAny(self::BOARD_PERMISSIONS)) return $auth;

        $query = $this->with_users()->latest();
        if ($request->global_category) {
            $query->where('global_category', $request->global_category);
        }
        return $query->get();
    }

    public function get_user_tasks(Request $request)
    {
        $user = Auth::user();
        $query = $this->with_users()
            ->where('for_user_id', $user->id)
            ->latest();
        if ($request->global_category) {
            $query->where('global_category', $request->global_category);
        }
        return $query->get();
    }

    public function get_task_data(Request $request)
    {
        $task = $this->with_users()->where('id', $request->task_id)->first();
        if (!$task) return response()->json(['message' => 'Not found'], 404);

        // your own task (assigned to you or by you), or any task with a board permission
        $me = $request->user()->id;
        if ((int) $task->for_user_id !== $me && (int) $task->from_user_id !== $me) {
            if ($auth = PermissionService::authorizeAny(self::BOARD_PERMISSIONS)) return $auth;
        }
        return $task;
    }
}
