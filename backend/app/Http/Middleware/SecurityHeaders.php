<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline headers for API responses, so they hold regardless of which proxy
 * sits in front. HSTS is set at the TLS-terminating proxy (Phase 16).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        // Responses carry personal data and tokens: never store in shared caches.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
