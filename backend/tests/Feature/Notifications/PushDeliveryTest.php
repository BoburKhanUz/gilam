<?php

namespace Tests\Feature\Notifications;

use App\Domain\Notifications\Audience;
use App\Domain\Notifications\NotificationPublisher;
use App\Domain\Notifications\NotificationRenderer;
use App\Domain\Notifications\NotificationType;
use App\Domain\Notifications\Push\AccessTokenProvider;
use App\Domain\Notifications\Push\FcmPushSender;
use App\Domain\Notifications\Push\LogPushSender;
use App\Domain\Notifications\Push\NullPushSender;
use App\Domain\Notifications\Push\PushFailed;
use App\Domain\Notifications\Push\PushSender;
use App\Domain\Notifications\Push\PushTemporarilyFailed;
use App\Domain\Notifications\Push\ServiceAccountTokenProvider;
use App\Jobs\Notifications\SendPushNotification;
use App\Models\DeviceToken;
use App\Models\Factory;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\TestCase;

/** FCM HTTP v1 driver, retries, dead tokens, content rules (PHASE_13 D1, D2, D7, D19, §19). */
class PushDeliveryTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, RefreshDatabase;

    private const FCM = 'https://fcm.googleapis.com/v1/projects/carpet-test/messages:send';

    protected function setUp(): void
    {
        parent::setUp();
        config(['push.driver' => 'fcm']);
        $this->app->instance(AccessTokenProvider::class, new class implements AccessTokenProvider
        {
            public function accessToken(): string
            {
                return 'test-access-token';
            }

            public function projectId(): string
            {
                return 'carpet-test';
            }
        });
    }

    private function device(User $user, string $token = 'device-token-aaaaaaaaaaaaaaaa', string $locale = 'uz'): DeviceToken
    {
        return DeviceToken::query()->forceCreate(['user_id' => $user->id, 'token' => $token, 'platform' => 'android', 'locale' => $locale, 'last_used_at' => now()]);
    }

    private function publish(NotificationType $type, array $data, User $user, string $key = 'src:1'): void
    {
        $this->app->make(NotificationPublisher::class)->publish($type, $data, null, $key, [$user]);
    }

    public function test_the_customer_push_is_in_their_profile_language_with_their_own_order(): void
    {
        Http::fake([self::FCM => Http::response(['name' => 'projects/carpet-test/messages/1'])]);
        $customer = $this->customer();
        $customer->customerProfile()->updateOrCreate([], ['preferred_locale' => 'ru']);
        $this->device($customer, locale: 'uz');

        $this->publish(NotificationType::ORDER_FINAL_PRICED, ['order_id' => 42, 'order_number' => 'GW-2026-000042', 'factory_name' => 'Toza Gilam', 'final_total' => 130040], $customer);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            $m = $request['message'];

            return $request->url() === self::FCM
                && $request->hasHeader('Authorization', 'Bearer test-access-token')
                && $m['token'] === 'device-token-aaaaaaaaaaaaaaaa'
                && $m['notification']['title'] === 'Toza Gilam'
                && $m['notification']['body'] === "GW-2026-000042: замер завершён, итоговая цена 130\u{00A0}040\u{00A0}сум. Пожалуйста, подтвердите."
                && $m['data']['order_id'] === '42' && $m['data']['type'] === 'order.final_priced'
                && array_keys($m['data']) === ['notification_id', 'type', 'order_id']
                && $m['android']['priority'] === 'high';
        });
    }

    public function test_the_staff_push_uses_the_device_language_and_names_no_customer(): void
    {
        Http::fake([self::FCM => Http::response([])]);
        $factory = Factory::factory()->create();
        $this->device($factory->owner, locale: 'ru');

        $this->publish(NotificationType::ORDER_NEW, ['order_id' => 7, 'order_number' => 'GW-2026-000007'], $factory->owner);

        Http::assertSent(fn (Request $r) => $r['message']['notification'] === ['title' => 'Новый заказ', 'body' => 'Новый заказ из приложения клиента: GW-2026-000007.']);
        foreach (NotificationType::cases() as $type) {
            foreach (['uz', 'ru'] as $locale) {
                $text = __("notifications.{$type->value}", [], $locale);
                $this->assertIsArray($text, "{$type->value} has {$locale} texts");
                $this->assertNotSame('', $text['title']);
                if ($type->audience() !== Audience::CUSTOMER) {
                    $this->assertStringNotContainsString(':factory', $text['title'].$text['body'], 'staff texts carry no customer-facing details');
                }
            }
        }
    }

    public function test_a_dead_or_invalid_token_is_removed_and_a_healthy_one_kept(): void
    {
        $user = $this->customer();
        $dead = $this->device($user, 'dead-token-aaaaaaaaaaaaaaaaaa');
        $gone = $this->device($user, 'gone-token-aaaaaaaaaaaaaaaaaa');
        $invalid = $this->device($user, 'invalid-token-aaaaaaaaaaaaaaa');
        $healthy = $this->device($user, 'healthy-token-aaaaaaaaaaaaaaa');
        Http::fake(fn (Request $r) => match ($r['message']['token']) {
            'dead-token-aaaaaaaaaaaaaaaaaa' => Http::response(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'details' => [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => 'UNREGISTERED']]]], 404),
            'gone-token-aaaaaaaaaaaaaaaaaa' => Http::response(['error' => ['code' => 404, 'status' => 'NOT_FOUND']], 404),
            'invalid-token-aaaaaaaaaaaaaaa' => Http::response(['error' => ['code' => 400, 'status' => 'INVALID_ARGUMENT', 'details' => [['@type' => 'type.googleapis.com/google.rpc.BadRequest', 'fieldViolations' => [['field' => 'message.token']]]]]], 400),
            default => Http::response([]),
        });

        $this->publish(NotificationType::ORDER_READY, ['order_id' => 1, 'order_number' => 'GW-1', 'factory_name' => 'F'], $user);

        $this->assertNull($dead->fresh());
        $this->assertNull($gone->fresh(), 'a 404 without an error code is a dead token too');
        $this->assertNull($invalid->fresh());
        $this->assertNotNull($healthy->fresh());
        $this->assertSame(1, UserNotification::query()->count(), 'the notification itself is kept (history)');
    }

    public function test_transient_failures_are_retried_with_backoff_and_permanent_ones_fail_the_job(): void
    {
        Queue::fake();
        $user = $this->customer();
        $device = $this->device($user);
        $this->publish(NotificationType::ORDER_READY, ['order_id' => 1, 'order_number' => 'GW-1', 'factory_name' => 'F'], $user);
        $id = UserNotification::query()->value('id');
        $job = new SendPushNotification($id, $device->id);
        $this->assertSame(5, $job->tries);
        $this->assertSame([30, 120, 600, 1800], $job->backoff);

        Http::fakeSequence(self::FCM)->push([], 429)->push([], 500)->push([], 503)->pushFailedConnection('timeout');
        foreach ([429, 500, 503] as $status) {
            try {
                $job->handle($this->app->make(PushSender::class), $this->app->make(NotificationRenderer::class));
                $this->fail("{$status} must be retried");
            } catch (PushTemporarilyFailed) {
                $this->assertNotNull($device->fresh(), 'a transient failure keeps the token');
            }
        }

        $this->expectException(PushTemporarilyFailed::class);
        (new SendPushNotification($id, $device->id))->handle($this->app->make(PushSender::class), $this->app->make(NotificationRenderer::class));
    }

    public function test_a_permanent_refusal_fails_the_job_without_retrying(): void
    {
        Queue::fake();
        Http::fake([self::FCM => Http::response(['error' => ['code' => 401]], 401)]);
        $user = $this->customer();
        $device = $this->device($user);
        $this->publish(NotificationType::ORDER_READY, ['order_id' => 1], $user);

        $job = (new SendPushNotification(UserNotification::query()->value('id'), $device->id))->withFakeQueueInteractions();
        $job->handle($this->app->make(PushSender::class), $this->app->make(NotificationRenderer::class));
        $job->assertFailed();
        $this->assertNotNull($device->fresh());
    }

    public function test_a_token_that_now_belongs_to_someone_else_receives_nothing(): void
    {
        Queue::fake();
        Http::fake();
        $first = $this->customer();
        $second = $this->customer();
        $device = $this->device($first);
        $this->publish(NotificationType::ORDER_READY, ['order_id' => 1], $first);
        $device->forceFill(['user_id' => $second->id])->save();

        (new SendPushNotification(UserNotification::query()->value('id'), $device->id))->handle($this->app->make(PushSender::class), $this->app->make(NotificationRenderer::class));
        (new SendPushNotification(UserNotification::query()->value('id'), 999999))->handle($this->app->make(PushSender::class), $this->app->make(NotificationRenderer::class));
        Http::assertNothingSent();
    }

    public function test_one_push_job_per_device_is_queued_once_and_after_commit(): void
    {
        Queue::fake();
        $user = $this->customer();
        $this->device($user, 'first-token-aaaaaaaaaaaaaaaaaa');
        $this->device($user, 'second-token-aaaaaaaaaaaaaaaaa');
        $this->device($this->customer(), 'someone-elses-aaaaaaaaaaaaaaa');

        $this->publish(NotificationType::ORDER_READY, ['order_id' => 1], $user, 'src:once');
        $this->publish(NotificationType::ORDER_READY, ['order_id' => 1], $user, 'src:once');

        Queue::assertPushed(SendPushNotification::class, 2);
        Queue::assertPushed(SendPushNotification::class, fn (SendPushNotification $job) => $job->afterCommit === true);
    }

    public function test_the_log_driver_records_identifiers_only(): void
    {
        config(['push.driver' => 'log']);
        Log::spy();
        $user = $this->customer();
        $device = $this->device($user, 'secret-token-value-aaaaaaaaaaaa');
        $this->publish(NotificationType::ORDER_READY, ['order_id' => 1, 'order_number' => 'GW-1', 'factory_name' => 'Hidden Name'], $user);

        Log::shouldHaveReceived('info')->withArgs(function (string $message, array $context) use ($device) {
            $flat = json_encode($context);

            return $message === 'push.sent' && $context['device'] === LogPushSender::fingerprint($device->token)
                && ! str_contains($flat, 'secret-token') && ! str_contains($flat, 'Hidden Name') && ! str_contains($flat, 'GW-1');
        })->once();
    }

    public function test_driver_selection_and_credentials_fail_loudly(): void
    {
        config(['push.driver' => 'null']);
        $this->assertInstanceOf(NullPushSender::class, $this->app->make(PushSender::class));
        config(['push.driver' => 'fcm']);
        $this->assertInstanceOf(FcmPushSender::class, $this->app->make(PushSender::class));
        config(['push.driver' => 'carrier-pigeon']);
        try {
            $this->app->make(PushSender::class);
            $this->fail('unknown driver');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('carrier-pigeon', $e->getMessage());
        }

        $cache = $this->app->make(Repository::class);
        foreach ([null, '', '/nonexistent/key.json'] as $path) {
            try {
                (new ServiceAccountTokenProvider($path, null, $cache))->projectId();
                $this->fail('missing credentials');
            } catch (PushFailed) {
                $this->addToAssertionCount(1);
            }
        }
        $file = tempnam(sys_get_temp_dir(), 'sa');
        file_put_contents($file, '{"project_id": "from-file"}');
        $this->assertSame('from-file', (new ServiceAccountTokenProvider($file, null, $cache))->projectId());
        $this->assertSame('override', (new ServiceAccountTokenProvider($file, 'override', $cache))->projectId());
        file_put_contents($file, 'not json');
        $this->expectException(PushFailed::class);
        (new ServiceAccountTokenProvider($file, null, $cache))->projectId();
    }
}
