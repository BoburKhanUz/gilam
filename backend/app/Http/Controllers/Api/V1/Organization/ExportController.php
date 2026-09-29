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
use App\Support\CsvExport;
use App\Tenancy\TenantContext;
use Carbon\CarbonInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV exports (decisions D6 / D7; SUBSCRIPTION_SAAS.md §12). Each one is the
 * Phase 10 list / report of the same filter — PaymentJournal, ExpenseJournal,
 * FactoryDashboard — written as rows: no figure is computed here. Needs the
 * underlying view permission and the plan's `exports` feature (routes).
 */
class ExportController extends Controller
{
    private const CHUNK = 500;

    public function payments(ExportPaymentsRequest $request, TenantContext $context): StreamedResponse
    {
        $period = $request->reportPeriod(defaultToday: false);
        $rows = PaymentJournal::ordered(PaymentJournal::query($context->factoryId(), $period, $request->validated('method'), $request->validated('type')))
            ->with('order.factoryCustomer')
            ->lazy(self::CHUNK)
            ->map(fn (Payment $p) => [
                $p->id,
                self::local($p->paid_at),
                $p->order?->order_number,
                $p->order?->factoryCustomer?->name,
                $p->type->value,
                $p->method->value,
                $p->status->value,
                $p->amount,
                $p->reference,
            ]);

        return CsvExport::download(self::filename('payments', $period),
            ['id', 'paid_at', 'order_number', 'customer', 'type', 'method', 'status', 'amount', 'reference'], $rows);
    }

    public function expenses(ExportExpensesRequest $request, TenantContext $context): StreamedResponse
    {
        $period = $request->reportPeriod(defaultToday: false);
        $rows = ExpenseJournal::ordered(ExpenseJournal::query($context->factoryId(), $period, $request->validated('category')))
            ->with('creator')
            ->lazy(self::CHUNK)
            ->map(fn (Expense $e) => [
                $e->id,
                $e->spent_on->format('Y-m-d'),
                $e->category->value,
                $e->amount,
                $e->description,
                $e->creator?->name,
                self::local($e->created_at),
            ]);

        return CsvExport::download(self::filename('expenses', $period),
            ['id', 'spent_on', 'category', 'amount', 'description', 'created_by', 'created_at'], $rows);
    }

    /** The dashboard of the period as metric / value rows (same rules as GET organization/dashboard, D5 included). */
    public function report(DashboardRequest $request, FactoryDashboard $dashboard, TenantContext $context, SubscriptionEntitlements $entitlements): StreamedResponse
    {
        $period = $request->reportPeriod();
        AdvancedReports::authorize($period, $entitlements->current());
        $data = $dashboard->build($context->factoryId(), $period);

        return CsvExport::download(self::filename('report', $period), ['metric', 'value'], self::reportRows($data));
    }

    /**
     * @param  array<string, mixed>  $d  FactoryDashboard::build()
     * @return list<array{0: string, 1: scalar|null}>
     */
    public static function reportRows(array $d): array
    {
        $rows = [
            ['period.type', $d['period']['type']],
            ['period.from', $d['period']['from']],
            ['period.to', $d['period']['to']],
            ['period.timezone', $d['period']['timezone']],
        ];
        foreach ($d['orders'] as $key => $value) {
            $rows[] = ['orders.'.$key, $value];
        }
        foreach (['billed_order_value', 'average_order_value', 'area_washed_sqm', 'cash_collected', 'refunds', 'net_cash', 'expenses', 'operating_result'] as $key) {
            $rows[] = [$key, $d[$key]];
        }
        foreach (['receivables', 'credits'] as $group) {
            foreach ($d[$group] as $key => $value) {
                $rows[] = [$group.'.'.$key, $value];
            }
        }
        foreach ($d['by_method'] as $m) {
            foreach (['collected', 'refunds', 'net'] as $key) {
                $rows[] = ['by_method.'.$m['method'].'.'.$key, $m[$key]];
            }
        }
        foreach ($d['expenses_by_category'] as $c) {
            $rows[] = ['expenses_by_category.'.$c['category'].'.amount', $c['amount']];
            $rows[] = ['expenses_by_category.'.$c['category'].'.count', $c['count']];
        }
        foreach ($d['pipeline'] as $key => $value) {
            $rows[] = ['pipeline_now.'.$key, $value];
        }

        return $rows;
    }

    /** Business-timezone wall time (the period rules' timezone). */
    private static function local(?CarbonInterface $at): ?string
    {
        return $at?->copy()->setTimezone(ReportPeriod::timezone())->format('Y-m-d H:i:s');
    }

    private static function filename(string $kind, ?ReportPeriod $period): string
    {
        return $period === null ? "{$kind}_all.csv" : "{$kind}_{$period->fromDate()}_{$period->toDate()}.csv";
    }
}
