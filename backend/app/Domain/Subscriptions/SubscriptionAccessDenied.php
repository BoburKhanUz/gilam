<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use App\Enums\PlanFeature;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 403 with a stable code (decision D9): the plan lacks a feature, or the
 * subscription is read-only. Rendered as {success: false, message, errors,
 * code[, feature]} so clients localize it.
 */
final class SubscriptionAccessDenied extends AccessDeniedHttpException
{
    public const READ_ONLY = 'subscription_read_only';

    public const FEATURE = 'feature_not_in_plan';

    private function __construct(string $message, public readonly string $rule, public readonly ?PlanFeature $feature = null)
    {
        parent::__construct($message);
    }

    public static function readOnly(): self
    {
        return new self('The subscription has ended: the factory is read-only until it is renewed.', self::READ_ONLY);
    }

    public static function feature(PlanFeature $feature): self
    {
        return new self('This feature is not included in the factory\'s plan.', self::FEATURE, $feature);
    }
}
