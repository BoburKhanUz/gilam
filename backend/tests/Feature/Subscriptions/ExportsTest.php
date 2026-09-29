<?php

namespace Tests\Feature\Subscriptions;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\Permission;
use App\Models\Factory;
use App\Models\Order;
use App\Models\User;
use App\Support\CsvExport;
use Carbon\CarbonImmutable;
use Database\Factories\ExpenseFactory;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsFinance;
use Tests\Concerns\BuildsSubscriptions;
use Tests\TestCase;

/**
 * CSV exports (D6 / D7): the Phase 10 journal / expense list / dashboard
 * written as rows — reconciled here against those endpoints.
 */
class ExportsTest extends TestCase
{
    use ActsInOrganization, BuildsFinance, BuildsSubscriptions, RefreshDatabase;

    private const URL = '/api/v1/organization/exports/';

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-10-15 07:00:00');
        Carbon::setTestNow('2026-10-15 07:00:00');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return list<list<string>> rows without the header; asserts BOM and header */
    private function csv(TestResponse $response, array $header): array
    {
        $response->assertOk();
        $this->assertSame('text/csv; charset=UTF-8', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=', (string) $response->headers->get('Content-Disposition'));
        $body = $response->streamedContent();
        $this->assertStringStartsWith(CsvExport::BOM, $body);
        $lines = explode("\r\n", rtrim(substr($body, strlen(CsvExport::BOM)), "\r\n"));
        $this->assertSame($header, str_getcsv(array_shift($lines), ',', '"', ''));

        return array_map(fn (string $l) => str_getcsv($l, ',', '"', ''), $lines);
    }

    private const PAYMENT_HEADER = ['id', 'paid_at', 'order_number', 'customer', 'type', 'method', 'status', 'amount', 'reference'];

    private const EXPENSE_HEADER = ['id', 'spent_on', 'category', 'amount', 'description', 'created_by', 'created_at'];

    private function orderFor(Factory $factory, string $customer = 'Aziz Karimov'): Order
    {
        return $this->newOrder($factory, FactoryCustomerFactory::new()->for($factory)->create(['name' => $customer]));
    }

    // Payments ──────────────────────────────────────────────────────────

    public function test_payments_export_reconciles_with_the_journal_for_the_same_filter(): void
    {
        $factory = Factory::factory()->create();
        $order = $this->orderFor($factory, 'Oʻgʻiloy Тошматова');
        $this->ledgerRow($order, 100_000, '2026-10-02 10:00:00', method: PaymentMethod::CARD);
        $this->ledgerRow($order, 30_000, '2026-10-03 10:00:00', PaymentType::REFUND);
        $this->ledgerRow($order, 50_000, '2026-10-04 10:00:00', status: PaymentStatus::FAILED);
        $this->ledgerRow($order, 70_000, '2026-09-10 10:00:00');
        $query = 'period=month&date=2026-10-01';

        $journal = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/payments?per_page=100&'.$query));
        $rows = $this->csv($this->asOwnerOf($factory)->get(self::URL.'payments?'.$query), self::PAYMENT_HEADER);

        $this->assertSame(array_column($journal['items'], 'id'), array_map(fn ($r) => (int) $r[0], $rows));
        $this->assertSame(array_column($journal['items'], 'amount'), array_map(fn ($r) => (int) $r[7], $rows));
        $completed = array_filter($rows, fn ($r) => $r[6] === 'completed');
        $net = array_sum(array_map(fn ($r) => ($r[4] === 'refund' ? -1 : 1) * (int) $r[7], $completed));
        $this->assertSame($journal['totals']['net'], $net);
        $this->assertSame(70_000, $net);
        $this->assertSame('Oʻgʻiloy Тошматова', $rows[0][3]);
        $this->assertSame($order->order_number, $rows[0][2]);

        $filtered = $this->csv($this->asOwnerOf($factory)->get(self::URL.'payments?'.$query.'&type=refund'), self::PAYMENT_HEADER);
        $this->assertSame([['refund', '30000']], array_map(fn ($r) => [$r[4], $r[7]], $filtered));
        $this->assertSame('payments_2026-10-01_2026-10-31.csv', str_replace(['attachment; filename=', '"'], '', $this->asOwnerOf($factory)->get(self::URL.'payments?'.$query)->headers->get('Content-Disposition')));
    }

    public function test_period_boundaries_and_times_are_in_the_business_timezone(): void
    {
        $factory = Factory::factory()->create();
        $order = $this->orderFor($factory);
        $this->ledgerRow($order, 11_000, '2026-09-30 18:59:59'); // 23:59:59 on 30 Sep in Tashkent
        $this->ledgerRow($order, 22_000, '2026-09-30 19:00:00'); // 00:00:00 on 1 Oct in Tashkent

        $october = $this->csv($this->asOwnerOf($factory)->get(self::URL.'payments?period=custom&from=2026-10-01&to=2026-10-01'), self::PAYMENT_HEADER);
        $this->assertSame([['2026-10-01 00:00:00', '22000']], array_map(fn ($r) => [$r[1], $r[7]], $october));

        $september = $this->csv($this->asOwnerOf($factory)->get(self::URL.'payments?period=custom&from=2026-09-30&to=2026-09-30'), self::PAYMENT_HEADER);
        $this->assertSame([['2026-09-30 23:59:59', '11000']], array_map(fn ($r) => [$r[1], $r[7]], $september));
    }

    public function test_an_empty_export_has_only_the_header_and_no_period_means_all_time(): void
    {
        $factory = Factory::factory()->create();
        $this->assertSame([], $this->csv($this->asOwnerOf($factory)->get(self::URL.'payments'), self::PAYMENT_HEADER));
        $this->assertSame([], $this->csv($this->asOwnerOf($factory)->get(self::URL.'expenses'), self::EXPENSE_HEADER));
        $this->assertSame('attachment; filename="payments_all.csv"', $this->asOwnerOf($factory)->get(self::URL.'payments')->headers->get('Content-Disposition'));
        $this->assertApiError($this->asOwnerOf($factory)->getJson(self::URL.'payments?period=custom&from=2026-10-05&to=2026-10-01'), 422);
    }

    public function test_a_large_export_streams_every_row_in_bounded_queries(): void
    {
        $factory = Factory::factory()->create();
        $order = $this->orderFor($factory);
        $rows = [];
        for ($i = 0; $i < 1_234; $i++) {
            $rows[] = ['factory_id' => $factory->id, 'order_id' => $order->id, 'type' => 'payment', 'method' => 'cash', 'status' => 'pending',
                'amount' => 1_000 + $i, 'paid_at' => CarbonImmutable::parse('2026-10-01 00:00:00')->addMinutes($i), 'created_at' => now(), 'updated_at' => now()];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('payments')->insert($chunk);
        }
        $response = $this->asOwnerOf($factory)->get(self::URL.'payments');

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $lines = $this->csv($response, self::PAYMENT_HEADER);

        $this->assertCount(1_234, $lines);
        $this->assertSame(array_sum(array_column($rows, 'amount')), array_sum(array_map(fn ($r) => (int) $r[7], $lines)));
        $this->assertSame('2233', $lines[0][7]); // newest first
        // 3 chunks × (rows + orders + customers) + the terminating empty chunk.
        $this->assertLessThanOrEqual(12, $queries);
    }

    // Expenses and report ───────────────────────────────────────────────

    public function test_expenses_export_reconciles_with_the_expense_list(): void
    {
        $factory = Factory::factory()->create();
        ExpenseFactory::new()->for($factory)->create(['category' => ExpenseCategory::WATER, 'amount' => 180_000, 'spent_on' => '2026-10-01', 'description' => 'Suv, oktabr']);
        ExpenseFactory::new()->for($factory)->create(['category' => ExpenseCategory::RENT, 'amount' => 3_000_000, 'spent_on' => '2026-10-31']);
        ExpenseFactory::new()->for($factory)->create(['amount' => 5_000, 'spent_on' => '2026-11-01']);
        ExpenseFactory::new()->for($factory)->create(['amount' => 7_000, 'spent_on' => '2026-10-10'])->delete();
        $query = 'period=month&date=2026-10-20';

        $list = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/expenses?per_page=100&'.$query));
        $rows = $this->csv($this->asOwnerOf($factory)->get(self::URL.'expenses?'.$query), self::EXPENSE_HEADER);

        $this->assertSame(array_column($list['items'], 'id'), array_map(fn ($r) => (int) $r[0], $rows));
        $this->assertSame($list['totals']['amount'], array_sum(array_map(fn ($r) => (int) $r[3], $rows)));
        $this->assertSame(3_180_000, $list['totals']['amount']);
        $this->assertSame(['2026-10-01', 'water', '180000', 'Suv, oktabr', $factory->owner->name], array_slice($rows[1], 1, 5));
    }

    public function test_report_export_is_the_dashboard_of_the_same_period(): void
    {
        $factory = Factory::factory()->create();
        $order = $this->orderFor($factory);
        $this->ledgerRow($order, 120_000, '2026-10-02 10:00:00', method: PaymentMethod::CARD);
        $this->ledgerRow($order, 20_000, '2026-10-03 10:00:00', PaymentType::REFUND);
        ExpenseFactory::new()->for($factory)->create(['category' => ExpenseCategory::WATER, 'amount' => 45_000, 'spent_on' => '2026-10-05']);
        $query = 'period=month&date=2026-10-01';

        $dashboard = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/dashboard?'.$query))['dashboard'];
        $rows = $this->csv($this->asOwnerOf($factory)->get(self::URL.'report?'.$query), ['metric', 'value']);
        $metrics = array_column($rows, 1, 0);

        $this->assertSame('2026-10-01', $metrics['period.from']);
        $this->assertSame('Asia/Tashkent', $metrics['period.timezone']);
        foreach (['cash_collected', 'refunds', 'net_cash', 'expenses', 'operating_result', 'billed_order_value'] as $key) {
            $this->assertSame((string) $dashboard[$key], $metrics[$key], $key);
        }
        $this->assertSame('100000', $metrics['net_cash']);
        $this->assertSame('55000', $metrics['operating_result']);
        $this->assertSame((string) $dashboard['orders']['created'], $metrics['orders.created']);
        $this->assertSame((string) $dashboard['receivables']['outstanding'], $metrics['receivables.outstanding']);
        $this->assertSame('120000', $metrics['by_method.card.collected']);
        $this->assertSame('-20000', $metrics['by_method.cash.net']);
        $this->assertSame('45000', $metrics['expenses_by_category.water.amount']);
        $this->assertSame((string) $dashboard['pipeline']['new'], $metrics['pipeline_now.new']);
        $this->assertSame('', $metrics['average_order_value']);
    }

    public function test_report_export_follows_the_advanced_reports_rule(): void
    {
        $factory = Factory::factory()->create();
        $this->onPlan($factory, ['exports' => true, 'advanced_reports' => false]);

        $this->asOwnerOf($factory)->get(self::URL.'report?period=month')->assertOk();
        $this->assertApiError($this->asOwnerOf($factory)->getJson(self::URL.'report?period=year'), 403)
            ->assertJsonPath('feature', 'advanced_reports');
    }

    // Security ──────────────────────────────────────────────────────────

    public function test_text_that_a_spreadsheet_would_run_is_neutralized(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", CsvExport::cell('=HYPERLINK("x")'));
        foreach (['+1', '-1+2', '@SUM(A1)', "\tx", "\rx"] as $danger) {
            $this->assertSame("'".$danger, CsvExport::cell($danger));
        }
        $this->assertSame('-20000', CsvExport::cell(-20000));
        $this->assertSame('Aziz', CsvExport::cell('Aziz'));
        $this->assertSame('', CsvExport::cell(null));

        $factory = Factory::factory()->create();
        $this->ledgerRow($this->orderFor($factory, '=cmd|\' /C calc\'!A0'), 10_000, '2026-10-02 10:00:00');
        $rows = $this->csv($this->asOwnerOf($factory)->get(self::URL.'payments'), self::PAYMENT_HEADER);
        $this->assertStringStartsWith("'=", $rows[0][3]);
    }

    public function test_exports_need_the_view_permission_and_the_exports_feature(): void
    {
        $this->seedPermissions();
        $factory = Factory::factory()->create();

        foreach (['payments' => Permission::PAYMENTS_VIEW, 'expenses' => Permission::EXPENSES_VIEW, 'report' => Permission::REPORTS_VIEW] as $path => $permission) {
            $response = $this->asEmployeeOf($factory)->getJson(self::URL.$path);
            $this->assertApiError($response, 403);
            $this->assertNull($response->json('code'));
            $this->asEmployeeOf($factory, [$permission])->get(self::URL.$path)->assertOk();
        }

        $this->onPlan($factory, ['analytics' => true, 'exports' => false]);
        foreach (['payments', 'expenses', 'report'] as $path) {
            $this->assertApiError($this->asOwnerOf($factory)->getJson(self::URL.$path), 403)
                ->assertJsonPath('code', 'feature_not_in_plan')
                ->assertJsonPath('feature', 'exports');
        }

        $this->anonymous();
        $this->assertApiError($this->getJson(self::URL.'payments'), 401);
        $this->assertApiError($this->signedInAs(User::factory()->customer()->create())->getJson(self::URL.'payments'), 403);
    }

    public function test_an_export_never_contains_another_factorys_rows(): void
    {
        $mine = Factory::factory()->create();
        $other = Factory::factory()->create();
        $this->ledgerRow($this->orderFor($mine, 'Mine'), 10_000, '2026-10-02 10:00:00');
        $this->ledgerRow($this->orderFor($other, 'Theirs'), 99_000, '2026-10-02 10:00:00');
        ExpenseFactory::new()->for($other)->create(['amount' => 77_000, 'description' => 'Theirs']);

        foreach (['payments', 'expenses', 'report?period=month'] as $path) {
            $body = $this->asOwnerOf($mine)->get(self::URL.$path)->streamedContent();
            $this->assertStringNotContainsString('Theirs', $body);
            $this->assertStringNotContainsString('99000', $body);
            $this->assertStringNotContainsString('77000', $body);
        }
    }

    public function test_exports_are_rate_limited_per_user(): void
    {
        $factory = Factory::factory()->create();
        $this->asOwnerOf($factory);
        for ($i = 0; $i < 10; $i++) {
            $this->get(self::URL.'expenses')->assertOk();
        }
        $this->assertApiError($this->getJson(self::URL.'expenses'), 429);
    }
}
