<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Actions\Auth\TelegramLoginRefused;
use App\Actions\Auth\TwoFactorRefused;
use App\Domain\DomainRuleViolation;
use App\Domain\Subscriptions\SubscriptionAccessDenied;
use App\Http\Responses\ApiResponse;
use App\Tenancy\MembershipRefused;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use RedisException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders every exception on an API request in the standard error envelope.
 * Receives exceptions after Laravel's preparation (ModelNotFound -> 404,
 * AuthorizationException -> 403). Never exposes internals unless APP_DEBUG.
 */
final class ApiExceptionRenderer
{
    public function __invoke(Throwable $e): ?JsonResponse
    {
        if ($e instanceof HttpResponseException) {
            return null;
        }

        if ($e instanceof DomainRuleViolation) {
            return ApiResponse::error($e->getMessage(), 422, extra: $e->rule === null ? [] : ['code' => $e->rule, ...$e->details]);
        }

        if ($e instanceof SubscriptionAccessDenied) {
            return ApiResponse::error($e->getMessage(), 403, extra: ['code' => $e->rule, ...($e->feature === null ? [] : ['feature' => $e->feature->value])]);
        }

        if ($e instanceof TwoFactorRefused || $e instanceof TelegramLoginRefused) {
            return ApiResponse::error($e->getMessage(), $e->getStatusCode(), extra: ['code' => $e->rule]);
        }

        if ($e instanceof MembershipRefused) {
            return ApiResponse::error($e->getMessage(), 403, extra: $e->rule === null ? [] : ['code' => $e->rule]);
        }

        if (self::isCacheOutage($e)) {
            $e = DependencyUnavailable::service($e);
        }

        if ($e instanceof DependencyUnavailable) {
            return ApiResponse::error($e->getMessage(), 503, extra: ['code' => $e->rule],
                headers: ['Retry-After' => (string) DependencyUnavailable::RETRY_AFTER_SECONDS]);
        }

        if ($e instanceof ValidationException) {
            return ApiResponse::error('The given data was invalid.', 422, $e->errors());
        }

        if ($e instanceof AuthenticationException) {
            return ApiResponse::error('Unauthenticated.', 401);
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();

            return ApiResponse::error($this->httpMessage($e, $status), $status, headers: $e->getHeaders());
        }

        return ApiResponse::error('Server error.', 500, extra: $this->debug($e));
    }

    private function httpMessage(HttpExceptionInterface&Throwable $e, int $status): string
    {
        return match (true) {
            // Framework 404/405 messages name models, classes and routes.
            $status === 404 => 'Resource not found.',
            $status === 405 => 'Method not allowed.',
            $status === 429 => 'Too many requests. Please try again later.',
            $status >= 500 => 'Server error.',
            // 4xx messages come from policies / abort() calls we write ourselves.
            $e->getMessage() !== '' => $e->getMessage(),
            default => Response::$statusTexts[$status] ?? 'Request failed.',
        };
    }

    /**
     * Redis (rate limits, cache, queue) is unreachable (Phase 15, QF6):
     * every API request depends on it, nothing degrades gracefully, so the
     * client gets 503 `service_unavailable` instead of a generic 500. Only
     * phpredis errors (the configured client) qualify; every other failure
     * stays 500.
     */
    public static function isCacheOutage(Throwable $e): bool
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof RedisException) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, mixed> */
    private function debug(Throwable $e): array
    {
        if (! config('app.debug')) {
            return [];
        }

        return ['debug' => [
            'exception' => $e::class,
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ]];
    }
}
