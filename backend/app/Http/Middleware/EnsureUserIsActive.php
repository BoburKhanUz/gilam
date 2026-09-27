<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Runs right after `auth:sanctum`: a suspended account's existing tokens stop
 * working immediately. Also tags all further log entries with the user id.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            if (! $user->isActive()) {
                throw new AccessDeniedHttpException('Your account is suspended.');
            }

            Context::add('user_id', $user->getKey());
        }

        return $next($request);
    }
}
