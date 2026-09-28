<?php

namespace Tests\Feature\Finance;

use App\Enums\ExpenseCategory;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\Permission;
use App\Models\Factory;
use Carbon\CarbonImmutable;
use Database\Factories\ExpenseFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsFinance;
use Tests\Concerns\BuildsPricedOrders;
use Tests\TestCase;

/** Dashboard breakdowns, credits and period boundaries (FINANCE_ANALYTICS.md §6.4, §9). */
class FinanceDashboardTest extends TestCase
{
    use ActsInOrganization, BuildsFinance, BuildsPricedOrders, RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function dashboard(Factory $factory, string $query = ''): array
    {
        return $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/dashboard?'.$query))['dashboard'];
    }

    private function journal(Factory $factory, string $query): array
    {
        return $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/payments?'.$query));
    }

    public function test_breakdowns_by_method_and_category(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-27 05:00:00', 'UTC'));
        $catalog = $this->factoryWithCatalog();
        $factory = $catalog['factory'];
        $order = $this->pricedOrder($catalog);                                   // 189,980 due

        $this->ledgerRow($order, 50_000, '2026-09-27 04:00:00', method: PaymentMethod::CASH);
        $this->ledgerRow($order, 30_000, '2026-09-27 04:10:00', method: PaymentMethod::CARD);
        $this->ledgerRow($order, 20_000, '2026-09-27 04:20:00', method: PaymentMethod::ONLINE);
        $this->ledgerRow($order, 5_000, '2026-09-27 04:30:00', PaymentType::REFUND, method: PaymentMethod::CARD);
        // Never counted: not completed.
        $this->ledgerRow($order, 7_000, '2026-09-27 04:40:00', status: PaymentStatus::PENDING, method: PaymentMethod::CASH);
        $this->ledgerRow($order, 8_000, '2026-09-27 04:40:00', status: PaymentStatus::FAILED, method: PaymentMethod::BANK_TRANSFER);
        $this->ledgerRow($order, 9_000, '2026-09-27 04:40:00', status: PaymentStatus::CANCELLED, method: PaymentMethod::CASH);

        ExpenseFactory::new()->for($factory)->create(['category' => ExpenseCategory::RENT, 'amount' => 300_000, 'spent_on' => '2026-09-27']);
        ExpenseFactory::new()->for($factory)->create(['category' => ExpenseCategory::WATER, 'amount' => 40_000, 'spent_on' => '2026-09-27']);
        ExpenseFactory::new()->for($factory)->create(['category' => ExpenseCategory::WATER, 'amount' => 60_000, 'spent_on' => '2026-09-27']);
        ExpenseFactory::new()->for($factory)->create(['category' => ExpenseCategory::GAS, 'amount' => 100_000, 'spent_on' => '2026-09-27']);
        ExpenseFactory::new()->for($factory)->create(['category' => ExpenseCategory::SALARY, 'amount' => 999_000, 'spent_on' => '2026-09-27'])->delete();
        ExpenseFactory::new()->for($factory)->create(['category' => ExpenseCategory::OTHER, 'amount' => 1_000, 'spent_on' => '2026-09-26']);

        $other = $this->factoryWithCatalog();                                   // never leaks in
        $this->ledgerRow($this->pricedOrder($other), 77_000, '2026-09-27 04:00:00');
        ExpenseFactory::new()->for($other['factory'])->create(['category' => ExpenseCategory::RENT, 'amount' => 555_000, 'spent_on' => '2026-09-27']);

        $d = $this->dashboard($factory);

        $this->assertSame([
            ['method' => 'cash', 'collected' => 50_000, 'refunds' => 0, 'net' => 50_000],
            ['method' => 'card', 'collected' => 30_000, 'refunds' => 5_000, 'net' => 25_000],
            ['method' => 'bank_transfer', 'collected' => 0, 'refunds' => 0, 'net' => 0],
            ['method' => 'online', 'collected' => 20_000, 'refunds' => 0, 'net' => 20_000],
        ], $d['by_method']);
        $this->assertSame([
            ['category' => 'rent', 'amount' => 300_000, 'count' => 1],
            ['category' => 'gas', 'amount' => 100_000, 'count' => 1],     // tie with water: category name order
            ['category' => 'water', 'amount' => 100_000, 'count' => 2],
        ], $d['expenses_by_category']);

        $this->assertSame(100_000, $d['cash_collected']);
        $this->assertSame(5_000, $d['refunds']);
        $this->assertSame(95_000, $d['net_cash']);
        $this->assertSame(500_000, $d['expenses']);
        $this->assertSame(-405_000, $d['operating_result']);

        // Reconciliation identities.
        $this->assertSame($d['net_cash'], array_sum(array_column($d['by_method'], 'net')));
        $this->assertSame($d['cash_collected'], array_sum(array_column($d['by_method'], 'collected')));
        $this->assertSame($d['refunds'], array_sum(array_column($d['by_method'], 'refunds')));
        $this->assertSame($d['expenses'], array_sum(array_column($d['expenses_by_category'], 'amount')));
        $this->assertSame($d['operating_result'], $d['net_cash'] - $d['expenses']);
        $journal = $this->journal($factory, 'period=today');
        $this->assertSame($d['net_cash'], $journal['totals']['net']);
        $this->assertSame($d['period'], $journal['period']);
    }

    public function test_empty_period_has_four_zero_methods_and_no_categories(): void
    {
        $d = $this->dashboard(Factory::factory()->create());

        $this->assertSame(['cash', 'card', 'bank_transfer', 'online'], array_column($d['by_method'], 'method'));
        $this->assertSame([0, 0, 0, 0], array_column($d['by_method'], 'net'));
        $this->assertSame([], $d['expenses_by_category']);
        $this->assertSame(['outstanding' => 0, 'orders_with_credit' => 0], $d['credits']);
    }

    public function test_credits_are_point_in_time(): void
    {
        $this->travelTo(CarbonImmutable::parse('2025-03-10 05:00:00', 'UTC'));
        $catalog = $this->factoryWithCatalog();
        $this->closedPaidOrder($catalog, 50_000);                              // 50,000 credit, last year
        $this->closedPaidOrder($catalog, 20_000, OrderStatus::REJECTED);       // 20,000 credit
        $this->overpaidOrder($catalog);                                         // 37,020 credit
        $this->pricedOrder($catalog);                                           // due, no credit

        $this->travelTo(CarbonImmutable::parse('2026-09-27 05:00:00', 'UTC'));
        foreach (['', 'period=month', 'period=year&date=2020-06-01'] as $query) {
            $this->assertSame(['outstanding' => 107_020, 'orders_with_credit' => 3], $this->dashboard($catalog['factory'], $query)['credits']);
        }
    }

    public function test_money_lands_on_the_tashkent_business_day(): void
    {
        $catalog = $this->factoryWithCatalog();
        $factory = $catalog['factory'];
        $order = $this->pricedOrder($catalog);

        $this->ledgerRow($order, 1_000, '2026-09-27 18:59:59');   // 23:59:59 on 09-27 in Tashkent
        $this->ledgerRow($order, 2_000, '2026-09-27 19:00:00');   // 00:00:00 on 09-28
        $this->ledgerRow($order, 4_000, '2026-09-30 18:59:59');   // last second of September
        $this->ledgerRow($order, 8_000, '2026-09-30 19:00:00');   // first second of October
        $this->ledgerRow($order, 16_000, '2026-12-31 18:59:59');  // last second of 2026
        $this->ledgerRow($order, 32_000, '2026-12-31 19:00:00');  // first second of 2027
        ExpenseFactory::new()->for($factory)->create(['amount' => 100, 'spent_on' => '2026-09-30']);
        ExpenseFactory::new()->for($factory)->create(['amount' => 200, 'spent_on' => '2026-10-01']);

        $cash = fn (string $q) => $this->dashboard($factory, $q)['cash_collected'];

        $this->assertSame(1_000, $cash('period=today&date=2026-09-27'));
        $this->assertSame(2_000, $cash('period=today&date=2026-09-28'));
        $this->assertSame(1_000 + 2_000 + 4_000, $cash('period=month&date=2026-09-15'));
        $this->assertSame(8_000 + 16_000, $cash('period=quarter&date=2026-11-01'));
        $this->assertSame(32_000, $cash('period=year&date=2027-01-01'));
        $this->assertSame(1_000 + 2_000 + 4_000 + 8_000 + 16_000, $cash('period=year&date=2026-01-01'));
        $this->assertSame(1_000 + 2_000, $cash('from=2026-09-27&to=2026-09-28'));

        $this->assertSame(100, $this->dashboard($factory, 'period=month&date=2026-09-01')['expenses']);
        $this->assertSame(200, $this->dashboard($factory, 'period=month&date=2026-10-01')['expenses']);

        // The journal uses the very same bounds (00:00 of the next day is excluded).
        $this->assertSame(1_000, $this->journal($factory, 'period=today&date=2026-09-27')['totals']['payments']);
        $this->assertSame(2_000, $this->journal($factory, 'period=today&date=2026-09-28')['totals']['payments']);
        $this->assertSame(1_000 + 2_000 + 4_000, $this->journal($factory, 'period=month&date=2026-09-01')['totals']['payments']);
        $this->assertSame(32_000, $this->journal($factory, 'period=year&date=2027-05-05')['totals']['payments']);
        $this->assertNull($this->journal($factory, 'per_page=5')['period']);   // no period: all time
        $this->assertSame(63_000, $this->journal($factory, 'per_page=5')['totals']['payments']);
    }

    public function test_completed_and_cancelled_orders_count_by_their_tashkent_day(): void
    {
        $catalog = $this->factoryWithCatalog();
        $factory = $catalog['factory'];
        $late = $this->pricedOrder($catalog, complete: true);
        $early = $this->pricedOrder($catalog, complete: true);
        $cancelled = $this->closedPaidOrder($catalog, 1_000);
        DB::table('orders')->where('id', $late->id)->update(['completed_at' => '2026-09-27 18:59:59']);
        DB::table('orders')->where('id', $early->id)->update(['completed_at' => '2026-09-27 19:00:00']);
        DB::table('orders')->where('id', $cancelled->id)->update(['cancelled_at' => '2026-09-27 19:00:00']);

        $sep27 = $this->dashboard($factory, 'period=today&date=2026-09-27');
        $sep28 = $this->dashboard($factory, 'period=today&date=2026-09-28');
        $this->assertSame([1, 189_980, 0], [$sep27['orders']['completed'], $sep27['billed_order_value'], $sep27['orders']['cancelled']]);
        $this->assertSame([1, 189_980, 1], [$sep28['orders']['completed'], $sep28['billed_order_value'], $sep28['orders']['cancelled']]);
    }

    public function test_dashboard_query_count_does_not_grow_with_data(): void
    {
        $catalog = $this->factoryWithCatalog();
        $factory = $catalog['factory'];
        $count = function () use ($factory): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->dashboard($factory, 'period=year');
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $this->pricedOrder($catalog, complete: true);
        $before = $count();
        foreach (range(1, 3) as $i) {
            $this->overpaidOrder($catalog, complete: true);
            $this->closedPaidOrder($catalog, 1_000 * $i);
            ExpenseFactory::new()->for($factory)->create(['spent_on' => now()->format('Y-m-d')]);
        }
        $this->assertSame($before, $count());
    }

    public function test_breakdowns_need_reports_view(): void
    {
        $factory = Factory::factory()->create();

        $this->assertApiError($this->asEmployeeOf($factory, [Permission::ANALYTICS_VIEW, Permission::EXPENSES_VIEW, Permission::PAYMENTS_VIEW])
            ->getJson('/api/v1/organization/dashboard'), 403);
        $this->assertArrayHasKey('by_method', $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::REPORTS_VIEW])
            ->getJson('/api/v1/organization/dashboard?period=month'))['dashboard']);
    }
}
