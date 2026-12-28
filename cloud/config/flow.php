<?php

$env = env('APP_ENV', 'production');

return [
    'side' => 'cloud',
    'portal' => env('LOCAL_PORTAL'),

    // Shared HMAC-SHA256 secret for POST /api/v1/sync/exchange (same value as on 240).
    // Falls back to the old LOCAL_BRIDGE_KEY so existing local simulations keep working.
    'key' => env('SYNC_SHARED_KEY') ?: env('LOCAL_BRIDGE_KEY'),

    // Optional legacy key for scripts (X-Cloud-Admin-Key). Empty = disabled.
    // The browser dashboard signs in with Google Authenticator below.
    'admin_key' => env('CLOUD_ADMIN_KEY'),

    // Google Authenticator (TOTP) for the VPS admin dashboard. Generate with
    // `php artisan cloud:admin-totp` and add the code to the authenticator app.
    'admin_totp_secret' => env('CLOUD_ADMIN_TOTP_SECRET', ''),
    'admin_session_minutes' => (int) env('CLOUD_ADMIN_SESSION_MINUTES', 480),

    // Local loopback simulation only (HTTP localhost + signing allowed).
    'mock' => env('LOCAL_BRIDGE_ENABLED', false),

    // Internet-facing switch: must be true outside local/testing (set on the VPS).
    'public' => (bool) env('CLOUD_PUBLIC_ENABLED', false),

    // Allows the intranet to pull/push through /api/v1/sync/exchange.
    'sync_enabled' => (bool) env('CLOUD_SYNC_ENABLED', false),

    // Emergency switch for the anonymous queue board only (HN portal stays up).
    'board_enabled' => (bool) env('CLOUD_BOARD_ENABLED', true),

    // true = return the OTP code in the API response (local/testing only, never production).
    'otp_mock' => (bool) env('CLOUD_OTP_MOCK', in_array($env, ['local', 'testing'], true)),

    // SMTP delivery of OTP / status e-mails is only attempted when this is true.
    'email_live' => (bool) env('EMAIL_LIVE_SEND_ENABLED', false),

    // Online HN / request forms need e-mail OTP. Turn this off to close the forms
    // temporarily without taking down the public queue board or QR tracking.
    'hn_online' => (bool) env('CLOUD_HN_ONLINE_ENABLED', true),

    'blocked' => array_filter([
        env('HIMPRO_READ_ENABLED', false),
        env('HIMPRO_WRITE_ENABLED', false),
        env('HIMPRO_PATIENT_WRITE_ENABLED', false),
        env('HIMPRO_VISIT_WRITE_ENABLED', false),
        env('HIMPRO_QUEUE_WRITE_ENABLED', false),
        env('PRODUCTION_DEPLOY_ENABLED', false),
    ]),
];
