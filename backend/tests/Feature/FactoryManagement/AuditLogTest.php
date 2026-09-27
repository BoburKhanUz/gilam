<?php

namespace Tests\Feature\FactoryManagement;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Enums\Permission;
use App\Models\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Concerns\ActsInOrganization;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use ActsInOrganization, RefreshDatabase;

    public function test_owner_reads_only_their_factorys_log_newest_first(): void
    {
        $factory = Factory::factory()->create();
        $other = Factory::factory()->create();

        $this->assertApiSuccess($this->asOwnerOf($factory)->patchJson('/api/v1/organization/profile', ['display_name' => 'First']));
        $this->assertApiSuccess($this->asOwnerOf($factory)->patchJson('/api/v1/organization/settings', ['accepts_orders' => false]));
        $this->assertApiSuccess($this->asOwnerOf($other)->patchJson('/api/v1/organization/profile', ['display_name' => 'Other']));

        $response = $this->asOwnerOf($factory)->getJson('/api/v1/organization/audit-logs');
        $items = $this->assertApiSuccess($response)['items'];

        $this->assertSame([AuditAction::FACTORY_SETTINGS_UPDATED->value, AuditAction::FACTORY_PROFILE_UPDATED->value], array_column($items, 'action'));
        $this->assertSame($factory->owner_id, $items[0]['actor']['id']);
        $this->assertSame('factory', $items[0]['subject_type']);
        $this->assertSame($factory->id, $items[0]['subject_id']);
        $this->assertSame([true, false], $items[0]['metadata']['changes']['accepts_orders']);
        $this->assertNotNull($items[0]['request_id']);
        $response->assertJsonPath('meta.pagination.total', 2);

        $filtered = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/audit-logs?action=factory.profile_updated'))['items'];
        $this->assertCount(1, $filtered);
        $this->assertApiError($this->asOwnerOf($factory)->getJson('/api/v1/organization/audit-logs?action=nope'), 422);
    }

    public function test_requires_audit_log_view(): void
    {
        $factory = Factory::factory()->create();

        $this->assertApiError($this->asEmployeeOf($factory, [Permission::REPORTS_VIEW])->getJson('/api/v1/organization/audit-logs'), 403);
        $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::AUDIT_LOG_VIEW])->getJson('/api/v1/organization/audit-logs'));
    }

    public function test_secrets_are_never_stored(): void
    {
        $factory = Factory::factory()->create();

        $log = $this->app->make(AuditLogger::class)->record($factory->owner, AuditAction::OWNER_UPDATED, $factory->owner, [
            'changes' => ['password' => ['a', 'b'], 'name' => ['x', 'y']],
            'token' => 'abc', 'api_secret' => 's', 'Remember_Token' => 't',
            'nested' => ['new_password' => 'p', 'kept' => 1],
        ], $factory->id);

        $this->assertEquals(['changes' => ['name' => ['x', 'y']], 'nested' => ['kept' => 1]], $log->fresh()->metadata);
    }

    public function test_entries_are_append_only(): void
    {
        $factory = Factory::factory()->create();
        $log = $this->app->make(AuditLogger::class)->record($factory->owner, AuditAction::FACTORY_PROFILE_UPDATED, $factory, factoryId: $factory->id);

        try {
            $log->forceFill(['action' => 'x'])->save();
            $this->fail('Audit entry updated.');
        } catch (LogicException) {
        }

        try {
            $log->delete();
            $this->fail('Audit entry deleted.');
        } catch (LogicException) {
        }

        $this->assertSame(AuditAction::FACTORY_PROFILE_UPDATED->value, $log->fresh()->action);
    }
}
