<?php

return [

    // Local business time: "today" on dashboards, opening hours, open_now.
    'business_timezone' => env('BUSINESS_TIMEZONE', 'Asia/Tashkent'),

    // Development-only demo accounts (Database\Seeders\DemoDataSeeder).
    'demo' => [
        'user_password' => env('DEMO_USER_PASSWORD'),
    ],

    'orders' => [
        // Customer-facing order numbers: {prefix}-{year}-{sequence}, e.g. GW-2026-000001.
        'number_prefix' => env('ORDER_NUMBER_PREFIX', 'GW'),
    ],

    // Reverse proxies whose X-Forwarded-For / X-Forwarded-Proto are
    // believed (Phase 14, D5): comma-separated IPs or CIDR ranges, never a
    // wildcard. Empty (default) = no proxy is trusted.
    'trusted_proxies' => env('TRUSTED_PROXIES', ''),

    'payments' => [
        // Payment provider driver (decision D3, Phase 13 D10). Only `manual`
        // exists: money is recorded after it arrived; no gateway, no webhooks.
        'driver' => env('PAYMENT_DRIVER', 'manual'),
    ],

    'subscriptions' => [
        // Days a factory keeps full access after a trial or paid term ends
        // unpaid (state past_due) before it becomes read-only (expired).
        // docs/architecture/SUBSCRIPTION_SAAS.md §7, decision D2.
        'grace_days' => (int) env('SUBSCRIPTION_GRACE_DAYS', 7),
    ],

    'auth' => [
        // API tokens expire this many minutes after issue (stored on the token,
        // returned to the client as expires_at). Default: 30 days.
        'token_ttl_minutes' => (int) env('AUTH_TOKEN_TTL_MINUTES', 43200),
        // Super Admin tokens are short-lived (Phase 12, decision D3): the web
        // panel's session ends with its token. Default: 8 hours.
        'admin_token_ttl_minutes' => (int) env('AUTH_ADMIN_TOKEN_TTL_MINUTES', 480),
        // Phase 16b (decision Q10): `required` — a Super Admin without
        // confirmed two-factor authentication is refused every /admin
        // endpoint until it is set up; `optional` — development and tests.
        'super_admin_two_factor' => env('AUTH_SUPER_ADMIN_TWO_FACTOR', 'required') === 'optional' ? 'optional' : 'required',
        // Customer sign-in with a code from a Telegram bot
        // (docs/architecture/TELEGRAM_LOGIN.md). Off (503) until both are
        // set. Its own bot, never the operations alert bot.
        'telegram' => [
            'bot_token' => env('TELEGRAM_LOGIN_BOT_TOKEN'),
            'bot_username' => env('TELEGRAM_LOGIN_BOT_USERNAME'),
        ],
        // TOTP issuer shown in authenticator apps.
        'two_factor_issuer' => env('AUTH_TWO_FACTOR_ISSUER', env('APP_NAME', 'Carpet Platform')),
    ],

    // Text messages, for the customer sign-in (docs/architecture/SMS_LOGIN.md §4).
    'sms' => [
        // eskiz | log (development only: written to the log, not sent) | empty: off
        'driver' => env('SMS_DRIVER'),
        'eskiz' => [
            'email' => env('SMS_ESKIZ_EMAIL'),
            'password' => env('SMS_ESKIZ_PASSWORD'),
            // The sender name of the contract.
            'from' => env('SMS_ESKIZ_FROM'),
        ],
    ],

    // Regions and districts (docs/architecture/SERVICE_AREAS.md §4).
    'service_areas' => [
        // Refuse app orders whose address names no district. Turn on once
        // the released customer app asks for one.
        'district_required' => (bool) env('SERVICE_AREAS_DISTRICT_REQUIRED', false),
    ],

    'rate_limits' => [
        // Requests a minute for each signed-in user on every API route
        // (docs/api/README.md): 120 when unset or not a positive number.
        // Only a test environment sets it: the end-to-end suite drives one
        // Super Admin faster than a person can (frontend/e2e/run-isolated.sh).
        'api_per_user' => env('API_RATE_LIMIT_PER_USER'),
    ],

    /*
    | Initial Super Admin (decision D7). Read only by SuperAdminSeeder.
    | Provide via environment/secrets at provisioning time; never commit
    | values, and remove SUPER_ADMIN_PASSWORD from the environment afterwards.
    */
    'idempotency' => [
        // Phase 15 (QF2): how long a request waits for another one holding the
        // same Idempotency-Key before answering 409 (milliseconds).
        'lock_timeout_ms' => (int) env('IDEMPOTENCY_LOCK_TIMEOUT_MS', 10000),
    ],

    'super_admin' => [
        'name' => env('SUPER_ADMIN_NAME', 'Super Admin'),
        'email' => env('SUPER_ADMIN_EMAIL'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

];
