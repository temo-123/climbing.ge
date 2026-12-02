<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use Auth;

use Mail;

use App\Models\User;
use App\Models\User\user_notification;
use App\Services\ProfileCompletionService;

class UserOptionController extends Controller
{
    /**
     * Every key the notification preferences UI can toggle. Used both to fill
     * in defaults for users who never saved preferences yet (or saved before a
     * key was added) and to whitelist what update_user_notification_data will
     * persist, since notification_type is stored as free-form JSON.
     */
    private const NOTIFICATION_KEYS = [
        'seasonal_picks', 'shop_sales', 'all_off',
        'add_new_gym', 'add_new_ice_spot', 'add_new_outdoor_spot', 'add_new_product',
        'add_new_sector', 'add_new_service', 'add_new_techtip', 'add_new_tour',
        'add_new_mount', 'add_new_summit', 'add_new_blog_post', 'add_new_film',
        'favorite_film', 'favorite_outdoor', 'favorite_product', 'interested_event',
        'news', 'sector_updated', 'news_updated', 'outdoor_spot_updated',
        'ice_spot_updated', 'techtip_updated', 'gym_updated', 'product_updated',
        'service_updated', 'tour_updated', 'mount_updated', 'summit_updated',
        'blog_post_updated', 'film_updated',
    ];


    // public function get_user_data()
    // {
    //     return auth()->user();
    // }

    /**
     * "Complete your profile" form (social sign-ups, checkout): saves only the
     * required fields that are sent; every field the account still misses must be
     * in the request. → { profile_missing: [] } — docs/FUNCTIONS_DOCS/user/profile_completion.md
     */
    public function complete_profile(Request $request)
    {
        $user = $request->user();
        $missing = ProfileCompletionService::missing($user);

        // what's missing is required; a filled field may be corrected at the same time
        $rules = [];
        foreach (ProfileCompletionService::RULES as $field => $rule) {
            if (in_array($field, $missing, true) || $request->has($field)) $rules[$field] = $rule;
        }

        $validator = \Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        foreach ($validator->validated() as $field => $value) {
            $user->{$field} = is_string($value) ? trim($value) : $value;
        }
        $user->save();

        return response()->json([
            'message'         => 'Profile saved',
            'profile_missing' => ProfileCompletionService::missing($user),
            'is_underage'     => $user->isUnderage(),
        ]);
    }

    function get_selected_user_data(Request $request) {
        // your own profile; anyone else's only with the admin user:show permission
        $me = $request->user();
        if ((int) $request->user_id !== (int) $me->id) {
            if ($auth = \App\Services\PermissionService::authorize('user', 'show')) return $auth;
        }
        $user = User::where('id', '=', $request->user_id)->first();
        if (!$user) return response()->json(['message' => 'Not found'], 404);
        $user->sites;
        return $user;
    }

    public function user_info_update(Request $request)
    {
        if (Auth::user()) {
            if(Auth::user()->id == $request->user_id){
                $editing_item = User::where('id', '=', Auth::user()->id)->first();

                $new_email = trim((string) ($request->data['email'] ?? ''));
                $email_changed = strcasecmp($new_email, (string) $editing_item->email) !== 0;
                if ($email_changed) {
                    $email_check = \Validator::make(['email' => $new_email], [
                        'email' => 'required|email|max:255|unique:users,email,' . $editing_item->id,
                    ]);
                    if ($email_check->fails()) {
                        return response()->json(['message' => 'Validation failed', 'errors' => $email_check->errors()], 422);
                    }
                }

                // date of birth — kept as is when the field is left empty
                $birthday = trim((string) ($request->data['birthday'] ?? ''));
                if ($birthday !== '') {
                    $birthday_check = \Validator::make(['birthday' => $birthday], [
                        'birthday' => 'date|before:today|after:1900-01-01',
                    ]);
                    if ($birthday_check->fails()) {
                        return response()->json(['message' => 'Validation failed', 'errors' => $birthday_check->errors()], 422);
                    }
                    $editing_item['birthday'] = $birthday;
                }

                $editing_item['name'] = $request->data['name'];
                $editing_item['surname'] = $request->data['surname'];
                $editing_item['country'] = $request->data['country'];
                $editing_item['city'] = $request->data['city'];
                $editing_item['phone_number'] = $request->data['phone_number'];
                $editing_item['email'] = $email_changed ? $new_email : $editing_item->email;
                $editing_item['my_bio'] = $request->data['my_bio'] ?? null;

                if (in_array($request->data['lang'] ?? null, ['us', 'ka'])) {
                    $editing_item['lang'] = $request->data['lang'];
                }

                // A new address has to be verified again (docs/AUTH.md#email-verification).
                // The verification link hashes the e-mail, so links sent to the old one stop working.
                if ($email_changed) {
                    $editing_item->email_verified_at = null;
                }

                $editing_item -> update();

                // new address → new verification mail; the options page shows a "Resend" button too
                $verification_sent = null;
                if ($email_changed) {
                    try {
                        $editing_item->sendEmailVerificationNotification();
                        $verification_sent = true;
                    } catch (\Throwable $e) {
                        report($e);   // the user can resend from the notice / options page
                        $verification_sent = false;
                    }
                }

                return response()->json([
                    'email_changed'     => $email_changed,
                    'verification_sent' => $verification_sent,
                    'email_verified_at' => $editing_item->email_verified_at,
                ]);
            }
            else{
                return 'Error';
            }
        }
        else{
            return 'Plees login';
        }
    }
    
    // Personal defaults (options page "Preferences" tab + welcome questions).
    // The frontend applies them once per device after login (services/preferences.js).
    const GRADE_SYSTEMS = ['yds', 'uiaa'];
    const MOUNT_GRADE_SYSTEMS = ['russian', 'french'];

    // welcome-question interests → the "new content" notification keys they switch on
    const INTEREST_NOTIFICATIONS = [
        'outdoor'        => ['add_new_outdoor_spot', 'add_new_sector'],
        'ice'            => ['add_new_ice_spot'],
        'indoor'         => ['add_new_gym'],
        'mountaineering' => ['add_new_mount', 'add_new_summit'],
        'shop'           => ['add_new_product'],
        'tours'          => ['add_new_tour', 'add_new_service'],
        'blog'           => ['add_new_blog_post', 'news'],
        'films'          => ['add_new_film'],
    ];

    public function get_preferences(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'lang'         => $user->lang,
            'grade'        => $user->grade,
            'mount_grade'  => $user->mount_grade,
            'animations'   => (bool) $user->animations,
            // last offline-guidebook download in the mobile app (null = never / cleared) — set via offline_download
            'use_offline_data_on_mobile' => $user->use_offline_data_on_mobile?->toIso8601String(),
            'onboarded_at' => $user->onboarded_at,
            'updated_at'   => $user->updated_at,
        ]);
    }

    public function update_preferences(Request $request)
    {
        $request->validate([
            'lang'        => 'nullable|in:us,ka',
            'grade'       => 'nullable|in:' . implode(',', self::GRADE_SYSTEMS),
            'mount_grade' => 'nullable|in:' . implode(',', self::MOUNT_GRADE_SYSTEMS),
            'animations'  => 'nullable|boolean',
            'interests'   => 'nullable|array',
            'interests.*' => 'in:' . implode(',', array_keys(self::INTEREST_NOTIFICATIONS)),
            'onboarded'   => 'nullable|boolean',
        ]);

        $user = $request->user();
        foreach (['lang', 'grade', 'mount_grade'] as $key) {
            if ($request->has($key)) $user->{$key} = $request->input($key);
        }
        if ($request->has('animations')) $user->animations = $request->boolean('animations');
        if ($request->boolean('onboarded') && !$user->onboarded_at) $user->onboarded_at = now();
        $user->save();

        // interests only ever switch notifications on, never off
        if ($request->filled('interests')) {
            $record = user_notification::firstOrNew(['user_id' => $user->id]);
            $types = array_merge(array_fill_keys(self::NOTIFICATION_KEYS, false), $record->notification_type ?? []);
            foreach ($request->input('interests') as $interest) {
                foreach (self::INTEREST_NOTIFICATIONS[$interest] as $key) $types[$key] = true;
            }
            $record->notification_type = array_intersect_key($types, array_flip(self::NOTIFICATION_KEYS));
            $record->save();
        }

        return $this->get_preferences($request);
    }

    /**
     * Mobile app finished downloading the offline guidebook → remember when.
     * The server sets the time itself; anything in the body is ignored.
     * (users.use_offline_data_on_mobile — docs/USER_PAGE.md#preferences--welcome-questions)
     */
    public function set_offline_download(Request $request)
    {
        $user = $request->user();
        if (!$user) return response()->json(['message' => 'Please login'], 401);

        $user->use_offline_data_on_mobile = now();
        $user->save();

        return response()->json(['use_offline_data_on_mobile' => $user->use_offline_data_on_mobile->toIso8601String()]);
    }

    /** Mobile app removed its offline data (or the user switched it off). */
    public function clear_offline_download(Request $request)
    {
        $user = $request->user();
        if (!$user) return response()->json(['message' => 'Please login'], 401);

        $user->use_offline_data_on_mobile = null;
        $user->save();

        return response()->json(['use_offline_data_on_mobile' => null]);
    }

    public function get_user_notification_data(Request $request)
    {
        if (!Auth::user()) {
            return response()->json(['message' => 'Please login'], 401);
        }

        $record = user_notification::where('user_id', '=', Auth::user()->id)->first();
        $saved = $record->notification_type ?? [];

        $defaults = array_fill_keys(self::NOTIFICATION_KEYS, false);
        $defaults['seasonal_picks'] = true;   // seasonal campaigns: on until the user switches it off
        $defaults['shop_sales'] = true;       // big sales "sale is coming" mail: on until switched off
        // all_off (false): master switch — no notification e-mail at all (docs/FUNCTIONS_DOCS/user/notification_mute.md)
        return response()->json(array_merge($defaults, array_intersect_key($saved, $defaults)));
    }

    public function update_user_notification_data(Request $request)
    {
        if (!Auth::user()) {
            return response()->json(['message' => 'Please login'], 401);
        }

        $data = $request->data ?? [];
        $whitelisted = [];
        foreach (self::NOTIFICATION_KEYS as $key) {
            $whitelisted[$key] = filter_var($data[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
        }
        // keys added Nov 2026 — a client that doesn't send them yet (older app build) keeps what's saved
        $saved = user_notification::where('user_id', Auth::user()->id)->value('notification_type');
        $saved = is_array($saved) ? $saved : (json_decode((string) $saved, true) ?: []);
        if (!array_key_exists('seasonal_picks', $data)) {
            $whitelisted['seasonal_picks'] = ($saved['seasonal_picks'] ?? true) !== false;
        }
        if (!array_key_exists('shop_sales', $data)) {
            $whitelisted['shop_sales'] = ($saved['shop_sales'] ?? true) !== false;
        }
        if (!array_key_exists('all_off', $data)) {
            $whitelisted['all_off'] = !empty($saved['all_off']);
        }

        user_notification::updateOrCreate(
            ['user_id' => Auth::user()->id],
            ['notification_type' => $whitelisted]
        );

        return response()->json(['message' => 'Notification preferences saved']);
    }
}
