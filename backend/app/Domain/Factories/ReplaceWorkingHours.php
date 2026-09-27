<?php

declare(strict_types=1);

namespace App\Domain\Factories;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Models\Factory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Replaces the whole week. Overnight hours are not supported (closes > opens). */
final class ReplaceWorkingHours
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param list<array{day_of_week: int, is_closed: bool, opens_at?: ?string, closes_at?: ?string}> $days */
    public function handle(User $actor, Factory $factory, array $days): void
    {
        $byDay = collect($days)->keyBy('day_of_week');

        if ($byDay->count() !== 7 || $byDay->keys()->sort()->values()->all() !== range(1, 7)) {
            throw new DomainRuleViolation('Working hours must list each day of the week (1–7) exactly once.');
        }

        $rows = $byDay->sortKeys()->map(function (array $day) {
            $closed = (bool) $day['is_closed'];

            if (! $closed && ($day['opens_at'] ?? '') >= ($day['closes_at'] ?? '')) {
                throw new DomainRuleViolation("Day {$day['day_of_week']}: the closing time must be after the opening time.");
            }

            return [
                'day_of_week' => (int) $day['day_of_week'],
                'is_closed' => $closed,
                'opens_at' => $closed ? null : $day['opens_at'],
                'closes_at' => $closed ? null : $day['closes_at'],
            ];
        })->values();

        DB::transaction(function () use ($actor, $factory, $rows) {
            $factory->workingHours()->delete();
            $factory->workingHours()->createMany($rows->all());

            $this->audit->record($actor, AuditAction::FACTORY_WORKING_HOURS_UPDATED, $factory, ['week' => $rows->all()], factoryId: $factory->id);
        });
    }
}
