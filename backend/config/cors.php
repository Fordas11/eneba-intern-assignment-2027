<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    // Comma-separated list, e.g. "https://app.vercel.app,http://localhost:5173".
    // Comma-separated origins. Trimmed, and a trailing slash is dropped: a browser's Origin header never has
    // one, so "https://app.vercel.app/" in the env var would silently match nothing.
    'allowed_origins' => array_map(
        fn ($origin) => rtrim(trim($origin), '/'),
        explode(',', env('FRONTEND_URL', 'http://localhost:5173')),
    ),

    // Vercel serves every deployment from its own URL too (project-<hash>-team.vercel.app, project-git-main-...).
    // Without this, anyone who opens one of those gets CORS errors on every call. The API uses bearer tokens
    // and no cookies, so allowing these origins exposes nothing a direct request couldn't already reach.
    'allowed_origins_patterns' => [
        env('FRONTEND_URL_PATTERN', '#^https://eneba-intern-assignment-2027(-[a-z0-9-]+)?\.vercel\.app$#'),
    ],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 86400, // browsers remember a preflight for a day instead of repeating it before every call

    'supports_credentials' => false,

];
