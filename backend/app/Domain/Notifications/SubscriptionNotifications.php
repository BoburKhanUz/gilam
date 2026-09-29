<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Subscription notices to the factory owner (PHASE_13 D6, approved rule):
 * 7 days and 1 day before a running term (trial or paid) ends — not when it
 * is set to cancel at the period end, and not once it was renewed (the end
 * moved) — and "expired" once subscriptions:sync persisted the expiry.
 */
final class SubscriptionNotifications
{
    /** Days before the term end at which the owner is reminded (approved: 7 and 1). */
    public const THRESHOLDS = [7, 1];

    /**
     * Expiries persisted within this window are announced. Operational only:
     * a deployment or a scheduler outage must not announce expiries that
     * happened long before (the command runs hourly).
     */
    public const EXPIRED_LOOKBACK_HOURS = 48;

    public function __construct(
        private readonly RecipientResolver $recipients,
        private readonly NotificationPublisher $publisher,
    ) {}

    public function forPayment(SubscriptionPayment $payment): int
    {
        $type = NotificationType::SUBSCRIPTION_PAYMENT_RECORDED;

        return $this->publisher->publish($type, [
            'amount' => $payment->amount,
            'period_ends_at' => $payment->period_ends_at->toIso8601String(),
        ], $payment->factory_id, 'subscription_payment:'.$payment->id, $this->recipientsOf($type, $payment->factory_id));
    }

    /** @return array{expiring: int, expired: int} notifications created */
    public function remind(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $expiring = 0;
        $expired = 0;

        Subscription::withoutGlobalScopes()
            ->whereIn('status', [SubscriptionStatus::TRIALING, SubscriptionStatus::ACTIVE])
            ->where('cancel_at_period_end', false)
            ->where('current_period_ends_at', '>', $now)
            ->where('current_period_ends_at', '<=', $now->addDays(max(self::THRESHOLDS)))
            ->orderBy('id')
            ->each(function (Subscription $subscription) use ($now, &$expiring) {
                $threshold = self::thresholdFor($subscription->current_period_ends_at, $now);
                if ($threshold === null) {
                    return;
                }
                $endsAt = CarbonImmutable::parse($subscription->current_period_ends_at);
                $expiring += $this->publisher->publish(NotificationType::SUBSCRIPTION_EXPIRING, [
                    'days' => $threshold,
                    'ends_at' => $endsAt->toIso8601String(),
                    'trial' => $subscription->status === SubscriptionStatus::TRIALING,
                ], $subscription->factory_id,
                    // Per term end and threshold: a renewed term (new end) is reminded again.
                    "subscription:{$subscription->id}:{$endsAt->getTimestamp()}:expiring:{$threshold}",
                    $this->recipientsOf(NotificationType::SUBSCRIPTION_EXPIRING, $subscription->factory_id));
            });

        Subscription::withoutGlobalScopes()
            ->where('status', SubscriptionStatus::EXPIRED)
            ->where('ended_at', '>', $now->subHours(self::EXPIRED_LOOKBACK_HOURS))
            ->where('ended_at', '<=', $now)
            ->orderBy('id')
            ->each(function (Subscription $subscription) use (&$expired) {
                $type = NotificationType::SUBSCRIPTION_EXPIRED;
                $expired += $this->publisher->publish($type, [
                    'ended_at' => CarbonImmutable::parse($subscription->ended_at)->toIso8601String(),
                ], $subscription->factory_id, "subscription:{$subscription->id}:expired", $this->recipientsOf($type, $subscription->factory_id));
            });

        return ['expiring' => $expiring, 'expired' => $expired];
    }

    /**
     * The smallest threshold the remaining time has reached: ≤ 1 day → 1,
     * ≤ 7 days → 7, otherwise none. A missed hour never sends a stale "7".
     */
    public static function thresholdFor(\DateTimeInterface $endsAt, CarbonImmutable $now): ?int
    {
        $remaining = $now->diffInSeconds(CarbonImmutable::instance($endsAt), false);
        if ($remaining <= 0) {
            return null;
        }
        $thresholds = self::THRESHOLDS;
        sort($thresholds);
        foreach ($thresholds as $days) {
            if ($remaining <= $days * 86400) {
                return $days;
            }
        }

        return null;
    }

    /**
     * Whoever the type's audience is (the owner for every subscription
     * notice) — resolved from the factory, never from input.
     *
     * @return Collection<int, User>
     */
    private function recipientsOf(NotificationType $type, int $factoryId): Collection
    {
        return $this->recipients->for($type->audience(), $factoryId);
    }
}
