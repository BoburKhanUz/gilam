<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Auth\TwoFactorAuthentication;
use App\Actions\Auth\TwoFactorRefused;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 16b (decision Q10): with AUTH_SUPER_ADMIN_TWO_FACTOR=required, a
 * Super Admin without confirmed two-factor authentication is refused every
 * /admin endpoint (403 `two_factor_setup_required`) until it is set up;
 * /auth/* keeps working, so it can be.
 */
final class EnsureTwoFactorEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->isSuperAdmin() && TwoFactorAuthentication::required() && ! $user->hasTwoFactorEnabled()) {
            throw TwoFactorRefused::setupRequired();
        }

        return $next($request);
    }
}
