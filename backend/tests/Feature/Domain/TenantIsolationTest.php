<?php

namespace Tests\Feature\Domain;

use App\Enums\Permission;
use App\Http\Responses\ApiResponse;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Factory;
use App\Models\FactoryCustomer;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Tenancy\CrossTenantWriteException;
use Database\Factories\CustomerAddressFactory;
use Database\Factories\ExpenseFactory;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\BuildsDomain;
use Tests\TestCase;

/**
 * Factory A must never see or change Factory B's data — at the query layer
 * (global scope), on writes, through policies, and through HTTP requests.
 */
class TenantIsolationTest extends TestCase
{
    use BuildsDomain, RefreshDatabase;

    /** @var array<string, mixed> */
    private array $a;

    /** @var array<string, mixed> */
    private array $b;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['a', 'b'] as $key) {
            $catalog = $this->factoryWithCatalog();
            $factory = $catalog['factory'];
            $customer = FactoryCustomerFactory::new()->for($factory)->create();
            $this->{$key} = $catalog + [
                'customer' => $customer,
                'order' => $this->newOrder($factory, $customer),
                'expense' => ExpenseFactory::new()->for($factory)->create(),
                'employee' => $this->employeeOf($factory, [Permission::ORDERS_VIEW]),
            ];
        }

        Route::middleware(['api', 'auth:sanctum', 'active', 'role:factory_owner,employee', 'tenant'])
            ->get('api/v1/organization/_probe/orders/{order}', fn (Order $order) => ApiResponse::success(['id' => $order->id]))
            ->middleware('can:view,order');
        Route::middleware(['api', 'auth:sanctum', 'active', 'role:customer'])
            ->get('api/v1/customer/_probe/orders/{order}', fn (Order $order) => ApiResponse::success(['id' => $order->id]))
            ->middleware('can:view,order');
        Route::middleware(['api', 'auth:sanctum', 'active', 'role:customer'])
            ->get('api/v1/customer/_probe/addresses/{address}', fn (CustomerAddress $address) => ApiResponse::success(['id' => $address->id]))
            ->middleware('can:view,address');
    }

    public function test_queries_in_a_tenant_context_only_see_that_factory(): void
    {
        $this->actAsTenant($this->a['factory']);

        foreach ([Service::class, FactoryCustomer::class, Order::class, Expense::class, Employee::class] as $model) {
            $this->assertTrue($model::query()->get()->every(fn ($row) => $row->factory_id === $this->a['factory']->id), $model);
            $this->assertNotEmpty($model::query()->get(), $model);
        }

        $this->assertNull(Order::find($this->b['order']->id));
        $this->assertNull(Service::find($this->b['wash']->id));
        $this->assertNull(FactoryCustomer::find($this->b['customer']->id));
        $this->assertNull(Expense::find($this->b['expense']->id));
        $this->assertSame(0, Order::whereKey($this->b['order']->id)->count());
    }

    public function test_writes_are_stamped_with_the_tenant_and_cannot_target_another_factory(): void
    {
        $this->actAsTenant($this->a['factory']);

        $expense = ExpenseFactory::new()->make(['factory_id' => null, 'created_by' => $this->a['factory']->owner_id]);
        $expense->save();
        $this->assertSame($this->a['factory']->id, $expense->factory_id);

        $this->expectException(CrossTenantWriteException::class);
        ExpenseFactory::new()->create(['factory_id' => $this->b['factory']->id, 'created_by' => $this->a['factory']->owner_id]);
    }

    public function test_a_record_can_never_be_moved_to_another_factory(): void
    {
        $service = $this->a['wash'];
        $service->factory_id = $this->b['factory']->id;

        $this->expectException(CrossTenantWriteException::class);
        $service->save();
    }

    public function test_owner_a_cannot_reach_an_order_of_factory_b_over_http(): void
    {
        $token = $this->tokenFor($this->a['factory']->owner);

        $this->assertApiSuccess($this->withToken($token)->getJson("/api/v1/organization/_probe/orders/{$this->a['order']->id}"));
        $this->forgetAuthenticatedUser();
        // Not even its existence is revealed: 404, not 403.
        $this->assertApiError($this->withToken($token)->getJson("/api/v1/organization/_probe/orders/{$this->b['order']->id}"), 404);
    }

    public function test_employee_a_cannot_reach_an_order_of_factory_b_over_http(): void
    {
        $token = $this->tokenFor($this->a['employee']->user);

        $this->assertApiSuccess($this->withToken($token)->getJson("/api/v1/organization/_probe/orders/{$this->a['order']->id}"));
        $this->forgetAuthenticatedUser();
        $this->assertApiError($this->withToken($token)->getJson("/api/v1/organization/_probe/orders/{$this->b['order']->id}"), 404);
    }

    public function test_employee_without_orders_view_is_refused_even_in_their_own_factory(): void
    {
        $employee = $this->employeeOf($this->a['factory'], [Permission::PAYMENTS_VIEW]);

        $this->assertApiError(
            $this->withToken($this->tokenFor($employee->user))->getJson("/api/v1/organization/_probe/orders/{$this->a['order']->id}"),
            403,
        );
    }

    public function test_policy_denies_a_foreign_order_even_when_loaded_without_scopes(): void
    {
        $this->actAsTenant($this->a['factory']);
        $foreign = Order::withoutGlobalScopes()->find($this->b['order']->id);

        $this->assertFalse(Gate::forUser($this->a['factory']->owner)->allows('view', $foreign));
        $this->assertTrue(Gate::forUser($this->a['factory']->owner)->allows('view', $this->a['order']));
    }

    public function test_organization_context_resolves_each_owner_to_their_own_factory(): void
    {
        foreach (['a', 'b'] as $key) {
            $this->forgetAuthenticatedUser();
            $data = $this->assertApiSuccess(
                $this->withToken($this->tokenFor($this->{$key}['factory']->owner))->getJson('/api/v1/organization/context?factory_id='.$this->a['factory']->id)
            );

            $this->assertSame($this->{$key}['factory']->id, $data['factory_id']);
            $this->assertTrue($data['is_owner']);
        }
    }

    public function test_customer_a_cannot_see_customer_bs_orders_or_addresses(): void
    {
        [$customerA, $customerB] = [User::factory()->customer()->create(), User::factory()->customer()->create()];
        $orderA = $this->newOrder($this->a['factory'], FactoryCustomerFactory::new()->for($this->a['factory'])->forUser($customerA)->create());
        $orderB = $this->newOrder($this->b['factory'], FactoryCustomerFactory::new()->for($this->b['factory'])->forUser($customerB)->create());
        $addressA = CustomerAddressFactory::new()->for(CustomerProfile::factory()->for($customerA))->create();
        $addressB = CustomerAddressFactory::new()->for(CustomerProfile::factory()->for($customerB))->create();
        $token = $this->tokenFor($customerA);

        $this->assertApiSuccess($this->withToken($token)->getJson("/api/v1/customer/_probe/orders/{$orderA->id}"));
        $this->assertApiError($this->withToken($token)->getJson("/api/v1/customer/_probe/orders/{$orderB->id}"), 403);
        $this->assertApiSuccess($this->withToken($token)->getJson("/api/v1/customer/_probe/addresses/{$addressA->id}"));
        $this->assertApiError($this->withToken($token)->getJson("/api/v1/customer/_probe/addresses/{$addressB->id}"), 403);

        $this->assertSame([$orderA->id], Order::forCustomer($customerA)->pluck('id')->all());
    }

    public function test_factory_staff_never_get_access_to_a_customers_address_book(): void
    {
        $customer = User::factory()->customer()->create();
        $address = CustomerAddressFactory::new()->for(CustomerProfile::factory()->for($customer))->create();
        $this->actAsTenant($this->a['factory']);

        $this->assertFalse(Gate::forUser($this->a['factory']->owner)->allows('view', $address));
    }
}
