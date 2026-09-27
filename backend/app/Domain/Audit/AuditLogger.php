<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use App\Models\AuditLog;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Context;

/**
 * Records who did what, to which record, in which factory. Called explicitly
 * by the domain actions (docs/architecture/FACTORY_MANAGEMENT.md §8).
 * Metadata keys containing "password", "token" or "secret" are removed at
 * any depth, so credentials can never reach the log.
 */
final class AuditLogger
{
    public function __construct(private readonly TenantContext $context) {}

    /** @param array<string, mixed> $metadata */
    public function record(?User $actor, AuditAction $action, ?Model $subject = null, array $metadata = [], ?int $factoryId = null): AuditLog
    {
        $log = new AuditLog;
        $log->forceFill([
            'factory_id' => $factoryId ?? $this->factoryIdFor($subject),
            'actor_id' => $actor?->getKey(),
            'action' => $action->value,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'metadata' => self::redact($metadata),
            'ip_address' => request()?->ip(),
            'request_id' => Context::get('request_id'),
        ])->save();

        return $log;
    }

    /**
     * The pending changes of a model, as {field: [old, new]} using raw column
     * values. Call before save().
     *
     * @param  list<string>  $hidden  fields to record as changed without their values
     * @return array<string, mixed>
     */
    public static function changes(Model $model, array $hidden = []): array
    {
        $changes = [];

        foreach (array_keys($model->getDirty()) as $field) {
            $changes[$field] = in_array($field, $hidden, true)
                ? '[changed]'
                : [$model->getRawOriginal($field), $model->getAttributes()[$field]];
        }

        return $changes;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function redact(array $data): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match('/password|token|secret/i', $key) === 1) {
                continue;
            }

            $clean[$key] = is_array($value) ? self::redact($value) : $value;
        }

        return $clean;
    }

    private function factoryIdFor(?Model $subject): ?int
    {
        if ($this->context->hasFactory()) {
            return $this->context->factoryId();
        }

        $factoryId = $subject?->getAttribute('factory_id');

        return $factoryId === null ? null : (int) $factoryId;
    }
}
