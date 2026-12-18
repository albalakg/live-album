<?php

$clientUrls = env('APP_CLIENT_URLS');

return [
    'allowed_redirect_origins' => $clientUrls
        ? array_values(array_filter(array_map('trim', explode(',', $clientUrls))))
        : [rtrim(env('APP_CLIENT_URL', 'https://snapshare-live.com'), '/')],

    'auth_code_ttl' => (int) env('FACEBOOK_AUTH_CODE_TTL', 120),

    'state_ttl' => (int) env('FACEBOOK_STATE_TTL', 600),

    'email_completion_ttl' => (int) env('FACEBOOK_EMAIL_COMPLETION_TTL', 900),
];
