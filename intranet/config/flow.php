<?php

$cloud = rtrim((string) env('CLOUD_API_URL', ''), '/');
if (str_ends_with($cloud, '/api/v1')) {
    $cloud = substr($cloud, 0, -7);
}

return [
    'live' => env('QFLOW_INTRANET_ENABLED', false),
    'profile' => env('QFLOW_PROFILE', 'dedicated'),
    'facility' => env('HIS_PCUCODE', ''),
    'side' => 'intranet',
    'portal' => env('LOCAL_PORTAL'),

    // Internet path to the VPS cloud API, e.g. https://hn.pluakdaenghospital.cloud
    // (a trailing /api/v1 is accepted). Empty = only the local loopback portal is used.
    'cloud_url' => $cloud,
    'cloud_public' => rtrim((string) env('CLOUD_PUBLIC_URL', $cloud), '/'),

    // Shared HMAC secret with the cloud (falls back to the old loopback bridge key).
    'key' => env('SYNC_SHARED_KEY') ?: env('LOCAL_BRIDGE_KEY'),
    'mock' => env('LOCAL_BRIDGE_ENABLED', false),
    'sync_enabled' => (bool) env('CLOUD_SYNC_ENABLED', false),

    'read' => env('HIMPRO_READ_ENABLED', false),
    // Public base URL encoded in the QR on the patient navigation sheet, e.g.
    // http://localhost/pdhqflow/intranet/public → {base}/track/{token}
    'track' => rtrim((string) (env('QFLOW_TRACK_URL') ?: env('APP_URL', 'http://localhost/pdhqflow/intranet/public')), '/'),

    // Local synthetic lab only (SQLite, never live). Lets the booking screens be demonstrated
    // with the built-in synthetic patients instead of touching HIMPRO 251.
    'lab' => env('QFLOW_LAB_MODE', false),

    // Flags that still lock the local intranet profile. Cloud sync is now a normal
    // feature switch (CLOUD_SYNC_ENABLED) and is intentionally not in this list.
    'blocked' => array_filter([
        env('HIMPRO_WRITE_ENABLED', false),
        env('HIMPRO_PATIENT_WRITE_ENABLED', false),
        env('HIMPRO_VISIT_WRITE_ENABLED', false),
        env('HIMPRO_QUEUE_WRITE_ENABLED', false),
        env('EMAIL_LIVE_SEND_ENABLED', false),
        env('PRODUCTION_DEPLOY_ENABLED', false),
    ]),
];
