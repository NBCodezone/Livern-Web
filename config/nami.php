<?php

return [
    'oauth_url' => env('NAMI_OAUTH_URL', 'https://app.nami.surf'),
    'api_url' => env('NAMI_API_URL', 'https://mangahume.nami.surf'),
    'client_id' => env('NAMI_CLIENT_ID'),
    'client_secret' => env('NAMI_CLIENT_SECRET'),
    // Push API (webhook): Nami's signing keys are loaded from this URL by kid. A PEM file in
    // NAMI_WEBHOOK_PUBLIC_KEY_PATH overrides it (only needed if Nami asks for a fixed key).
    'webhook_jwks_url' => env('NAMI_WEBHOOK_JWKS_URL', 'https://app.nami.surf/auth/keys'),
    'webhook_issuer' => env('NAMI_WEBHOOK_ISSUER', 'https://nami.surf'),
    'webhook_public_key_path' => env('NAMI_WEBHOOK_PUBLIC_KEY_PATH'),
    // Background sync interval for all linked households (minutes, 1-30). Open pages sync every 30 s.
    'sync_every_minutes' => (int) env('NAMI_SYNC_EVERY_MINUTES', 1),
    // Days of past motion history loaded automatically (Nami keeps about 90).
    'history_days' => (int) env('NAMI_HISTORY_DAYS', 30),
    // Optional external copy of the test dashboard (local PC only). Leave empty in production.
    // Device pairing links (Nami Setup App). Empty: the end-customer profile and the first allowed return link.
    'setup_profile_id' => env('NAMI_SETUP_PROFILE_ID'),
    'setup_redirect_uri' => env('NAMI_SETUP_REDIRECT_URI'),

    'test_dashboard_url' => env('NAMI_TEST_DASHBOARD_URL'),

    // Super admin Nami console (hosted test dashboard) and its server-side proxy.
    'console' => [
        'enabled' => (bool) env('NAMI_CONSOLE_ENABLED', true),
        // The proxy only forwards to these hosts, always over HTTPS.
        'allowed_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'NAMI_CONSOLE_ALLOWED_HOSTS', 'app.nami.surf,mangahume.nami.surf'
        ))))),
        'timeout' => (int) env('NAMI_CONSOLE_TIMEOUT', 30),
    ],
];
