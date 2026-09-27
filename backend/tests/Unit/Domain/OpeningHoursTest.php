<?php

namespace Tests\Unit\Domain;

use App\Domain\Directory\OpeningHours;
use App\Models\Factory;
use App\Models\FactoryWorkingHour;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

class OpeningHoursTest extends TestCase
{
    private function factoryOpen(string $opens, string $closes, int ...$closedDays): Factory
    {
        $hours = new Collection;
        foreach (range(1, 7) as $day) {
            $closed = in_array($day, $closedDays, true);
            $hours->push((new FactoryWorkingHour)->forceFill([
                'day_of_week' => $day, 'is_closed' => $closed,
                'opens_at' => $closed ? null : $opens.':00', 'closes_at' => $closed ? null : $closes.':00',
            ]));
        }

        return (new Factory)->setRelation('workingHours', $hours);
    }

    public function test_no_schedule_is_unknown(): void
    {
        $this->assertNull(OpeningHours::isOpenAt((new Factory)->setRelation('workingHours', new Collection)));
    }

    public function test_boundaries_in_business_time(): void
    {
        config(['platform.business_timezone' => 'Asia/Tashkent']);
        $factory = $this->factoryOpen('09:00', '18:00', 7);

        // Wednesday 2026-09-30; Tashkent = UTC+5.
        $this->assertFalse(OpeningHours::isOpenAt($factory, CarbonImmutable::parse('2026-09-30 03:59:59', 'UTC')));
        $this->assertTrue(OpeningHours::isOpenAt($factory, CarbonImmutable::parse('2026-09-30 04:00:00', 'UTC')));
        $this->assertTrue(OpeningHours::isOpenAt($factory, CarbonImmutable::parse('2026-09-30 12:59:59', 'UTC')));
        $this->assertFalse(OpeningHours::isOpenAt($factory, CarbonImmutable::parse('2026-09-30 13:00:00', 'UTC')));
        // Sunday closed.
        $this->assertFalse(OpeningHours::isOpenAt($factory, CarbonImmutable::parse('2026-10-04 07:00:00', 'UTC')));
    }
}
