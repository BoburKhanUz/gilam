<?php

namespace Tests\Feature\Notifications;

use App\Domain\Media\SingleFileCollection;
use App\Domain\Notifications\NotificationRenderer;
use App\Domain\Payments\Gateway\ManualPaymentGateway;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Gateway\PaymentIntent;
use App\Domain\Payments\Gateway\PaymentPurpose;
use App\Domain\Payments\Gateway\UnsupportedPaymentOperation;
use App\Models\DeviceToken;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

/** Retention (D9), rendering (D7), signed URLs (D15), payment contract (D10). */
class IntegrationsTest extends TestCase
{
    use RefreshDatabase;

    private function notification(User $user, string $type, array $data, string $created = 'now'): UserNotification
    {
        $n = new UserNotification;
        $n->forceFill(['id' => (string) Str::uuid(), 'type' => $type, 'notifiable_type' => 'user', 'notifiable_id' => $user->id,
            'source_key' => Str::random(12), 'data' => $data, 'created_at' => now()->modify($created), 'updated_at' => now()])->save();

        return $n;
    }

    public function test_retention_deletes_year_old_notifications_and_idle_devices_only(): void
    {
        $user = User::factory()->customer()->create();
        $old = $this->notification($user, 'order.ready', [], '-12 months -1 minute');
        $kept = $this->notification($user, 'order.ready', [], '-12 months +1 minute');
        $unreadRecent = $this->notification($user, 'order.ready', []);
        $idle = DeviceToken::query()->forceCreate(['user_id' => $user->id, 'token' => 'idle-token-aaaaaaaaaaaaaaaaaaa', 'platform' => 'android', 'locale' => 'uz', 'last_used_at' => now()->subDays(60)->subMinute()]);
        $active = DeviceToken::query()->forceCreate(['user_id' => $user->id, 'token' => 'active-token-aaaaaaaaaaaaaaaaa', 'platform' => 'android', 'locale' => 'uz', 'last_used_at' => now()->subDays(59)]);

        $this->artisan('notifications:prune')->expectsOutput('Notifications deleted: 1, idle devices removed: 1')->assertSuccessful();

        $this->assertNull(UserNotification::query()->find($old->id));
        $this->assertNotNull(UserNotification::query()->find($kept->id));
        $this->assertNotNull(UserNotification::query()->find($unreadRecent->id));
        $this->assertNull($idle->fresh());
        $this->assertNotNull($active->fresh());
        $this->assertSame(12, config('push.retention.notification_months'));
        $this->assertSame(60, config('push.retention.device_token_idle_days'));
    }

    public function test_texts_render_per_locale_with_parameters_and_fall_back_to_uzbek(): void
    {
        $user = User::factory()->customer()->create();
        $renderer = $this->app->make(NotificationRenderer::class);
        $paid = $this->notification($user, 'payment.received', ['order_id' => 5, 'order_number' => 'GW-2026-000005', 'factory_name' => 'Toza', 'amount' => 1250000]);

        $ru = $renderer->render($paid, 'ru');
        $this->assertSame('Toza', $ru->title);
        $this->assertSame("GW-2026-000005: получена оплата 1\u{00A0}250\u{00A0}000\u{00A0}сум.", $ru->body);
        $uz = $renderer->render($paid, 'uz');
        $this->assertStringContainsString("1\u{00A0}250\u{00A0}000\u{00A0}soʻm", $uz->body);
        $this->assertEquals($uz, $renderer->render($paid, 'en'), 'unknown locales fall back to Uzbek');
        $this->assertSame(['notification_id' => $paid->id, 'type' => 'payment.received', 'order_id' => '5'], $uz->data);

        // Subscription: the date in the business timezone (UTC 20:00 = next day in Tashkent).
        $expiring = $this->notification($user, 'subscription.expiring', ['days' => 7, 'ends_at' => '2026-10-09T20:00:00+00:00', 'trial' => false]);
        $message = $renderer->render($expiring, 'ru');
        $this->assertStringContainsString('10.10.2026', $message->body);
        $this->assertSame(['notification_id' => $expiring->id, 'type' => 'subscription.expiring'], $message->data, 'no order id when there is none');

        $this->assertSame('', $renderer->money(null, 'uz'));
        $this->assertSame("0\u{00A0}soʻm", $renderer->money(0, 'uz'));
        $this->assertSame('', $renderer->date(null));
    }

    public function test_signed_urls_use_the_public_endpoint_when_configured(): void
    {
        $disk = ['driver' => 's3', 'key' => 'k', 'secret' => 's', 'region' => 'us-east-1', 'bucket' => 'media',
            'endpoint' => 'http://minio:9000', 'use_path_style_endpoint' => true, 'throw' => false];

        config(['filesystems.disks.probe' => $disk + ['temporary_url_endpoint' => 'http://localhost:9000/']]);
        $url = SingleFileCollection::signingDisk('probe')->temporaryUrl('avatars/a.jpg', now()->addMinutes(10));
        $this->assertStringStartsWith('http://localhost:9000/media/avatars/a.jpg?', $url);
        $this->assertStringContainsString('X-Amz-Signature=', $url);
        // The SDK measures the ten minutes from its own clock when it signs:
        // 599 when a second has turned since now() was read.
        $this->assertMatchesRegularExpression('/[?&]X-Amz-Expires=(599|600)(&|$)/', $url);

        foreach ([null, ''] as $unset) {
            config(['filesystems.disks.probe' => $disk + ['temporary_url_endpoint' => $unset]]);
            $this->assertStringStartsWith('http://minio:9000/media/avatars/a.jpg?', SingleFileCollection::signingDisk('probe')->temporaryUrl('avatars/a.jpg', now()->addMinutes(10)), 'unchanged without a public endpoint');
        }

        // Non-S3 disks are returned as they are.
        Storage::fake('local-probe');
        config(['filesystems.disks.local-probe.temporary_url_endpoint' => 'http://localhost:9000']);
        $this->assertSame(Storage::disk('local-probe'), SingleFileCollection::signingDisk('local-probe'));
        $this->assertSame(env('AWS_PUBLIC_ENDPOINT'), config('filesystems.disks.s3.temporary_url_endpoint'));
    }

    public function test_the_manual_payment_driver_is_the_default_and_collects_nothing_online(): void
    {
        $gateway = $this->app->make(PaymentGateway::class);
        $this->assertInstanceOf(ManualPaymentGateway::class, $gateway);
        $this->assertSame('manual', $gateway->name());
        $this->assertFalse($gateway->supportsOnlinePayments());
        $this->assertSame('manual', config('platform.payments.driver'));

        try {
            $gateway->initiate(new PaymentIntent(10_000, PaymentPurpose::ORDER, 1));
            $this->fail('manual driver initiated a payment');
        } catch (UnsupportedPaymentOperation) {
            $this->addToAssertionCount(1);
        }
        foreach ([0, -1] as $amount) {
            try {
                new PaymentIntent($amount, PaymentPurpose::SUBSCRIPTION, 1);
                $this->fail('non-positive amount');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        config(['platform.payments.driver' => 'payme']);
        $this->expectException(InvalidArgumentException::class);
        $this->app->make(PaymentGateway::class);
    }
}
