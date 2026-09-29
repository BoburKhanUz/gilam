<?php

namespace Tests\Feature\Notifications;

use App\Domain\Notifications\NotificationPublisher;
use App\Domain\Notifications\NotificationType;
use App\Domain\Staff\StaffAccounts;
use App\Models\DeviceToken;
use App\Models\Factory;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\TestCase;

/** GET notifications, read state, devices (PHASE_13 §12, D8, D9, D17, §19). */
class NotificationApiTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, RefreshDatabase;

    private const TOKEN = 'dGVzdC1mY20tdG9rZW4:APA91bH_example-token.value';

    private function give(User $user, int $count = 1, string $prefix = 'n'): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $this->app->make(NotificationPublisher::class)->publish(NotificationType::ORDER_READY,
                ['order_id' => $i, 'order_number' => "GW-2026-00000{$i}"], null, "{$prefix}:{$user->id}:{$i}", [$user]);
            Carbon::setTestNow(now()->addSecond());
        }
        Carbon::setTestNow();
    }

    public function test_the_list_holds_only_my_notifications_newest_first_with_the_unread_count(): void
    {
        $me = $this->customer();
        $other = $this->customer();
        $this->give($me, 3);
        $this->give($other, 2);

        $response = $this->signedInAs($me)->getJson('/api/v1/notifications?per_page=2');
        $data = $this->assertApiSuccess($response);
        $this->assertSame(3, $data['unread_count']);
        $this->assertSame(3, $response->json('meta.pagination.total'));
        $this->assertSame(['GW-2026-000003', 'GW-2026-000002'], array_column(array_column($data['items'], 'data'), 'order_number'));
        $this->assertSame(['id', 'type', 'data', 'read_at', 'created_at'], array_keys($data['items'][0]), 'no recipient, factory or source internals');

        $this->assertSame(3, $this->assertApiSuccess($this->signedInAs($me)->getJson('/api/v1/notifications/unread-count'))['unread_count']);
    }

    public function test_events_in_the_same_second_are_listed_newest_first(): void
    {
        $me = $this->customer();
        Carbon::setTestNow('2026-10-01 09:00:00');
        $publisher = $this->app->make(NotificationPublisher::class);
        foreach (['washing', 'drying', 'ready'] as $i => $status) {
            $publisher->publish(NotificationType::ORDER_WASHING, ['order_id' => 1, 'status' => $status], null, "same-second:{$i}", [$me]);
        }
        Carbon::setTestNow();

        $items = $this->assertApiSuccess($this->signedInAs($me)->getJson('/api/v1/notifications'))['items'];
        $this->assertSame(['ready', 'drying', 'washing'], array_column(array_column($items, 'data'), 'status'));
    }

    public function test_marking_read_is_mine_only_idempotent_and_counted(): void
    {
        $me = $this->customer();
        $other = $this->customer();
        $this->give($me, 2);
        $this->give($other, 1);
        $mine = UserNotification::query()->for($me)->orderBy('created_at')->first();
        $theirs = UserNotification::query()->for($other)->first();

        $data = $this->assertApiSuccess($this->signedInAs($me)->postJson("/api/v1/notifications/{$mine->id}/read"));
        $this->assertNotNull($data['notification']['read_at']);
        $this->assertSame(1, $data['unread_count']);
        $firstRead = $mine->fresh()->read_at;
        Carbon::setTestNow(now()->addMinute());
        $this->assertApiSuccess($this->signedInAs($me)->postJson("/api/v1/notifications/{$mine->id}/read"));
        $this->assertEquals($firstRead, $mine->fresh()->read_at, 'reading again keeps the first read time');
        Carbon::setTestNow();

        $this->assertApiError($this->signedInAs($me)->postJson("/api/v1/notifications/{$theirs->id}/read"), 404);
        $this->assertNull($theirs->fresh()->read_at);
        $this->assertApiError($this->signedInAs($me)->postJson('/api/v1/notifications/00000000-0000-0000-0000-000000000000/read'), 404);

        $unreadOnly = $this->assertApiSuccess($this->signedInAs($me)->getJson('/api/v1/notifications?unread=1'));
        $this->assertCount(1, $unreadOnly['items']);

        $all = $this->assertApiSuccess($this->signedInAs($me)->postJson('/api/v1/notifications/read-all'));
        $this->assertSame(['marked' => 1, 'unread_count' => 0], $all);
        $this->assertNull($theirs->fresh()->read_at, 'read-all never touches anyone else');
    }

    public function test_only_customers_owners_and_employees_have_notifications(): void
    {
        $factory = Factory::factory()->create();
        $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/notifications'));
        $this->assertApiSuccess($this->asEmployeeOf($factory)->getJson('/api/v1/notifications'));
        $this->assertApiError($this->asSuperAdmin()->getJson('/api/v1/notifications'), 403);
        $this->assertApiError($this->asSuperAdmin()->postJson('/api/v1/devices', ['token' => self::TOKEN, 'platform' => 'android', 'locale' => 'uz']), 403);
        $this->anonymous();
        foreach (['getJson' => '/api/v1/notifications', 'postJson' => '/api/v1/notifications/read-all'] as $method => $url) {
            $this->assertApiError($this->{$method}($url), 401);
        }
        $this->assertApiError($this->postJson('/api/v1/devices', ['token' => self::TOKEN, 'platform' => 'android', 'locale' => 'uz']), 401);
    }

    public function test_a_device_is_registered_for_the_caller_and_session_and_never_echoed(): void
    {
        $customer = $this->customer();
        $response = $this->signedInAs($customer)->postJson('/api/v1/devices', ['token' => self::TOKEN, 'platform' => 'android', 'locale' => 'ru']);
        $device = $this->assertApiSuccess($response, 201)['device'];

        $this->assertStringNotContainsString(self::TOKEN, $response->getContent());
        $this->assertSame(['id', 'platform', 'locale', 'last_used_at'], array_keys($device));
        $row = DeviceToken::query()->findOrFail($device['id']);
        $this->assertSame([$customer->id, 'ru'], [$row->user_id, $row->locale]);
        $this->assertNotNull($row->personal_access_token_id);
        $this->assertTrue(PersonalAccessToken::query()->whereKey($row->personal_access_token_id)->where('tokenable_id', $customer->id)->exists());

        $this->assertApiSuccess($this->signedInAs($customer)->postJson('/api/v1/devices', ['token' => self::TOKEN, 'platform' => 'android', 'locale' => 'uz']), 200);
        $this->assertSame(1, DeviceToken::query()->count(), 'the same token is updated, not duplicated');
    }

    public function test_registration_is_validated_and_a_recipient_cannot_be_chosen(): void
    {
        $customer = $this->customer();
        $other = $this->customer();
        foreach ([
            ['platform' => 'android', 'locale' => 'uz'],
            ['token' => 'short', 'platform' => 'android', 'locale' => 'uz'],
            ['token' => 'bad token with spaces and <script>', 'platform' => 'android', 'locale' => 'uz'],
            ['token' => self::TOKEN, 'platform' => 'windows', 'locale' => 'uz'],
            ['token' => self::TOKEN, 'platform' => 'android', 'locale' => 'en'],
            ['token' => self::TOKEN, 'platform' => 'android', 'locale' => 'uz', 'user_id' => $other->id],
        ] as $body) {
            $this->assertApiError($this->signedInAs($customer)->postJson('/api/v1/devices', $body), 422);
        }
        $this->assertSame(0, DeviceToken::query()->count());
    }

    public function test_a_token_moves_to_the_new_account_and_a_session_keeps_one_device(): void
    {
        $first = $this->customer();
        $second = $this->customer();
        $this->assertApiSuccess($this->signedInAs($first)->postJson('/api/v1/devices', ['token' => self::TOKEN, 'platform' => 'android', 'locale' => 'uz']), 201);
        $this->assertApiSuccess($this->signedInAs($second)->postJson('/api/v1/devices', ['token' => self::TOKEN, 'platform' => 'android', 'locale' => 'uz']));
        $this->assertSame([$second->id], DeviceToken::query()->pluck('user_id')->all(), 'a shared phone is never shared between accounts');

        // Token rotation inside one session replaces the previous token.
        $session = $this->tokenFor($first);
        $this->forgetAuthenticatedUser();
        $this->withToken($session)->postJson('/api/v1/devices', ['token' => self::TOKEN.'-one', 'platform' => 'android', 'locale' => 'uz']);
        $this->forgetAuthenticatedUser();
        $this->withToken($session)->postJson('/api/v1/devices', ['token' => self::TOKEN.'-two', 'platform' => 'android', 'locale' => 'uz']);
        $this->assertSame([self::TOKEN.'-two'], DeviceToken::query()->where('user_id', $first->id)->pluck('token')->all());
    }

    public function test_ending_the_session_removes_its_device(): void
    {
        $customer = $this->customer(['password' => bcrypt('Str0ngPass!')]);
        $session = $this->tokenFor($customer);
        $this->withToken($session)->postJson('/api/v1/devices', ['token' => self::TOKEN, 'platform' => 'android', 'locale' => 'uz']);
        $this->forgetAuthenticatedUser();
        $this->assertApiSuccess($this->withToken($session)->postJson('/api/v1/auth/logout'));
        $this->assertSame(0, DeviceToken::query()->count(), 'logout removes the device');

        // A password change signs every other session out — and removes their devices.
        $other = $this->tokenFor($customer);
        $this->forgetAuthenticatedUser();
        $this->withToken($other)->postJson('/api/v1/devices', ['token' => self::TOKEN, 'platform' => 'android', 'locale' => 'uz']);
        $this->assertApiSuccess($this->signedInAs($customer)->postJson('/api/v1/auth/change-password',
            ['current_password' => 'Str0ngPass!', 'password' => 'N3wPassword!', 'password_confirmation' => 'N3wPassword!']));
        $this->assertSame(0, DeviceToken::query()->count(), 'password change removes the other sessions\' devices');

        // Suspension revokes every session.
        $factory = Factory::factory()->create();
        $owner = $factory->owner;
        $this->assertApiSuccess($this->signedInAs($owner)->postJson('/api/v1/devices', ['token' => self::TOKEN, 'platform' => 'android', 'locale' => 'uz']), 201);
        $this->app->make(StaffAccounts::class)->suspend($owner);
        $this->assertSame(0, DeviceToken::query()->count(), 'a suspended owner keeps no device');
    }

    public function test_removing_a_device_only_ever_removes_my_own(): void
    {
        $me = $this->customer();
        $other = $this->customer();
        $this->signedInAs($other)->postJson('/api/v1/devices', ['token' => self::TOKEN, 'platform' => 'android', 'locale' => 'uz']);

        $this->assertApiSuccess($this->signedInAs($me)->deleteJson('/api/v1/devices', ['token' => self::TOKEN]));
        $this->assertSame(1, DeviceToken::query()->count(), 'someone else\'s token is a silent no-op');

        $this->assertApiSuccess($this->signedInAs($other)->deleteJson('/api/v1/devices', ['token' => self::TOKEN]));
        $this->assertSame(0, DeviceToken::query()->count());
        $this->assertApiError($this->signedInAs($other)->deleteJson('/api/v1/devices', []), 422);
    }

    public function test_device_registration_is_rate_limited(): void
    {
        $customer = $this->customer();
        $session = $this->tokenFor($customer);
        for ($i = 0; $i < 20; $i++) {
            $this->forgetAuthenticatedUser();
            $this->withToken($session)->postJson('/api/v1/devices', ['token' => self::TOKEN, 'platform' => 'android', 'locale' => 'uz'])->assertSuccessful();
        }
        $this->forgetAuthenticatedUser();
        $this->assertApiError($this->withToken($session)->postJson('/api/v1/devices', ['token' => self::TOKEN, 'platform' => 'android', 'locale' => 'uz']), 429);
    }
}
