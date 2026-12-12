<?php

return [
    'driver_prefix' => 'oidc_',

    'connections' => [
        'authentik' => [
            'base_url' => env('AUTHENTIK_BASE_URL'),
            'client_id' => env('AUTHENTIK_CLIENT_ID'),
            'client_secret' => env('AUTHENTIK_CLIENT_SECRET'),
            'redirect' => env('AUTHENTIK_REDIRECT_URI', rtrim((string) config('app.url'), '/').'/auth/callback'),
            'post_logout_redirect_uri' => env('AUTHENTIK_POST_LOGOUT_REDIRECT_URI', rtrim((string) config('app.url'), '/').'/auth/authentik/logged-out'),
            'scopes' => ['openid', 'email', 'profile'],
            'require_email' => true,
            'verify_jwt' => true,
            'use_nonce' => true,
            'http_timeout' => 10,
            'http_connect_timeout' => 5,
        ],
    ],
];
