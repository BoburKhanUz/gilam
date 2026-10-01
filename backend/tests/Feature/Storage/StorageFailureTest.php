<?php

namespace Tests\Feature\Storage;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\Factory;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\TestCase;

/**
 * Phase 15, QF1: an unreachable object store must never be reported as a
 * successful upload. Nothing is recorded, the request answers 503
 * `storage_unavailable`, and the next upload after recovery works.
 */
class StorageFailureTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, RefreshDatabase;

    private const EXPENSES = '/api/v1/organization/expenses';

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.disks.broken' => ['driver' => 'local', 'root' => '/dev/null/qa-broken', 'throw' => false]]);
        // The production driver against an address nothing listens on.
        config(['filesystems.disks.unreachable_s3' => [
            'driver' => 's3', 'key' => 'k', 'secret' => 's', 'region' => 'us-east-1', 'bucket' => 'b',
            'endpoint' => 'http://127.0.0.1:9', 'use_path_style_endpoint' => true, 'throw' => false,
            'retries' => 0, 'http' => ['connect_timeout' => 2, 'timeout' => 2],
        ]]);
        Storage::fake('local');
    }

    private function storageDown(string $disk = 'broken'): void
    {
        config(['filesystems.default' => $disk]);
    }

    private function storageUp(): void
    {
        config(['filesystems.default' => 'local']);
    }

    private function assertUnavailable(TestResponse $response): void
    {
        $response->assertStatus(503)->assertHeader('Retry-After', '30');
        $this->assertSame(false, $response->json('success'));
        $this->assertSame('storage_unavailable', $response->json('code'));
        $body = (string) $response->getContent();
        foreach (['127.0.0.1', '/dev/null', 'qa-broken', 'factories/', 'customers/', 'Exception'] as $leak) {
            $this->assertStringNotContainsString($leak, $body);
        }
    }

    private function assertNoPoisonedPaths(): void
    {
        $this->assertSame(0, Media::query()->withoutGlobalScopes()->where(fn ($q) => $q->where('path', 'not like', '%/%')->orWhere('path', ''))->count());
    }

    private function receipt(string $name = 'r.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 128, 128);
    }

    private function expensePayload(): array
    {
        return ['category' => 'other', 'amount' => 12_345, 'spent_on' => now('Asia/Tashkent')->format('Y-m-d'), 'description' => 'QF1'];
    }

    public function test_an_expense_with_a_receipt_is_not_created_while_storage_is_down(): void
    {
        $factory = Factory::factory()->create();
        $this->storageDown();

        $this->assertUnavailable($this->asOwnerOf($factory)->post(self::EXPENSES, [...$this->expensePayload(), 'receipt' => $this->receipt()], ['Accept' => 'application/json']));

        $this->assertSame(0, Expense::query()->withoutGlobalScopes()->count(), 'the expense is rolled back with its receipt');
        $this->assertSame(0, Media::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'like', 'expense.%')->count());
    }

    public function test_a_failed_upload_does_not_poison_later_uploads_and_recovery_works(): void
    {
        $factory = Factory::factory()->create();
        $this->storageDown();
        foreach (range(1, 3) as $_) {
            $this->assertUnavailable($this->asOwnerOf($factory)->post(self::EXPENSES, [...$this->expensePayload(), 'receipt' => $this->receipt()], ['Accept' => 'application/json']));
        }
        $this->assertUnavailable($this->asOwnerOf($factory)->post('/api/v1/organization/profile/logo', ['logo' => $this->receipt('logo.png')], ['Accept' => 'application/json']));
        $this->assertNoPoisonedPaths();

        $this->storageUp();
        $expense = $this->assertApiSuccess($this->asOwnerOf($factory)->post(self::EXPENSES,
            [...$this->expensePayload(), 'receipt' => $this->receipt()], ['Accept' => 'application/json']), 201)['expense'];
        $this->assertTrue($expense['has_receipt']);
        $media = Media::query()->withoutGlobalScopes()->sole();
        Storage::disk('local')->assertExists($media->path);
        $this->assertStringStartsWith("factories/{$factory->id}/expenses/{$expense['id']}/", $media->path);
        $this->assertApiSuccess($this->asOwnerOf($factory)->post('/api/v1/organization/profile/logo', ['logo' => $this->receipt('logo.png')], ['Accept' => 'application/json']));
        $this->assertSame(2, Media::query()->withoutGlobalScopes()->count());
        $this->assertNoPoisonedPaths();
    }

    public function test_replacing_a_receipt_while_storage_is_down_keeps_the_old_one(): void
    {
        $factory = Factory::factory()->create();
        $id = $this->assertApiSuccess($this->asOwnerOf($factory)->post(self::EXPENSES,
            [...$this->expensePayload(), 'receipt' => $this->receipt('old.png')], ['Accept' => 'application/json']), 201)['expense']['id'];
        $old = Media::query()->withoutGlobalScopes()->sole();
        $audits = AuditLog::query()->count();

        $this->storageDown();
        $this->assertUnavailable($this->asOwnerOf($factory)->post(self::EXPENSES."/{$id}/receipt", ['receipt' => $this->receipt('new.png')], ['Accept' => 'application/json']));

        $this->storageUp();
        $this->assertSame([$old->id], Media::query()->withoutGlobalScopes()->pluck('id')->all(), 'the existing receipt row is untouched');
        Storage::disk('local')->assertExists($old->path);
        $this->assertSame($audits, AuditLog::query()->count(), 'no receipt_updated audit for a refused upload');
        $shown = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson(self::EXPENSES."/{$id}"))['expense'];
        $this->assertTrue($shown['has_receipt']);
        $this->assertSame('old.png', $shown['receipt']['original_name']);
    }

    public function test_the_factory_logo_is_not_recorded_while_storage_is_down(): void
    {
        $factory = Factory::factory()->create();
        $this->storageDown();

        $this->assertUnavailable($this->asOwnerOf($factory)->post('/api/v1/organization/profile/logo', ['logo' => $this->receipt('logo.png')], ['Accept' => 'application/json']));

        $this->assertSame(0, Media::query()->withoutGlobalScopes()->count());
        $this->storageUp();
        $this->assertNull($this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/profile'))['factory']['logo_url']);
    }

    public function test_the_customer_avatar_is_not_recorded_while_storage_is_down(): void
    {
        $customer = $this->customer();
        $this->storageDown();

        $this->assertUnavailable($this->signedInAs($customer)->post('/api/v1/customer/profile/avatar', ['avatar' => $this->receipt('me.png')], ['Accept' => 'application/json']));

        $this->assertSame(0, Media::query()->withoutGlobalScopes()->count());
        $this->storageUp();
        $this->assertNull($this->assertApiSuccess($this->signedInAs($customer)->getJson('/api/v1/customer/profile'))['profile']['avatar_url']);
        $this->assertNotNull($this->assertApiSuccess($this->signedInAs($customer)->post('/api/v1/customer/profile/avatar',
            ['avatar' => $this->receipt('me.png')], ['Accept' => 'application/json']))['profile']['avatar_url']);
    }

    public function test_an_unreachable_s3_endpoint_is_refused_the_same_way(): void
    {
        $factory = Factory::factory()->create();
        $this->storageDown('unreachable_s3');

        $this->assertUnavailable($this->asOwnerOf($factory)->post(self::EXPENSES, [...$this->expensePayload(), 'receipt' => $this->receipt()], ['Accept' => 'application/json']));

        $this->assertSame(0, Expense::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, Media::query()->withoutGlobalScopes()->count());
    }

    public function test_an_expense_without_a_receipt_does_not_need_storage(): void
    {
        $factory = Factory::factory()->create();
        $this->storageDown();

        $expense = $this->assertApiSuccess($this->asOwnerOf($factory)->postJson(self::EXPENSES, $this->expensePayload()), 201)['expense'];

        $this->assertFalse($expense['has_receipt']);
    }

    public function test_an_old_file_that_cannot_be_deleted_after_a_replacement_is_logged_not_failed(): void
    {
        $factory = Factory::factory()->create();
        $this->assertApiSuccess($this->asOwnerOf($factory)->post('/api/v1/organization/profile/logo', ['logo' => $this->receipt('a.png')], ['Accept' => 'application/json']));
        // The previous file lives on a store that has since become unreachable.
        Media::query()->withoutGlobalScopes()->update(['disk' => 'unreachable_s3']);
        Log::spy();

        $this->assertApiSuccess($this->asOwnerOf($factory)->post('/api/v1/organization/profile/logo', ['logo' => $this->receipt('b.png')], ['Accept' => 'application/json']));

        $this->assertSame('b.png', Media::query()->withoutGlobalScopes()->sole()->original_name, 'the replacement is committed');
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context) => $message === 'media.orphaned_file'
            && $context['disk'] === 'unreachable_s3' && str_starts_with($context['path'], "factories/{$factory->id}/logo/"))->once();
    }
}
