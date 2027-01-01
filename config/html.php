<?php

return [
    // Embeds (<iframe>) staff may put into texts and map / weather fields; subdomains included.
    // docs/FUNCTIONS_DOCS/global/rich_text_sanitizer.md
    'iframe_hosts' => [
        'google.com',
        'youtube.com',
        'youtube-nocookie.com',
        'youtu.be',
        'vimeo.com',
        'meteoblue.com',
        'windy.com',
        'if-cdn.com',
        'iframe.ly',
        'facebook.com',
        'instagram.com',
        'strava.com',
        'openstreetmap.org',
        'climbing.ge',
    ],
];
