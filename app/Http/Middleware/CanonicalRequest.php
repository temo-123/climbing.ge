<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * One URL per page, answered with a single 301 (no chains):
 *  - FORCE_HTTPS: the request is treated as https (Cloudflare already 301s http at the edge),
 *    so canonical / og:url / schema / redirects are https, not http.
 *  - www.<host> → <host> (www.climbing.ge used to answer 404).
 *  - On the public SPA hosts (GET/HEAD, not /api…): /index.php/x, //x, /x/, /en/x, /us/x, /ru/x → /x;
 *    /KA/x → /ka/x. These all answered 200 with duplicate content.
 */
class CanonicalRequest
{
    private const SKIP = ['api', 'sanctum', 'broadcasting', 'storage', 'login', 'logout', 'register', 'password', 'email', 'oauth', 'auth', 'horizon', '_debugbar'];

    public function handle(Request $request, Closure $next)
    {
        if (config('app.force_https') && ! $request->isSecure()) {
            $request->server->set('HTTPS', 'on');
        }

        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return $next($request);
        }

        $hosts = array_filter([
            config('app.site_url'), config('app.shop_url'), config('app.blog_url'),
            config('app.summit_url'), config('app.films_url'), config('app.user_page_url'),
        ]);
        $host = strtolower($request->getHost());
        $target = $host;
        if (str_starts_with($host, 'www.') && in_array(substr($host, 4), $hosts, true)) {
            $target = substr($host, 4);
        }
        if (! in_array($target, $hosts, true)) {
            return $next($request);
        }

        // public/.htaccess rewrites to index.php?_url=/… — that parameter is not part of the URL
        $uriPath = rawurldecode(explode('?', $request->getRequestUri(), 2)[0]);
        $indexPhp = (bool) preg_match('#^/index\.php(/|$)#i', $uriPath);
        $path = $indexPhp ? (substr($request->getRequestUri(), 10) ?: '/') : $request->getPathInfo();
        $first = strtolower(explode('/', trim($path, '/'))[0] ?? '');
        $public = $target !== config('app.user_page_url') && ! in_array($first, self::SKIP, true);

        $new = $path;
        if ($public) {
            $new = preg_replace('#/{2,}#', '/', $new);
            $parts = explode('/', trim($new, '/'));
            if (in_array(strtolower($parts[0] ?? ''), ['en', 'us', 'ru'], true)) {
                array_shift($parts);
            } elseif (($parts[0] ?? '') !== 'ka' && strtolower($parts[0] ?? '') === 'ka') {
                $parts[0] = 'ka';
            }
            $new = '/' . implode('/', array_filter($parts, 'strlen'));
        }
        $indexPhp = $indexPhp && $public;

        if ($target !== $host || $new !== $path || $indexPhp) {
            $params = $request->query->all();
            unset($params['_url']);
            $query = $params ? http_build_query($params, '', '&', PHP_QUERY_RFC3986) : '';
            $scheme = config('app.force_https') ? 'https' : $request->getScheme();
            return redirect()->away($scheme . '://' . $target . $new . ($query ? '?' . $query : ''), 301);
        }

        return $next($request);
    }
}
