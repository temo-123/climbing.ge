<?php

namespace App\Services;

use App\Models\User;
use App\Models\Social_account;

/**
 * "Complete your profile" — the account data a shop order needs and a Google /
 * Facebook sign-up doesn't bring (providers give only name, e-mail and photo).
 *
 * - missing()  → which REQUIRED fields are empty (GET /api/auth_user: profile_missing)
 * - required() → the web shows the non-closable form (auth_user: profile_required):
 *                accounts signed in with Google / Facebook that still miss something
 * - orders     → OrderPlacementService refuses an incomplete profile for everyone
 *                (code profile_incomplete), checkout opens the same form
 * Docs: docs/FUNCTIONS_DOCS/user/profile_completion.md
 */
class ProfileCompletionService
{
    const REQUIRED = ['name', 'surname', 'birthday', 'phone_number', 'country', 'city'];

    // same limits as RegisterController
    const RULES = [
        'name'         => 'required|string|max:25',
        'surname'      => 'required|string|max:55',
        'birthday'     => 'required|date|before:today|after:1900-01-01',
        'phone_number' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9 ()\-.]{6,30}$/'],
        'country'      => 'required|string|max:255',
        'city'         => 'required|string|max:255',
    ];

    /** @return string[] empty required fields, in form order */
    public static function missing(?User $user): array
    {
        if (!$user) return [];

        return array_values(array_filter(self::REQUIRED, fn ($f) => trim((string) $user->getAttribute($f)) === ''));
    }

    public static function is_complete(?User $user): bool
    {
        return !self::missing($user);
    }

    /** The web blocks the account with the form until it's filled (social sign-ups only). */
    public static function required(?User $user): bool
    {
        if (!$user || !self::missing($user)) return false;

        return Social_account::where('user_id', $user->id)->exists();
    }
}
