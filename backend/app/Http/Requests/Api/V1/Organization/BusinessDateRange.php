<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use Carbon\CarbonImmutable;

/** `from` / `to` query dates (Y-m-d, business timezone, inclusive) as UTC bounds. */
trait BusinessDateRange
{
    /** Start of the business-timezone day, in UTC. */
    public function fromUtc(): ?CarbonImmutable
    {
        $from = $this->validated('from');

        return $from === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $from, (string) config('platform.business_timezone'))->utc();
    }

    /** Start of the day after `to` (exclusive bound), in UTC. */
    public function toUtcExclusive(): ?CarbonImmutable
    {
        $to = $this->validated('to');

        return $to === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $to, (string) config('platform.business_timezone'))->addDay()->utc();
    }
}
