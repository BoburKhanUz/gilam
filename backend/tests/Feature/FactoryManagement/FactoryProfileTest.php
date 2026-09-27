<?php

namespace Tests\Feature\FactoryManagement;

use App\Domain\Audit\AuditAction;
use App\Domain\DomainRuleViolation;
use App\Domain\Factories\ReplaceWorkingHours;
use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\Factory;
use App\Models\FactoryWorkingHour;
use App\Models\Media;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsInOrganization;
use Tests\TestCase;

class FactoryProfileTest extends TestCase
{
    use ActsInOrganization, RefreshDatabase;

    /** @return list<array<string, mixed>> */
    private function week(array $overrides = []): array
    {
        $days = [];
        foreach (range(1, 7) as $day) {
            $days[] = $overrides[$day] ?? ['day_of_week' => $day, 'is_closed' => false, 'opens_at' => '09:00', 'closes_at' => '19:00'];
        }

        return $days;
    }

    public function test_owner_views_own_profile(): void
    {
        $factory = Factory::factory()->create(['display_name' => 'Mine']);
        Factory::factory()->create(['display_name' => 'Not mine']);

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/profile'));

        $this->assertSame($factory->id, $data['factory']['id']);
        $this->assertSame('Mine', $data['factory']['display_name']);
        $this->assertArrayHasKey('settings', $data['factory']);
        $this->assertSame([], $data['factory']['working_hours']);
    }

    public function test_owner_updates_profile_with_audit(): void
    {
        $factory = Factory::factory()->create();

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->patchJson('/api/v1/organization/profile', [
            'display_name' => 'New name',
            'secondary_phone' => '+998 (90) 000-11-22',
            'city' => 'Tashkent',
            'latitude' => 41.3,
            'longitude' => 69.25,
        ]));

        $this->assertSame('New name', $data['factory']['display_name']);
        $this->assertSame('+998900001122', $data['factory']['secondary_phone']);
        $this->assertSame(41.3, $data['factory']['latitude']);

        $log = AuditLog::where('action', AuditAction::FACTORY_PROFILE_UPDATED->value)->sole();
        $this->assertSame($factory->id, $log->factory_id);
        $this->assertSame($factory->owner_id, $log->actor_id);
        $this->assertSame([$factory->display_name, 'New name'], $log->metadata['changes']['display_name']);
    }

    public function test_an_unchanged_update_writes_no_audit_entry(): void
    {
        $factory = Factory::factory()->create();

        $this->assertApiSuccess($this->asOwnerOf($factory)->patchJson('/api/v1/organization/profile', ['display_name' => $factory->display_name]));

        $this->assertSame(0, AuditLog::count());
    }

    public function test_profile_update_rejects_server_controlled_fields(): void
    {
        $factory = Factory::factory()->create();
        $other = Factory::factory()->create();

        $this->assertApiError($this->asOwnerOf($factory)->patchJson('/api/v1/organization/profile', [
            'factory_id' => $other->id, 'owner_id' => $other->owner_id, 'status' => 'suspended',
        ]), 422)->assertJsonValidationErrors(['factory_id', 'owner_id', 'status'], 'errors');

        $this->assertSame($factory->owner_id, $factory->fresh()->owner_id);
        $this->assertSame('active', $factory->fresh()->status->value);
    }

    public function test_settings_view_and_update(): void
    {
        $factory = Factory::factory()->create();

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/settings'));
        $this->assertTrue($data['settings']['accepts_orders']);

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->patchJson('/api/v1/organization/settings', [
            'accepts_orders' => false, 'accepts_delivery' => false, 'minimum_order_amount' => 75000,
        ]));
        $this->assertSame(['accepts_orders' => false, 'accepts_pickup' => true, 'accepts_delivery' => false, 'minimum_order_amount' => 75000], $data['settings']);

        $this->assertApiError($this->asOwnerOf($factory)->patchJson('/api/v1/organization/settings', ['minimum_order_amount' => -1]), 422);
        $this->assertApiError($this->asOwnerOf($factory)->patchJson('/api/v1/organization/settings', ['minimum_order_amount' => 99.99]), 422);
        $this->assertSame(1, AuditLog::where('action', AuditAction::FACTORY_SETTINGS_UPDATED->value)->count());
    }

    public function test_working_hours_replace_the_whole_week(): void
    {
        $factory = Factory::factory()->create();

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->putJson('/api/v1/organization/settings/working-hours', [
            'days' => $this->week([7 => ['day_of_week' => 7, 'is_closed' => true]]),
        ]));

        $this->assertCount(7, $data['working_hours']);
        $this->assertSame(['day_of_week' => 1, 'opens_at' => '09:00', 'closes_at' => '19:00', 'is_closed' => false], $data['working_hours'][0]);
        $this->assertSame(['day_of_week' => 7, 'opens_at' => null, 'closes_at' => null, 'is_closed' => true], $data['working_hours'][6]);

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/settings/working-hours'));
        $this->assertCount(7, $data['working_hours']);

        // Replacing again keeps exactly seven rows.
        $this->assertApiSuccess($this->asOwnerOf($factory)->putJson('/api/v1/organization/settings/working-hours', ['days' => $this->week()]));
        $this->assertSame(7, $factory->workingHours()->count());
    }

    public function test_working_hours_reject_opening_at_or_after_closing(): void
    {
        $factory = Factory::factory()->create();

        foreach ([['19:00', '09:00'], ['10:00', '10:00'], ['22:00', '02:00']] as [$opens, $closes]) {
            $response = $this->asOwnerOf($factory)->putJson('/api/v1/organization/settings/working-hours', [
                'days' => $this->week([3 => ['day_of_week' => 3, 'is_closed' => false, 'opens_at' => $opens, 'closes_at' => $closes]]),
            ]);

            $this->assertApiError($response, 422)->assertJsonValidationErrors(['days.2.closes_at'], 'errors');
        }

        $this->assertSame(0, $factory->workingHours()->count());
    }

    public function test_working_hours_need_each_day_exactly_once_and_valid_times(): void
    {
        $factory = Factory::factory()->create();
        $week = $this->week();

        $duplicate = $week;
        $duplicate[6]['day_of_week'] = 1;
        $this->assertApiError($this->asOwnerOf($factory)->putJson('/api/v1/organization/settings/working-hours', ['days' => $duplicate]), 422);

        $this->assertApiError($this->asOwnerOf($factory)->putJson('/api/v1/organization/settings/working-hours', ['days' => array_slice($week, 0, 6)]), 422);

        $badTime = $week;
        $badTime[0]['opens_at'] = '25:00';
        $this->assertApiError($this->asOwnerOf($factory)->putJson('/api/v1/organization/settings/working-hours', ['days' => $badTime]), 422);

        $missing = $week;
        unset($missing[0]['closes_at']);
        $this->assertApiError($this->asOwnerOf($factory)->putJson('/api/v1/organization/settings/working-hours', ['days' => $missing]), 422);

        $extraKey = $week;
        $extraKey[0]['factory_id'] = 99;
        $this->assertApiError($this->asOwnerOf($factory)->putJson('/api/v1/organization/settings/working-hours', ['days' => $extraKey]), 422);
    }

    public function test_logo_upload_replaces_the_previous_logo(): void
    {
        Storage::fake(config('filesystems.default'));
        $factory = Factory::factory()->create();

        $first = $this->assertApiSuccess($this->asOwnerOf($factory)->post('/api/v1/organization/profile/logo', [
            'logo' => UploadedFile::fake()->image('logo.png', 256, 256),
        ], ['Accept' => 'application/json']));
        $this->assertNotNull($first['logo_url']);
        $firstPath = Media::sole()->path;
        $this->assertStringStartsWith("factories/{$factory->id}/logo/", $firstPath);
        Storage::disk(config('filesystems.default'))->assertExists($firstPath);

        $this->assertApiSuccess($this->asOwnerOf($factory)->post('/api/v1/organization/profile/logo', [
            'logo' => UploadedFile::fake()->image('logo2.webp', 128, 128),
        ], ['Accept' => 'application/json']));

        $this->assertSame(1, Media::count());
        Storage::disk(config('filesystems.default'))->assertMissing($firstPath);
        $this->assertSame(2, AuditLog::where('action', AuditAction::FACTORY_LOGO_UPDATED->value)->count());
    }

    public function test_logo_must_be_a_small_image(): void
    {
        Storage::fake(config('filesystems.default'));
        $factory = Factory::factory()->create();

        foreach ([
            UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->image('big.png', 256, 256)->size(4096),
            UploadedFile::fake()->image('tiny.png', 10, 10),
        ] as $file) {
            $this->assertApiError($this->asOwnerOf($factory)->post('/api/v1/organization/profile/logo', ['logo' => $file], ['Accept' => 'application/json']), 422);
        }

        $this->assertSame(0, Media::count());
    }

    public function test_employee_access_follows_granted_permissions(): void
    {
        $factory = Factory::factory()->create();

        $this->assertApiError($this->asEmployeeOf($factory)->getJson('/api/v1/organization/profile'), 403);
        $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::FACTORY_VIEW])->getJson('/api/v1/organization/profile'));
        $this->assertApiError($this->asEmployeeOf($factory, [Permission::FACTORY_VIEW])->patchJson('/api/v1/organization/profile', ['display_name' => 'Hacked']), 403);
        $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::FACTORY_MANAGE])->patchJson('/api/v1/organization/profile', ['display_name' => 'Allowed']));

        $this->assertApiError($this->asEmployeeOf($factory, [Permission::SETTINGS_VIEW])->patchJson('/api/v1/organization/settings', ['accepts_orders' => false]), 403);
        $this->assertApiError($this->asEmployeeOf($factory, [Permission::SETTINGS_VIEW])->putJson('/api/v1/organization/settings/working-hours', ['days' => $this->week()]), 403);
        $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::SETTINGS_MANAGE])->putJson('/api/v1/organization/settings/working-hours', ['days' => $this->week()]));

        $this->assertSame('Allowed', $factory->fresh()->display_name);
        $this->assertTrue($factory->fresh()->accepts_orders);
    }

    public function test_the_action_itself_refuses_an_invalid_week(): void
    {
        $factory = Factory::factory()->create();
        $action = $this->app->make(ReplaceWorkingHours::class);
        $week = array_map(fn (array $d) => [...$d, 'opens_at' => '09:00', 'closes_at' => '18:00'], $this->week());

        foreach ([
            array_slice($week, 0, 6),
            [...array_slice($week, 0, 6), ['day_of_week' => 1, 'is_closed' => true]],
            array_replace($week, [2 => ['day_of_week' => 3, 'is_closed' => false, 'opens_at' => '18:00', 'closes_at' => '09:00']]),
            array_replace($week, [2 => ['day_of_week' => 3, 'is_closed' => false, 'opens_at' => '09:00', 'closes_at' => '09:00']]),
        ] as $days) {
            try {
                $action->handle($factory->owner, $factory, $days);
                $this->fail('Invalid week accepted.');
            } catch (DomainRuleViolation) {
            }
        }

        $this->assertSame(0, FactoryWorkingHour::withoutGlobalScopes()->count());
    }

    public function test_the_database_rejects_overnight_hours(): void
    {
        $factory = Factory::factory()->create();

        $this->expectException(QueryException::class);
        (new FactoryWorkingHour)->forceFill([
            'factory_id' => $factory->id, 'day_of_week' => 1, 'opens_at' => '22:00', 'closes_at' => '02:00', 'is_closed' => false,
        ])->save();
    }
}
