<?php

/*
| Production operations (Phase 16, docs/operations/MONITORING.md). Off by
| default: development and CI stacks never ping or alert.
*/
return [

    'heartbeat' => [
        // Run `ops:heartbeat` every five minutes from the scheduler.
        'enabled' => (bool) env('OPS_HEARTBEAT_ENABLED', false),

        // Dead-man's switch: requested (GET) only when every probe passed,
        // so a dead scheduler, worker or host raises the external alert.
        'url' => env('OPS_HEARTBEAT_URL'),

        'queue_timeout_seconds' => (int) env('OPS_HEARTBEAT_QUEUE_TIMEOUT', 20),

        // Failed queued jobs in this window are reported as a warning.
        'failed_jobs_window_minutes' => 5,
    ],

    'alerts' => [
        // Telegram bot (Q7). Messages carry check names and short reasons,
        // never request data or personal data.
        'telegram_bot_token' => env('OPS_TELEGRAM_BOT_TOKEN'),
        'telegram_chat_id' => env('OPS_TELEGRAM_CHAT_ID'),

        // The same alert is sent at most once per cooldown.
        'cooldown_minutes' => (int) env('OPS_ALERT_COOLDOWN_MINUTES', 30),

        // Kept outside Redis so alerting still works while Redis is down.
        'store' => env('OPS_ALERT_STORE', 'file'),
    ],
];
