<?php

namespace Tests\Feature\Subscriptions;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\Factory;
use App\Models\User;
use Database\Factories\EmployeeFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsSubscriptions;
use Tests\TestCase;

/** Decision D4: max_employees — hard, counts non-deleted employees whatever their status; the owner never counts. */
class EmployeeLimitTest extends TestCase
{
    use ActsInOrganization, BuildsSubscriptions, RefreshDatabase;

    private int $phone = 0;

    private function create(Factory $factory)
    {
        $this->phone++;

        return $this->asOwnerOf($factory)->postJson('/api/v1/organization/employees', [
            'first_name' => 'Staff', 'last_name' => (string) $this->phone, 'phone' => sprintf('+9989011%05d', $this->phone), ...$this->validPassword(),
        ]);
    }

    private function refused(Factory $factory, int $allowed, int $used): void
    {
        $before = User::count();
        $this->assertApiError($this->create($factory), 422)
            ->assertJsonPath('code', 'plan_limit_reached')
            ->assertJsonPath('limit', 'max_employees')
            ->assertJsonPath('allowed', $allowed)
            ->assertJsonPath('used', $used);
        $this->assertSame($before, User::count(), 'no user account is left behind');
    }

    public function test_below_the_limit_creates_and_at_the_limit_refuses(): void
    {
        $factory = Factory::factory()->create();
        $this->onPlan($factory, ['max_employees' => 2]);

        $this->assertApiSuccess($this->create($factory), 201);
        $this->assertApiSuccess($this->create($factory), 201);
        $this->refused($factory, allowed: 2, used: 2);
        $this->assertSame(2, Employee::where('factory_id', $factory->id)->count());
    }

    public function test_every_status_counts_but_deleted_employees_do_not(): void
    {
        $factory = Factory::factory()->create();
        $this->onPlan($factory, ['max_employees' => 3]);
        EmployeeFactory::new()->for($factory)->create(['status' => EmployeeStatus::INACTIVE]);
        EmployeeFactory::new()->for($factory)->create()->user->forceFill(['status' => 'suspended'])->save();
        $gone = EmployeeFactory::new()->for($factory)->create();

        $this->refused($factory, allowed: 3, used: 3);

        $this->assertApiSuccess($this->asOwnerOf($factory)->deleteJson("/api/v1/organization/employees/{$gone->id}"));
        $this->assertApiSuccess($this->create($factory), 201);
        $this->refused($factory, allowed: 3, used: 3);
    }

    public function test_above_the_limit_after_a_downgrade_keeps_everyone_and_blocks_new_ones(): void
    {
        $factory = Factory::factory()->create();
        EmployeeFactory::new()->count(3)->for($factory)->create();
        $this->onPlan($factory, ['max_employees' => 1]);

        $this->refused($factory, allowed: 1, used: 3);
        $this->assertSame(3, Employee::where('factory_id', $factory->id)->count());
        // Existing employees keep working with the factory.
        $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/employees'));
    }

    public function test_zero_allows_none_and_missing_means_unlimited(): void
    {
        $zero = Factory::factory()->create();
        $this->onPlan($zero, ['max_employees' => 0]);
        $this->refused($zero, allowed: 0, used: 0);

        $unlimited = Factory::factory()->create();
        $this->onPlan($unlimited, []);
        EmployeeFactory::new()->count(5)->for($unlimited)->create();
        $this->assertApiSuccess($this->create($unlimited), 201);
    }

    public function test_the_limit_is_per_factory(): void
    {
        $full = Factory::factory()->create();
        $other = Factory::factory()->create();
        $this->onPlan($full, ['max_employees' => 1]);
        $this->onPlan($other, ['max_employees' => 1]);
        EmployeeFactory::new()->for($full)->create();

        $this->refused($full, allowed: 1, used: 1);
        $this->assertApiSuccess($this->create($other), 201);
    }

    public function test_a_higher_plan_lifts_the_limit_immediately(): void
    {
        $factory = Factory::factory()->create();
        $this->onPlan($factory, ['max_employees' => 1]);
        EmployeeFactory::new()->for($factory)->create();
        $this->refused($factory, allowed: 1, used: 1);

        $this->onPlan($factory, ['max_employees' => 2]);
        $this->assertApiSuccess($this->create($factory), 201);
    }
}
