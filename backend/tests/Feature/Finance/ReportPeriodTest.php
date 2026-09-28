<?php

namespace Tests\Feature\Finance;

use App\Domain\Reports\ReportPeriod;
use App\Enums\ReportPeriodType;
use App\Models\Factory;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Tests\Concerns\ActsInOrganization;
use Tests\TestCase;

/** Server-resolved report periods (FINANCE_ANALYTICS.md §6.3), Asia/Tashkent. */
class ReportPeriodTest extends TestCase
{
    use ActsInOrganization, RefreshDatabase;

    private ?Factory $factory = null;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, mixed> the dashboard's period for a query string */
    private function period(string $query = ''): array
    {
        $this->factory ??= Factory::factory()->create();

        return $this->assertApiSuccess($this->asOwnerOf($this->factory)->getJson('/api/v1/organization/dashboard?'.$query))['dashboard']['period'];
    }

    private function range(ReportPeriodType $type, string $date): array
    {
        $p = ReportPeriod::containing($type, ReportPeriod::date($date));

        return [$p->fromDate(), $p->toDate()];
    }

    public function test_presets_are_full_calendar_periods_containing_today(): void
    {
        // Sunday 2026-09-27, 10:00 in Tashkent.
        $this->travelTo(CarbonImmutable::parse('2026-09-27 05:00:00', 'UTC'));

        $this->assertSame(['type' => 'today', 'from' => '2026-09-27', 'to' => '2026-09-27', 'timezone' => 'Asia/Tashkent',
            'previous' => ['from' => '2026-09-26', 'to' => '2026-09-26'], 'next' => null], $this->period());
        $this->assertSame($this->period(), $this->period('period=today'));

        $week = $this->period('period=week');
        $this->assertSame(['week', '2026-09-21', '2026-09-27'], [$week['type'], $week['from'], $week['to']]);  // Monday … Sunday
        $this->assertSame(['from' => '2026-09-14', 'to' => '2026-09-20'], $week['previous']);
        $this->assertNull($week['next']);

        $month = $this->period('period=month');
        $this->assertSame(['2026-09-01', '2026-09-30', ['from' => '2026-08-01', 'to' => '2026-08-31']], [$month['from'], $month['to'], $month['previous']]);

        $quarter = $this->period('period=quarter');
        $this->assertSame(['2026-07-01', '2026-09-30', ['from' => '2026-04-01', 'to' => '2026-06-30']], [$quarter['from'], $quarter['to'], $quarter['previous']]);

        $year = $this->period('period=year');
        $this->assertSame(['2026-01-01', '2026-12-31', ['from' => '2025-01-01', 'to' => '2025-12-31']], [$year['from'], $year['to'], $year['previous']]);
    }

    public function test_an_anchor_date_navigates_to_other_periods(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-27 05:00:00', 'UTC'));

        $february = $this->period('period=month&date=2026-02-10');
        $this->assertSame(['2026-02-01', '2026-02-28'], [$february['from'], $february['to']]);
        $this->assertSame(['from' => '2026-01-01', 'to' => '2026-01-31'], $february['previous']);
        $this->assertSame(['from' => '2026-03-01', 'to' => '2026-03-31'], $february['next']);

        // The last day of a period's `next` may be in the future; it starts by today.
        $this->assertSame(['from' => '2026-09-27', 'to' => '2026-09-27'], $this->period('period=today&date=2026-09-26')['next']);
        $this->assertSame(['from' => '2026-09-21', 'to' => '2026-09-27'], $this->period('period=week&date=2026-09-20')['next']);
        // A period starting after today has no `next`.
        $this->assertNull($this->period('period=month&date=2026-09-01')['next']);
    }

    public function test_week_crosses_the_year_boundary(): void
    {
        $this->assertSame(['2026-12-28', '2027-01-03'], $this->range(ReportPeriodType::WEEK, '2026-12-31'));
        $this->assertSame(['2026-12-28', '2027-01-03'], $this->range(ReportPeriodType::WEEK, '2027-01-01'));
        $this->assertSame(['2026-12-28', '2027-01-03'], $this->range(ReportPeriodType::WEEK, '2027-01-03'));
        $this->assertSame(['2027-01-04', '2027-01-10'], $this->range(ReportPeriodType::WEEK, '2027-01-04'));

        $week = ReportPeriod::containing(ReportPeriodType::WEEK, ReportPeriod::date('2027-01-01'));
        $this->assertSame(['2026-12-21', '2026-12-27'], [$week->previous()->fromDate(), $week->previous()->toDate()]);
        $this->assertSame(['2027-01-04', '2027-01-10'], [$week->next()->fromDate(), $week->next()->toDate()]);
        $this->assertSame(7, $week->days());
    }

    public function test_month_quarter_and_year_transitions(): void
    {
        $this->assertSame(['2026-12-01', '2026-12-31'], $this->range(ReportPeriodType::MONTH, '2026-12-31'));
        $this->assertSame(['2027-01-01', '2027-01-31'], $this->range(ReportPeriodType::MONTH, '2027-01-01'));
        $this->assertSame(['2026-10-01', '2026-12-31'], $this->range(ReportPeriodType::QUARTER, '2026-11-15'));
        $this->assertSame(['2027-01-01', '2027-03-31'], $this->range(ReportPeriodType::QUARTER, '2027-01-01'));
        $this->assertSame(['2027-01-01', '2027-12-31'], $this->range(ReportPeriodType::YEAR, '2027-06-30'));

        // March 31 → previous month is all of February (no day overflow).
        $march = ReportPeriod::containing(ReportPeriodType::MONTH, ReportPeriod::date('2026-03-31'));
        $this->assertSame(['2026-02-01', '2026-02-28'], [$march->previous()->fromDate(), $march->previous()->toDate()]);
        $january = ReportPeriod::containing(ReportPeriodType::MONTH, ReportPeriod::date('2027-01-15'));
        $this->assertSame(['2026-12-01', '2026-12-31'], [$january->previous()->fromDate(), $january->previous()->toDate()]);
        $q1 = ReportPeriod::containing(ReportPeriodType::QUARTER, ReportPeriod::date('2027-02-01'));
        $this->assertSame(['2026-10-01', '2026-12-31'], [$q1->previous()->fromDate(), $q1->previous()->toDate()]);
        $this->assertSame(['2027-04-01', '2027-06-30'], [$q1->next()->fromDate(), $q1->next()->toDate()]);
    }

    public function test_leap_day(): void
    {
        $this->assertSame(['2028-02-01', '2028-02-29'], $this->range(ReportPeriodType::MONTH, '2028-02-29'));
        $this->assertSame(['2028-01-01', '2028-03-31'], $this->range(ReportPeriodType::QUARTER, '2028-02-29'));
        $this->assertSame(['2028-02-28', '2028-03-05'], $this->range(ReportPeriodType::WEEK, '2028-02-29'));
        $this->assertSame(366, ReportPeriod::containing(ReportPeriodType::YEAR, ReportPeriod::date('2028-02-29'))->days());
        $this->assertSame(365, ReportPeriod::containing(ReportPeriodType::YEAR, ReportPeriod::date('2027-02-28'))->days());

        $march = ReportPeriod::containing(ReportPeriodType::MONTH, ReportPeriod::date('2028-03-10'));
        $this->assertSame(['2028-02-01', '2028-02-29'], [$march->previous()->fromDate(), $march->previous()->toDate()]);
        $this->assertSame(3, ReportPeriod::custom(ReportPeriod::date('2028-02-28'), ReportPeriod::date('2028-03-01'))->days());
        $this->assertSame(['2028-02-29', '2028-02-29'], $this->range(ReportPeriodType::TODAY, '2028-02-29'));
    }

    public function test_custom_periods_and_backward_compatible_from_to(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-27 05:00:00', 'UTC'));

        $custom = $this->period('period=custom&from=2026-09-01&to=2026-09-10');
        $this->assertSame(['custom', '2026-09-01', '2026-09-10'], [$custom['type'], $custom['from'], $custom['to']]);
        $this->assertSame(['from' => '2026-08-22', 'to' => '2026-08-31'], $custom['previous']);  // same length, just before
        $this->assertSame(['from' => '2026-09-11', 'to' => '2026-09-20'], $custom['next']);

        // Phase 4 consumers: plain from/to is a custom period.
        $this->assertSame($custom, $this->period('from=2026-09-01&to=2026-09-10'));

        // 366 days is the maximum (inclusive); a leap year fits.
        $this->assertSame('2026-01-01', $this->period('from=2025-01-01&to=2026-01-01')['to']);
        $this->assertSame('2028-12-31', $this->period('period=custom&from=2028-01-01&to=2028-12-31')['to']);
        $this->assertSame(366, ReportPeriod::custom(ReportPeriod::date('2025-01-01'), ReportPeriod::date('2026-01-01'))->days());
    }

    public function test_invalid_period_input_is_refused(): void
    {
        $this->factory = Factory::factory()->create();
        $owner = $this->asOwnerOf($this->factory);

        foreach ([
            'period=decade',
            'period=custom',                                  // needs from + to
            'period=custom&from=2026-09-01',
            'period=custom&from=2026-09-10&to=2026-09-01',    // inverted
            'period=custom&from=2025-01-01&to=2026-01-02',    // 367 days
            'from=2025-01-01&to=2026-01-02',
            'period=month&from=2026-09-01&to=2026-09-10',     // presets take a date, not a range
            'period=custom&date=2026-09-01&from=2026-09-01&to=2026-09-02',
            'date=2026-09-01&from=2026-09-01&to=2026-09-02',
            'period=month&date=2026-02-30',
            'period=month&date=10.09.2026',
            'from=2026-09-10',
            'to=2026-09-10',
        ] as $query) {
            $this->assertApiError($owner->getJson('/api/v1/organization/dashboard?'.$query), 422);
        }
    }

    public function test_domain_guards(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ReportPeriod::custom(ReportPeriod::date('2025-01-01'), ReportPeriod::date('2026-01-02'));
    }

    public function test_custom_domain_guards_reject_inverted_ranges_and_bad_dates(): void
    {
        foreach ([
            fn () => ReportPeriod::custom(ReportPeriod::date('2026-09-10'), ReportPeriod::date('2026-09-09')),
            fn () => ReportPeriod::date('2026-02-30'),
            fn () => ReportPeriod::containing(ReportPeriodType::CUSTOM, ReportPeriod::date('2026-09-10')),
        ] as $call) {
            try {
                $call();
                $this->fail('Expected an invalid period.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_today_and_bounds_follow_tashkent_not_utc(): void
    {
        // 18:59:59 UTC is 23:59:59 in Tashkent (UTC+5): still the 26th.
        $this->travelTo(CarbonImmutable::parse('2026-09-26 18:59:59', 'UTC'));
        $this->assertSame('2026-09-26', $this->period()['from']);

        // 19:00:00 UTC is 00:00 on the 27th in Tashkent.
        $this->travelTo(CarbonImmutable::parse('2026-09-26 19:00:00', 'UTC'));
        $this->assertSame('2026-09-27', $this->period()['from']);

        $day = ReportPeriod::containing(ReportPeriodType::TODAY, ReportPeriod::date('2026-09-27'));
        $this->assertSame('2026-09-26 19:00:00', $day->startUtc()->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', $day->startUtc()->timezoneName);
        $this->assertSame('2026-09-27 19:00:00', $day->endUtcExclusive()->format('Y-m-d H:i:s'));

        $year = ReportPeriod::containing(ReportPeriodType::YEAR, ReportPeriod::date('2027-03-01'));
        $this->assertSame('2026-12-31 19:00:00', $year->startUtc()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-12-31 19:00:00', $year->endUtcExclusive()->format('Y-m-d H:i:s'));
    }
}
