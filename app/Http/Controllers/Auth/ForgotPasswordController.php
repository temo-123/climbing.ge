<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails;

use Illuminate\Http\Request;
use Password;
use App\Models\User;

class ForgotPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset emails and
    | includes a trait which assists in sending these notifications from
    | your application to your users. Feel free to explore this trait.
    |
    */

    use SendsPasswordResetEmails;


    public function send_forget_mail(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // Same answer whether or not the address has an account, so the form can't be
        // used to find out who is registered. A real mail failure still throws (500).
        $generic = response()->json(['message' => 'If an account exists for this address, we have sent a password reset link to it.'], 200);

        if (!User::where('email', $request->email)->exists()) {
            return $generic;
        }

        Password::sendResetLink($request->only('email'));   // RESET_LINK_SENT or throttled (one mail a minute)

        return $generic;
    }
}
