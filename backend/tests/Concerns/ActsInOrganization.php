<?php

namespace Tests\Concerns;

use App\Enums\Permission;
use App\Models\Employee;
use App\Models\Factory;
use App\Models\User;
use Database\Seeders\PermissionSeeder;

/** HTTP helpers for Phase 4 endpoint tests: real tokens, real tenant resolution. */
trait ActsInOrganization
{
    use BuildsDomain;

    /** Sends the next requests as $user (fresh guards and tenant context). */
    protected function signedInAs(User $user): static
    {
        $this->forgetAuthenticatedUser();

        return $this->withToken($this->tokenFor($user));
    }

    protected function asOwnerOf(Factory $factory): static
    {
        return $this->signedInAs($factory->owner);
    }

    /** @param list<Permission> $permissions */
    protected function asEmployeeOf(Factory $factory, array $permissions = [], ?Employee &$employee = null): static
    {
        $employee = $this->employeeOf($factory, $permissions);

        return $this->signedInAs($employee->user);
    }

    protected function asSuperAdmin(): static
    {
        return $this->signedInAs(User::factory()->superAdmin()->create());
    }

    protected function anonymous(): static
    {
        $this->forgetAuthenticatedUser();
        $this->withoutToken();

        return $this;
    }

    protected function seedPermissions(): void
    {
        $this->seed(PermissionSeeder::class);
    }

    /** @return array<string, mixed> */
    protected function validPassword(string $password = 'Str0ngPass!'): array
    {
        return ['password' => $password, 'password_confirmation' => $password];
    }
}
