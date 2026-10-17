<?php

declare(strict_types=1);

namespace App\Support\Operations;

use Illuminate\Support\Facades\Context;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\Integration\IntegrationInterface;
use Sentry\Laravel\Integration\LaravelContextIntegration;
use Sentry\Stacktrace;

/**
 * What an error report sent to GlitchTip may carry (Phase 16c,
 * docs/architecture/PHASE_16C_COMPLETION.md §1): the exception's type,
 * scrubbed message and stack trace (code, never argument values), the
 * request's method and path, the route, the request id, and the release,
 * environment and runtime. Never the query, headers, cookies or body of the
 * request, the user, Laravel's context (user and factory ids), breadcrumbs
 * or SQL values. Used by config/sentry.php.
 */
final class ErrorReportScrubber
{
    private const MAX_MESSAGE_LENGTH = 1000;

    /**
     * Sentry `integrations` option: without the one that copies Laravel's
     * context (user and factory ids) into every report — a context cannot be
     * taken out of an event afterwards.
     *
     * @param  list<IntegrationInterface>  $integrations
     * @return list<IntegrationInterface>
     */
    public static function integrations(array $integrations): array
    {
        return array_values(array_filter(
            $integrations,
            static fn (IntegrationInterface $integration): bool => ! $integration instanceof LaravelContextIntegration,
        ));
    }

    /** Sentry `before_send` option: runs on every report, after the SDK collected its data. */
    public static function beforeSend(Event $event, ?EventHint $hint = null): Event
    {
        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(self::message($exception->getValue()));
            self::withoutArguments($exception->getStacktrace());
        }

        self::withoutArguments($event->getStacktrace());

        if ($event->getMessage() !== null) {
            $event->setMessage(self::message($event->getMessage()));
        }

        $request = $event->getRequest();
        $event->setRequest(array_filter([
            'method' => $request['method'] ?? null,
            'url' => isset($request['url']) ? preg_replace('/[?#].*$/s', '', (string) $request['url']) : null,
        ]));

        // Whatever set them: a user, breadcrumbs (the matched route at
        // least), an exception's context().
        $event->setUser(null);
        $event->setBreadcrumb([]);
        $event->setExtra([]);

        $requestId = Context::get('request_id');

        if (is_string($requestId) && $requestId !== '') {
            $event->setTag('request_id', $requestId);
        }

        return $event;
    }

    /** An exception message without personal data, secrets or SQL values. */
    public static function message(string $message): string
    {
        // Database errors: PostgreSQL's DETAIL line ("Key (phone)=(…)") and
        // Laravel's "(Connection: …, SQL: …)" carry the values; the first line
        // keeps the error and the constraint's name.
        if (str_contains($message, 'SQLSTATE[')) {
            $message = preg_replace('/(?:\R| \(Connection: ).*$/s', '', $message) ?? '';
            // invalid input syntax for type bigint: "…"
            $message = preg_replace('/: "[^"]*"/', ': "[value]"', $message) ?? '';
        }

        $message = preg_replace([
            '/\bBearer\s+[^\s,;"\']+/i',
            '/(https?:\/\/[^\s?#"\'<>]+)[?#][^\s"\'<>]*/i',
            '/(api\.telegram\.org\/bot)[^\/\s]+/i',
            '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i',
            // Tokens, keys and hashes: long runs with a digit or both cases.
            '/(?<![\w-])(?=[\w-]*\d)[\w-]{32,}(?![\w-])/',
            '/(?<![\w-])(?=[\w-]*[A-Z])(?=[\w-]*[a-z])[\w-]{32,}(?![\w-])/',
            // Phone numbers and any other run of seven or more digits.
            '/\+?\d(?:[\s().-]*\d){6,}/',
        ], [
            'Bearer [token]',
            '$1?[query]',
            '$1[token]',
            '[email]',
            '[token]',
            '[token]',
            '[number]',
        ], $message) ?? '';

        return mb_substr($message, 0, self::MAX_MESSAGE_LENGTH);
    }

    private static function withoutArguments(?Stacktrace $stacktrace): void
    {
        foreach ($stacktrace?->getFrames() ?? [] as $frame) {
            $frame->setVars([]);
        }
    }
}
