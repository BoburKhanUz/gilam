<?php

namespace Tests\Concerns;

use App\Domain\Orders\CreateOrder;
use App\Enums\OrderSource;
use App\Enums\Permission;
use App\Enums\PricingUnit;
use App\Enums\ServiceKind;
use App\Models\Employee;
use App\Models\Factory;
use App\Models\FactoryCustomer;
use App\Models\Order;
use App\Models\Permission as PermissionRecord;
use App\Models\Service;
use App\Models\User;
use App\Tenancy\FactoryMembership;
use App\Tenancy\TenantContext;
use Database\Factories\EmployeeFactory;
use Database\Factories\FactoryCustomerFactory;
use Database\Factories\ServiceFactory;
use Database\Seeders\PermissionSeeder;

/** Realistic domain fixtures built through the real domain actions. */
trait BuildsDomain
{
    /** @return array{factory: Factory, wash: Service, disinfection: Service, delivery: Service, blanket: Service} */
    protected function factoryWithCatalog(): array
    {
        $factory = Factory::factory()->create();

        return [
            'factory' => $factory,
            'wash' => ServiceFactory::new()->for($factory)->kind(ServiceKind::MAIN, PricingUnit::SQM)->priced(12_000)->create(['name' => 'Carpet washing']),
            'blanket' => ServiceFactory::new()->for($factory)->kind(ServiceKind::MAIN, PricingUnit::PIECE)->priced(35_000)->create(['name' => 'Blanket washing']),
            'disinfection' => ServiceFactory::new()->for($factory)->kind(ServiceKind::ADDITIONAL, PricingUnit::FIXED)->priced(20_000)->create(['name' => 'Disinfection']),
            'delivery' => ServiceFactory::new()->for($factory)->kind(ServiceKind::DELIVERY, PricingUnit::FIXED)->priced(15_000)->create(['name' => 'Delivery']),
        ];
    }

    protected function newOrder(Factory $factory, ?FactoryCustomer $customer = null, bool $pickup = false, bool $delivery = false): Order
    {
        $customer ??= FactoryCustomerFactory::new()->for($factory)->create();

        return (new CreateOrder)->handle($customer, OrderSource::MANUAL, $factory->owner, $pickup, $delivery);
    }

    /** @param list<Permission> $permissions */
    protected function employeeOf(Factory $factory, array $permissions = []): Employee
    {
        $employee = EmployeeFactory::new()->for($factory)->create();

        if ($permissions !== [] && ! PermissionRecord::query()->exists()) {
            $this->seed(PermissionSeeder::class);
        }

        foreach ($permissions as $permission) {
            $employee->permissions()->attach(
                PermissionRecord::where('key', $permission->value)->value('id'),
                ['granted_by' => $factory->owner_id],
            );
        }

        return $employee;
    }

    /** Enter a factory's tenant context as that factory's owner (what the `tenant` middleware does). */
    protected function actAsTenant(Factory $factory, ?User $user = null, bool $isOwner = true): void
    {
        $user ??= $factory->owner;
        $this->app->make(TenantContext::class)->set(new FactoryMembership($user->id, $factory->id, $isOwner));
    }
}
