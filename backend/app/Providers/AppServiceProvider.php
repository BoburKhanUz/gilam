<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\Permission;
use App\Models\User;
use App\Support\PhoneNumber;
use App\Tenancy\FactoryMembershipResolver;
use App\Tenancy\NullFactoryMembershipResolver;
use App\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Phase 3 replaces this binding with the database-backed resolver.
        $this->app->bind(FactoryMembershipResolver::class, NullFactoryMembershipResolver::class);

        // One instance per request / queued job (reset between them).
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        $this->configureAuthorization();
        $this->configureRateLimiting();

        Password::defaults(fn () => Password::min(8)->letters()->numbers());
    }

    private function configureAuthorization(): void
    {
        // Permission abilities (e.g. `orders.view`) are answered here, from the
        // server-resolved tenant context. Other abilities fall through to policies.
        Gate::before(function (User $user, string $ability): ?bool {
            if ($user->isSuperAdmin()) {
                return true;
            }

            $permission = Permission::tryFrom($ability);

            return $permission === null ? null : $this->app->make(TenantContext::class)->allows($user, $permission);
        });
    }

    /** Limits are documented in docs/api/README.md. */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request) => $request->user()
            ? Limit::perMinute(120)->by('user:'.$request->user()->getKey())
            : Limit::perMinute(60)->by('ip:'.$request->ip()));

        // Per account (identifier + IP) to stop password guessing, plus a looser
        // per-IP cap so many users behind one carrier NAT are not locked out.
        RateLimiter::for('auth-login', function (Request $request) {
            $identifier = PhoneNumber::normalizeLoginIdentifier((string) $request->input('login', ''));

            return [
                Limit::perMinute(5)->by('login:'.sha1($identifier).'|'.$request->ip()),
                Limit::perMinute(30)->by('login-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('auth-register', fn (Request $request) => [
            Limit::perMinute(5)->by('register:'.$request->ip()),
            Limit::perHour(30)->by('register-hour:'.$request->ip()),
        ]);

        RateLimiter::for('auth-password', fn (Request $request) => Limit::perMinute(5)
            ->by('password:'.($request->user()?->getKey() ?? $request->ip())));
    }
}
