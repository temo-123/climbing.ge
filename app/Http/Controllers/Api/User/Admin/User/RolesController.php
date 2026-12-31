<?php

namespace App\Http\Controllers\Api\User\Admin\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use App\Models\User\Role;
use App\Models\User\Role_permission;
use App\Models\User\Permission;
use App\Models\User;
use App\Models\User\User_permission;
use App\Models\User\User_role;

use App\Services\PermissionService;

use App\Notifications\permission\ChangePermissionNotification;
use Notification;

class RolesController extends Controller
{
    public function index()
    {
        if ($auth = PermissionService::authorize('role', 'show')) return $auth;
        return Role::latest('id')->get();
    }

    public function get_parmisions_list()
    {
        if ($auth = PermissionService::authorize('role', 'show')) return $auth;
        return Permission::latest('id')->get();
    }

    public function get_user_role(Type $var = null)
    {
        $auth = PermissionService::authorize('role', 'show');
        if ($auth) return $auth;
        # code...
    }

    public function get_user_permissions(Request $request)
    {
        if ($auth = PermissionService::authorize('role', 'show')) return $auth;
        $user = User::where("id", "=", $request->user_id)->firstOrFail();
        $user_role = array();
        if($user->role->count() > 0){
            $role = $user->role;
            $user_role = $role[0];
        }
        else{
            $user_role = [];
        }
        $user_permissions = $user->permissions;

        $data = [
            'user' => $user,
            'role' => $user_role,
            'permissions' => $user_permissions
        ];
        // dd($data);
        return $data;
    }

    public function del_user_pemisino(Request $request)
    {
        if ($auth = PermissionService::authorize('role', 'del')) return $auth;
        $permission = User_permission::where("permission_id", "=", $request->permission_id)->where("user_id", "=", $request->user_id)->first();
        $permission -> delete();
    }

    public function edit_permissions_and_role(Request $request)
    {   
        $auth = PermissionService::authorize('role', 'edit');
        if ($auth) return $auth;
        $message = '';
        if ($request->role) {
            $user_role = User_role::where("user_id", "=", $request->user_id)->first();
            if($user_role){
                $user_role['role_id'] = $request->role;
                $user_role->save();
            }
            else{
                $per = new User_role;
                $per['user_id'] = $request->user_id;
                $per['role_id'] = $request->role;
                $per->save();
            }
            
            $message = 'You have new role - "' . Role::where("id", "=", $request->role)->first()->name . '".';
        }

        if ($request->new_permissions) {
            foreach ($request->new_permissions as $permission) {
                $per = new User_permission;
                $per['user_id'] = $request->user_id;
                $per['permission_id'] = $permission['permission_id'];
                $per->save();
            }
            $message = "You have new permission/s. A new feature is available for you.";
        }

        $info = [
            "message" => $message
        ];
        
        $user = user::where("id", "=", $request->user_id)->first();
        Notification::route('mail', $user['email'])->notify(new ChangePermissionNotification($info));
    }

    public function create_role(Request $request)
    {
        $auth = PermissionService::authorize('role', 'add');
        if ($auth) return $auth;

        $request->validate([
            'role_data.name' => 'required|string|max:255',
            'role_data.description' => 'nullable|string|max:255',
            'permission_ids' => 'array',
            'permission_ids.*' => 'integer',
        ]);

        $role = DB::transaction(function () use ($request) {
            $role = new Role;
            $role->name = $request->role_data['name'];
            $role->description = $request->role_data['description'] ?? null;
            $role->slug = $this->uniqueSlug($request->role_data['name']);
            $role->save();

            $validIds = Permission::whereIn('id', $request->permission_ids ?? [])->pluck('id')->all();
            $role->permissions()->sync($validIds);

            return $role;
        });

        return response()->json($role, 201);
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $suffix = 1;

        while (Role::where('slug', $slug)->exists()) {
            $suffix++;
            $slug = $base . '-' . $suffix;
        }

        return $slug;
    }

    public function get_editing_role(Request $request)
    {
        $auth = PermissionService::authorize('role', 'show');
        if ($auth) return $auth;
        return Role::where("id", "=", $request->role_id)->first();
    }

    public function get_editing_role_permissions(Request $request)
    {
        $auth = PermissionService::authorize('role', 'show');
        if ($auth) return $auth;
        $role = Role::where("id", "=", $request->role_id)->firstOrFail();
        return $role->permissions;
    }

    public function edit_role(Request $request)
    {
        $auth = PermissionService::authorize('role', 'edit');
        if ($auth) return $auth;

        $request->validate([
            'role.name' => 'required|string|max:255',
            'role.description' => 'nullable|string|max:255',
            'permission_ids' => 'array',
            'permission_ids.*' => 'integer',
        ]);

        $editing_role = Role::findOrFail($request->role_id);

        DB::transaction(function () use ($request, $editing_role) {
            $editing_role->name = $request->role['name'];
            $editing_role->description = $request->role['description'] ?? null;
            $editing_role->save();

            $validIds = Permission::whereIn('id', $request->permission_ids ?? [])->pluck('id')->all();
            $editing_role->permissions()->sync($validIds);
        });

        return response()->json(['message' => 'Role updated']);
    }

    public function del_role(Request $request)
    {
        $auth = PermissionService::authorize('role', 'del');
        if ($auth) return $auth;
        $role = Role::where("id", "=", $request->role_id)->first();

        $role_permision = Role_permission::where("role_id", "=", $role->id)->get();
        foreach ($role_permision as $r_p) {
            $r_p -> delete();
        }

        $role -> delete();
    }

    public function bulk_delete(Request $request)
    {
        $auth = PermissionService::authorize('role', 'del');
        if ($auth) return $auth;

        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        // del_role() has no existing guard against deleting system-critical roles,
        // so defensively exclude 'admin' and 'ban' here — bulk mistakes have a
        // higher blast radius than single-row ones.
        $protected_slugs = ['admin', 'ban'];
        $ids = Role::whereIn('id', $request->ids)
            ->whereNotIn('slug', $protected_slugs)
            ->pluck('id')
            ->all();

        if (empty($ids)) {
            return response()->json(['success' => true, 'count' => 0]);
        }

        DB::transaction(function () use ($ids) {
            foreach ($ids as $id) {
                $role = Role::find($id);
                if (!$role) continue;

                $role_permision = Role_permission::where("role_id", "=", $role->id)->get();
                foreach ($role_permision as $r_p) {
                    $r_p->delete();
                }

                $role->delete();
            }
        });

        return response()->json(['success' => true, 'count' => count($ids)]);
    }

    public function sync_admin_permissions()
    {
        $auth = PermissionService::authorize('role', 'edit');
        if ($auth) return $auth;
        $admin = Role::where('slug', 'admin')->firstOrFail();
        $existing = Role_permission::where('role_id', $admin->id)->pluck('permission_id')->toArray();
        $all = Permission::pluck('id')->toArray();
        $missing = array_diff($all, $existing);

        foreach ($missing as $permId) {
            $rp = new Role_permission;
            $rp->role_id = $admin->id;
            $rp->permission_id = $permId;
            $rp->save();
        }

        return response()->json(['added' => count($missing)]);
    }
}
