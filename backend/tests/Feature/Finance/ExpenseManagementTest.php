<?php

namespace Tests\Feature\Finance;

use App\Domain\Audit\AuditAction;
use App\Enums\ExpenseCategory;
use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\Factory;
use App\Models\Media;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\ExpenseFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsInOrganization;
use Tests\TestCase;

/** Expenses (BUSINESS_RULES §14, FINANCE_ANALYTICS.md §6.1). */
class ExpenseManagementTest extends TestCase
{
    use ActsInOrganization, RefreshDatabase;

    private const URL = '/api/v1/organization/expenses';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.default'));
        // Sunday 2026-09-27, 10:00 in Tashkent.
        $this->travelTo(CarbonImmutable::parse('2026-09-27 05:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** jsonb does not keep key order. */
    private function assertSameMetadata(array $expected, array $actual): void
    {
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    private function valid(array $overrides = []): array
    {
        return ['category' => 'electricity', 'amount' => 1_250_000, 'spent_on' => '2026-09-25', 'description' => 'September bill', ...$overrides];
    }

    private function create(Factory $factory, array $data = []): array
    {
        return $this->assertApiSuccess($this->asOwnerOf($factory)->postJson(self::URL, $this->valid($data)), 201)['expense'];
    }

    public function test_owner_records_an_expense_and_the_server_sets_factory_and_creator(): void
    {
        $factory = Factory::factory()->create();

        $expense = $this->create($factory);

        $this->assertSame('electricity', $expense['category']);
        $this->assertSame(1_250_000, $expense['amount']);
        $this->assertSame('2026-09-25', $expense['spent_on']);
        $this->assertSame('September bill', $expense['description']);
        $this->assertFalse($expense['has_receipt']);
        $this->assertNull($expense['receipt']);
        $this->assertSame(['id' => $factory->owner_id, 'name' => $factory->owner->name], $expense['created_by']);
        $this->assertNull($expense['updated_by']);

        $row = Expense::withoutGlobalScopes()->findOrFail($expense['id']);
        $this->assertSame($factory->id, $row->factory_id);
        $this->assertSame($factory->owner_id, $row->created_by);

        $log = AuditLog::where('action', AuditAction::EXPENSE_CREATED->value)->sole();
        $this->assertSame($factory->id, $log->factory_id);
        $this->assertSameMetadata(['category' => 'electricity', 'amount' => 1_250_000, 'spent_on' => '2026-09-25', 'receipt' => false], $log->metadata);
    }

    public function test_an_expense_can_carry_a_private_receipt(): void
    {
        $factory = Factory::factory()->create();

        $expense = $this->assertApiSuccess($this->asOwnerOf($factory)->post(self::URL, [
            ...$this->valid(), 'receipt' => UploadedFile::fake()->create('receipt.pdf', 300, 'application/pdf'),
        ], ['Accept' => 'application/json']), 201)['expense'];

        $this->assertTrue($expense['has_receipt']);
        $this->assertSame('application/pdf', $expense['receipt']['mime_type']);
        $this->assertSame('receipt.pdf', $expense['receipt']['original_name']);
        $this->assertIsString($expense['receipt']['url']);
        $media = Media::sole();
        $this->assertSame('receipt', $media->collection);
        $this->assertStringStartsWith("factories/{$factory->id}/expenses/{$expense['id']}/", $media->path);
        Storage::disk(config('filesystems.default'))->assertExists($media->path);
        // The signed URL is never written to the audit log.
        $this->assertStringNotContainsString('http', json_encode(AuditLog::pluck('metadata')));
    }

    public function test_receipt_is_replaced_and_removed_with_audit(): void
    {
        $factory = Factory::factory()->create();
        $id = $this->create($factory)['id'];
        $disk = Storage::disk(config('filesystems.default'));

        $this->assertApiSuccess($this->asOwnerOf($factory)->post(self::URL."/{$id}/receipt",
            ['receipt' => UploadedFile::fake()->image('r1.jpg', 400, 600)], ['Accept' => 'application/json']));
        $first = Media::sole()->path;

        $after = $this->assertApiSuccess($this->asOwnerOf($factory)->post(self::URL."/{$id}/receipt",
            ['receipt' => UploadedFile::fake()->image('r2.webp', 400, 600)], ['Accept' => 'application/json']))['expense'];
        $this->assertSame(1, Media::count());
        $disk->assertMissing($first);
        $this->assertSame('r2.webp', $after['receipt']['original_name']);
        $this->assertSame(2, AuditLog::where('action', AuditAction::EXPENSE_RECEIPT_UPDATED->value)->count());

        $removed = $this->assertApiSuccess($this->asOwnerOf($factory)->deleteJson(self::URL."/{$id}/receipt"))['expense'];
        $this->assertFalse($removed['has_receipt']);
        $this->assertSame(0, Media::count());
        $this->assertSame(1, AuditLog::where('action', AuditAction::EXPENSE_RECEIPT_REMOVED->value)->count());

        // Nothing to remove: no second audit entry.
        $this->assertApiSuccess($this->asOwnerOf($factory)->deleteJson(self::URL."/{$id}/receipt"));
        $this->assertSame(1, AuditLog::where('action', AuditAction::EXPENSE_RECEIPT_REMOVED->value)->count());
    }

    public function test_receipt_must_be_an_allowed_file_of_at_most_5_mb(): void
    {
        $factory = Factory::factory()->create();
        $id = $this->create($factory)['id'];

        foreach ([
            UploadedFile::fake()->create('r.txt', 10, 'text/plain'),
            UploadedFile::fake()->image('r.gif', 50, 50),
            UploadedFile::fake()->create('r.pdf', 5121, 'application/pdf'),
        ] as $file) {
            $this->assertApiError($this->asOwnerOf($factory)->post(self::URL."/{$id}/receipt", ['receipt' => $file], ['Accept' => 'application/json']), 422);
            $this->assertApiError($this->asOwnerOf($factory)->post(self::URL, [...$this->valid(), 'receipt' => $file], ['Accept' => 'application/json']), 422);
        }
        $this->assertApiError($this->asOwnerOf($factory)->post(self::URL."/{$id}/receipt", [], ['Accept' => 'application/json']), 422);
        $this->assertApiSuccess($this->asOwnerOf($factory)->post(self::URL."/{$id}/receipt",
            ['receipt' => UploadedFile::fake()->create('ok.pdf', 5120, 'application/pdf')], ['Accept' => 'application/json']));
        $this->assertSame(1, Media::count());
        $this->assertSame(1, Expense::withoutGlobalScopes()->count());
    }

    public function test_validation(): void
    {
        $factory = Factory::factory()->create();
        $other = Factory::factory()->create();

        foreach ([
            ['category' => 'food'],
            ['category' => null],
            ['amount' => 0],
            ['amount' => -5],
            ['amount' => 10.5],
            ['amount' => '12abc'],
            ['amount' => 10_000_000_001],
            ['spent_on' => '2026-09-28'],        // tomorrow in Tashkent
            ['spent_on' => '2019-12-31'],
            ['spent_on' => '27.09.2026'],
            ['spent_on' => '2026-02-30'],
            ['description' => str_repeat('a', 501)],
            ['factory_id' => $other->id],
            ['created_by' => $other->owner_id],
            ['deleted_at' => '2026-09-01'],
        ] as $invalid) {
            $this->assertApiError($this->asOwnerOf($factory)->postJson(self::URL, $this->valid($invalid)), 422);
        }
        $this->assertApiError($this->asOwnerOf($factory)->postJson(self::URL, ['amount' => 1]), 422);
        $this->assertSame(0, Expense::withoutGlobalScopes()->count());

        // Bounds that are allowed.
        $this->create($factory, ['amount' => 10_000_000_000, 'spent_on' => '2026-09-27', 'description' => null]);
        $this->create($factory, ['amount' => 1, 'spent_on' => '2020-01-01', 'category' => 'other']);
        $this->assertSame(2, Expense::withoutGlobalScopes()->where('factory_id', $factory->id)->count());
    }

    public function test_today_is_the_tashkent_date(): void
    {
        // 00:30 on 2026-09-28 in Tashkent, still the 27th in UTC.
        $this->travelTo(CarbonImmutable::parse('2026-09-27 19:30:00', 'UTC'));
        $factory = Factory::factory()->create();

        $this->create($factory, ['spent_on' => '2026-09-28']);
        $this->assertApiError($this->asOwnerOf($factory)->postJson(self::URL, $this->valid(['spent_on' => '2026-09-29'])), 422);
    }

    public function test_list_filters_totals_and_pagination(): void
    {
        $factory = Factory::factory()->create();
        $make = fn (ExpenseCategory $c, int $amount, string $on) => ExpenseFactory::new()->for($factory)->create(['category' => $c, 'amount' => $amount, 'spent_on' => $on]);
        $make(ExpenseCategory::RENT, 3_000_000, '2026-09-01');
        $make(ExpenseCategory::WATER, 100_000, '2026-09-10');
        $make(ExpenseCategory::WATER, 150_000, '2026-09-30');
        $make(ExpenseCategory::GAS, 90_000, '2026-08-31');                // previous month
        $make(ExpenseCategory::SALARY, 5_000_000, '2026-09-15')->delete();  // deleted
        ExpenseFactory::new()->for(Factory::factory()->create())->create(['amount' => 777_000, 'spent_on' => '2026-09-10']);

        $month = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson(self::URL.'?period=month&date=2026-09-20&per_page=2'));
        $this->assertSame(['2026-09-30', '2026-09-10'], array_column($month['items'], 'spent_on'));   // newest first
        $this->assertSame(3, $this->pagination($factory, '?period=month&date=2026-09-20&per_page=2')['total']);
        $this->assertSame(['amount' => 3_250_000, 'count' => 3, 'by_category' => [
            ['category' => 'rent', 'amount' => 3_000_000, 'count' => 1],
            ['category' => 'water', 'amount' => 250_000, 'count' => 2],
        ]], $month['totals']);
        $this->assertSame(['type' => 'month', 'from' => '2026-09-01', 'to' => '2026-09-30'], array_intersect_key($month['period'], array_flip(['type', 'from', 'to'])));

        $water = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson(self::URL.'?period=month&date=2026-09-20&category=water'));
        $this->assertSame(['amount' => 250_000, 'count' => 2], array_intersect_key($water['totals'], array_flip(['amount', 'count'])));

        $all = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson(self::URL));
        $this->assertNull($all['period']);
        $this->assertSame(3_340_000, $all['totals']['amount']);
        $this->assertCount(4, $all['items']);

        $custom = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson(self::URL.'?from=2026-08-31&to=2026-09-01'));
        $this->assertSame(3_090_000, $custom['totals']['amount']);

        $this->assertApiError($this->asOwnerOf($factory)->getJson(self::URL.'?category=food'), 422);
        $this->assertApiError($this->asOwnerOf($factory)->getJson(self::URL.'?period=custom'), 422);
    }

    private function pagination(Factory $factory, string $query): array
    {
        return $this->asOwnerOf($factory)->getJson(self::URL.$query)->json('meta.pagination');
    }

    public function test_detail_update_and_audit(): void
    {
        $factory = Factory::factory()->create();
        $id = $this->create($factory)['id'];

        $this->assertSame($id, $this->assertApiSuccess($this->asOwnerOf($factory)->getJson(self::URL."/{$id}"))['expense']['id']);

        $updated = $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::EXPENSES_UPDATE], $employee)
            ->putJson(self::URL."/{$id}", ['category' => 'water', 'amount' => 90_000, 'spent_on' => '2026-09-20']))['expense'];
        $this->assertSame(['water', 90_000, '2026-09-20', null], [$updated['category'], $updated['amount'], $updated['spent_on'], $updated['description']]);
        $this->assertSame($employee->user_id, $updated['updated_by']['id']);
        $this->assertSame($factory->owner_id, $updated['created_by']['id']);

        $log = AuditLog::where('action', AuditAction::EXPENSE_UPDATED->value)->sole();
        $this->assertSame($employee->user_id, $log->actor_id);
        $this->assertSame(['electricity', 'water'], $log->metadata['changes']['category']);
        $this->assertSame([1_250_000, 90_000], $log->metadata['changes']['amount']);

        // PUT replaces the editable fields: all are required, the receipt has its own endpoint.
        $this->assertApiError($this->asOwnerOf($factory)->putJson(self::URL."/{$id}", ['amount' => 5]), 422);
        $this->assertApiError($this->asOwnerOf($factory)->putJson(self::URL."/{$id}", $this->valid(['amount' => 0])), 422);
        $this->assertApiError($this->asOwnerOf($factory)->putJson(self::URL."/{$id}", $this->valid(['created_by' => 1])), 422);

        // An unchanged PUT writes no audit entry.
        $this->assertApiSuccess($this->asOwnerOf($factory)->putJson(self::URL."/{$id}", ['category' => 'water', 'amount' => 90_000, 'spent_on' => '2026-09-20']));
        $this->assertSame(1, AuditLog::where('action', AuditAction::EXPENSE_UPDATED->value)->count());
    }

    public function test_delete_is_soft_traceable_and_leaves_every_figure(): void
    {
        $factory = Factory::factory()->create();
        $id = $this->create($factory, ['spent_on' => '2026-09-27', 'amount' => 400_000])['id'];
        $dashboard = fn () => $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/dashboard'))['dashboard'];
        $this->assertSame(400_000, $dashboard()['expenses']);

        $this->assertApiSuccess($this->asOwnerOf($factory)->deleteJson(self::URL."/{$id}"));

        $row = Expense::withoutGlobalScopes()->withTrashed()->findOrFail($id);
        $this->assertNotNull($row->deleted_at);
        $this->assertSame($factory->owner_id, $row->deleted_by);
        $this->assertSameMetadata(['category' => 'electricity', 'amount' => 400_000, 'spent_on' => '2026-09-27'],
            AuditLog::where('action', AuditAction::EXPENSE_DELETED->value)->sole()->metadata);

        $this->assertSame(0, $dashboard()['expenses']);
        $this->assertSame([], $dashboard()['expenses_by_category']);
        $this->assertSame(0, $this->assertApiSuccess($this->asOwnerOf($factory)->getJson(self::URL))['totals']['amount']);
        $this->assertApiError($this->asOwnerOf($factory)->getJson(self::URL."/{$id}"), 404);
        $this->assertApiError($this->asOwnerOf($factory)->putJson(self::URL."/{$id}", $this->valid()), 404);
        $this->assertApiError($this->asOwnerOf($factory)->deleteJson(self::URL."/{$id}"), 404);
    }

    public function test_each_endpoint_requires_its_permission(): void
    {
        $factory = Factory::factory()->create();
        $id = $this->create($factory)['id'];
        $receipt = fn () => ['receipt' => UploadedFile::fake()->image('r.png', 40, 40)];

        $calls = [
            [Permission::EXPENSES_VIEW, fn ($as) => $as->getJson(self::URL), 200],
            [Permission::EXPENSES_VIEW, fn ($as) => $as->getJson(self::URL."/{$id}"), 200],
            [Permission::EXPENSES_CREATE, fn ($as) => $as->postJson(self::URL, $this->valid()), 201],
            [Permission::EXPENSES_UPDATE, fn ($as) => $as->putJson(self::URL."/{$id}", $this->valid()), 200],
            [Permission::EXPENSES_UPDATE, fn ($as) => $as->post(self::URL."/{$id}/receipt", $receipt(), ['Accept' => 'application/json']), 200],
            [Permission::EXPENSES_UPDATE, fn ($as) => $as->deleteJson(self::URL."/{$id}/receipt"), 200],
            [Permission::EXPENSES_DELETE, fn ($as) => $as->deleteJson(self::URL."/{$id}"), 200],
        ];

        foreach ($calls as [$permission, $call, $status]) {
            $others = array_values(array_filter(Permission::cases(), fn (Permission $p) => $p !== $permission && str_starts_with($p->value, 'expenses.')));
            $this->assertApiError($call($this->asEmployeeOf($factory, [...$others, Permission::REPORTS_VIEW, Permission::ANALYTICS_VIEW])), 403);
            $call($this->asEmployeeOf($factory, [$permission]))->assertStatus($status);
        }
    }

    public function test_customers_and_anonymous_callers_are_refused(): void
    {
        $factory = Factory::factory()->create();
        $id = $this->create($factory)['id'];

        $this->assertApiError($this->signedInAs(User::factory()->customer()->create())->getJson(self::URL), 403);
        $this->assertApiError($this->anonymous()->getJson(self::URL."/{$id}"), 401);
    }

    public function test_another_factorys_expense_never_leaks(): void
    {
        $factory = Factory::factory()->create();
        $other = Factory::factory()->create();
        $id = $this->create($other, ['spent_on' => '2026-09-27'])['id'];
        $this->assertApiSuccess($this->asOwnerOf($other)->post(self::URL."/{$id}/receipt",
            ['receipt' => UploadedFile::fake()->image('r.png', 40, 40)], ['Accept' => 'application/json']));

        $owner = fn () => $this->asOwnerOf($factory);
        $this->assertApiError($owner()->getJson(self::URL."/{$id}"), 404);
        $this->assertApiError($owner()->putJson(self::URL."/{$id}", $this->valid()), 404);
        $this->assertApiError($owner()->deleteJson(self::URL."/{$id}"), 404);
        $this->assertApiError($owner()->post(self::URL."/{$id}/receipt", ['receipt' => UploadedFile::fake()->image('x.png', 40, 40)], ['Accept' => 'application/json']), 404);
        $this->assertApiError($owner()->deleteJson(self::URL."/{$id}/receipt"), 404);

        $list = $this->assertApiSuccess($owner()->getJson(self::URL));
        $this->assertSame([], $list['items']);
        $this->assertSame(0, $list['totals']['amount']);
        $this->assertSame(0, $this->assertApiSuccess($owner()->getJson('/api/v1/organization/dashboard'))['dashboard']['expenses']);

        // Untouched.
        $row = Expense::withoutGlobalScopes()->findOrFail($id);
        $this->assertNull($row->deleted_at);
        $this->assertSame(1, Media::count());
    }

    public function test_list_query_count_does_not_grow(): void
    {
        $factory = Factory::factory()->create();
        $count = function () use ($factory): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->asOwnerOf($factory)->getJson(self::URL)->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $this->create($factory);
        $before = $count();
        foreach (range(1, 4) as $i) {
            $id = $this->create($factory)['id'];
            $this->asOwnerOf($factory)->post(self::URL."/{$id}/receipt", ['receipt' => UploadedFile::fake()->image('r.png', 40, 40)], ['Accept' => 'application/json']);
        }
        $this->assertSame($before, $count());

        // The eager-loaded relations are what the list shows (no URL in the list).
        $items = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson(self::URL))['items'];
        $this->assertSame([true, true, true, true, false], array_column($items, 'has_receipt'));
        $this->assertSame(array_fill(0, 5, $factory->owner->name), array_column(array_column($items, 'created_by'), 'name'));
        $this->assertArrayNotHasKey('receipt', $items[0]);
    }
}
