<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Enums\EmployeeStatus;
use App\Enums\FactoryStatus;
use App\Enums\Permission as PermissionAbility;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Employee;
use App\Models\Factory;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who receives a notification — derived only from server-side relations of
 * the event's order / factory, never from client input (PHASE_13 §19, D4,
 * D18). Suspended accounts, inactive or deleted employees and the staff of a
 * suspended or deleted factory receive nothing.
 */
final class RecipientResolver
{
    /** @return Collection<int, User> */
    public function for(Audience $audience, Order|Factory|int $subject): Collection
    {
        return match ($audience) {
            Audience::CUSTOMER => $subject instanceof Order ? $this->customerOf($subject) : collect(),
            Audience::FACTORY_STAFF => $this->staffOf($this->factoryIdOf($subject)),
            Audience::FACTORY_OWNER => $this->ownerOf($this->factoryIdOf($subject)),
        };
    }

    /**
     * The order's customer: the app account linked to the factory's customer
     * record (walk-in customers have none). A blocked record still receives
     * the events of existing orders (D18); a suspended account does not.
     *
     * @return Collection<int, User>
     */
    private function customerOf(Order $order): Collection
    {
        $userId = $order->factoryCustomer()->withTrashed()->value('user_id');

        return User::query()
            ->whereKey($userId ?? 0)
            ->where('role', UserRole::CUSTOMER)
            ->where('status', UserStatus::ACTIVE)
            ->get();
    }

    /**
     * The owner and the active employees allowed to see the factory's orders.
     *
     * @return Collection<int, User>
     */
    private function staffOf(int $factoryId): Collection
    {
        $factory = $this->activeFactory($factoryId);
        if ($factory === null) {
            return collect();
        }

        $employeeUserIds = Employee::withoutGlobalScope('factory')
            ->where('factory_id', $factory->id)
            ->where('status', EmployeeStatus::ACTIVE)
            ->whereHas('permissions', fn ($q) => $q->where('key', PermissionAbility::ORDERS_VIEW->value))
            ->pluck('user_id');

        return User::query()
            ->where('status', UserStatus::ACTIVE)
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->whereKey($factory->owner_id)->where('role', UserRole::FACTORY_OWNER))
                ->orWhere(fn ($q) => $q->whereIn('id', $employeeUserIds)->where('role', UserRole::EMPLOYEE)))
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int, User> */
    private function ownerOf(int $factoryId): Collection
    {
        $factory = $this->activeFactory($factoryId);

        return $factory === null ? collect() : User::query()
            ->whereKey($factory->owner_id)
            ->where('role', UserRole::FACTORY_OWNER)
            ->where('status', UserStatus::ACTIVE)
            ->get();
    }

    private function activeFactory(int $factoryId): ?Factory
    {
        // Soft-deleted factories stay excluded (default scope kept).
        return Factory::query()->whereKey($factoryId)->where('status', FactoryStatus::ACTIVE)->first();
    }

    /** An order, a factory or a factory id. */
    private function factoryIdOf(Order|Factory|int $subject): int
    {
        return match (true) {
            $subject instanceof Order => $subject->factory_id,
            $subject instanceof Factory => $subject->id,
            default => $subject,
        };
    }
}
