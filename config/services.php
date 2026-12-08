<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],




    'facebook' => [ 
        'client_id' => env ('FACEBOOK_CLIENT_ID'), 
        'client_secret' => env ('FACEBOOK_CLIENT_SECRET'), 
        // 'redirect' => env('APP_SSH' , 'https://') . env('USER_PAGE_URL', 'user.climbing.ge').'/api/login/facebook/callback',
        'redirect' => env('FACEBOOK_URL'),
        // mobile browser-redirect flow; empty → <host of FACEBOOK_URL>/api/login/facebook/mobile_callback
        'mobile_redirect' => env('FACEBOOK_MOBILE_REDIRECT'),
    ],
    // deep link the mobile OAuth callback sends the app back to: <scheme>://oauth-callback?code=…
    'mobile_app' => [
        'scheme' => env('MOBILE_APP_SCHEME', 'climbinggeorgia'),   // default when the app sends no app_scheme
        // allow-list for ?app_scheme= (Climbing In Georgia + Climbing Trainer); the default is always allowed
        'schemes' => array_values(array_filter(array_map('trim', explode(',', (string) env('MOBILE_APP_SCHEMES', 'climbinggeorgia,climbingtrainer'))))),
    ],
    // Strava (import an activity as a summit ascent's GPS track) — App\Services\StravaService
    'strava' => [
        'client_id'     => env('STRAVA_CLIENT_ID'),
        'client_secret' => env('STRAVA_CLIENT_SECRET'),
        'redirect'      => env('STRAVA_REDIRECT_URI'),
    ],

    'google' => [
        'client_id' => env ('GOOGLE_CLIENT_ID'),
        'client_secret' => env ('GOOGLE_CLIENT_SECRET'),
        // 'redirect' => env('APP_SSH' , 'https://') . env('USER_PAGE_URL', 'user.climbing.ge').'/api/login/google/callback',
        'redirect' => env('GOOGLE_URL'),
        // mobile browser-redirect flow; empty → <host of GOOGLE_URL>/api/login/google/mobile_callback
        'mobile_redirect' => env('GOOGLE_MOBILE_REDIRECT'),
        // mobile app OAuth client ids (Android, iOS, Expo…) — comma separated; ID tokens
        // from POST /api/login/google/mobile must be issued to one of these (or the web id)
        'mobile_client_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('GOOGLE_MOBILE_CLIENT_IDS', ''))))),
    ],

    'seo' => [
        'google_site_verification' => [
            'site'   => env('GOOGLE_SITE_VERIFICATION'),
            'shop'   => env('GOOGLE_SITE_VERIFICATION_SHOP'),
            'summit' => env('GOOGLE_SITE_VERIFICATION_SUMMIT'),
            'films'  => env('GOOGLE_SITE_VERIFICATION_FILMS'),
            'blog'   => env('GOOGLE_SITE_VERIFICATION_BLOG'),
        ],
        'bing_site_verification' => [
            'site'   => env('BING_SITE_VERIFICATION'),
            'shop'   => env('BING_SITE_VERIFICATION_SHOP'),
            'summit' => env('BING_SITE_VERIFICATION_SUMMIT'),
            'films'  => env('BING_SITE_VERIFICATION_FILMS'),
            'blog'   => env('BING_SITE_VERIFICATION_BLOG'),
        ],
        // Yandex Webmaster (one domain-wide code) and Facebook Business domain verification
        'yandex_verification'          => env('YANDEX_VERIFICATION'),
        'facebook_domain_verification' => env('FACEBOOK_DOMAIN_VERIFICATION'),
    ],

    // Admin SEO dashboard (App\Services\Seo\SearchConsoleClient): a Google Cloud service
    // account with read access to the Search Console properties. Setup: docs/FUNCTIONS_DOCS/user/seo_dashboard.md
    'search_console' => [
        'credentials' => env('SEARCH_CONSOLE_CREDENTIALS', storage_path('app/search-console.json')),
        // comma-separated: "sc-domain:climbing.ge" covers every subdomain
        'properties'  => array_filter(array_map('trim', explode(',', env('SEARCH_CONSOLE_PROPERTIES', 'sc-domain:climbing.ge')))),
        // URL Inspection API: how many sitemap URLs to inspect per night (Google allows 2000/day per property)
        'inspect_per_day' => (int) env('SEARCH_CONSOLE_INSPECT_PER_DAY', 400),
    ],

    // IndexNow (Bing, Yandex, Seznam, Naver…): instant "this URL changed" pings. Any 8–128 char
    // [a-zA-Z0-9-] string; served at https://<host>/<key>.txt. Empty = off. docs/FUNCTIONS_DOCS/global/indexnow.md
    'indexnow' => [
        'key'      => env('INDEXNOW_KEY'),
        'endpoint' => env('INDEXNOW_ENDPOINT', 'https://api.indexnow.org/indexnow'),
    ],

    'analytics' => [
        'site'   => env('MIX_CLIMBING_GUIDBOOK_ANALITICS_ID'),
        'shop'   => env('MIX_SHOP_ANALITICS_ID'),
        'summit' => env('MIX_SUMMIT_ANALITICS_ID'),
        'films'  => env('MIX_FILMS_ANALITICS_ID'),
        'blog'   => env('MIX_BLOG_ANALITICS_ID'),
        'user'   => env('MIX_USER_ANALITICS_ID'),
        'error'  => env('MIX_ERROR_PAGE_ANALITICS_ID'),
    ],

    // Which gateway takes NEW online payments — `tbc` or `keepz`
    // (App\Services\Payment\PaymentGateways). Per-channel values override the
    // shared one. Payments already started keep using the gateway stored on
    // their row (`payment_gateway`), so switching back and forth is safe.
    'payment' => [
        'gateway'          => env('PAYMENT_GATEWAY', 'tbc'),
        'shop_gateway'     => env('PAYMENT_GATEWAY_SHOP'),
        'donation_gateway' => env('PAYMENT_GATEWAY_DONATION'),
        'training_gateway' => env('PAYMENT_GATEWAY_TRAINING'),   // training-app subscriptions
    ],

    // Keepz eCommerce API — see docs/KEEPZ_PAYMENT_SETUP.md. Keys are a PEM
    // string or a file path (relative to the project root).
    'keepz' => [
        // test: https://gateway.dev.keepz.me/ecommerce-service
        // live: https://gateway.keepz.me/ecommerce-service
        'base_url'             => env('KEEPZ_BASE_URL', 'https://gateway.dev.keepz.me/ecommerce-service'),
        'integrator_id'        => env('KEEPZ_INTEGRATOR_ID'),
        'public_key'           => env('KEEPZ_PUBLIC_KEY', 'storage/keepz/keepz_public.pem'),   // Keepz's key — encrypts requests
        'private_key'          => env('KEEPZ_PRIVATE_KEY', 'storage/keepz/private.pem'),       // our key — decrypts responses
        'commission_type'      => env('KEEPZ_COMMISSION_TYPE'),      // SENDER | RECEIVER | BOTH (empty = Keepz default)
        'direct_link_provider' => env('KEEPZ_DIRECT_LINK_PROVIDER'), // empty = Keepz checkout with every method; DEFAULT/BOG/TBC/CREDO = straight to card page
        'send_urls'            => env('KEEPZ_SEND_URLS', true),      // false when Keepz configured static redirect/callback URLs for you
        'rsa_mgf1_hash'        => env('KEEPZ_RSA_MGF1_HASH', 'sha256'), // RSA-OAEP MGF1 digest; sha1 only if Keepz says so
        'shop' => [
            'receiver_id'   => env('KEEPZ_SHOP_RECEIVER_ID'),
            'integrator_id' => env('KEEPZ_SHOP_INTEGRATOR_ID'), // optional — overrides KEEPZ_INTEGRATOR_ID
            'public_key'    => env('KEEPZ_SHOP_PUBLIC_KEY'),    // optional — only with a separate integrator
            'private_key'   => env('KEEPZ_SHOP_PRIVATE_KEY'),
        ],
        'donation' => [
            'receiver_id'   => env('KEEPZ_DONATION_RECEIVER_ID'),
            'integrator_id' => env('KEEPZ_DONATION_INTEGRATOR_ID'), // optional — overrides KEEPZ_INTEGRATOR_ID
            'public_key'    => env('KEEPZ_DONATION_PUBLIC_KEY'),    // optional — only with a separate integrator
            'private_key'   => env('KEEPZ_DONATION_PRIVATE_KEY'),
        ],
        // training-app subscriptions — the shop's receiver unless set
        'training' => [
            'receiver_id'   => env('KEEPZ_TRAINING_RECEIVER_ID', env('KEEPZ_SHOP_RECEIVER_ID')),
            'integrator_id' => env('KEEPZ_TRAINING_INTEGRATOR_ID'),
            'public_key'    => env('KEEPZ_TRAINING_PUBLIC_KEY'),
            'private_key'   => env('KEEPZ_TRAINING_PRIVATE_KEY'),
        ],
    ],

    'tbc_pay' => [
        'base_url' => env('TBC_PAY_BASE_URL', 'https://api.tbcbank.ge/v1/tpay'),
        // developer-portal app key (`apikey` header); per-channel keys below override it
        'api_key'  => env('TBC_PAY_API_KEY'),
        'shop' => [
            'api_key'       => env('TBC_PAY_SHOP_API_KEY'),
            'client_id'     => env('TBC_PAY_SHOP_CLIENT_ID'),
            'client_secret' => env('TBC_PAY_SHOP_CLIENT_SECRET'),
        ],
        'donation' => [
            'api_key'       => env('TBC_PAY_DONATION_API_KEY'),
            'client_id'     => env('TBC_PAY_DONATION_CLIENT_ID'),
            'client_secret' => env('TBC_PAY_DONATION_CLIENT_SECRET'),
        ],
        // training-app subscriptions — the shop merchant unless set
        'training' => [
            'api_key'       => env('TBC_PAY_TRAINING_API_KEY', env('TBC_PAY_SHOP_API_KEY')),
            'client_id'     => env('TBC_PAY_TRAINING_CLIENT_ID', env('TBC_PAY_SHOP_CLIENT_ID')),
            'client_secret' => env('TBC_PAY_TRAINING_CLIENT_SECRET', env('TBC_PAY_SHOP_CLIENT_SECRET')),
        ],
    ],

    // Bank transfer donation details (display only) — read via config so they survive config:cache
    'donation_bank' => [
        'iban'         => env('DONATION_TBC_IBAN', ''),
        'account_name' => env('DONATION_TBC_ACCOUNT_NAME', ''),
        'bank_code'    => env('DONATION_TBC_BANK_CODE', 'TBCBGE22'),
        'bank_name'    => env('DONATION_TBC_BANK_NAME', 'TBC Bank'),
    ],

    // Training mobile app — paid categories (docs/FUNCTIONS_DOCS/training/paid_categories.md)
    'training_app' => [
        // returnUrl schemes the app may pass to checkout (deep link back into the app)
        'return_schemes' => array_filter(explode(',', (string) env('TRAINING_APP_RETURN_SCHEMES', 'climbingtrainer'))),
        // deep link the payment return page offers when the app sent no returnUrl (empty = text only)
        'deep_link'      => env('TRAINING_APP_DEEP_LINK'),
    ],

    // Google Play Developer API — verifies in-app subscription purchases (empty = endpoint answers 501)
    'google_play' => [
        'package_name'    => env('GOOGLE_PLAY_PACKAGE_NAME'),
        'service_account' => env('GOOGLE_PLAY_SERVICE_ACCOUNT', 'storage/google_play/service_account.json'), // JSON key file path or the JSON itself
        // Real-time Developer Notifications (Pub/Sub push → /api/user_training/payments/google_play/rtdn).
        // At least one must be set, every one set must pass:
        'rtdn_audience'        => env('GOOGLE_PLAY_RTDN_AUDIENCE'),        // push subscription's OIDC audience (recommended)
        'rtdn_service_account' => env('GOOGLE_PLAY_RTDN_SERVICE_ACCOUNT'), // the OIDC token's service-account e-mail
        'rtdn_token'           => env('GOOGLE_PLAY_RTDN_TOKEN'),           // shared secret: …/rtdn?token=<this>
    ],

    // Google reCAPTCHA v3 (ReCaptchaV3Service, mobile site key also in routes/web.php)
    'recaptcha_v3' => [
        'secret_key' => env('GOOGLE_CAPTCHA_V3_SECRET_KEY'),
        'mobile_secret_key' => env('GOOGLE_CAPTCHA_V3_MOBILE_SECRET_KEY'),
        'mobile_site_key' => env('GOOGLE_CAPTCHA_V3_MOBILE_SITE_KEY', ''),
        'fail_open' => env('RECAPTCHA_FAIL_OPEN', true),
    ],

    // Ubia live cameras (UbiaCameraService, ubia:test-connection)
    'ubia' => [
        'email' => env('UBIA_ACCOUNT_EMAIL'),
        'password' => env('UBIA_ACCOUNT_PASSWORD'),
    ],

];
