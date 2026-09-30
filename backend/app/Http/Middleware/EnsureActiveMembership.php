<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Tenancy\FactoryMembershipResolver;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * `member`: factory staff (owner, employee) need an active membership —
 * active factory, active employment — exactly as on the organization
 * surface (Phase 14, D3). A deactivated employee or the staff of a
 * suspended factory keep their token but not their notifications or push
 * devices. Other roles pass unchanged (customers own their rows).
 */
class EnsureActiveMembership
{
    public function __construct(private readonly FactoryMembershipResolver $resolver) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        if ($user->role->isOrganizationMember() && $this->resolver->resolve($user) === null) {
            throw new AccessDeniedHttpException('You do not have an active factory membership.');
        }

        return $next($request);
    }
}
