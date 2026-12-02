<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use Validator;
use Auth;
use Mail;
use Hash;

use App\Models\User;
use App\Models\User\Role;
use App\Models\User\Permission;
use App\Models\User\user_notification;

use App\Models\User\User_role;
use App\Models\User\User_permission;

use App\Services\Abstract\ImageControllService;

/**
 * The signed-in user's own account (photo, password, permissions).
 * Reading or managing OTHER users is admin-only: Admin\User\UsersController
 * (set_user/*, user:show). The unprotected copies that lived here were removed.
 */
class UsersController extends Controller
{
    public function get_auth_user_data() {
        return auth()->user();
    }

    public function update_password(Request $request)
    {
        $user = $request->user();
        $old = (string) data_get($request->all(), 'data.old_pass', '');
        $new = (string) data_get($request->all(), 'data.new_pass', '');

        #Match The Old Password
        if (!Hash::check($old, $user->password)) {
            return "Old Password Doesn't match!";
        }
        if (mb_strlen($new) < 8) {
            return response()->json('The new password must be at least 8 characters.', 422);
        }

        # save() (not a query update) so User::booted() clears password_is_random
        $user->password = Hash::make($new);
        $user->setRememberToken(\Illuminate\Support\Str::random(60));
        $user->save();

        # sign out every other device — a stolen token must not survive a password change
        $current = $user->currentAccessToken();
        $user->tokens()->when($current && isset($current->id), fn ($q) => $q->where('id', '!=', $current->id))->delete();

        return "Password changed successfully!";
    }


    public function get_auth_user_permissions(Request $request)
    {
        $user = $request->user();

        if (!$user) {
            return response()->json('Plees login', 401);
        }

        // under 13: no functions (docs/FUNCTIONS_DOCS/global/age_restriction.md)
        if ($user->isUnderage()) {
            return response()->json([]);
        }

        return $user->getAllPermissions()->map(fn($p) => [
            'action'  => $p->action,
            'subject' => $p->subject,
        ])->values();
    }
    public function user_image_update(Request $request)
    {
        if (Auth::user()) {
            // only your own photo — the id in the URL used to be trusted as-is
            if ((int) $request->user_id !== (int) Auth::user()->id) {
                return response()->json(['message' => 'Forbidden'], 403);
            }
            $user = user::where('id', '=', Auth::user()->id)->first();
            if($user->image != null){
                if($request->hasFile('image') || $request->filled('image_base64')){
                    $file_new_name = ImageControllService::image_update('images/user_profil_img/', $user, $request, 'image', 'image', 3);
                    $user['image'] = $file_new_name;
                }

                $user -> save();
            }
            else{
                if($request->hasFile('image') || $request->filled('image_base64')){
                    $file_new_name = ImageControllService::image_upload('images/user_profil_img/', $request, 'image', 3);
                    $user['image'] = $file_new_name;
                }
        
                $user -> save();
            }
        }
        else{
            return 'Plees login';
        }
    }
}
