<?php

namespace App\Services\Seo;

use Illuminate\Support\Facades\Cache;

/**
 * The public Vue apps' own route tables (resources/js/routes/*.js), as regexes the server can
 * check a path against. A path no route matches is the SPA's catch-all → the server answers
 * 404 instead of a 200 "soft 404" (the SPA used to send the visitor on to /404 with JS only).
 *
 * One list of pages for client and server: a new Vue route is known to the server as soon as
 * the route file changes (cache key = file mtime).
 */
class SpaRoutes
{
    private const FILES = [
        'site'   => 'SiteRoutes.js',
        'shop'   => 'ShopRoutes.js',
        'blog'   => 'BlogRoutes.js',
        'summit' => 'SummitRouter.js',
        'films'  => 'FilmsRoutes.js',
    ];

    /** Does $path (no leading slash, decoded, without the /ka prefix) match a route of $service? */
    public static function matches(string $service, string $path): bool
    {
        $patterns = self::patterns($service);
        if ($patterns === null) {
            return true;   // no route file to check against: never 404 on a guess
        }
        $path = trim($path, '/');
        foreach ($patterns as $regex) {
            if (preg_match($regex, $path)) {
                return true;
            }
        }
        return false;
    }

    /** @return string[]|null regexes, null when the route file is missing or has no routes */
    public static function patterns(string $service): ?array
    {
        $name = self::FILES[$service] ?? null;
        $file = $name ? resource_path('js/routes/' . $name) : null;
        if (! $file || ! is_file($file)) {
            return null;
        }

        $patterns = Cache::rememberForever('seo_spa_routes:' . $service . ':' . filemtime($file), function () use ($file) {
            preg_match_all("/path:\s*([`'\"])(.*?)\\1/", file_get_contents($file), $m);
            $out = [];
            foreach ($m[2] as $routePath) {
                // the locale wrapper (`/:locale${…}?`) and the catch-all are not pages
                if (str_contains($routePath, '$') || str_contains($routePath, 'pathMatch')) {
                    continue;
                }
                $regex = '';
                foreach (array_filter(explode('/', trim($routePath, '/')), 'strlen') as $part) {
                    if (str_starts_with($part, ':')) {
                        $regex .= str_ends_with($part, '?') ? '(?:/[^/]+)?' : '/[^/]+';
                    } else {
                        $regex .= '/' . preg_quote($part, '#');
                    }
                }
                $out[] = '#^' . ltrim($regex, '/') . '$#u';
            }
            return array_values(array_unique($out));
        });

        return $patterns ?: null;
    }
}
