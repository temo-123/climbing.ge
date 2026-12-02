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
        if ($request->isSecure() && !app()->environment('local')) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        return $response;
    }
}
