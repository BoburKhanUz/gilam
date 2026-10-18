<?php

declare(strict_types=1);

namespace App\Domain\Platform;

use App\Actions\Auth\AuthenticateUser;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Super Admin support for customer accounts (Phase 16b, decision Q13): find
 * a customer by the exact phone or e-mail they sign in with, and set a new
 * password for one who forgot theirs. There is deliberately no customer list
 * or search — the platform never browses customers' personal data.
 */
final class CustomerSupport
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @throws ModelNotFoundException when no customer signs in with that phone or e-mail */
    public function lookup(string $login): User
    {
        $identifier = PhoneNumber::normalizeLoginIdentifier($login);

        return User::query()
            ->where('role', UserRole::CUSTOMER)
            ->where(str_contains($identifier, '@') ? 'email' : 'phone', $identifier)
            ->firstOrFail();
    }

    /**
     * Sets a new password and ends every session of the customer. The
     * failed-login lock of their phone and e-mail is lifted, so the new
     * password works at once; the account status is left as it is.
     *
     * @throws ModelNotFoundException when the account is not a customer's
     */
    public function resetPassword(User $admin, User $customer, string $password): void
    {
        if ($customer->role !== UserRole::CUSTOMER) {
            throw (new ModelNotFoundException)->setModel(User::class, [$customer->getKey()]);
        }

        DB::transaction(function () use ($admin, $customer, $password) {
            $customer->forceFill(['password' => $password])->save();
            $customer->tokens()->delete();
            $this->audit->record($admin, AuditAction::ADMIN_CUSTOMER_PASSWORD_RESET, $customer);
        });

        foreach (array_filter([$customer->phone, $customer->email]) as $login) {
            RateLimiter::clear(AuthenticateUser::failuresKey($login));
        }
    }
}
