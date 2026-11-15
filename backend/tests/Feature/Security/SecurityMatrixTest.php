<?php

namespace Tests\Feature\Security;

use App\Domain\Notifications\NotificationPublisher;
use App\Domain\Notifications\NotificationType;
use App\Enums\EmployeeStatus;
use App\Enums\FactoryStatus;
use App\Enums\Permission;
use App\Models\DeviceToken;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Factory;
use App\Models\Media;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserNotification;
use Database\Factories\ExpenseFactory;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

/**
 * The Phase 14 brief's §21 security test matrix, one test per line of the
 * brief (customer, employee, owner, Super Admin, cross-tenant,
 * notifications, files, rate limits, headers). RouteMatrixTest repeats the
 * role and tenant checks over every route; this file names each case.
 */
class SecurityMatrixTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsOrders, RefreshDatabase;

    private const O = '/api/v1/organization';

    private const JSON = ['Accept' => 'application/json'];

    /** @var array{factory: Factory, wash: Service, disinfection: Service, delivery: Service, blanket: Service} */
    private array $a;

    /** @var array{factory: Factory, wash: Service, disinfection: Service, delivery: Service, blanket: Service} */
    private array $b;

    private User $alice;

    private User $bob;

    private Order $aliceOrder;

    private Order $bobOrder;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.default'));
        $this->seedPermissions();
        $this->a = $this->factoryWithCatalog();
        $this->b = $this->factoryWithCatalog();
        $this->alice = $this->customer();
        $this->bob = $this->customer();
        $this->aliceOrder = $this->manualOrder($this->a, FactoryCustomerFactory::new()->for($this->a['factory'])->forUser($this->alice)->create());
        $this->bobOrder = $this->manualOrder($this->b, FactoryCustomerFactory::new()->for($this->b['factory'])->forUser($this->bob)->create());
    }

    private function ownerA(): static
    {
        return $this->asOwnerOf($this->a['factory']);
    }

    /** @return list<int> */
    private function ids(TestResponse $response, string $list = 'items'): array
    {
        return array_column($this->assertApiSuccess($response)[$list], 'id');
    }

    // ── Customer ────────────────────────────────────────────────────────

    public function test_customer_own_resource_allowed(): void
    {
        $address = $this->addressOf($this->alice);
        $this->signedInAs($this->alice);

        $this->assertSame([$this->aliceOrder->id], $this->ids($this->getJson('/api/v1/customer/orders')));
        $this->assertApiSuccess($this->getJson("/api/v1/customer/orders/{$this->aliceOrder->id}"));
        $this->assertApiSuccess($this->getJson("/api/v1/customer/orders/{$this->aliceOrder->id}/calculation"));
        $this->assertApiSuccess($this->getJson("/api/v1/customer/addresses/{$address->id}"));
        $this->assertApiSuccess($this->getJson('/api/v1/customer/profile'));
    }

    public function test_customer_other_customer_resource_denied(): void
    {
        $bobsAddress = $this->addressOf($this->bob);
        $this->signedInAs($this->alice);

        foreach (["/api/v1/customer/orders/{$this->bobOrder->id}", "/api/v1/customer/orders/{$this->bobOrder->id}/calculation",
            "/api/v1/customer/addresses/{$bobsAddress->id}"] as $url) {
            $this->assertApiError($this->getJson($url), 404);
        }
        $this->assertApiError($this->postJson("/api/v1/customer/orders/{$this->bobOrder->id}/cancel", ['reason' => 'mine now']), 404);
        $this->assertApiError($this->deleteJson("/api/v1/customer/addresses/{$bobsAddress->id}"), 404);
        $this->assertNotNull($bobsAddress->fresh());
        $this->assertSame('pending', $this->bobOrder->fresh()->status->value);
    }

    public function test_customer_other_tenant_resource_denied(): void
    {
        // Ordering at factory A with factory B's service or another customer's address is refused.
        $bobsAddress = $this->addressOf($this->bob);
        $this->signedInAs($this->alice);

        $this->assertApiError($this->postJson("/api/v1/customer/factories/{$this->a['factory']->id}/orders",
            ['items' => [['service_id' => $this->b['blanket']->id, 'quantity' => 1]]]), 422);
        $this->assertApiError($this->postJson("/api/v1/customer/factories/{$this->a['factory']->id}/orders", [
            'items' => [['service_id' => $this->a['blanket']->id, 'quantity' => 1]], 'delivery_required' => true, 'delivery_address_id' => $bobsAddress->id,
        ]), 422);
        $this->assertSame(1, Order::withoutGlobalScopes()->where('factory_id', $this->a['factory']->id)->count(), 'nothing was placed');
    }

    public function test_customer_organization_endpoint_denied(): void
    {
        $this->signedInAs($this->alice);

        foreach (['/context', '/orders', "/orders/{$this->aliceOrder->id}", '/customers', '/payments', '/dashboard'] as $path) {
            $this->assertApiError($this->getJson(self::O.$path), 403);
        }
        $this->assertApiError($this->postJson(self::O."/orders/{$this->aliceOrder->id}/payments", ['amount' => 1, 'method' => 'cash']), 403);
    }

    public function test_customer_admin_endpoint_denied(): void
    {
        $this->signedInAs($this->alice);

        foreach (['/dashboard', '/factories', "/factories/{$this->a['factory']->id}", '/subscription-plans', '/audit-logs'] as $path) {
            $this->assertApiError($this->getJson('/api/v1/admin'.$path), 403);
        }
    }

    // ── Employee ────────────────────────────────────────────────────────

    public function test_employee_permitted_action_allowed(): void
    {
        $this->asEmployeeOf($this->a['factory'], [Permission::ORDERS_VIEW, Permission::PAYMENTS_VIEW, Permission::PAYMENTS_CREATE]);

        $this->assertContains($this->aliceOrder->id, $this->ids($this->getJson(self::O.'/orders')));
        $this->assertApiSuccess($this->postJson(self::O."/orders/{$this->aliceOrder->id}/payments", ['amount' => 1_000, 'method' => 'cash']), 201);
    }

    public function test_employee_missing_permission_denied(): void
    {
        $this->asEmployeeOf($this->a['factory'], [Permission::ORDERS_VIEW]);

        $this->assertApiError($this->postJson(self::O."/orders/{$this->aliceOrder->id}/payments", ['amount' => 1_000, 'method' => 'cash']), 403);
        $this->assertApiError($this->getJson(self::O.'/expenses'), 403);
        $this->assertApiError($this->postJson(self::O.'/employees', []), 403);
        $this->assertSame(0, Payment::withoutGlobalScopes()->count());
    }

    public function test_employee_other_tenant_denied(): void
    {
        $this->asEmployeeOf($this->a['factory'], Permission::cases());

        $this->assertApiError($this->getJson(self::O."/orders/{$this->bobOrder->id}"), 404);
        $this->assertApiError($this->postJson(self::O."/orders/{$this->bobOrder->id}/payments", ['amount' => 1_000, 'method' => 'cash']), 404);
        $this->assertNotContains($this->bobOrder->id, $this->ids($this->getJson(self::O.'/orders?per_page=100')));
        $this->assertSame(0, Payment::withoutGlobalScopes()->count());
    }

    public function test_employee_inactive_denied(): void
    {
        $this->asEmployeeOf($this->a['factory'], Permission::cases(), $employee);
        $employee->forceFill(['status' => EmployeeStatus::INACTIVE])->save();
        $this->signedInAs($employee->user);

        $this->assertApiError($this->getJson(self::O.'/orders'), 403);
        $this->assertApiError($this->getJson(self::O.'/context'), 403);
        $this->assertApiError($this->getJson('/api/v1/notifications'), 403);
        $this->assertApiError($this->postJson('/api/v1/devices', ['token' => 'dGVzdA:APA91b_inactive', 'platform' => 'android', 'locale' => 'uz']), 403);
    }

    public function test_employee_suspended_factory_denied(): void
    {
        $this->asEmployeeOf($this->a['factory'], Permission::cases(), $employee);
        $this->a['factory']->forceFill(['status' => FactoryStatus::SUSPENDED])->save();

        foreach ([$employee->user, $this->a['factory']->owner] as $staff) {
            $this->signedInAs($staff);
            $this->assertApiError($this->getJson(self::O.'/orders'), 403);
            $this->assertApiError($this->getJson('/api/v1/notifications/unread-count'), 403);
        }
    }

    // ── Owner ───────────────────────────────────────────────────────────

    public function test_owner_own_factory_allowed(): void
    {
        $this->ownerA();

        $this->assertSame($this->a['factory']->id, $this->assertApiSuccess($this->getJson(self::O.'/context'))['factory']['id']);
        $this->assertApiSuccess($this->getJson(self::O."/orders/{$this->aliceOrder->id}"));
        $this->assertApiSuccess($this->postJson(self::O."/orders/{$this->aliceOrder->id}/payments", ['amount' => 1_000, 'method' => 'cash']), 201);
    }

    public function test_owner_other_factory_denied(): void
    {
        $this->ownerA();

        foreach (["/orders/{$this->bobOrder->id}", "/customers/{$this->bobOrder->factory_customer_id}", "/services/{$this->b['wash']->id}"] as $path) {
            $this->assertApiError($this->getJson(self::O.$path), 404);
        }
        $this->assertApiError($this->patchJson(self::O."/services/{$this->b['wash']->id}", ['name' => 'Hijacked']), 404);
        $this->assertSame('Carpet washing', $this->b['wash']->fresh()->name);
    }

    public function test_owner_admin_endpoint_denied(): void
    {
        $this->ownerA();

        $this->assertApiError($this->getJson('/api/v1/admin/factories'), 403);
        $this->assertApiError($this->postJson("/api/v1/admin/factories/{$this->a['factory']->id}/activate"), 403);
        $this->assertApiError($this->getJson("/api/v1/admin/factory-owners/{$this->a['factory']->owner_id}"), 403);
    }

    public function test_owner_subscription_isolation(): void
    {
        $ours = Subscription::withoutGlobalScopes()->where('factory_id', $this->a['factory']->id)->sole();
        $theirs = Subscription::withoutGlobalScopes()->where('factory_id', $this->b['factory']->id)->sole();
        // The response carries no subscription id, so B's subscription gets its own values to tell the two apart.
        Subscription::withoutEvents(fn () => $theirs->forceFill(['price' => $ours->price + 1, 'current_period_ends_at' => now()->addMonths(3)])->save());
        $this->ownerA();

        $mine = $this->assertApiSuccess($this->getJson(self::O.'/subscription'));
        $mine = $mine['subscription'] ?? $mine;
        $this->assertSame($ours->price, $mine['price']);
        $this->assertSame($ours->current_period_ends_at->toIso8601String(), $mine['current_period_ends_at']);
        foreach (["/api/v1/admin/factories/{$this->b['factory']->id}/subscription", "/api/v1/admin/factories/{$this->a['factory']->id}/subscription"] as $url) {
            $this->assertApiError($this->getJson($url), 403);
            $this->assertApiError($this->postJson($url.'/cancel'), 403);
            $this->assertApiError($this->postJson($url.'/payments', ['amount' => 1]), 403);
        }
        $this->assertSame($theirs->status, $theirs->fresh()->status);
    }

    public function test_owner_payment_isolation(): void
    {
        $this->asOwnerOf($this->b['factory'])->postJson(self::O."/orders/{$this->bobOrder->id}/payments", ['amount' => 5_000, 'method' => 'cash'])->assertCreated();
        $bobsPayment = Payment::withoutGlobalScopes()->sole();
        $this->ownerA();

        $this->assertSame([], $this->ids($this->getJson(self::O.'/payments')));
        $this->assertApiError($this->getJson(self::O."/orders/{$this->bobOrder->id}/payments"), 404);
        $this->assertApiError($this->postJson(self::O."/orders/{$this->bobOrder->id}/refunds", ['amount' => 1_000, 'method' => 'cash']), 404);
        $this->assertApiError($this->getJson(self::O."/customers/{$this->bobOrder->factory_customer_id}/payments"), 404);
        $this->assertSame(1, Payment::withoutGlobalScopes()->count());
        $this->assertSame($bobsPayment->amount, $bobsPayment->fresh()->amount);
    }

    // ── Super Admin ─────────────────────────────────────────────────────

    public function test_super_admin_admin_allowed(): void
    {
        $this->asSuperAdmin();

        $this->assertApiSuccess($this->getJson('/api/v1/admin/dashboard'));
        $this->assertApiSuccess($this->getJson("/api/v1/admin/factories/{$this->b['factory']->id}"));
        $this->assertApiSuccess($this->getJson("/api/v1/admin/factories/{$this->a['factory']->id}/subscription"));
    }

    public function test_super_admin_customer_boundary_preserved(): void
    {
        $this->asSuperAdmin();

        $this->assertApiError($this->getJson('/api/v1/customer/orders'), 403);
        $this->assertApiError($this->getJson("/api/v1/customer/orders/{$this->aliceOrder->id}"), 403);
        $this->assertApiError($this->getJson('/api/v1/notifications'), 403);
    }

    public function test_super_admin_organization_tenant_boundary_preserved(): void
    {
        $this->asSuperAdmin();

        $this->assertApiError($this->getJson(self::O.'/orders'), 403);
        $this->assertApiError($this->getJson(self::O."/orders/{$this->aliceOrder->id}"), 403);
        $this->assertApiError($this->postJson(self::O."/orders/{$this->aliceOrder->id}/payments", ['amount' => 1, 'method' => 'cash']), 403);
    }

    public function test_super_admin_non_admin_denied(): void
    {
        foreach ([$this->alice, $this->a['factory']->owner, $this->employeeOf($this->a['factory'], Permission::cases())->user] as $user) {
            $this->signedInAs($user);
            $this->assertApiError($this->postJson('/api/v1/admin/subscription-plans', ['name' => 'Free']), 403);
            $this->assertApiError($this->postJson("/api/v1/admin/factories/{$this->b['factory']->id}/suspend"), 403);
        }
        $this->assertSame(FactoryStatus::ACTIVE, $this->b['factory']->fresh()->status);
    }

    // ── Cross-tenant (every high-value list) ────────────────────────────

    public function test_cross_tenant_lists_never_include_another_factorys_rows(): void
    {
        $this->asOwnerOf($this->b['factory'])->postJson(self::O."/orders/{$this->bobOrder->id}/payments", ['amount' => 5_000, 'method' => 'cash'])->assertCreated();
        ExpenseFactory::new()->for($this->b['factory'])->create();
        $this->employeeOf($this->b['factory']);
        $theirs = [
            'orders' => Order::withoutGlobalScopes()->where('factory_id', $this->b['factory']->id)->pluck('id')->all(),
            'customers' => [$this->bobOrder->factory_customer_id],
            'services' => [$this->b['wash']->id, $this->b['blanket']->id],
            'payments' => Payment::withoutGlobalScopes()->where('factory_id', $this->b['factory']->id)->pluck('id')->all(),
            'expenses' => Expense::withoutGlobalScopes()->where('factory_id', $this->b['factory']->id)->pluck('id')->all(),
            'employees' => Employee::withoutGlobalScopes()->where('factory_id', $this->b['factory']->id)->pluck('id')->all(),
        ];
        $listed = function (string $list): array {
            $body = $this->assertApiSuccess($this->getJson(self::O."/{$list}?per_page=100"));
            $this->assertTrue(isset($body['items']) || isset($body[$list]), "{$list}: unexpected shape");

            return array_column($body['items'] ?? $body[$list], 'id');
        };

        // Control: the owning factory does see these rows through the same lists.
        $this->asOwnerOf($this->b['factory']);
        foreach ($theirs as $list => $ids) {
            $this->assertNotEmpty($ids, $list);
            $this->assertEqualsCanonicalizing($ids, array_intersect($ids, $listed($list)), "{$list}: owner B sees its rows");
        }

        $this->ownerA();
        foreach ($theirs as $list => $ids) {
            $this->assertSame([], array_values(array_intersect($ids, $listed($list))), "{$list} lists another factory's rows");
        }
        $activity = json_encode($this->assertApiSuccess($this->getJson(self::O.'/activity')));
        $this->assertStringNotContainsString($this->bobOrder->order_number, $activity);
    }

    // ── Notifications ───────────────────────────────────────────────────

    public function test_notifications_read_unread_mark_all_devices_cross_user_and_cross_tenant(): void
    {
        $publisher = $this->app->make(NotificationPublisher::class);
        $ownerA = $this->a['factory']->owner;
        $ownerB = $this->b['factory']->owner;
        foreach ([$ownerA, $ownerB] as $i => $owner) {
            foreach ([1, 2] as $n) {
                $publisher->publish(NotificationType::ORDER_NEW, ['order_id' => $n], $owner->id === $ownerA->id ? $this->a['factory']->id : $this->b['factory']->id, "m:{$i}:{$n}", [$owner]);
            }
        }
        $mine = UserNotification::query()->for($ownerA)->pluck('id')->all();
        $theirs = UserNotification::query()->for($ownerB)->value('id');
        $this->signedInAs($ownerA);

        // read (list) + unread
        $this->assertEqualsCanonicalizing($mine, $this->ids($this->getJson('/api/v1/notifications')));
        $this->assertSame(2, $this->assertApiSuccess($this->getJson('/api/v1/notifications/unread-count'))['unread_count']);
        // mark read
        $this->assertSame(1, $this->assertApiSuccess($this->postJson("/api/v1/notifications/{$mine[0]}/read"))['unread_count']);
        // cross-user / cross-tenant: the other factory's owner's notification
        $this->assertApiError($this->postJson("/api/v1/notifications/{$theirs}/read"), 404);
        // mark all
        $this->assertSame(['marked' => 1, 'unread_count' => 0], $this->assertApiSuccess($this->postJson('/api/v1/notifications/read-all')));
        $this->assertSame(2, UserNotification::query()->for($ownerB)->whereNull('read_at')->count(), 'the other tenant is untouched');
        // register device / remove device (only one's own)
        $this->assertApiSuccess($this->postJson('/api/v1/devices', ['token' => 'dGVzdA:APA91b_owner-a', 'platform' => 'android', 'locale' => 'uz']), 201);
        $this->signedInAs($ownerB);
        $this->assertApiSuccess($this->deleteJson('/api/v1/devices', ['token' => 'dGVzdA:APA91b_owner-a']));
        $this->assertSame(1, DeviceToken::query()->where('user_id', $ownerA->id)->count(), 'another user cannot remove my device');
        $this->signedInAs($ownerA);
        $this->assertApiSuccess($this->deleteJson('/api/v1/devices', ['token' => 'dGVzdA:APA91b_owner-a']));
        $this->assertSame(0, DeviceToken::query()->count());
    }

    // ── Files ───────────────────────────────────────────────────────────

    private function receipt(int $expenseId, UploadedFile $file): TestResponse
    {
        return $this->post(self::O."/expenses/{$expenseId}/receipt", ['receipt' => $file], self::JSON);
    }

    public function test_files_valid_upload_is_stored_privately_under_the_tenant_prefix(): void
    {
        $expense = ExpenseFactory::new()->for($this->a['factory'])->create();
        $this->ownerA();

        $data = $this->assertApiSuccess($this->receipt($expense->id, UploadedFile::fake()->image('receipt.jpg', 300, 400)))['expense'];

        $media = Media::query()->withoutGlobalScopes()->sole();
        $this->assertStringStartsWith("factories/{$this->a['factory']->id}/", $media->path);
        $this->assertMatchesRegularExpression('#/[0-9a-f-]{36}\.jpg$#', $media->path, 'random object name');
        $this->assertMatchesRegularExpression('/[?&](X-Amz-Signature|expiration)=/', $data['receipt']['url'], 'a temporary signed URL, never a public one');
    }

    public function test_files_invalid_extension_mime_oversized_and_traversal_are_refused_or_neutralised(): void
    {
        $expense = ExpenseFactory::new()->for($this->a['factory'])->create();
        $this->ownerA();

        $refused = [
            'invalid extension' => UploadedFile::fake()->create('shell.php', 10, 'image/png'),
            'double extension' => UploadedFile::fake()->create('shell.php.jpg', 10, 'application/x-php'),
            'invalid mime' => UploadedFile::fake()->create('receipt.jpg', 10, 'text/html'),
            'svg with script' => UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            'oversized' => UploadedFile::fake()->create('big.pdf', 5121, 'application/pdf'),
        ];
        foreach ($refused as $case => $file) {
            $this->assertApiError($this->receipt($expense->id, $file), 422);
        }
        $this->assertSame(0, Media::query()->withoutGlobalScopes()->count());

        // A traversal / null-byte name is only a label: the object key is generated.
        $this->assertApiSuccess($this->receipt($expense->id, UploadedFile::fake()->image('../../../etc/passwd.png', 40, 40)));
        $media = Media::query()->withoutGlobalScopes()->sole();
        $this->assertStringNotContainsString('..', $media->path);
        $this->assertStringStartsWith("factories/{$this->a['factory']->id}/", $media->path);
    }

    public function test_files_cross_tenant_download_and_unauthorized_delete_are_denied(): void
    {
        $theirs = ExpenseFactory::new()->for($this->b['factory'])->create();
        $viewer = $this->employeeOf($this->b['factory'], [Permission::EXPENSES_VIEW])->user;
        $this->asOwnerOf($this->b['factory']);
        $this->assertApiSuccess($this->receipt($theirs->id, UploadedFile::fake()->image('r.png', 40, 40)));
        $objects = Storage::disk(config('filesystems.default'))->allFiles();

        // No download endpoint exists; the signed URL is only in the owning resource, which is 404 to others.
        $this->ownerA();
        $this->assertApiError($this->getJson(self::O."/expenses/{$theirs->id}"), 404);
        $this->assertApiError($this->deleteJson(self::O."/expenses/{$theirs->id}/receipt"), 404);
        $this->signedInAs($viewer);
        $this->assertApiError($this->deleteJson(self::O."/expenses/{$theirs->id}/receipt"), 403);

        $this->assertSame($objects, Storage::disk(config('filesystems.default'))->allFiles());
        $this->assertSame(1, Media::query()->withoutGlobalScopes()->count());
    }

    // ── Rate limits ─────────────────────────────────────────────────────

    public function test_rate_limit_login(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['login' => '+998901234567', 'password' => "wrong-pass{$i}"]);
        }

        $this->assertApiError($this->postJson('/api/v1/auth/login', ['login' => '+998901234567', 'password' => 'x']), 429);
    }

    public function test_rate_limit_exports(): void
    {
        $this->ownerA();
        for ($i = 0; $i < 10; $i++) {
            $this->get(self::O.'/exports/payments')->assertOk();
        }

        $this->assertApiError($this->getJson(self::O.'/exports/payments'), 429);
    }

    public function test_rate_limit_device_registration(): void
    {
        $this->signedInAs($this->alice);
        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/api/v1/devices', ['token' => "dGVzdA:APA91b_{$i}", 'platform' => 'android', 'locale' => 'uz']);
        }

        $this->assertApiError($this->postJson('/api/v1/devices', ['token' => 'dGVzdA:APA91b_x', 'platform' => 'android', 'locale' => 'uz']), 429);
    }

    public function test_rate_limit_expensive_endpoints(): void
    {
        $body = ['items' => [['service_id' => $this->a['wash']->id, 'length' => '2', 'width' => '2']]];
        for ($i = 0; $i < 30; $i++) {
            $this->postJson("/api/v1/factories/{$this->a['factory']->id}/estimate", $body)->assertOk();
        }
        $this->assertApiError($this->postJson("/api/v1/factories/{$this->a['factory']->id}/estimate", $body), 429);

        // Uploads (D11) share one budget per user.
        $expense = ExpenseFactory::new()->for($this->a['factory'])->create();
        $this->ownerA();
        for ($i = 0; $i < 10; $i++) {
            $this->receipt($expense->id, UploadedFile::fake()->image('r.png', 20, 20));
        }
        $this->assertApiError($this->receipt($expense->id, UploadedFile::fake()->image('r.png', 20, 20)), 429);
    }

    // ── Headers ─────────────────────────────────────────────────────────

    public function test_headers_on_authenticated_tenant_responses(): void
    {
        $response = $this->ownerA()->getJson(self::O.'/orders');

        foreach (['X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY', 'Referrer-Policy' => 'no-referrer',
            'Cross-Origin-Resource-Policy' => 'same-origin', 'Cross-Origin-Opener-Policy' => 'same-origin'] as $name => $value) {
            $response->assertHeader($name, $value);
        }
        $this->assertStringStartsWith("default-src 'none'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('camera=()', (string) $response->headers->get('Permissions-Policy'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }
}
