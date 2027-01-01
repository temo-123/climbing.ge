<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use Mail;

use App\Notifications\FollowingNotification;

use App\Models\User;
use App\Models\User\Following_users;
use App\Services\ReCaptchaV3Service;

class ServiceFollowing extends Controller
{
    public function follow(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        $captcha = new ReCaptchaV3Service();
        if ($captcha->isConfigured()) {
            $token = $request->input('recaptcha_token');
            if (!$token || !$captcha->verify($token, $request->ip(), 0.5)) {
                return response()->json(['message' => 'reCAPTCHA verification failed. Please try again.'], 422);
            }
        }

        if ($request -> isMethod('post')) {
            // Checks against any registered account with this email, not just
            // the current session — a logged-out guest could otherwise enter a
            // registered user's email and pick up a duplicate guest-follow row
            // for someone who already has their own notification preferences.
            // The answer is the same as for a new subscription: a different one would tell
            // anyone whether an address has an account here.
            $thanks = response()->json(['message' => 'Thanks for following! You will receive our updates by email.']);
            if (User::where('email', $request->email)->exists() || Following_users::where('email', $request->email)->exists()) {
                return $thanks;
            }

            $follow = new Following_users();
            $follow['email']=$request->email;
            $follow['service']=$request->service_id;
            $follow -> save();

            $EmailArray = array(
                'email' => $request->email,
                // signed: the bare id used to be enough to unsubscribe anyone
                'unfollow_url' => config('app.url').'/unfollow/'.$follow->id.'?t='.self::unfollow_token($follow),
                'message' => 'Thanks for following! You will now receive updates by email.',
                'from_site' => $request->service_id,
            );

            Mail::to($request->email)->send(new FollowingNotification($EmailArray));

            return $thanks;
        }
    }

    /** HMAC of id + e-mail: only the link from the follow mail can unsubscribe. */
    public static function unfollow_token(Following_users $follow): string
    {
        return hash_hmac('sha256', 'unfollow|' . $follow->id . '|' . strtolower($follow->email), config('app.key'));
    }

    function del_follower(Request $request){
        $follow = Following_users::where('id', '=', $request->id)->first();
        $token = (string) $request->query('t', $request->input('t', ''));

        if (!$follow || $token === '' || !hash_equals(self::unfollow_token($follow), $token)) {
            return response()->json('This unsubscribe link is not valid (or you have already unsubscribed).', 404);
        }

        $follow->delete();
        return 'Unfollow completed!';
    }
}