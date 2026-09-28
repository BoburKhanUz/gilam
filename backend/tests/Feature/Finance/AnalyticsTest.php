<?php

namespace Tests\Feature\Finance;

use App\Domain\Orders\AddOrderItem;
use App\Domain\Orders\ChangeOrderStatus;
use App\Domain\Orders\FinalizeOrderPricing;
use App\Domain\Orders\OrderWorkflow;
use App\Domain\Orders\RecordMeasurement;
use App\Domain\Orders\SetOrderDiscount;
use App\Domain\Reports\FactoryAnalytics;
use App\Domain\Reports\ReportPeriod;
use App\Enums\DiscountType;
use App\Enums\ExpenseCategory;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\Permission;
use App\Enums\ReportPeriodType;
use App\Models\Factory;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Database\Factories\ExpenseFactory;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsFinance;
use Tests\Concerns\BuildsPricedOrders;
use Tests\TestCase;

/** Trend, services and customers (FINANCE_ANALYTICS.md §6.5, §9). */
class AnalyticsTest extends TestCase
{
    use ActsInOrganization, BuildsFinance, BuildsPricedOrders, RefreshDatabase;

    private const URL = '/api/v1/organization/analytics/';

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function analytics(Factory $factory, string $path, string $query = ''): array
    {
        return $this->assertApiSuccess($this->asOwnerOf($factory)->getJson(self::URL.$path.'?'.$query));
    }

    private function completeAt(Order $order, string $utc): void
    {
        DB::table('orders')->where('id', $order->id)->update(['completed_at' => $utc]);
    }

    // Trend ───────────────────────────────────────────────────────────────

    public function test_bucket_is_chosen_by_period_length(): void
    {
        $bucket = fn (ReportPeriod $p) => FactoryAnalytics::defaultBucket($p);
        $custom = fn (string $from, string $to) => ReportPeriod::custom(ReportPeriod::date($from), ReportPeriod::date($to));

        $this->assertSame('day', $bucket(ReportPeriod::containing(ReportPeriodType::TODAY, ReportPeriod::date('2026-09-27'))));
        $this->assertSame('day', $bucket(ReportPeriod::containing(ReportPeriodType::MONTH, ReportPeriod::date('2026-08-27'))));  // 31 days
        $this->assertSame('day', $bucket($custom('2026-01-01', '2026-01-31')));
        $this->assertSame('week', $bucket($custom('2026-01-01', '2026-02-01')));                                                   // 32 days
        $this->assertSame('week', $bucket(ReportPeriod::containing(ReportPeriodType::QUARTER, ReportPeriod::date('2026-08-01')))); // 92 days
        $this->assertSame('month', $bucket($custom('2026-01-01', '2026-04-03')));                                                  // 93 days
        $this->assertSame('month', $bucket(ReportPeriod::containing(ReportPeriodType::YEAR, ReportPeriod::date('2026-08-01'))));
    }

    public function test_buckets_cover_the_period_exactly_with_zeros(): void
    {
        $factory = Factory::factory()->create();

        // Q3 2026 starts on a Wednesday and ends on a Wednesday: first and last weeks are clipped.
        $q3 = $this->analytics($factory, 'trend', 'period=quarter&date=2026-08-15')['trend'];
        $this->assertSame('week', $q3['bucket']);
        $this->assertSame(['2026-07-01', '2026-07-05'], [$q3['series'][0]['bucket_start'], $q3['series'][0]['bucket_end']]);
        $this->assertSame(['2026-07-06', '2026-07-12'], [$q3['series'][1]['bucket_start'], $q3['series'][1]['bucket_end']]);
        $last = end($q3['series']);
        $this->assertSame(['2026-09-28', '2026-09-30'], [$last['bucket_start'], $last['bucket_end']]);
        $this->assertCount(14, $q3['series']);
        foreach ($q3['series'] as $i => $b) {
            if ($i > 0) {
                $this->assertSame(CarbonImmutable::parse($q3['series'][$i - 1]['bucket_end'])->addDay()->format('Y-m-d'), $b['bucket_start']);
            }
            $this->assertSame(['gross_revenue' => 0, 'refunds' => 0, 'net_revenue' => 0, 'expenses' => 0, 'operating_result' => 0,
                'orders_completed' => 0, 'billed_order_value' => 0], array_diff_key($b, array_flip(['bucket_start', 'bucket_end'])));
        }

        $year = $this->analytics($factory, 'trend', 'period=year&date=2028-05-05')['trend'];
        $this->assertSame('month', $year['bucket']);
        $this->assertCount(12, $year['series']);
        $this->assertSame(['2028-02-01', '2028-02-29'], [$year['series'][1]['bucket_start'], $year['series'][1]['bucket_end']]);

        $month = $this->analytics($factory, 'trend', 'period=month&date=2026-02-10')['trend'];
        $this->assertSame(['day', 28], [$month['bucket'], count($month['series'])]);

        $custom = $this->analytics($factory, 'trend', 'from=2026-01-15&to=2026-04-20')['trend'];
        $this->assertSame(['month', '2026-01-15', '2026-01-31', '2026-04-01', '2026-04-20'],
            [$custom['bucket'], $custom['series'][0]['bucket_start'], $custom['series'][0]['bucket_end'], end($custom['series'])['bucket_start'], end($custom['series'])['bucket_end']]);
    }

    public function test_bucket_override_is_limited_to_62_points(): void
    {
        $factory = Factory::factory()->create();

        $this->assertCount(53, $this->analytics($factory, 'trend', 'period=year&date=2026-05-05&bucket=week')['trend']['series']);   // 2026 has 53 Monday-weeks
        $this->assertCount(1, $this->analytics($factory, 'trend', 'period=today&bucket=month')['trend']['series']);
        $this->assertCount(31, $this->analytics($factory, 'trend', 'period=month&date=2026-08-05&bucket=day')['trend']['series']);
        $this->assertCount(62, $this->analytics($factory, 'trend', 'from=2026-01-01&to=2026-03-03&bucket=day')['trend']['series']);

        foreach (['period=quarter&date=2026-08-01&bucket=day', 'from=2026-01-01&to=2026-03-04&bucket=day', 'period=month&bucket=hour'] as $query) {
            $this->assertApiError($this->asOwnerOf($factory)->getJson(self::URL.'trend?'.$query), 422);
        }
    }

    public function test_trend_puts_money_in_its_bucket_and_reconciles_with_the_dashboard(): void
    {
        $catalog = $this->factoryWithCatalog();
        $factory = $catalog['factory'];
        $order = $this->pricedOrder($catalog, complete: true);
        $this->completeAt($order, '2026-09-06 19:00:00');                            // 09-07 in Tashkent
        $this->ledgerRow($order, 100_000, '2026-08-31 18:59:59');                    // 08-31 (outside September)
        $this->ledgerRow($order, 60_000, '2026-08-31 19:00:00');                     // 09-01
        $this->ledgerRow($order, 29_980, '2026-09-14 10:00:00');                     // 09-14
        $cancelled = $this->closedPaidOrder($catalog, 10_000);
        $this->ledgerRow($cancelled, 4_000, '2026-09-30 18:59:59', PaymentType::REFUND);  // 09-30
        foreach ([PaymentStatus::PENDING, PaymentStatus::FAILED, PaymentStatus::CANCELLED] as $status) {
            $this->ledgerRow($order, 7_777, '2026-09-14 11:00:00', status: $status);    // never money
        }
        ExpenseFactory::new()->for($factory)->create(['amount' => 70_000, 'spent_on' => '2026-09-01']);
        ExpenseFactory::new()->for($factory)->create(['amount' => 5_000, 'spent_on' => '2026-09-30']);
        ExpenseFactory::new()->for($factory)->create(['amount' => 9_999, 'spent_on' => '2026-09-30'])->delete();
        // RecordPayment / RecordRefund rows of the fixtures land "now"; pin them outside September.
        DB::table('payments')->where('factory_id', $factory->id)->where('amount', 10_000)->update(['paid_at' => '2026-10-15 05:00:00']);
        DB::table('orders')->where('id', $cancelled->id)->update(['cancelled_at' => '2026-10-15 05:00:00']);

        $trend = $this->analytics($factory, 'trend', 'period=month&date=2026-09-10')['trend'];
        $day = fn (string $date) => collect($trend['series'])->firstWhere('bucket_start', $date);

        $this->assertSame([60_000, 0, 70_000, -10_000], [$day('2026-09-01')['gross_revenue'], $day('2026-09-01')['refunds'], $day('2026-09-01')['expenses'], $day('2026-09-01')['operating_result']]);
        $this->assertSame([1, 189_980], [$day('2026-09-07')['orders_completed'], $day('2026-09-07')['billed_order_value']]);
        $this->assertSame(29_980, $day('2026-09-14')['net_revenue']);
        $this->assertSame([4_000, -4_000, 5_000, -9_000], [$day('2026-09-30')['refunds'], $day('2026-09-30')['net_revenue'], $day('2026-09-30')['expenses'], $day('2026-09-30')['operating_result']]);

        // Σ buckets = totals = the dashboard for the same period.
        $d = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/dashboard?period=month&date=2026-09-10'))['dashboard'];
        foreach (['gross_revenue' => 'cash_collected', 'refunds' => 'refunds', 'net_revenue' => 'net_cash', 'expenses' => 'expenses',
            'operating_result' => 'operating_result', 'billed_order_value' => 'billed_order_value'] as $field => $metric) {
            $this->assertSame($d[$metric], array_sum(array_column($trend['series'], $field)), $field);
            $this->assertSame($d[$metric], $trend['totals'][$field], $field);
        }
        $this->assertSame($d['orders']['completed'], array_sum(array_column($trend['series'], 'orders_completed')));

        // Weekly buckets over the same data reconcile too.
        $weekly = $this->analytics($factory, 'trend', 'period=month&date=2026-09-10&bucket=week')['trend'];
        $this->assertSame($trend['totals'], $weekly['totals']);
        $this->assertSame($d['net_cash'], array_sum(array_column($weekly['series'], 'net_revenue')));
    }

    // Services ────────────────────────────────────────────────────────────

    public function test_service_figures_reconcile_with_billed_value(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-27 05:00:00', 'UTC'));
        $catalog = $this->factoryWithCatalog();
        $factory = $catalog['factory'];

        $this->pricedOrder($catalog, complete: true);          // wash 12.915 m² 154,980 + disinfection 20,000 (child) + delivery 15,000
        $this->pricedOrder($catalog, complete: true);
        $blanket = $this->discountedBlanketOrder($catalog);   // 2 blankets 70,000 − 10% = 63,000
        $measuring = $this->pricedOrder($catalog);             // measuring: not completed
        // Defensive: only the completed status counts, whatever completed_at says.
        DB::table('orders')->where('id', $measuring->id)->update(['completed_at' => '2026-09-27 04:00:00']);
        // Completed at 00:00 on 09-28 in Tashkent: the next day, never "today".
        $tomorrow = $this->pricedOrder($catalog, complete: true);
        $this->completeAt($tomorrow, '2026-09-27 19:00:00');
        $this->closedPaidOrder($catalog, 5_000);               // cancelled: never counted
        $this->pricedOrder($this->factoryWithCatalog(), complete: true);  // another factory

        $s = $this->analytics($factory, 'services', 'period=today')['services'];

        $this->assertSame([
            ['service_id' => $catalog['wash']->id, 'service_name' => 'Carpet washing', 'pricing_unit' => 'sqm', 'orders' => 2, 'items' => 2, 'quantity' => '25.8300', 'amount' => 309_960, 'share_bp' => 6889],
            ['service_id' => $catalog['blanket']->id, 'service_name' => 'Blanket washing', 'pricing_unit' => 'piece', 'orders' => 1, 'items' => 1, 'quantity' => '2.0000', 'amount' => 70_000, 'share_bp' => 1556],
            ['service_id' => $catalog['disinfection']->id, 'service_name' => 'Disinfection', 'pricing_unit' => 'fixed', 'orders' => 2, 'items' => 2, 'quantity' => '2.0000', 'amount' => 40_000, 'share_bp' => 889],
            ['service_id' => $catalog['delivery']->id, 'service_name' => 'Delivery', 'pricing_unit' => 'fixed', 'orders' => 2, 'items' => 2, 'quantity' => '2.0000', 'amount' => 30_000, 'share_bp' => 667],
        ], $s['items']);
        $this->assertSame(['items_amount' => 449_960, 'billed_order_value' => 442_960, 'order_adjustments' => -7_000], $s['totals']);

        // Σ amounts + adjustments = billed = the dashboard's billed value; shares ≈ 100 %.
        $this->assertSame($s['totals']['billed_order_value'], array_sum(array_column($s['items'], 'amount')) + $s['totals']['order_adjustments']);
        $this->assertSame($s['totals']['billed_order_value'], $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/dashboard'))['dashboard']['billed_order_value']);
        // 6888.6 → 6889, 1555.7 → 1556, 888.97 → 889, 666.7 → 667 (half-up per row).
        $this->assertSame(10_001, array_sum(array_column($s['items'], 'share_bp')));
        $this->assertSame(1, $blanket->fresh()->status === OrderStatus::COMPLETED ? 1 : 0);

        // Two carpets on one order: one order, two items.
        $tomorrowRow = collect($this->analytics($factory, 'services', 'period=today&date=2026-09-28')['services']['items'])->firstWhere('service_id', $catalog['wash']->id);
        $this->assertSame([1, 1], [$tomorrowRow['orders'], $tomorrowRow['items']]);
        $double = $this->newOrder($factory);
        foreach (['3', '2'] as $length) {
            (new AddOrderItem)->handle($double, $catalog['wash'], length: $length, width: '2');
        }
        foreach ([OrderStatus::ACCEPTED, OrderStatus::RECEIVED, OrderStatus::MEASURING] as $status) {
            (new ChangeOrderStatus)->handle($double->fresh(), $status);
        }
        foreach ($double->fresh()->items as $item) {
            (new RecordMeasurement)->handle($item, $factory->owner, length: $item->estimated_length, width: $item->estimated_width);
        }
        (new FinalizeOrderPricing)->handle($double->fresh(), $factory->owner);
        app(OrderWorkflow::class)->confirmFinalPrice($double->fresh(), $factory->owner);
        foreach ([OrderStatus::WASHING, OrderStatus::DRYING, OrderStatus::READY, OrderStatus::COMPLETED] as $status) {
            (new ChangeOrderStatus)->handle($double->fresh(), $status);
        }
        $washRow = collect($this->analytics($factory, 'services', 'period=today')['services']['items'])->firstWhere('service_id', $catalog['wash']->id);
        $this->assertSame([3, 4, '35.8300'], [$washRow['orders'], $washRow['items'], $washRow['quantity']]);
    }

    public function test_services_of_an_empty_period_are_zero(): void
    {
        $catalog = $this->factoryWithCatalog();
        $empty = $this->analytics($catalog['factory'], 'services', 'period=today')['services'];
        $this->assertSame([], $empty['items']);
        $this->assertSame(['items_amount' => 0, 'billed_order_value' => 0, 'order_adjustments' => 0], $empty['totals']);

        $this->actAsTenant($catalog['factory']);
        $rows = (new FactoryAnalytics)->services($catalog['factory']->id, ReportPeriod::containing(ReportPeriodType::TODAY, ReportPeriod::today()));
        $this->assertSame([], $rows['items']);
    }

    private function discountedBlanketOrder(array $catalog): Order
    {
        $factory = $catalog['factory'];
        $order = $this->newOrder($factory);
        $item = (new AddOrderItem)->handle($order, $catalog['blanket'], quantity: '2');
        (new SetOrderDiscount)->handle($order->fresh(), DiscountType::PERCENT, 1000, $factory->owner);
        foreach ([OrderStatus::ACCEPTED, OrderStatus::RECEIVED, OrderStatus::MEASURING] as $status) {
            (new ChangeOrderStatus)->handle($order->fresh(), $status);
        }
        (new RecordMeasurement)->handle($item, $factory->owner, quantity: '2');
        (new FinalizeOrderPricing)->handle($order->fresh(), $factory->owner);
        app(OrderWorkflow::class)->confirmFinalPrice($order->fresh(), $factory->owner);
        foreach ([OrderStatus::WASHING, OrderStatus::DRYING, OrderStatus::READY, OrderStatus::COMPLETED] as $status) {
            (new ChangeOrderStatus)->handle($order->fresh(), $status);
        }

        return $order->fresh();
    }

    // Customers ───────────────────────────────────────────────────────────

    public function test_customer_figures_follow_their_definitions(): void
    {
        $catalog = $this->factoryWithCatalog();
        $factory = $catalog['factory'];
        $customer = fn (string $name) => FactoryCustomerFactory::new()->for($factory)->create(['name' => $name]);
        $at = function (Order $order, string $createdUtc, ?string $completedUtc = null) {
            DB::table('orders')->where('id', $order->id)->update(['created_at' => $createdUtc, 'completed_at' => $completedUtc ?? DB::raw('completed_at')]);
        };

        $returning = $customer('Returning');   // ordered in August and September
        $at($this->newOrder($factory, $returning), '2026-08-10 05:00:00');
        $at($this->pricedOrder($catalog, $returning, complete: true), '2026-09-05 05:00:00', '2026-09-06 05:00:00');
        $fresh = $customer('Fresh');           // first order in September, still owes
        $at($this->pricedOrder($catalog, $fresh), '2026-08-31 19:00:00');   // 09-01 00:00 Tashkent
        $late = $customer('Late');              // first order on 08-31 23:59:59 Tashkent: August
        $at($this->newOrder($factory, $late), '2026-08-31 18:59:59');
        $gone = $customer('Gone');              // cancelled order in September still makes them active
        $cancelled = $this->newOrder($factory, $gone);
        (new ChangeOrderStatus)->handle($cancelled, OrderStatus::CANCELLED, note: 'Test reason');
        $at($cancelled, '2026-09-20 05:00:00');
        FactoryCustomerFactory::new()->for($this->factoryWithCatalog()['factory'])->create();  // another factory

        $c = $this->analytics($factory, 'customers', 'period=month&date=2026-09-10')['customers'];
        // with_balance: Fresh (measuring) and Returning (completed, unpaid) — point in time.
        $this->assertSame(['active' => 3, 'new' => 2, 'returning' => 1, 'with_balance' => 2],
            array_intersect_key($c, array_flip(['active', 'new', 'returning', 'with_balance'])));
        $this->assertSame([['factory_customer_id' => $returning->id, 'name' => 'Returning', 'phone' => $returning->phone, 'orders' => 1, 'billed' => 189_980]],
            $c['top_by_billed']);

        $august = $this->analytics($factory, 'customers', 'period=month&date=2026-08-10')['customers'];
        $this->assertSame(['active' => 2, 'new' => 2, 'returning' => 0], array_intersect_key($august, array_flip(['active', 'new', 'returning'])));
        $this->assertSame([], $august['top_by_billed']);
    }

    public function test_top_customers_are_ranked_limited_and_need_customers_view(): void
    {
        $catalog = $this->factoryWithCatalog();
        $factory = $catalog['factory'];
        $customers = collect(range(1, 12))->map(fn ($i) => FactoryCustomerFactory::new()->for($factory)->create(['name' => "Customer {$i}"]));
        foreach ($customers as $i => $c) {
            $this->pricedOrder($catalog, $c, complete: true);
            if ($i % 3 === 0) {
                $this->pricedOrder($catalog, $c, complete: true);    // customers 1, 4, 7, 10 billed twice
            }
        }

        $top = $this->analytics($factory, 'customers', 'period=today')['customers']['top_by_billed'];
        $this->assertCount(10, $top);
        $this->assertSame([$customers[0]->id, $customers[3]->id, $customers[6]->id, $customers[9]->id], array_column(array_slice($top, 0, 4), 'factory_customer_id'));
        $this->assertSame([379_960, 2], [$top[0]['billed'], $top[0]['orders']]);
        // Ties are ordered by customer id.
        $this->assertSame([$customers[1]->id, $customers[2]->id], array_column(array_slice($top, 4, 2), 'factory_customer_id'));

        $analyticsOnly = $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::ANALYTICS_VIEW])->getJson(self::URL.'customers?period=today'))['customers'];
        $this->assertNull($analyticsOnly['top_by_billed']);
        $this->assertSame(12, $analyticsOnly['active']);
        $this->assertStringNotContainsString('Customer 1', json_encode($analyticsOnly));

        $both = $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::ANALYTICS_VIEW, Permission::CUSTOMERS_VIEW])->getJson(self::URL.'customers?period=today'))['customers'];
        $this->assertSame($top, $both['top_by_billed']);
    }

    // Access, isolation, cost ─────────────────────────────────────────────

    public function test_analytics_need_analytics_view(): void
    {
        $factory = Factory::factory()->create();

        foreach (['trend', 'services', 'customers'] as $path) {
            $this->assertApiError($this->asEmployeeOf($factory, [Permission::REPORTS_VIEW, Permission::CUSTOMERS_VIEW, Permission::PAYMENTS_VIEW])->getJson(self::URL.$path), 403);
            $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::ANALYTICS_VIEW])->getJson(self::URL.$path));
            $this->assertApiError($this->anonymous()->getJson(self::URL.$path), 401);
            $this->assertApiError($this->asOwnerOf($factory)->getJson(self::URL.$path.'?period=week&from=2026-01-01&to=2026-01-02'), 422);
        }
    }

    public function test_another_factorys_data_never_appears(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-27 05:00:00', 'UTC'));
        $mine = Factory::factory()->create();
        $other = $this->factoryWithCatalog();
        $order = $this->pricedOrder($other, complete: true);
        $this->ledgerRow($order, 50_000, '2026-09-27 04:00:00');
        ExpenseFactory::new()->for($other['factory'])->create(['category' => ExpenseCategory::RENT, 'amount' => 9_000, 'spent_on' => '2026-09-27']);

        $trend = $this->analytics($mine, 'trend', 'period=year')['trend'];
        $this->assertSame(0, $trend['totals']['gross_revenue'] + $trend['totals']['expenses'] + $trend['totals']['billed_order_value']);
        $this->assertSame([], $this->analytics($mine, 'services', 'period=year')['services']['items']);
        $c = $this->analytics($mine, 'customers', 'period=year')['customers'];
        $this->assertSame([0, 0, []], [$c['active'], $c['with_balance'], $c['top_by_billed']]);

        // The other factory does see its own.
        $this->assertSame(50_000, $this->analytics($other['factory'], 'trend', 'period=year')['trend']['totals']['gross_revenue']);
    }

    public function test_query_counts_do_not_grow_with_data(): void
    {
        $catalog = $this->factoryWithCatalog();
        $factory = $catalog['factory'];
        $count = function (string $path) use ($factory): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->analytics($factory, $path, 'period=year');
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $this->pricedOrder($catalog, complete: true);
        $before = array_map($count, ['trend', 'services', 'customers']);
        foreach (range(1, 3) as $i) {
            $this->pricedOrder($catalog, FactoryCustomerFactory::new()->for($factory)->create(), complete: true);
            $this->closedPaidOrder($catalog, 1_000 * $i);
            ExpenseFactory::new()->for($factory)->create(['spent_on' => now()->format('Y-m-d')]);
        }
        $this->assertSame($before, array_map($count, ['trend', 'services', 'customers']));
    }
}
