<?php

declare(strict_types=1);

namespace App\Jobs\Notifications;

use App\Domain\ServiceAreas\DistrictWaitlist;
use App\Models\District;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Tells the customers who waited for a district that it is open. */
final class NotifyDistrictWaitlist implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public readonly int $districtId) {}

    public function handle(DistrictWaitlist $waitlist): void
    {
        $waitlist->notify(District::query()->with('region')->findOrFail($this->districtId));
    }
}
