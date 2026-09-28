<?php

declare(strict_types=1);

namespace App\Domain\Reports;

use App\Enums\ReportPeriodType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * A reporting period: whole business-timezone days (Asia/Tashkent),
 * inclusive. Presets are full calendar periods containing an anchor date
 * (week = Monday … Sunday); custom is any from … to up to 366 days. The
 * server resolves the previous / next period so clients never do date
 * arithmetic (docs/architecture/FINANCE_ANALYTICS.md §6.3).
 */
final class ReportPeriod
{
    public const MAX_DAYS = 366;

    private function __construct(
        public readonly ReportPeriodType $type,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {}

    public static function timezone(): string
    {
        return (string) config('platform.business_timezone');
    }

    /** Today's business date (00:00 in the business timezone). */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone())->startOfDay();
    }

    /** A Y-m-d business date (00:00 in the business timezone). */
    public static function date(string $ymd): CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $ymd, self::timezone());

        if ($date === null || $date->format('Y-m-d') !== $ymd) {
            throw new InvalidArgumentException("Invalid date: {$ymd}");
        }

        return $date;
    }

    /** The calendar period of $type containing $date. */
    public static function containing(ReportPeriodType $type, CarbonImmutable $date): self
    {
        $day = self::date($date->setTimezone(self::timezone())->format('Y-m-d'));

        [$from, $to] = match ($type) {
            ReportPeriodType::TODAY => [$day, $day],
            ReportPeriodType::WEEK => [$day->startOfWeek(CarbonInterface::MONDAY), $day->startOfWeek(CarbonInterface::MONDAY)->addDays(6)],
            ReportPeriodType::MONTH => [$day->startOfMonth(), $day->endOfMonth()->startOfDay()],
            ReportPeriodType::QUARTER => [$day->startOfQuarter(), $day->endOfQuarter()->startOfDay()],
            ReportPeriodType::YEAR => [$day->startOfYear(), $day->endOfYear()->startOfDay()],
            ReportPeriodType::CUSTOM => throw new InvalidArgumentException('A custom period needs from and to.'),
        };

        return new self($type, $from, $to);
    }

    public static function custom(CarbonImmutable $from, CarbonImmutable $to): self
    {
        $from = self::date($from->format('Y-m-d'));
        $to = self::date($to->format('Y-m-d'));

        if ($to->lessThan($from)) {
            throw new InvalidArgumentException('The period ends before it starts.');
        }

        $period = new self(ReportPeriodType::CUSTOM, $from, $to);

        if ($period->days() > self::MAX_DAYS) {
            throw new InvalidArgumentException('The period cannot be longer than '.self::MAX_DAYS.' days.');
        }

        return $period;
    }

    /** Number of days, inclusive. */
    public function days(): int
    {
        return (int) round($this->from->diffInDays($this->to, absolute: true)) + 1;
    }

    /** The period of the same kind just before this one (custom: same length). */
    public function previous(): self
    {
        return $this->type === ReportPeriodType::CUSTOM
            ? new self(ReportPeriodType::CUSTOM, $this->from->subDays($this->days()), $this->from->subDay())
            : self::containing($this->type, $this->from->subDay());
    }

    /** The period of the same kind just after this one (custom: same length). */
    public function next(): self
    {
        return $this->type === ReportPeriodType::CUSTOM
            ? new self(ReportPeriodType::CUSTOM, $this->to->addDay(), $this->to->addDays($this->days()))
            : self::containing($this->type, $this->to->addDay());
    }

    /** Inclusive start, in UTC (timestamps are stored in UTC). */
    public function startUtc(): CarbonImmutable
    {
        return $this->from->utc();
    }

    /** Exclusive end: 00:00 of the day after `to`, in UTC. */
    public function endUtcExclusive(): CarbonImmutable
    {
        return $this->to->addDay()->utc();
    }

    public function fromDate(): string
    {
        return $this->from->format('Y-m-d');
    }

    public function toDate(): string
    {
        return $this->to->format('Y-m-d');
    }

    /**
     * The period as echoed by every report response. `next` is null when it
     * would start after today (nothing to show yet).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $previous = $this->previous();
        $next = $this->next();

        return [
            'type' => $this->type->value,
            'from' => $this->fromDate(),
            'to' => $this->toDate(),
            'timezone' => self::timezone(),
            'previous' => ['from' => $previous->fromDate(), 'to' => $previous->toDate()],
            'next' => $next->from->greaterThan(self::today()) ? null : ['from' => $next->fromDate(), 'to' => $next->toDate()],
        ];
    }
}
