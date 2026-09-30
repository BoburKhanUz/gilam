<?php

namespace Tests\Feature\Security;

use App\Enums\Permission;
use App\Models\Expense;
use App\Models\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsInOrganization;
use Tests\TestCase;

/**
 * Phase 14, D11 (F11): organization file uploads — factory logo, expense
 * receipts, an expense created with a receipt — share one limit of 10 per
 * minute per user (the customer-upload limit). Requests without a file are
 * not counted, so ordinary expense entry is unaffected.
 */
class OrganizationUploadLimitTest extends TestCase
{
    use ActsInOrganization, RefreshDatabase;

    private Factory $factory;

    private int $expenseId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.default'));
        $this->factory = Factory::factory()->create();
        $this->expenseId = $this->assertApiSuccess($this->asOwnerOf($this->factory)->postJson('/api/v1/organization/expenses', $this->expense()), 201)['expense']['id'];
    }

    /** @return array<string, mixed> */
    private function expense(): array
    {
        return ['category' => 'electricity', 'amount' => 150_000, 'spent_on' => now()->toDateString()];
    }

    /** @return array<string, callable(): TestResponse> */
    private function uploads(): array
    {
        $json = ['Accept' => 'application/json'];

        return [
            'logo' => fn () => $this->post('/api/v1/organization/profile/logo', ['logo' => UploadedFile::fake()->image('logo.png', 64, 64)], $json),
            'receipt' => fn () => $this->post("/api/v1/organization/expenses/{$this->expenseId}/receipt", ['receipt' => UploadedFile::fake()->image('r.png', 40, 40)], $json),
            'expense with receipt' => fn () => $this->post('/api/v1/organization/expenses', [...$this->expense(), 'receipt' => UploadedFile::fake()->create('r.pdf', 20, 'application/pdf')], $json),
        ];
    }

    public function test_each_upload_endpoint_is_limited_to_ten_a_minute(): void
    {
        foreach ($this->uploads() as $endpoint => $upload) {
            $this->travel(2)->minutes();
            $this->asOwnerOf($this->factory);
            for ($i = 0; $i < 10; $i++) {
                $this->assertContains($upload()->status(), [200, 201], "{$endpoint} #{$i}");
            }

            $refused = $upload();
            $this->assertApiError($refused, 429);
            $this->assertTrue($refused->headers->has('Retry-After'), $endpoint);
        }
    }

    public function test_the_endpoints_share_one_budget_per_user(): void
    {
        $this->asOwnerOf($this->factory);
        $uploads = array_values($this->uploads());
        for ($i = 0; $i < 10; $i++) {
            $this->assertContains($uploads[$i % 3]()->status(), [200, 201]);
        }

        foreach ($uploads as $upload) {
            $this->assertApiError($upload(), 429);
        }
    }

    public function test_expenses_without_a_file_are_not_counted(): void
    {
        $this->asOwnerOf($this->factory);
        for ($i = 0; $i < 25; $i++) {
            $this->assertApiSuccess($this->postJson('/api/v1/organization/expenses', $this->expense()), 201);
        }

        $this->assertContains(($this->uploads()['receipt'])()->status(), [200, 201], 'uploads still have their full budget');
        $this->assertSame(26, Expense::query()->withoutGlobalScopes()->count());
    }

    public function test_the_budget_is_per_user_and_refills_after_a_minute(): void
    {
        $this->asOwnerOf($this->factory);
        for ($i = 0; $i < 10; $i++) {
            ($this->uploads()['logo'])();
        }
        $this->assertApiError(($this->uploads()['logo'])(), 429);

        $this->asEmployeeOf($this->factory, [Permission::EXPENSES_VIEW, Permission::EXPENSES_UPDATE]);
        $this->assertApiSuccess(($this->uploads()['receipt'])());

        $this->travel(61)->seconds();
        $this->asOwnerOf($this->factory);
        $this->assertApiSuccess(($this->uploads()['logo'])());
    }

    public function test_refused_uploads_store_nothing(): void
    {
        $this->asOwnerOf($this->factory);
        for ($i = 0; $i < 10; $i++) {
            ($this->uploads()['logo'])();
        }
        $before = count(Storage::disk(config('filesystems.default'))->allFiles());

        $this->assertApiError(($this->uploads()['logo'])(), 429);

        $this->assertSame($before, count(Storage::disk(config('filesystems.default'))->allFiles()));
    }
}
