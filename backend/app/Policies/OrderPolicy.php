<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use App\Tenancy\TenantContext;

/**
 * Super Admin: allowed by Gate::before. Customer: only orders placed through
 * their own customer record. Owner/Employee: only orders of the factory in
 * their resolved tenant context, with orders.view.
 */
class OrderPolicy
{
    public function __construct(private readonly TenantContext $context) {}

    public function view(User $user, Order $order): bool
    {
        if ($user->role === UserRole::CUSTOMER) {
            return $order->factoryCustomer?->user_id === $user->id;
        }

        return $this->isInOwnFactory($order)
            && $this->context->allows($user, Permission::ORDERS_VIEW);
    }

    private function isInOwnFactory(Order $order): bool
    {
        return $this->context->hasFactory() && $this->context->factoryId() === $order->factory_id;
    }
}
