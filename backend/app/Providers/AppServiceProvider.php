<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Notifications\Push\AccessTokenProvider;
use App\Domain\Notifications\Push\FcmPushSender;
use App\Domain\Notifications\Push\LogPushSender;
use App\Domain\Notifications\Push\NullPushSender;
use App\Domain\Notifications\Push\PushSender;
use App\Domain\Notifications\Push\ServiceAccountTokenProvider;
use App\Domain\Payments\Gateway\ManualPaymentGateway;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Http\Requests\Api\V1\Auth\TelegramWebhookRequest;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\District;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Factory;
use App\Models\FactoryCustomer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Region;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\PhoneNumber;
use App\Support\ProductionSafety;
use App\Tenancy\EloquentFactoryMembershipResolver;
use App\Tenancy\FactoryMembershipResolver;
use App\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Tenant membership from authenticated relationships (factories.owner_id, employees).
        $this->app->bind(FactoryMembershipResolver::class, EloquentFactoryMembershipResolver::class);

        // One instance per request / queued job (reset between them).
        $this->app->scoped(TenantContext::class);

        // Push driver (Phase 13): fcm | log | null — an unknown value fails loudly.
        $this->app->bind(PushSender::class, fn ($app) => match (config('push.driver')) {
            'fcm' => new FcmPushSender($app->make(AccessTokenProvider::class), $app->make(HttpFactory::class), (int) config('push.fcm.timeout')),
            'log' => new LogPushSender,
            'null' => new NullPushSender,
            default => throw new InvalidArgumentException('Unknown PUSH_DRIVER "'.config('push.driver').'" (fcm, log or null).'),
        });
        // Payment provider (D3 / Phase 13 D10): only the manual driver exists.
        $this->app->bind(PaymentGateway::class, fn () => match (config('platform.payments.driver')) {
            'manual' => new ManualPaymentGateway,
            default => throw new InvalidArgumentException('Unknown PAYMENT_DRIVER "'.config('platform.payments.driver').'" (only "manual" exists).'),
        });

        $this->app->singleton(AccessTokenProvider::class, fn ($app) => new ServiceAccountTokenProvider(
            config('push.fcm.credentials'), config('push.fcm.project_id'), $app->make(CacheRepository::class)));
    }

    public function boot(): void
    {
        // Phase 14, D9: never run production with debug output.
        ProductionSafety::assertSafe((string) $this->app->environment(), (bool) config('app.debug'));

        $this->configureAuthorization();
        $this->configureRateLimiting();

        // Stable aliases in polymorphic columns (media.model_type) instead of class names.
        Relation::enforceMorphMap([
            'customer_address' => CustomerAddress::class,
            'customer_profile' => CustomerProfile::class,
            'district' => District::class,
            'employee' => Employee::class,
            'expense' => Expense::class,
            'factory' => Factory::class,
            'factory_customer' => FactoryCustomer::class,
            'order' => Order::class,
            'order_item' => OrderItem::class,
            'payment' => Payment::class,
            'region' => Region::class,
            'service' => Service::class,
            'subscription' => Subscription::class,
            'subscription_payment' => SubscriptionPayment::class,
            'subscription_plan' => SubscriptionPlan::class,
            'user' => User::class,
        ]);

        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        // {owner} in admin routes binds factory owner accounts only (others → 404).
        Route::bind('owner', fn (string $value) => User::query()
            ->where('role', UserRole::FACTORY_OWNER)
            ->whereKey(ctype_digit($value) ? (int) $value : 0)
            ->firstOrFail());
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

        // Abilities granted by any one of several permissions (Permission::composites()).
        foreach (Permission::composites() as $ability => $permissions) {
            Gate::define($ability, fn (User $user): bool => array_any($permissions, fn (Permission $p): bool => $user->can($p->value)));
        }
    }

    /** Limits are documented in docs/api/README.md. */
    private function configureRateLimiting(): void
    {
        // Who a request counts for. The public routes (factory directory,
        // estimates) have no auth middleware, so their bearer token is resolved
        // here: signed-in customers behind one carrier address (CGNAT) then do
        // not share that address's allowance (Phase 16c). No valid token: none.
        $requester = fn (Request $request) => $request->user()
            ?? ($request->bearerToken() !== null ? $request->user('sanctum') : null);

        // 120 a minute per signed-in user; only a test environment sets
        // another allowance (API_RATE_LIMIT_PER_USER, config/platform.php).
        $perUser = fn (): int => ($limit = (int) config('platform.rate_limits.api_per_user')) > 0 ? $limit : 120;

        RateLimiter::for('api', fn (Request $request) => match (true) {
            // Every customer's messages to the sign-in bot arrive from
            // Telegram's few addresses; codes are limited per phone instead.
            $request->routeIs('v1.auth.telegram.webhook') && TelegramWebhookRequest::isFromTelegram($request) => Limit::none(),
            ($user = $requester($request)) !== null => Limit::perMinute($perUser())->by('user:'.$user->getKey()),
            default => Limit::perMinute(60)->by('ip:'.$request->ip()),
        });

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

        // Price estimates: open to everyone, so bounded per user / IP.
        RateLimiter::for('estimates', fn (Request $request) => Limit::perMinute(30)
            ->by('estimate:'.($requester($request)?->getKey() ?? $request->ip())));

        // Order placement from the customer app.
        RateLimiter::for('customer-orders', fn (Request $request) => Limit::perMinute(10)
            ->by('orders:'.($request->user()?->getKey() ?? $request->ip())));

        // Image uploads from the customer app: generous for real use, bounded for abuse.
        RateLimiter::for('customer-uploads', fn (Request $request) => Limit::perMinute(10)
            ->by('upload:'.($request->user()?->getKey() ?? $request->ip())));

        // Organization file uploads (logo, expense receipts, an expense created
        // with its receipt), like the customer uploads (Phase 14, D11). A
        // request without a file (an expense sent as JSON) is not counted.
        RateLimiter::for('organization-uploads', fn (Request $request) => $request->allFiles() === []
            ? Limit::none()
            : Limit::perMinute(10)->by('org-upload:'.($request->user()?->getKey() ?? $request->ip())));

        // Excel exports cover whole periods: bounded per user.
        RateLimiter::for('exports', fn (Request $request) => Limit::perMinute(10)
            ->by('exports:'.($request->user()?->getKey() ?? $request->ip())));

        // Push device registration (apps register on sign-in and app start).
        RateLimiter::for('devices', fn (Request $request) => Limit::perMinute(20)
            ->by('devices:'.($request->user()?->getKey() ?? $request->ip())));

        // Phase 16b: the second step of a sign-in, per address; codes per
        // account are limited by TwoFactorAuthentication itself.
        RateLimiter::for('auth-two-factor', fn (Request $request) => Limit::perMinute(10)->by('two-factor:'.$request->ip()));

        // Telegram sign-in: starting and sending the code, per address (many
        // customers share one behind a carrier NAT); wrong codes are limited
        // per sign-in and new codes per phone by TelegramLogins itself.
        RateLimiter::for('auth-telegram', fn (Request $request) => Limit::perMinute(30)->by('telegram:'.$request->ip()));

        // SMS sign-in, per address: messages cost money, so starting is
        // stricter. Messages per phone and wrong codes per sign-in are
        // limited by SmsLogins itself.
        RateLimiter::for('auth-sms-start', fn (Request $request) => [
            Limit::perMinute(10)->by('sms-start:'.$request->ip()),
            Limit::perHour(60)->by('sms-start-hour:'.$request->ip()),
        ]);
        RateLimiter::for('auth-sms-verify', fn (Request $request) => Limit::perMinute(30)->by('sms-verify:'.$request->ip()));

        RateLimiter::for('auth-password', fn (Request $request) => Limit::perMinute(5)
            ->by('password:'.($request->user()?->getKey() ?? $request->ip())));
    }
}
