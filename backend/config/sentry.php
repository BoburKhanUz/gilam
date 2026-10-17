<?php

use App\Domain\DomainRuleViolation;
use App\Exceptions\DependencyUnavailable;
use App\Support\Operations\ErrorReportScrubber;

/*
| Error reports to the self-hosted GlitchTip (Phase 16c, decision Q7;
| docs/operations/MONITORING.md §2.4) through the official Sentry SDK. Off
| without a DSN: development, the test suite and CI send nothing.
|
| Errors only (no tracing, profiling, logs or breadcrumbs) and nothing
| personal: a report carries the exception with a scrubbed message, the
| request's method and path, the route and the request id — never the
| query, headers, cookies, body, user or SQL values (ErrorReportScrubber).
| Only Sentry\Laravel\ServiceProvider is loaded (bootstrap/providers.php);
| its tracing provider is not.
*/
return [

    // The GlitchTip project's DSN; in production over the internal network,
    // http://<key>@glitchtip:8000/<project id> (MONITORING.md §2.4).
    'dsn' => env('SENTRY_LARAVEL_DSN') ?: null,

    // The deployed image tag. The environment is APP_ENV.
    'release' => env('APP_VERSION') ?: null,

    'sample_rate' => 1.0,
    'traces_sample_rate' => null,
    'profiles_sample_rate' => null,
    'enable_logs' => false,
    'enable_metrics' => false,
    'send_default_pii' => false,
    'max_request_body_size' => 'never',

    // No Sentry trace headers on outgoing requests (FCM, Telegram, storage).
    'trace_propagation_targets' => [],

    // Not defects: a business rule refusing a request (422, like a validation
    // error), and Redis or file storage outages, which the heartbeat alerts
    // on once (MONITORING.md §3) instead of one report per request. Laravel
    // itself never reports validation, authentication, authorization, 404
    // and the other HTTP errors.
    'ignore_exceptions' => [
        DomainRuleViolation::class,
        DependencyUnavailable::class,
        RedisException::class,
    ],

    // A slow or unreachable GlitchTip must not hold up a request for long.
    'http_connect_timeout' => 1,
    'http_timeout' => 2,

    'before_send' => [ErrorReportScrubber::class, 'beforeSend'],

    // A string: the SDK reads an array here as a list of integrations.
    'integrations' => ErrorReportScrubber::class.'::integrations',

    // Every automatic breadcrumb and span of the Laravel SDK is off.
    'breadcrumbs' => [
        'logs' => false,
        'cache' => false,
        'livewire' => false,
        'sql_queries' => false,
        'sql_bindings' => false,
        'queue_info' => false,
        'command_info' => false,
        'http_client_requests' => false,
        'notifications' => false,
    ],

    'tracing' => [
        'queue_job_transactions' => false,
        'queue_jobs' => false,
        'sql_queries' => false,
        'sql_bindings' => false,
        'sql_origin' => false,
        'views' => false,
        'livewire' => false,
        'http_client_requests' => false,
        'cache' => false,
        'redis_commands' => false,
        'redis_origin' => false,
        'notifications' => false,
        'missing_routes' => false,
        'continue_after_response' => false,
        'gen_ai' => false,
        'gen_ai_invoke_agent' => false,
        'gen_ai_chat' => false,
        'gen_ai_execute_tool' => false,
        'gen_ai_embeddings' => false,
        'default_integrations' => false,
    ],
];
