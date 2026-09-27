<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Tenancy\FactoryMembershipResolver;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Establishes the tenant for organization routes from the authenticated
 * user's membership. Any factory_id sent by the client is irrelevant here.
 */
class ResolveFactoryContext
{
    public function __construct(
        private readonly FactoryMembershipResolver $resolver,
        private readonly TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        $membership = $user->role->isOrganizationMember() ? $this->resolver->resolve($user) : null;

        if ($membership === null) {
            throw new AccessDeniedHttpException('You do not have an active factory membership.');
        }

        $this->context->set($membership);
        Context::add('factory_id', $membership->factoryId);

        return $next($request);
    }
}
