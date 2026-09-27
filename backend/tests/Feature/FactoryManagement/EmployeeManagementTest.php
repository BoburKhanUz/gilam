<?php

namespace Tests\Feature\FactoryManagement;

use App\Domain\Audit\AuditAction;
use App\Enums\EmployeeStatus;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Factory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\ActsInOrganization;
use Tests\TestCase;

class EmployeeManagementTest extends TestCase
{
    use ActsInOrganization, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return [
            'first_name' => 'Jasur',
            'last_name' => 'Aliyev',
            'phone' => '+998 90 765 43 21',
            'email' => 'Jasur@Example.com',
            'position' => 'Measurer',
            'hired_on' => '2026-09-01',
            ...$this->validPassword('Employee123'),
            ...$overrides,
        ];
    }

    public function test_owner_creates_an_employee_in_their_own_factory_with_zero_permissions(): void
    {
        $factory = Factory::factory()->create();

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->postJson('/api/v1/organization/employees', $this->payload()), 201);

        $this->assertSame('Jasur Aliyev', $data['employee']['account']['name']);
        $this->assertSame('+998907654321', $data['employee']['account']['phone']);
        $this->assertSame('jasur@example.com', $data['employee']['account']['email']);
        $this->assertSame('employee', $data['employee']['account']['role']);
        $this->assertSame('active', $data['employee']['status']);
        $this->assertTrue($data['employee']['has_access']);
        $this->assertSame([], $data['employee']['permissions']);

        $employee = Employee::withoutGlobalScopes()->findOrFail($data['employee']['id']);
        $this->assertSame($factory->id, $employee->factory_id);
        $this->assertSame($factory->owner_id, $employee->created_by);
        $this->assertSame(UserRole::EMPLOYEE, $employee->user->role);
        $this->assertTrue(Hash::check('Employee123', $employee->user->password));

        $this->assertSame(AuditAction::EMPLOYEE_CREATED->value, AuditLog::sole()->action);
        $this->assertStringNotContainsString('Employee123', json_encode(AuditLog::sole()->metadata));
    }

    public function test_the_new_employee_can_log_in_and_has_no_permissions(): void
    {
        $factory = Factory::factory()->create();
        $this->assertApiSuccess($this->asOwnerOf($factory)->postJson('/api/v1/organization/employees', $this->payload()), 201);

        $this->anonymous();
        $token = $this->assertApiSuccess($this->postJson('/api/v1/auth/login', ['login' => '+998907654321', 'password' => 'Employee123']))['token']['access_token'];

        $this->forgetAuthenticatedUser();
        $context = $this->assertApiSuccess($this->withToken($token)->getJson('/api/v1/organization/context'));
        $this->assertSame($factory->id, $context['factory_id']);
        $this->assertFalse($context['is_owner']);
        $this->assertSame([], $context['permissions']);

        $this->forgetAuthenticatedUser();
        $this->assertApiError($this->withToken($token)->getJson('/api/v1/organization/employees'), 403);
    }

    public function test_create_with_initial_permissions(): void
    {
        $factory = Factory::factory()->create();

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->postJson('/api/v1/organization/employees', $this->payload([
            'permissions' => ['orders.view', 'orders.measure'],
        ])), 201);

        $this->assertSame(['orders.measure', 'orders.view'], $data['employee']['permissions']);
    }

    public function test_factory_id_role_and_owner_fields_cannot_be_supplied(): void
    {
        $factory = Factory::factory()->create();
        $other = Factory::factory()->create();

        $response = $this->asOwnerOf($factory)->postJson('/api/v1/organization/employees', $this->payload([
            'factory_id' => $other->id,
            'role' => 'factory_owner',
            'user_id' => $other->owner_id,
            'status' => 'active',
            'is_owner' => true,
        ]));

        $this->assertApiError($response, 422)
            ->assertJsonValidationErrors(['factory_id', 'role', 'user_id', 'status', 'is_owner'], 'errors');
        $this->assertSame(0, Employee::withoutGlobalScopes()->count());
        $this->assertSame(0, User::where('phone', '+998907654321')->count());
    }

    public function test_validation(): void
    {
        $factory = Factory::factory()->create();
        User::factory()->create(['phone' => '+998907654321']);

        $this->assertApiError($this->asOwnerOf($factory)->postJson('/api/v1/organization/employees', $this->payload()), 422)
            ->assertJsonValidationErrors(['phone'], 'errors');

        $this->assertApiError($this->asOwnerOf($factory)->postJson('/api/v1/organization/employees', $this->payload([
            'phone' => '+998901111111', 'first_name' => '', 'password' => 'weak', 'password_confirmation' => 'weak', 'hired_on' => '01.09.2026',
            'permissions' => ['orders.fly'],
        ])), 422)->assertJsonValidationErrors(['first_name', 'password', 'hired_on', 'permissions.0'], 'errors');
    }

    public function test_list_search_and_filter(): void
    {
        $factory = Factory::factory()->create();
        $a = $this->employeeOf($factory);
        $a->user->forceFill(['name' => 'Bobur Washer'])->save();
        $b = $this->employeeOf($factory);
        $b->forceFill(['status' => EmployeeStatus::INACTIVE])->save();
        $c = $this->employeeOf($factory);
        $c->user->forceFill(['status' => UserStatus::SUSPENDED])->save();
        $this->employeeOf(Factory::factory()->create()); // another factory's

        $owner = $this->asOwnerOf($factory);
        $ids = fn (string $query) => array_column($this->assertApiSuccess($owner->getJson('/api/v1/organization/employees'.$query))['items'], 'id');

        $this->assertSame([$a->id, $b->id, $c->id], $ids(''));
        $this->assertSame([$a->id], $ids('?search=bobur'));
        $this->assertSame([$a->id], $ids('?status=active'));
        $this->assertSame([$b->id], $ids('?status=inactive'));
        $this->assertSame([$c->id], $ids('?status=suspended'));
        $this->assertSame([], $ids('?search=%25'));
        $this->assertApiError($owner->getJson('/api/v1/organization/employees?per_page=500'), 422);
    }

    public function test_show_and_update(): void
    {
        $factory = Factory::factory()->create();
        $employee = $this->employeeOf($factory, [Permission::ORDERS_VIEW]);

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson("/api/v1/organization/employees/{$employee->id}"));
        $this->assertSame(['orders.view'], $data['employee']['permissions']);

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->patchJson("/api/v1/organization/employees/{$employee->id}", [
            'first_name' => 'Sardor', 'last_name' => 'Tursunov', 'position' => 'Driver',
        ]));
        $this->assertSame('Sardor Tursunov', $data['employee']['account']['name']);
        $this->assertSame('Driver', $data['employee']['position']);
        $this->assertSame($factory->owner_id, $employee->fresh()->updated_by);

        // Own phone is not a conflict; another user's is.
        $this->assertApiSuccess($this->asOwnerOf($factory)->patchJson("/api/v1/organization/employees/{$employee->id}", ['phone' => $employee->user->phone]));
        $this->assertApiError($this->asOwnerOf($factory)->patchJson("/api/v1/organization/employees/{$employee->id}", ['phone' => $factory->owner->phone]), 422);

        $this->assertApiError($this->asOwnerOf($factory)->patchJson("/api/v1/organization/employees/{$employee->id}", [
            'status' => 'active', 'password' => 'Secret123', 'permissions' => ['orders.view'], 'role' => 'factory_owner', 'factory_id' => 1,
        ]), 422)->assertJsonValidationErrors(['status', 'password', 'permissions', 'role', 'factory_id'], 'errors');
    }

    public function test_deactivate_blocks_factory_access_but_not_login(): void
    {
        $factory = Factory::factory()->create();
        $employee = $this->employeeOf($factory, [Permission::ORDERS_VIEW]);

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->postJson("/api/v1/organization/employees/{$employee->id}/deactivate"));
        $this->assertSame('inactive', $data['employee']['status']);
        $this->assertFalse($data['employee']['has_access']);

        $this->assertApiError($this->signedInAs($employee->user)->getJson('/api/v1/organization/context'), 403);
        $this->assertApiSuccess($this->signedInAs($employee->user)->getJson('/api/v1/auth/me'));

        $this->assertApiSuccess($this->asOwnerOf($factory)->postJson("/api/v1/organization/employees/{$employee->id}/activate"));
        $this->assertApiSuccess($this->signedInAs($employee->user)->getJson('/api/v1/organization/context'));
    }

    public function test_suspend_blocks_login_and_ends_all_sessions(): void
    {
        $factory = Factory::factory()->create();
        $employee = $this->employeeOf($factory);
        $token = $this->tokenFor($employee->user);

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->postJson("/api/v1/organization/employees/{$employee->id}/suspend"));
        $this->assertSame('suspended', $data['employee']['account']['status']);
        $this->assertSame(0, $employee->user->tokens()->count());

        $this->forgetAuthenticatedUser();
        $this->assertApiError($this->withToken($token)->getJson('/api/v1/auth/me'), 401);
        $this->anonymous();
        $this->assertApiError($this->postJson('/api/v1/auth/login', ['login' => $employee->user->phone, 'password' => 'password']), 403);

        // Activate restores both layers.
        $this->assertApiSuccess($this->asOwnerOf($factory)->postJson("/api/v1/organization/employees/{$employee->id}/activate"));
        $this->assertSame(UserStatus::ACTIVE, $employee->user->fresh()->status);
    }

    public function test_revoke_access_and_reset_password(): void
    {
        $factory = Factory::factory()->create();
        $employee = $this->employeeOf($factory);
        $this->tokenFor($employee->user, 'phone');
        $this->tokenFor($employee->user, 'tablet');

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->postJson("/api/v1/organization/employees/{$employee->id}/revoke-access"));
        $this->assertSame(2, $data['revoked_sessions']);
        $this->assertSame(0, $employee->user->tokens()->count());

        $this->tokenFor($employee->user);
        $this->assertApiSuccess($this->asOwnerOf($factory)->postJson("/api/v1/organization/employees/{$employee->id}/reset-password", $this->validPassword('Changed123')));
        $this->assertTrue(Hash::check('Changed123', $employee->user->fresh()->password));
        $this->assertSame(0, $employee->user->tokens()->count());

        foreach (AuditLog::all() as $log) {
            $this->assertStringNotContainsString('Changed123', json_encode($log->metadata));
        }
    }

    public function test_delete_ends_employment_but_keeps_history(): void
    {
        $factory = Factory::factory()->create();
        $employee = $this->employeeOf($factory);

        $this->assertApiSuccess($this->asOwnerOf($factory)->deleteJson("/api/v1/organization/employees/{$employee->id}"));

        $this->assertSoftDeleted('employees', ['id' => $employee->id, 'deleted_by' => $factory->owner_id]);
        $this->assertSame(UserStatus::SUSPENDED, $employee->user->fresh()->status);
        $this->assertApiError($this->asOwnerOf($factory)->getJson("/api/v1/organization/employees/{$employee->id}"), 404);
        $this->assertSame(AuditAction::EMPLOYEE_DELETED->value, AuditLog::latest('id')->first()->action);
    }

    public function test_employees_cannot_manage_employees_even_with_every_permission_granted(): void
    {
        $factory = Factory::factory()->create();
        $target = $this->employeeOf($factory);
        $this->asEmployeeOf($factory, Permission::cases(), $actor);

        $this->assertApiSuccess($this->getJson('/api/v1/organization/employees'));
        $this->assertApiError($this->postJson('/api/v1/organization/employees', $this->payload()), 403);
        $this->assertApiError($this->patchJson("/api/v1/organization/employees/{$target->id}", ['position' => 'Boss']), 403);
        $this->assertApiError($this->postJson("/api/v1/organization/employees/{$target->id}/suspend"), 403);
        $this->assertApiError($this->postJson("/api/v1/organization/employees/{$target->id}/reset-password", $this->validPassword()), 403);
        $this->assertApiError($this->deleteJson("/api/v1/organization/employees/{$target->id}"), 403);
        $this->assertApiError($this->putJson("/api/v1/organization/employees/{$actor->id}/permissions", ['permissions' => ['orders.view']]), 403);

        $this->assertSame(1 + 1, Employee::count());
        $this->assertNotSame('Boss', $target->fresh()->position);
    }

    public function test_another_factorys_employee_is_not_found(): void
    {
        $factory = Factory::factory()->create();
        $foreign = $this->employeeOf(Factory::factory()->create());
        $owner = $this->asOwnerOf($factory);

        foreach ([
            ['getJson', ''], ['patchJson', ''], ['deleteJson', ''], ['postJson', '/activate'], ['postJson', '/deactivate'],
            ['postJson', '/suspend'], ['postJson', '/revoke-access'], ['postJson', '/reset-password'],
            ['getJson', '/permissions'], ['putJson', '/permissions'],
        ] as [$method, $suffix]) {
            $this->assertApiError($owner->{$method}("/api/v1/organization/employees/{$foreign->id}{$suffix}", [
                'position' => 'x', 'permissions' => [], ...$this->validPassword(),
            ]), 404);
        }

        $this->assertSame(UserStatus::ACTIVE, $foreign->user->fresh()->status);
        $this->assertNull($foreign->fresh()->deleted_at);
        $this->assertSame(0, AuditLog::count());
    }
}
