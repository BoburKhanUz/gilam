<?php

use App\Providers\AppServiceProvider;
use Sentry\Laravel\ServiceProvider as SentryServiceProvider;

return [
    AppServiceProvider::class,
    // Error reports only (Phase 16c): the package is excluded from discovery
    // (composer.json) so its tracing provider is never loaded.
    SentryServiceProvider::class,
];
