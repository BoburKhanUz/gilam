<?php

/*
| Push notifications (Phase 13, docs/architecture/PHASE_13_NOTIFICATIONS_INTEGRATIONS.md).
| Credentials come only from a file mounted at runtime (never committed,
| never baked into an image, never in a client app).
*/
return [

    // fcm | log | null. `null` sends nothing (tests, CI); `log` records that a
    // push would have been sent (identifiers only); `fcm` needs a Firebase project.
    'driver' => env('PUSH_DRIVER', 'null'),

    'fcm' => [
        'credentials' => env('FIREBASE_CREDENTIALS_PATH'),
        // Optional: taken from the service-account file when empty.
        'project_id' => env('FIREBASE_PROJECT_ID'),
        'timeout' => (int) env('FCM_TIMEOUT_SECONDS', 10),
    ],

    // Approved retention (D9).
    'retention' => [
        'notification_months' => 12,
        'device_token_idle_days' => 60,
    ],
];
