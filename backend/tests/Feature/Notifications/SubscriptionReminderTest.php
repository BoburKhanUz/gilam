<?php

namespace Tests\Feature\Notifications;

use App\Domain\Notifications\NotificationType;
use App\Domain\Notifications\SubscriptionNotifications;
use App\Domain\Subscriptions\SubscriptionLifecycle;
use App\Enums\FactoryStatus;
use App\Enums\PaymentMethod;
use App\Enums\Permission;
use App\Enums\SubscriptionStatus;
use App\Enums\UserStatus;
use App\Models\Factory;
use App\Models\User;
use App\Models\UserNotification;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsSubscriptions;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

/** Owner subscription notices: 7 days, 1 day, expired, payment (PHASE_13 D6). */
class SubscriptionReminderTest extends TestCase
{
    use ActsInOrganization, BuildsSubscriptions, InspectsNotifications, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clockAt('2026-10-01 09:00:00');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function clockAt(string $to): void
    {
        CarbonImmutable::setTestNow($to);
        Carbon::setTestNow($to);
    }

    private function remind(): array
    {
        return $this->app->make(SubscriptionNotifications::class)->remind();
    }

    private function factoryEnding(string $ends, SubscriptionStatus $status = SubscriptionStatus::ACTIVE, array $extra = []): Factory
    {
        $factory = Factory::factory()->withoutSubscription()->create();
        $this->subscribe($factory, $this->allFeatures(), $status, $ends, '2026-09-01 09:00:00', $extra);

        return $factory;
    }

    public function test_the_owner_is_reminded_7_days_and_1_day_before_the_end_once_each(): void
    {
        $factory = $this->factoryEnding('2026-10-10 09:00:00');
        $employee = $this->employeeOf($factory, [Permission::ORDERS_VIEW]);

        // 9 days left: nothing yet.
        $this->assertSame(['expiring' => 0, 'expired' => 0], $this->remind());

        $this->clockAt('2026-10-03 09:00:00'); // exactly 7 days
        $this->assertSame(['expiring' => 1, 'expired' => 0], $this->remind());
        $this->clockAt('2026-10-05 12:00:00');
        $this->assertSame(['expiring' => 0, 'expired' => 0], $this->remind(), 'hourly runs never repeat the 7-day notice');

        $this->clockAt('2026-10-09 09:00:01'); // just under 1 day
        $this->assertSame(['expiring' => 1, 'expired' => 0], $this->remind());
        $this->remind();

        $owner = $factory->owner;
        $this->assertSame(['subscription.expiring', 'subscription.expiring'], $this->typesOf($owner));
        $days = UserNotification::query()->for($owner)->orderBy('created_at')->pluck('data')->pluck('days')->all();
        $this->assertSame([7, 1], $days);
        $this->assertEquals(['days' => 1, 'ends_at' => '2026-10-10T09:00:00+00:00', 'trial' => false], $this->latestOf($owner, 'subscription.expiring')->data);
        $this->assertSame($factory->id, $this->latestOf($owner, 'subscription.expiring')->factory_id);
        $this->assertSame([], $this->typesOf($employee->user), 'subscription notices go to the owner only');
    }

    public function test_a_missed_hour_sends_the_nearest_notice_only_and_trials_are_flagged(): void
    {
        $factory = $this->factoryEnding('2026-10-01 20:00:00', SubscriptionStatus::TRIALING);

        $this->remind();

        $this->assertSame(['subscription.expiring'], $this->typesOf($factory->owner), 'no stale 7-day notice 11 hours before the end');
        $this->assertEquals(['days' => 1, 'ends_at' => '2026-10-01T20:00:00+00:00', 'trial' => true], $this->latestOf($factory->owner, 'subscription.expiring')->data);
    }

    public function test_threshold_boundaries(): void
    {
        $now = CarbonImmutable::parse('2026-10-01 09:00:00');
        $this->assertNull(SubscriptionNotifications::thresholdFor($now, $now));
        $this->assertNull(SubscriptionNotifications::thresholdFor($now->subSecond(), $now));
        $this->assertSame(1, SubscriptionNotifications::thresholdFor($now->addSecond(), $now));
        $this->assertSame(1, SubscriptionNotifications::thresholdFor($now->addDay(), $now));
        $this->assertSame(7, SubscriptionNotifications::thresholdFor($now->addDay()->addSecond(), $now));
        $this->assertSame(7, SubscriptionNotifications::thresholdFor($now->addDays(7), $now));
        $this->assertNull(SubscriptionNotifications::thresholdFor($now->addDays(7)->addSecond(), $now));
        $this->assertSame([7, 1], SubscriptionNotifications::THRESHOLDS);
    }

    public function test_a_renewed_term_is_reminded_again_before_its_new_end(): void
    {
        $factory = $this->factoryEnding('2026-10-05 09:00:00');
        $this->remind();
        $this->assertCount(1, $this->typesOf($factory->owner));

        // Paid: the term now ends a month later — no notice until that end nears.
        $this->app->make(SubscriptionLifecycle::class)->recordPayment(User::factory()->superAdmin()->create(), $factory,
            ['amount' => 199_000, 'method' => PaymentMethod::BANK_TRANSFER]);
        $this->assertSame(['subscription.expiring', 'subscription.payment_recorded'], $this->typesOf($factory->owner));
        $this->assertSame(['expiring' => 0, 'expired' => 0], $this->remind());

        $this->clockAt('2026-10-29 09:00:00');
        $this->assertSame(['expiring' => 1, 'expired' => 0], $this->remind());
    }

    public function test_no_reminder_when_cancelling_at_the_end_in_grace_or_for_suspended_accounts(): void
    {
        $cancelling = $this->factoryEnding('2026-10-05 09:00:00', extra: ['cancel_at_period_end' => true]);
        $pastDue = $this->factoryEnding('2026-10-05 09:00:00', SubscriptionStatus::PAST_DUE);
        $suspendedFactory = $this->factoryEnding('2026-10-05 09:00:00');
        $suspendedFactory->forceFill(['status' => FactoryStatus::SUSPENDED])->save();
        $suspendedOwner = $this->factoryEnding('2026-10-05 09:00:00');
        $suspendedOwner->owner->forceFill(['status' => UserStatus::SUSPENDED])->save();
        $longRunning = $this->factoryEnding('2026-11-01 09:00:00');

        $this->assertSame(['expiring' => 0, 'expired' => 0], $this->remind());
        foreach ([$cancelling, $pastDue, $suspendedFactory, $suspendedOwner, $longRunning] as $factory) {
            $this->assertSame([], $this->typesOf($factory->fresh()->owner));
        }
    }

    public function test_an_expiry_persisted_by_the_sync_is_announced_once_and_old_ones_never(): void
    {
        // Trial ended 2026-09-24 + 7 grace days → expires 2026-10-01 09:00.
        $recent = $this->factoryEnding('2026-09-24 09:00:00', SubscriptionStatus::TRIALING);
        $old = Factory::factory()->withoutSubscription()->create();
        $this->subscribe($old, $this->allFeatures(), SubscriptionStatus::EXPIRED, '2026-09-01 09:00:00', '2026-08-01 09:00:00',
            ['ended_at' => CarbonImmutable::parse('2026-09-29 08:59:59')]);
        $this->app->make(SubscriptionLifecycle::class)->sync();

        $this->artisan('subscriptions:remind')->expectsOutput('Expiring reminders: 0, expired notices: 1')->assertSuccessful();
        $this->artisan('subscriptions:remind')->expectsOutput('Expiring reminders: 0, expired notices: 0')->assertSuccessful();

        $this->assertSame(['subscription.expired'], $this->typesOf($recent->owner));
        $this->assertEquals(['ended_at' => '2026-10-01T09:00:00+00:00'], $this->latestOf($recent->owner, 'subscription.expired')->data);
        $this->assertSame([], $this->typesOf($old->owner), 'expiries older than 48 hours are not announced');

        // Cancelled terms are not "expired".
        $cancelled = Factory::factory()->withoutSubscription()->create();
        $this->subscribe($cancelled, $this->allFeatures(), SubscriptionStatus::CANCELLED, '2026-09-30 09:00:00', extra: ['ended_at' => now()]);
        $this->remind();
        $this->assertSame([], $this->typesOf($cancelled->owner));
    }

    public function test_a_recorded_subscription_payment_notifies_the_owner_only(): void
    {
        $factory = $this->factoryEnding('2026-10-20 09:00:00');
        $employee = $this->employeeOf($factory, [Permission::ORDERS_VIEW]);

        $payment = $this->app->make(SubscriptionLifecycle::class)->recordPayment(User::factory()->superAdmin()->create(), $factory,
            ['amount' => 199_000, 'method' => PaymentMethod::CASH, 'reference' => 'PP-1', 'notes' => 'internal note']);

        $notice = $this->latestOf($factory->owner, NotificationType::SUBSCRIPTION_PAYMENT_RECORDED->value);
        $this->assertEquals(['amount' => 199000, 'period_ends_at' => $payment->period_ends_at->toIso8601String()], $notice->data);
        $this->assertSame([], $this->typesOf($employee->user));
    }

    public function test_the_reminder_runs_hourly_after_the_sync_and_retention_daily(): void
    {
        $commands = collect($this->app->make(Schedule::class)->events())
            ->mapWithKeys(fn ($e) => [trim(explode("'artisan'", (string) $e->command)[1] ?? '') => $e->expression]);
        $order = $commands->keys()->values();

        $this->assertSame('0 * * * *', $commands['subscriptions:remind']);
        $this->assertSame('0 0 * * *', $commands['notifications:prune']);
        $this->assertGreaterThan($order->search('subscriptions:sync'), $order->search('subscriptions:remind'));
    }
}
