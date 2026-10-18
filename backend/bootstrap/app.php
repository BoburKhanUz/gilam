<?php

use App\Domain\DomainRuleViolation;
use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureActiveMembership;
use App\Http\Middleware\EnsureIdempotency;
use App\Http\Middleware\EnsureSubscriptionWritable;
use App\Http\Middleware\EnsureTwoFactorEnabled;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\RequirePlanFeature;
use App\Http\Middleware\ResolveFactoryContext;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrustConfiguredProxies;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Outermost, so they also wrap responses produced from exceptions
        // (e.g. a 401 thrown by auth:sanctum, which Laravel's middleware
        // priority sorts ahead of any appended group middleware).
        $middleware->api(prepend: [
            AssignRequestId::class,
            ForceJsonResponse::class,
        ]);

        // Forwarded client addresses only from TRUSTED_PROXIES (Phase 14, D5).
        $middleware->replace(TrustProxies::class, TrustConfiguredProxies::class);

        // Every response, including /up and requests matching no route (D8).
        $middleware->prepend(SecurityHeaders::class);

        // Default per-user/IP limit for every API route ("api" limiter,
        // AppServiceProvider); auth routes add stricter named limiters.
        $middleware->throttleApi();

        // The tenant must be resolved before route-model binding, so bound
        // records are looked up inside the tenant scope (foreign ids → 404).
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveFactoryContext::class);

        // Account status and role are checked before the tenant and before
        // any record is looked up (Phase 14, F13): a caller on the wrong
        // surface or a suspended account is refused 403 whether or not the
        // id exists, so refusals reveal nothing about other records.
        $middleware->prependToPriorityList(ResolveFactoryContext::class, EnsureUserHasRole::class);
        $middleware->prependToPriorityList(EnsureUserHasRole::class, EnsureUserIsActive::class);
        // Phase 16b: a Super Admin without two-factor is refused after the
        // role check and before any record is looked up. (Prepends are applied
        // after appends, so this is a prepend: EnsureUserHasRole is not in the
        // list yet when appends run.)
        $middleware->prependToPriorityList(ResolveFactoryContext::class, EnsureTwoFactorEnabled::class);

        // Subscription gates run last: after binding (foreign ids stay 404)
        // and after the permission check (a missing permission stays a
        // permission refusal). docs/architecture/SUBSCRIPTION_SAAS.md §9.
        $middleware->appendToPriorityList(Authorize::class, EnsureSubscriptionWritable::class);
        $middleware->appendToPriorityList(EnsureSubscriptionWritable::class, RequirePlanFeature::class);

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'role' => EnsureUserHasRole::class,
            'tenant' => ResolveFactoryContext::class,
            'writable' => EnsureSubscriptionWritable::class,
            'feature' => RequirePlanFeature::class,
            'member' => EnsureActiveMembership::class,
            'idempotent' => EnsureIdempotency::class,
            'two-factor' => EnsureTwoFactorEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApi = fn (Request $request): bool => $request->is('api/*') || $request->expectsJson();

        $exceptions->shouldRenderJsonWhen($isApi);

        $exceptions->render(function (Throwable $e, Request $request) use ($isApi) {
            return $isApi($request) ? (new ApiExceptionRenderer)($e) : null;
        });

        // Never let credentials reach logs or error reports.
        $exceptions->dontFlash(['password', 'password_confirmation', 'current_password']);

        // A business-rule refusal is an answer (422 with its code), not an
        // error: like a validation failure it is neither logged nor reported
        // (FINAL_SYSTEM_CHECK.md C6).
        $exceptions->dontReport(DomainRuleViolation::class);

        // Phase 16c: reported errors also go to GlitchTip when a DSN is set
        // (config/sentry.php); Laravel's own dontReport list applies first.
        Integration::handles($exceptions);
    })->create();
