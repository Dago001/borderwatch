<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Evidence Malware Scanner Driver
    |--------------------------------------------------------------------------
    | Supported drivers:
    |   - "none"   : Local/CI fallback (extension, finfo MIME & signature checks still apply)
    |   - "clamav" : Streams uploads over TCP INSTREAM to a ClamAV clamd daemon
    */
    'malware_scanner' => env('EVIDENCE_MALWARE_SCANNER', 'none'),

    /*
    |--------------------------------------------------------------------------
    | Fail-Closed Policy
    |--------------------------------------------------------------------------
    | When true and the configured scanner daemon is unreachable, uploads are
    | rejected with HTTP 503 rather than persisted unscanned.
    */
    'fail_closed' => filter_var(env('EVIDENCE_MALWARE_FAIL_CLOSED', true), FILTER_VALIDATE_BOOL),

    'clamav' => [
        'host' => env('CLAMAV_HOST', '127.0.0.1'),
        'port' => (int) env('CLAMAV_PORT', 3310),
        'timeout' => (int) env('CLAMAV_TIMEOUT', 10),
    ],
];
