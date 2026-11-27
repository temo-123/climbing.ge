<?php

namespace App\Services;

/**
 * Turns a stored `map` value (pasted Google embed <iframe>, or a plain place
 * name on some events) into structured data for clients that can't use the
 * raw HTML — the Expo mobile app. The web keeps rendering `map` itself.
 *
 * Formats found in the data:
 *  - Google Maps embed  …/maps/embed?pb=…!2d<lng>!3d<lat>…!5e0|1…  → kind "place"
 *    (!5e0 = roadmap, !5e1 = satellite)
 *  - Google My Maps     …/maps/d/[u/0/]embed?mid=<id>              → kind "my_maps"
 *    (custom layers / markers, no coordinates in the link)
 *  - plain text         "Kazbegi (Stepantsminda)"                   → kind "text"
 *
 * docs/FUNCTIONS_DOCS/guide/map_info.md
 */
class MapEmbedService
{
    public static function parse(?string $map): ?array
    {
        $map = trim((string) $map);
        if ($map === '') {
            return null;
        }

        $src = self::src($map);

        if ($src && preg_match('~google\.[a-z.]+/maps/d/(?:u/\d+/)?(?:embed|viewer|edit)\?(?:[^"]*&)?mid=([A-Za-z0-9_-]+)~', $src, $m)) {
            return [
                'provider'   => 'google',
                'kind'       => 'my_maps',
                'map_type'   => null,
                'lat'        => null,
                'lng'        => null,
                'zoom'       => null,
                'place_name' => null,
                'mid'        => $m[1],
                'embed_url'  => 'https://www.google.com/maps/d/embed?mid=' . $m[1],
                'open_url'   => 'https://www.google.com/maps/d/viewer?mid=' . $m[1],
                'text'       => null,
            ];
        }

        if ($src && preg_match('~google\.[a-z.]+/maps/embed\?pb=~', $src)) {
            $lng = preg_match('~!2d(-?\d+(?:\.\d+)?)~', $src, $a) ? (float) $a[1] : null;
            $lat = preg_match('~!3d(-?\d+(?:\.\d+)?)~', $src, $b) ? (float) $b[1] : null;
            if ($lat !== null && (abs($lat) > 90 || abs($lng) > 180)) {
                $lat = $lng = null;
            }
            $type = null;
            if (preg_match('~!5e(\d)~', $src, $t)) {
                $type = $t[1] === '1' ? 'satellite' : 'roadmap';
            }
            $name = preg_match('~!1s0x[0-9a-f]+(?:%3A|:)0x[0-9a-f]+!2s([^!]+)~i', $src, $n)
                ? trim(rawurldecode(html_entity_decode($n[1], ENT_QUOTES | ENT_HTML5)))
                : null;

            return [
                'provider'   => 'google',
                'kind'       => 'place',
                'map_type'   => $type,
                'lat'        => $lat,
                'lng'        => $lng,
                'zoom'       => self::zoom($src, $lat),
                'place_name' => $name ?: null,
                'mid'        => null,
                'embed_url'  => $src,
                'open_url'   => $lat !== null
                    ? 'https://www.google.com/maps/search/?api=1&query=' . $lat . ',' . $lng
                    : null,
                'text'       => null,
            ];
        }

        // a place name typed instead of an embed (some events); ignore junk like "1" / "m"
        if (!str_contains($map, '<') && mb_strlen($map) >= 3 && preg_match('~\p{L}~u', $map)) {
            return [
                'provider'   => 'google',
                'kind'       => 'text',
                'map_type'   => null,
                'lat'        => null,
                'lng'        => null,
                'zoom'       => null,
                'place_name' => null,
                'mid'        => null,
                'embed_url'  => null,
                'open_url'   => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($map),
                'text'       => $map,
            ];
        }

        return null;
    }

    // the iframe's src (or the value itself when a bare https URL was pasted)
    private static function src(string $map): ?string
    {
        if (preg_match('~<iframe\b[^>]*\bsrc\s*=\s*["\']([^"\']+)["\']~i', $map, $m)) {
            $src = $m[1];
        } elseif (preg_match('~^https?://\S+$~i', $map)) {
            $src = $map;
        } else {
            return null;
        }
        $src = html_entity_decode($src, ENT_QUOTES | ENT_HTML5);
        if (str_starts_with($src, '//')) {
            $src = 'https:' . $src;
        }
        $src = preg_replace('~^http://~i', 'https://', $src);

        return str_starts_with($src, 'https://') ? $src : null;
    }

    // approximate web-map zoom from the embed's view distance (!1d, metres)
    // and width (!1i, px): metres per pixel → zoom level
    private static function zoom(string $src, ?float $lat): ?float
    {
        if ($lat === null || !preg_match('~!1d(\d+(?:\.\d+)?)~', $src, $d) || (float) $d[1] <= 0) {
            return null;
        }
        $width = preg_match('~!1i(\d+)~', $src, $w) ? (int) $w[1] : 1024;
        $z = log(156543.03392 * cos(deg2rad($lat)) * $width / (float) $d[1], 2);

        return round(max(1, min(20, $z)), 1);
    }
}
