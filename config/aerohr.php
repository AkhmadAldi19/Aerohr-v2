<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Demonstration Mode (Disabled by Default — Checkpoint 7.26)
    |--------------------------------------------------------------------------
    | Explicitly separates synthetic demonstration environments from production.
    | Never weakens authentication, RBAC, or tenant isolation.
    */
    'demo_mode' => (bool) env('AEROHR_DEMO_MODE', false),
    'demo_database_approved' => (bool) env('AEROHR_DEMO_DB_APPROVED', false),

    'demo_banner_id' => 'MODE DEMO — Data sintetis saja. Tidak ada penagihan, pembayaran nyata, atau pengiriman email eksternal.',
    'demo_banner_en' => 'DEMO MODE — Synthetic demonstration data only. No real billing, payments, or external notifications.',

    /*
    |--------------------------------------------------------------------------
    | Legacy Attendance Webhook Plaintext Fallback (Fail-Closed in Production)
    |--------------------------------------------------------------------------
    */
    'allow_legacy_plaintext_webhook_keys' => env('AEROHR_ALLOW_LEGACY_PLAINTEXT_WEBHOOK_KEYS', env('APP_ENV') !== 'production'),

    /*
    |--------------------------------------------------------------------------
    | Bounded Resource Limits for Shared Hosting & VPS Compatibility (7.24)
    |--------------------------------------------------------------------------
    */
    'limits' => [
        'max_import_rows' => (int) env('AEROHR_MAX_IMPORT_ROWS', 10000),
        'max_export_rows' => (int) env('AEROHR_MAX_EXPORT_ROWS', 5000),
        'max_upload_kb' => (int) env('AEROHR_MAX_UPLOAD_KB', 10240),
    ],
];
