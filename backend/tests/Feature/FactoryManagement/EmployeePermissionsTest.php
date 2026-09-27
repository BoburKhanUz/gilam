<?php

namespace Tests\Feature\FactoryManagement;

use App\Domain\Audit\AuditAction;
use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsInOrganization;
use Tests\TestCase;

class EmployeePermissionsTest extends TestCase
{
    use ActsInOrganization, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
    }

    public function test_catalog_lists_only_grantable_permissions(): void
    {
        $factory = Factory::factory()->create();

        $keys = array_column($this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/permissions'))['permissions'], 'key');

        $this->assertContains('orders.view', $keys);
        foreach (Permission::cases() as $permission) {
            $this->assertSame(! $permission->isOwnerOnly(), in_array($permission->value, $keys, true), $permission->value);
        }
    }

    public function test_owner_grants_and_revokes_and_it_takes_effect_on_the_next_request(): void
    {
        $factory = Factory::factory()->create();
        $employee = $this->employeeOf($factory);

        $this->assertApiError($this->signedInAs($employee->user)->getJson('/api/v1/organization/services'), 403);

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->putJson("/api/v1/organization/employees/{$employee->id}/permissions", [
            'permissions' => ['services.view', 'orders.view'],
        ]));
        $this->assertSame(['orders.view', 'services.view'], $data['permissions']);
        $this->assertEqualsCanonicalizing(['services.view', 'orders.view'], $data['granted']);
        $this->assertSame([], $data['revoked']);

        $this->assertApiSuccess($this->signedInAs($employee->user)->getJson('/api/v1/organization/services'));

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->putJson("/api/v1/organization/employees/{$employee->id}/permissions", [
            'permissions' => ['orders.view'],
        ]));
        $this->assertSame(['services.view'], $data['revoked']);
        $this->assertApiError($this->signedInAs($employee->user)->getJson('/api/v1/organization/services'), 403);

        $this->assertSame(['orders.view'], $this->assertApiSuccess($this->asOwnerOf($factory)->getJson("/api/v1/organization/employees/{$employee->id}/permissions"))['permissions']);

        $logs = AuditLog::where('action', AuditAction::EMPLOYEE_PERMISSIONS_CHANGED->value)->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame(['services.view'], $logs[1]->metadata['revoked']);
    }

    public function test_empty_list_removes_everything_and_the_field_is_required(): void
    {
        $factory = Factory::factory()->create();
        $employee = $this->employeeOf($factory, [Permission::ORDERS_VIEW, Permission::PAYMENTS_VIEW]);

        $this->assertApiError($this->asOwnerOf($factory)->putJson("/api/v1/organization/employees/{$employee->id}/permissions", []), 422);

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->putJson("/api/v1/organization/employees/{$employee->id}/permissions", ['permissions' => []]));
        $this->assertSame([], $data['permissions']);
        $this->assertSame(0, $employee->permissions()->count());
    }

    public function test_owner_only_permissions_cannot_be_granted(): void
    {
        $factory = Factory::factory()->create();
        $employee = $this->employeeOf($factory, [Permission::ORDERS_VIEW]);

        foreach (['employees.create', 'employees.update', 'employees.delete'] as $key) {
            $this->assertApiError($this->asOwnerOf($factory)->putJson("/api/v1/organization/employees/{$employee->id}/permissions", [
                'permissions' => ['orders.view', $key],
            ]), 422);
        }

        $this->assertApiError($this->asOwnerOf($factory)->postJson('/api/v1/organization/employees', [
            'first_name' => 'A', 'last_name' => 'B', 'phone' => '+998901231231', ...$this->validPassword(),
            'permissions' => ['employees.create'],
        ]), 422);

        $this->assertSame(['orders.view'], $employee->permissions()->pluck('key')->all());
        $this->assertSame(1, Employee::count());
    }

    public function test_unknown_or_duplicate_permissions_are_rejected(): void
    {
        $factory = Factory::factory()->create();
        $employee = $this->employeeOf($factory);

        $this->assertApiError($this->asOwnerOf($factory)->putJson("/api/v1/organization/employees/{$employee->id}/permissions", ['permissions' => ['orders.fly']]), 422);
        $this->assertApiError($this->asOwnerOf($factory)->putJson("/api/v1/organization/employees/{$employee->id}/permissions", ['permissions' => ['orders.view', 'orders.view']]), 422);
    }
}
