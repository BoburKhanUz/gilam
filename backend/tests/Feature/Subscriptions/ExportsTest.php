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
use App\Support\ExcelExport;
use Carbon\CarbonImmutable;
use Database\Factories\ExpenseFactory;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use SimpleXMLElement;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsFinance;
use Tests\Concerns\BuildsSubscriptions;
use Tests\TestCase;
use ZipArchive;

/**
 * Excel exports (D6 / D7): the Phase 10 journal / expense list / dashboard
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

    /** The download as the client receives it, saved to a file (deleted from the server once sent). */
    private function file(TestResponse $response): string
    {
        $response->assertOk();
        $this->assertSame(ExcelExport::CONTENT_TYPE, $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=', (string) $response->headers->get('Content-Disposition'));
        $served = $response->baseResponse->getFile()->getPathname();
        ob_start();
        $response->baseResponse->sendContent();
        $body = (string) ob_get_clean();
        $this->assertFileDoesNotExist($served);
        $path = tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, $body);

        return $path;
    }

    /** One XML part of the downloaded workbook. */
    private function part(TestResponse $response, string $name = 'xl/worksheets/sheet1.xml'): string
    {
        $path = $this->file($response);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $xml = $zip->getFromName($name);
        $zip->close();
        unlink($path);
        $this->assertIsString($xml);

        return $xml;
    }

    /** @return list<list<mixed>> every row after the header; numbers and dates typed as in the sheet */
    private function sheet(TestResponse $response, array $header): array
    {
        $path = $this->file($response);
        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_pad($row->toArray(), count($header), '');
            }
        }
        $reader->close();
        unlink($path);
        $this->assertSame($header, array_shift($rows));

        return $rows;
    }

    /** @return array{0: list<list<mixed>>, 1: array<string, int>} the journal's rows and its totals (label => amount) */
    private function payments(TestResponse $response, array $header = self::PAYMENT_HEADER): array
    {
        $rows = $this->sheet($response, $header);

        return [array_slice($rows, 0, -3), array_column(array_slice($rows, -3), 7, 6)];
    }

    private const PAYMENT_HEADER = ['ID', 'Sana', 'Buyurtma', 'Mijoz', 'Turi', 'Toʻlov usuli', 'Holati', 'Summa, soʻm', 'Chek raqami'];

    private const EXPENSE_HEADER = ['ID', 'Sana', 'Turi', 'Summa, soʻm', 'Izoh', 'Kim kiritgan', 'Kiritilgan vaqti'];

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
        [$rows, $totals] = $this->payments($this->asOwnerOf($factory)->get(self::URL.'payments?'.$query));

        $this->assertSame(array_column($journal['items'], 'id'), array_column($rows, 0));
        $this->assertSame(array_column($journal['items'], 'amount'), array_column($rows, 7));
        $completed = array_filter($rows, fn ($r) => $r[6] === 'Yakunlangan');
        $net = array_sum(array_map(fn ($r) => ($r[4] === 'Qaytarish' ? -1 : 1) * $r[7], $completed));
        $this->assertSame(['Qabul qilindi' => 100_000, 'Qaytarildi' => 30_000, 'Sof tushum' => $net], $totals);
        $this->assertSame($journal['totals']['net'], $net);
        $this->assertSame(70_000, $net);
        $this->assertSame('Oʻgʻiloy Тошматова', $rows[0][3]);
        $this->assertSame($order->order_number, $rows[0][2]);

        [$filtered, $totals] = $this->payments($this->asOwnerOf($factory)->get(self::URL.'payments?'.$query.'&type=refund'));
        $this->assertSame(['Qabul qilindi' => 0, 'Qaytarildi' => 30_000, 'Sof tushum' => -30_000], $totals);
        $this->assertSame([['Qaytarish', 30_000]], array_map(fn ($r) => [$r[4], $r[7]], $filtered));
        $this->assertSame('payments_2026-10-01_2026-10-31.xlsx', str_replace(['attachment; filename=', '"'], '', $this->asOwnerOf($factory)->get(self::URL.'payments?'.$query)->headers->get('Content-Disposition')));
    }

    public function test_period_boundaries_and_times_are_in_the_business_timezone(): void
    {
        $factory = Factory::factory()->create();
        $order = $this->orderFor($factory);
        $this->ledgerRow($order, 11_000, '2026-09-30 18:59:59'); // 23:59:59 on 30 Sep in Tashkent
        $this->ledgerRow($order, 22_000, '2026-09-30 19:00:00'); // 00:00:00 on 1 Oct in Tashkent

        [$october] = $this->payments($this->asOwnerOf($factory)->get(self::URL.'payments?period=custom&from=2026-10-01&to=2026-10-01'));
        $this->assertSame([['2026-10-01 00:00:00', 22_000]], array_map(fn ($r) => [$r[1]->format('Y-m-d H:i:s'), $r[7]], $october));

        [$september] = $this->payments($this->asOwnerOf($factory)->get(self::URL.'payments?period=custom&from=2026-09-30&to=2026-09-30'));
        $this->assertSame([['2026-09-30 23:59:59', 11_000]], array_map(fn ($r) => [$r[1]->format('Y-m-d H:i:s'), $r[7]], $september));
    }

    public function test_a_time_is_written_exactly(): void
    {
        $factory = Factory::factory()->create();
        $this->ledgerRow($this->orderFor($factory), 10_000, '2026-10-03 09:00:00'); // 14:00 in Tashkent

        $precision = ini_get('precision');
        $xml = $this->part($this->asOwnerOf($factory)->get(self::URL.'payments'));

        $this->assertSame(1, preg_match('~<c r="B2"[^>]*><v>([^<]+)</v>~', $xml, $m));
        $this->assertSame(46298 + 14 / 24, (float) $m[1]); // not a moment before it, which shows as 13:59
        $this->assertSame($precision, ini_get('precision'));
    }

    public function test_an_empty_export_has_only_the_header_and_zero_totals_and_no_period_means_all_time(): void
    {
        $factory = Factory::factory()->create();
        $this->assertSame([[], ['Qabul qilindi' => 0, 'Qaytarildi' => 0, 'Sof tushum' => 0]], $this->payments($this->asOwnerOf($factory)->get(self::URL.'payments')));
        $this->assertSame([['Jami', 0]], array_map(fn ($r) => [$r[2], $r[3]], $this->sheet($this->asOwnerOf($factory)->get(self::URL.'expenses'), self::EXPENSE_HEADER)));
        $this->assertSame('attachment; filename="payments_all.xlsx"', $this->asOwnerOf($factory)->get(self::URL.'payments')->headers->get('Content-Disposition'));
        $this->assertApiError($this->asOwnerOf($factory)->getJson(self::URL.'payments?period=custom&from=2026-10-05&to=2026-10-01'), 422);
    }

    public function test_a_large_export_has_every_row_in_bounded_queries(): void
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
        $this->asOwnerOf($factory);
        $queries = 0;
        DB::listen(function ($query) use (&$queries) {
            $queries += (int) preg_match('/from "(payments|orders|factory_customers)"/', $query->sql);
        });
        [$lines] = $this->payments($this->get(self::URL.'payments'));

        $this->assertCount(1_234, $lines);
        $this->assertSame(array_sum(array_column($rows, 'amount')), array_sum(array_column($lines, 7)));
        $this->assertSame(2_233, $lines[0][7]); // newest first
        // 3 chunks × (rows + orders + customers) + the terminating empty chunk + the totals.
        $this->assertLessThanOrEqual(11, $queries);
        // The whole file shares a handful of cell styles (a workbook may hold about 64 000).
        $this->assertLessThan(20, (int) simplexml_load_string($this->part($this->get(self::URL.'payments'), 'xl/styles.xml'))->cellXfs['count']);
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
        $rows = $this->sheet($this->asOwnerOf($factory)->get(self::URL.'expenses?'.$query), self::EXPENSE_HEADER);
        $total = array_pop($rows);

        $this->assertSame(array_column($list['items'], 'id'), array_column($rows, 0));
        $this->assertSame($list['totals']['amount'], array_sum(array_column($rows, 3)));
        $this->assertSame(['Jami', $list['totals']['amount']], array_slice($total, 2, 2));
        $this->assertSame(3_180_000, $list['totals']['amount']);
        $this->assertSame('2026-10-01', $rows[1][1]->format('Y-m-d'));
        $this->assertSame(['Suv', 180_000, 'Suv, oktabr', $factory->owner->name], array_slice($rows[1], 2, 4));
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
        $rows = $this->sheet($this->asOwnerOf($factory)->get(self::URL.'report?'.$query), ['Koʻrsatkich', 'Qiymat']);
        $sections = [];
        $section = null;
        foreach ($rows as [$label, $value]) {
            if (in_array($label, __('exports.report.sections', [], 'uz'), true)) {
                $section = $label;
            } else {
                $sections[$section][$label] = $value;
            }
        }

        $this->assertSame(['Boshlanishi' => '01.10.2026', 'Tugashi' => '31.10.2026'], $sections['Davr']);
        $this->assertSame([
            'Yakunlangan buyurtmalar summasi' => $dashboard['billed_order_value'],
            'Oʻrtacha buyurtma' => '', // no completed order: an empty cell, not 0
            'Qabul qilingan pul' => 120_000,
            'Qaytarilgan' => 20_000,
            'Sof tushum' => 100_000,
            'Xarajatlar' => 45_000,
            'Natija (sof tushum − xarajatlar)' => 55_000,
        ], $sections['Pul, soʻm']);
        $this->assertSame([$dashboard['net_cash'], $dashboard['operating_result']], [100_000, 55_000]);
        $this->assertSame([...array_values($dashboard['orders']), (float) $dashboard['area_washed_sqm']],
            array_map(fn ($v, $k) => str_contains($k, 'm²') ? (float) $v : $v, $sections['Buyurtmalar'], array_keys($sections['Buyurtmalar'])));
        $this->assertSame(120_000, $sections['Toʻlov usullari boʻyicha, soʻm']['Karta: qabul qilindi']);
        $this->assertSame(-20_000, $sections['Toʻlov usullari boʻyicha, soʻm']['Naqd: sof tushum']);
        $this->assertSame(['Suv' => 45_000], $sections['Xarajatlar turlari boʻyicha, soʻm']);
        $this->assertSame([...array_values($dashboard['receivables']), ...array_values($dashboard['credits'])], array_values($sections['Qarz va ortiqcha toʻlov, hozir']));
        $this->assertSame(array_values($dashboard['pipeline']), array_values($sections['Jarayondagi buyurtmalar, hozir']));
    }

    // Labels ────────────────────────────────────────────────────────────

    public function test_labels_follow_the_app_language(): void
    {
        $factory = Factory::factory()->create();
        $this->ledgerRow($this->orderFor($factory), 10_000, '2026-10-02 10:00:00');

        $russian = ['ID', 'Дата', 'Заказ', 'Клиент', 'Тип', 'Способ оплаты', 'Статус', 'Сумма, сум', 'Номер чека'];
        [$rows, $totals] = $this->payments($this->asOwnerOf($factory)->withHeader('Accept-Language', 'ru')->get(self::URL.'payments'), $russian);
        $this->assertSame(['Оплата', 'Наличные', 'Завершена'], array_slice($rows[0], 4, 3));
        $this->assertSame(['Получено', 'Возвращено', 'Чистое поступление'], array_keys($totals));

        $this->sheet($this->asOwnerOf($factory)->withHeader('Accept-Language', 'en')->get(self::URL.'payments'), self::PAYMENT_HEADER);
    }

    public function test_every_value_has_a_label_in_both_languages(): void
    {
        $this->assertSame(array_keys(Arr::dot(__('exports', [], 'uz'))), array_keys(Arr::dot(__('exports', [], 'ru'))));
        foreach (['types' => PaymentType::cases(), 'methods' => PaymentMethod::cases(), 'statuses' => PaymentStatus::cases(), 'categories' => ExpenseCategory::cases()] as $group => $cases) {
            $this->assertSame(array_column($cases, 'value'), array_keys(__('exports.'.$group, [], 'uz')), $group);
        }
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

    public function test_text_that_a_spreadsheet_would_run_stays_text(): void
    {
        $factory = Factory::factory()->create();
        $dangers = ['=cmd|\' /C calc\'!A0', '=HYPERLINK("x")', '+1', '-1+2', '@SUM(A1)'];
        foreach ($dangers as $i => $name) {
            $this->ledgerRow($this->orderFor($factory, $name), 10_000, '2026-10-0'.($i + 1).' 10:00:00');
        }

        $xml = $this->part($this->asOwnerOf($factory)->get(self::URL.'payments'));

        $this->assertDoesNotMatchRegularExpression('/<f[ >]/', $xml);
        foreach ($dangers as $name) {
            $this->assertMatchesRegularExpression('~<c [^>]*t="inlineStr"[^>]*><is><t[^>]*>'.preg_quote(htmlspecialchars($name, ENT_COMPAT), '~').'</t>~', $xml);
        }
    }

    public function test_the_header_is_frozen_every_column_has_a_width_and_a_print_fits_the_page(): void
    {
        $xml = $this->part($this->asOwnerOf(Factory::factory()->create())->get(self::URL.'payments'));

        $this->assertMatchesRegularExpression('/<pageSetup [^>]*orientation="landscape"/', $xml);
        $this->assertMatchesRegularExpression('/<pageSetup [^>]*fitToWidth="1"/', $xml);
        $this->assertMatchesRegularExpression('/<pane [^>]*ySplit="1"[^>]*state="frozen"/', $xml);
        $this->assertSame(count(self::PAYMENT_HEADER), array_sum(array_map(
            fn (SimpleXMLElement $c) => (int) $c['max'] - (int) $c['min'] + 1, iterator_to_array(simplexml_load_string($xml)->cols->col, false))));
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
            $body = $this->part($this->asOwnerOf($mine)->get(self::URL.$path));
            $this->assertStringContainsString('<sheetData>', $body);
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
