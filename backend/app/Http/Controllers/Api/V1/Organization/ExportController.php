<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Expenses\ExpenseJournal;
use App\Domain\Reports\FactoryDashboard;
use App\Domain\Reports\PaymentJournal;
use App\Domain\Reports\ReportPeriod;
use App\Domain\Subscriptions\AdvancedReports;
use App\Domain\Subscriptions\SubscriptionEntitlements;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\DashboardRequest;
use App\Http\Requests\Api\V1\Organization\ExportExpensesRequest;
use App\Http\Requests\Api\V1\Organization\ExportPaymentsRequest;
use App\Models\Expense;
use App\Models\Payment;
use App\Support\ExcelExport;
use App\Support\ExcelRow;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Generator;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Excel exports (decisions D6 / D7; SUBSCRIPTION_SAAS.md §12). Each one is the
 * Phase 10 list / report of the same filter — PaymentJournal, ExpenseJournal,
 * FactoryDashboard — written as rows, with that list's own totals below: no
 * figure is computed here. Labels follow Accept-Language (uz, ru). Needs the
 * underlying view permission and the plan's `exports` feature (routes).
 */
class ExportController extends Controller
{
    private const CHUNK = 500;

    public function payments(ExportPaymentsRequest $request, TenantContext $context): BinaryFileResponse
    {
        $locale = self::locale($request);
        $period = $request->reportPeriod(defaultToday: false);
        $query = fn () => PaymentJournal::query($context->factoryId(), $period, $request->validated('method'), $request->validated('type'));

        $rows = function () use ($query, $locale): Generator {
            foreach (PaymentJournal::ordered($query())->with('order.factoryCustomer')->lazy(self::CHUNK) as $p) {
                /** @var Payment $p */
                yield [
                    $p->id,
                    self::local($p->paid_at),
                    $p->order?->order_number,
                    $p->order?->factoryCustomer?->name,
                    self::label('types.'.$p->type->value, $locale),
                    self::label('methods.'.$p->method->value, $locale),
                    self::label('statuses.'.$p->status->value, $locale),
                    $p->amount,
                    $p->reference,
                ];
            }
            $totals = PaymentJournal::totals($query());
            foreach (['payments', 'refunds', 'net'] as $key) {
                yield new ExcelRow([null, null, null, null, null, null, self::label('totals.'.$key, $locale), $totals[$key], null]);
            }
        };

        return ExcelExport::download(self::filename('payments', $period), self::label('sheets.payments', $locale), self::columns($locale, [
            'id' => [9, ExcelExport::PLAIN],
            'paid_at' => [18, ExcelExport::DATE_TIME],
            'order_number' => [18],
            'customer' => [28],
            'type' => [12],
            'method' => [20],
            'status' => [20],
            'amount' => [16],
            'reference' => [24],
        ]), $rows());
    }

    public function expenses(ExportExpensesRequest $request, TenantContext $context): BinaryFileResponse
    {
        $locale = self::locale($request);
        $period = $request->reportPeriod(defaultToday: false);
        $query = fn () => ExpenseJournal::query($context->factoryId(), $period, $request->validated('category'));

        $rows = function () use ($query, $locale): Generator {
            foreach (ExpenseJournal::ordered($query())->with('creator')->lazy(self::CHUNK) as $e) {
                /** @var Expense $e */
                yield [
                    $e->id,
                    $e->spent_on,
                    self::label('categories.'.$e->category->value, $locale),
                    $e->amount,
                    $e->description,
                    $e->creator?->name,
                    self::local($e->created_at),
                ];
            }
            yield new ExcelRow([null, null, self::label('totals.expenses', $locale), ExpenseJournal::totals($query())['amount'], null, null, null]);
        };

        return ExcelExport::download(self::filename('expenses', $period), self::label('sheets.expenses', $locale), self::columns($locale, [
            'id' => [9, ExcelExport::PLAIN],
            'spent_on' => [13, ExcelExport::DATE],
            'category' => [22],
            'amount' => [16],
            'description' => [40],
            'created_by' => [24],
            'created_at' => [18, ExcelExport::DATE_TIME],
        ]), $rows());
    }

    /** The dashboard of the period, section by section (same rules as GET organization/dashboard, D5 included). */
    public function report(DashboardRequest $request, FactoryDashboard $dashboard, TenantContext $context, SubscriptionEntitlements $entitlements): BinaryFileResponse
    {
        $locale = self::locale($request);
        $period = $request->reportPeriod();
        AdvancedReports::authorize($period, $entitlements->current());
        $data = $dashboard->build($context->factoryId(), $period);

        return ExcelExport::download(self::filename('report', $period), self::label('sheets.report', $locale),
            self::columns($locale, ['metric' => [44], 'value' => [18]]), self::reportRows($data, $locale));
    }

    /**
     * @param  array<string, mixed>  $d  FactoryDashboard::build()
     * @return Generator<int, ExcelRow|list<scalar|null>>
     */
    private static function reportRows(array $d, string $locale): Generator
    {
        $text = fn (string $key, array $replace = []) => self::label('report.'.$key, $locale, $replace);
        $section = fn (string $key) => new ExcelRow([$text('sections.'.$key), null]);
        $day = fn (string $ymd) => CarbonImmutable::parse($ymd)->format('d.m.Y');

        yield $section('period');
        yield [$text('from'), $day($d['period']['from'])];
        yield [$text('to'), $day($d['period']['to'])];

        yield $section('orders');
        foreach ($d['orders'] as $key => $value) {
            yield [$text('orders.'.$key), $value];
        }
        yield [$text('area_washed_sqm'), (float) $d['area_washed_sqm']];

        yield $section('money');
        foreach (['billed_order_value', 'average_order_value', 'cash_collected', 'refunds', 'net_cash', 'expenses', 'operating_result'] as $key) {
            yield [$text($key), $d[$key]];
        }

        yield $section('by_method');
        foreach ($d['by_method'] as $m) {
            $method = self::label('methods.'.$m['method'], $locale);
            foreach (['collected', 'refunds', 'net'] as $key) {
                yield [$text('method.'.$key, ['method' => $method]), $m[$key]];
            }
        }

        if ($d['expenses_by_category'] !== []) {
            yield $section('expenses_by_category');
            foreach ($d['expenses_by_category'] as $c) {
                yield [self::label('categories.'.$c['category'], $locale), $c['amount']];
            }
        }

        yield $section('balances');
        foreach (['receivables', 'credits'] as $group) {
            foreach ($d[$group] as $key => $value) {
                yield [$text($group.'.'.$key), $value];
            }
        }

        yield $section('pipeline');
        foreach ($d['pipeline'] as $key => $value) {
            yield [$text('pipeline.'.$key), $value];
        }
    }

    private static function locale(Request $request): string
    {
        return $request->getPreferredLanguage(['uz', 'ru']);
    }

    /** @param array<string, string> $replace */
    private static function label(string $key, string $locale, array $replace = []): string
    {
        return __('exports.'.$key, $replace, $locale);
    }

    /**
     * @param  array<string, array{0: int, 1?: string}>  $columns  key => width, format
     * @return list<array{0: string, 1: float, 2?: string}>
     */
    private static function columns(string $locale, array $columns): array
    {
        return array_map(fn (string $key, array $c) => [self::label('columns.'.$key, $locale), ...$c], array_keys($columns), $columns);
    }

    /** Business-timezone wall time (the period rules' timezone). */
    private static function local(?CarbonInterface $at): ?CarbonInterface
    {
        return $at?->copy()->setTimezone(ReportPeriod::timezone());
    }

    private static function filename(string $kind, ?ReportPeriod $period): string
    {
        return $period === null ? "{$kind}_all.xlsx" : "{$kind}_{$period->fromDate()}_{$period->toDate()}.xlsx";
    }
}
