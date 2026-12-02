<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Baseline security headers on every response (production had none):
 *  - nosniff: an uploaded file is never run as HTML/JS because of its content
 *  - frame-ancestors: only our own (sub)domains may frame the site (admin clickjacking)
 *  - Referrer-Policy: private e-mail links (?t= tokens) don't leak to other sites
 *  - HSTS: browsers stay on https (only sent on https requests outside local)
 * A full Content-Security-Policy for scripts is a later step (inline scripts in the views).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if (!method_exists($response, 'header')) return $response;

        $headers = $response->headers;
        if (!$headers->has('X-Content-Type-Options')) $headers->set('X-Content-Type-Options', 'nosniff');
        if (!$headers->has('Referrer-Policy')) $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        if (!$headers->has('Content-Security-Policy')) {
            $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: $request->getHost();
            $base = implode('.', array_slice(explode('.', $host), -2));   // climbing.ge / climbing.loc
            $headers->set('Content-Security-Policy', "frame-ancestors 'self' https://*.{$base} https://{$base}");
        }
        // HSTS on https only. Keyed off the real client scheme — isSecure() honours the
        // trusted-proxy X-Forwarded-Proto, with a direct header fallback in case proxy
        // trust is misconfigured on the host (the previous isSecure()+APP_ENV gate silently
        // produced no header when either was off). Never on a dev host (.loc/.test/localhost),
        // so APP_ENV doesn't matter; a browser ignores HSTS received over http anyway.
        $https = $request->isSecure()
            || strtolower((string) $request->headers->get('X-Forwarded-Proto')) === 'https';
        $host = $request->getHost();
        $devHost = $host === 'localhost' || str_ends_with($host, '.loc') || str_ends_with($host, '.test');
        if ($https && !$devHost && !$headers->has('Strict-Transport-Security')) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        return $response;
    }
}
