<?php

/*
| Proxies whose X-Forwarded-For we trust (App\Http\Middleware\TrustProxies).
| Production sits behind Cloudflare: without this, $request->ip() is a Cloudflare
| edge address, so every per-IP rate limit is shared by unrelated visitors and the
| logs / reCAPTCHA get the wrong address. The header is only trusted when the
| connection itself comes from one of these ranges, so it can't be spoofed by
| direct visitors. Ranges: https://www.cloudflare.com/ips/ — override with
| TRUSTED_PROXIES (comma-separated) if the hosting changes.
*/
$cloudflare = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
    '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
    '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
    '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
    '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
];

return [
    'proxies' => env('TRUSTED_PROXIES') ? array_map('trim', explode(',', env('TRUSTED_PROXIES'))) : $cloudflare,
];
