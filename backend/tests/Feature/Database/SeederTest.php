<?php

namespace Tests\Feature\Database;

use App\Domain\Orders\OrderWorkflow;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use App\Tenancy\FactoryMembershipResolver;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\DemoOrderScenariosSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    private const STRONG_PASSWORD = 'Str0ng!Admin-Pass';

    private function configureSuperAdmin(?string $email = 'Admin@Carpet.test', ?string $password = self::STRONG_PASSWORD): void
    {
        config(['platform.super_admin' => ['name' => 'Platform Admin', 'email' => $email, 'password' => $password]]);
    }

    public function test_catalog_seeders_mirror_the_enums_and_are_idempotent(): void
    {
        $this->seed([RoleSeeder::class, PermissionSeeder::class]);
        $this->seed([RoleSeeder::class, PermissionSeeder::class]);

        $this->assertEqualsCanonicalizing(array_column(UserRole::cases(), 'value'), DB::table('roles')->pluck('key')->all());
        $this->assertEqualsCanonicalizing(array_column(Permission::cases(), 'value'), DB::table('permissions')->pluck('key')->all());
        $this->assertEqualsCanonicalizing(
            ['employees.create', 'employees.update', 'employees.delete'],
            DB::table('permissions')->where('owner_only', true)->pluck('key')->all(),
        );
    }

    public function test_super_admin_is_provisioned_from_configuration(): void
    {
        $this->configureSuperAdmin();

        $this->seed(SuperAdminSeeder::class);

        $admin = User::sole();
        $this->assertSame(UserRole::SUPER_ADMIN, $admin->role);
        $this->assertSame('admin@carpet.test', $admin->email);
        $this->assertTrue(Hash::check(self::STRONG_PASSWORD, $admin->password));
        $this->assertNotSame(self::STRONG_PASSWORD, $admin->getRawOriginal('password'));
    }

    public function test_seeded_super_admin_can_log_in_and_reach_admin_endpoints(): void
    {
        $this->configureSuperAdmin();
        $this->seed(SuperAdminSeeder::class);

        $token = $this->postJson('/api/v1/auth/login', ['login' => 'admin@carpet.test', 'password' => self::STRONG_PASSWORD])
            ->assertOk()->json('data.token.access_token');

        $this->withToken($token)->getJson('/api/v1/admin/permissions')->assertOk();
    }

    public function test_reseeding_never_overwrites_an_existing_super_admin(): void
    {
        $this->configureSuperAdmin();
        $this->seed(SuperAdminSeeder::class);

        $this->configureSuperAdmin(password: 'An0ther!Strong-Pass');
        $this->seed(SuperAdminSeeder::class);

        $this->assertTrue(Hash::check(self::STRONG_PASSWORD, User::sole()->password));
    }

    public function test_missing_configuration_fails_loudly(): void
    {
        $this->configureSuperAdmin(email: null, password: null);

        $this->expectException(RuntimeException::class);
        $this->seed(SuperAdminSeeder::class);
    }

    public function test_weak_password_is_refused_without_echoing_it(): void
    {
        $this->configureSuperAdmin(password: 'password123');

        try {
            $this->seed(SuperAdminSeeder::class);
            $this->fail('Weak password was accepted.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('password', $e->getMessage());
            $this->assertStringNotContainsString('password123', $e->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_database_seeder_skips_super_admin_when_not_configured(): void
    {
        $this->configureSuperAdmin(email: null, password: null);

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('permissions', count(Permission::cases()));
    }

    public function test_demo_seeder_builds_a_consistent_demo_factory(): void
    {
        config(['platform.demo.user_password' => 'demo-pass-123']);

        $this->seed(DemoDataSeeder::class);
        $this->seed(DemoDataSeeder::class); // idempotent

        $completed = Order::where('status', OrderStatus::COMPLETED)->sole();
        $this->assertSame(189_980, $completed->final_total);
        $this->assertSame(0, $completed->remaining_amount);
        $this->assertCount(2, $completed->payments);

        // Phase 8 demo scenarios (DemoOrderScenariosSeeder), idempotent on their own too.
        $this->seed(DemoOrderScenariosSeeder::class);
        $this->assertSame(5, Order::count());
        $scenarios = Order::where('customer_note', 'like', 'Demo scenario%')->orderBy('id')->get();
        $this->assertSame([OrderStatus::MEASURING, OrderStatus::WASHING, OrderStatus::READY], $scenarios->pluck('status')->all());
        [$awaiting, $washing, $ready] = $scenarios->all();
        $this->assertSame([123_200, 130_040, 50_000, 80_040], [$awaiting->estimated_total, $awaiting->final_total, $awaiting->paid_amount, $awaiting->remaining_amount]);
        $this->assertTrue(OrderWorkflow::awaitsFinalConfirmation($awaiting));
        $this->assertSame([108_000, 40_000, 68_000], [$washing->final_total, $washing->paid_amount, $washing->remaining_amount]);
        $this->assertSame([135_720, 0, 8_280], [$ready->final_total, $ready->remaining_amount, $ready->credit_amount]);

        $resolver = $this->app->make(FactoryMembershipResolver::class);
        $employeeA = User::where('email', 'employee.a@demo.local')->sole();
        $this->assertEqualsCanonicalizing(['orders.view', 'orders.update', 'orders.measure'],
            array_map(fn ($p) => $p->value, $resolver->resolve($employeeA)->effectivePermissions()));
        $this->assertTrue(Hash::check('demo-pass-123', $employeeA->password));
    }

    public function test_demo_seeder_requires_a_password_and_refuses_production(): void
    {
        config(['platform.demo.user_password' => null]);
        try {
            $this->seed(DemoDataSeeder::class);
            $this->fail('Seeded demo data without a password.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('DEMO_USER_PASSWORD', $e->getMessage());
        }

        // Called directly: `db:seed` itself would stop for confirmation in production.
        config(['platform.demo.user_password' => 'demo-pass-123']);
        $this->app['env'] = 'production';
        $this->expectExceptionMessage('only runs in local/testing');
        (new DemoDataSeeder)->run();
    }
}
