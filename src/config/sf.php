<?php

return [
    'legacy_ui' => (bool) env('SF_LEGACY_UI', true),

    'cache' => [
        'prefix' => env('SF_CACHE_PREFIX', 'sf'),
        'ttl_seconds' => (int) env('SF_CACHE_TTL', 300),
    ],

    'demo' => [
        'enabled' => (bool) env('SF_DEMO_ENABLED', false),
        'world' => env('SF_DEMO_WORLD', 'spec27'),
        'profile' => env('SF_DEMO_PROFILE', 'friday'),
    ],

    'admin' => [
        'name' => env('SF_ADMIN_NAME', 'Admin StockForest'),
        'email' => env('SF_ADMIN_EMAIL'),
        'password' => env('SF_ADMIN_PASSWORD'),
    ],

    'security' => [
        'step_up_minutes' => (int) env('SF_STEP_UP_MINUTES', 10),
        'skill_api_token' => env('SF_SKILL_API_TOKEN', ''),
    ],
];
