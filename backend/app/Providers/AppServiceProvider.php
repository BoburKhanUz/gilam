<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\Permission;
use App\Models\CustomerProfile;
use App\Models\Expense;
use App\Models\Factory;
use App\Models\OrderItem;
use App\Models\User;
use App\Support\PhoneNumber;
use App\Tenancy\EloquentFactoryMembershipResolver;
use App\Tenancy\FactoryMembershipResolver;
use App\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Tenant membership from authenticated relationships (factories.owner_id, employees).
        $this->app->bind(FactoryMembershipResolver::class, EloquentFactoryMembershipResolver::class);

        // One instance per request / queued job (reset between them).
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        $this->configureAuthorization();
        $this->configureRateLimiting();

        // Stable aliases in polymorphic columns (media.model_type) instead of class names.
        Relation::enforceMorphMap([
            'customer_profile' => CustomerProfile::class,
            'expense' => Expense::class,
            'factory' => Factory::class,
            'order_item' => OrderItem::class,
            'user' => User::class,
        ]);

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
