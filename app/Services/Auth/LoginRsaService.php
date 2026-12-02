<?php

namespace App\Services\Auth;

/**
 * The RSA key pair the login form encrypts the password with.
 *
 * Current pair: storage/app/keys/login_{private,public}.pem (git-ignored,
 * created by `php artisan auth:login-keys`). Clients get the public key from
 * GET /api/login/public_key instead of hard-coding it.
 *
 * The old pair (storage/framework/private.key) was committed to the public
 * repo. It is still tried after the current key while auth.login_rsa.allow_legacy
 * is on, so older mobile-app builds that embed its public key can log in.
 * Docs: docs/AUTH.md#password-encryption
 */
class LoginRsaService
{
    public static function public_key(): ?string
    {
        // the new public key only when this process can also read its private half —
        // otherwise clients would encrypt with a key the server can't decrypt
        $path = config('auth.login_rsa.public_key');
        $private = config('auth.login_rsa.private_key');
        if ($path && is_readable($path) && $private && is_readable($private)) return trim(file_get_contents($path));

        // no new pair yet → fall back to the legacy public key so login keeps working
        $legacy = dirname(config('auth.login_rsa.legacy_private_key')) . '/public.key';
        return is_readable($legacy) ? trim(file_get_contents($legacy)) : null;
    }

    /** Plain password, or null when no configured key can decrypt it. */
    public static function decrypt(?string $encrypted): ?string
    {
        if (!is_string($encrypted) || $encrypted === '') return null;
        $cipher = base64_decode($encrypted, true);
        if ($cipher === false) return null;

        foreach (self::private_keys() as $key) {
            $plain = null;
            if (@openssl_private_decrypt($cipher, $plain, $key) && $plain !== null) return $plain;
        }
        return null;
    }

    /** True when at least one private key is readable. */
    public static function configured(): bool
    {
        return count(self::private_keys()) > 0;
    }

    private static function private_keys(): array
    {
        $paths = [config('auth.login_rsa.private_key')];
        if (config('auth.login_rsa.allow_legacy')) $paths[] = config('auth.login_rsa.legacy_private_key');

        $keys = [];
        foreach (array_unique(array_filter($paths)) as $path) {
            if (is_readable($path) && ($pem = file_get_contents($path)) !== false) $keys[] = $pem;
        }
        return $keys;
    }
}
