<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Expenses\ManageExpense;
use App\Domain\Reports\ReportPeriod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\ListExpensesRequest;
use App\Http\Requests\Api\V1\Organization\StoreExpenseRequest;
use App\Http\Requests\Api\V1\Organization\UpdateExpenseRequest;
use App\Http\Requests\Api\V1\Organization\UploadReceiptRequest;
use App\Http\Resources\ExpenseResource;
use App\Http\Responses\ApiResponse;
use App\Models\Expense;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The factory's expenses (Phase 10; BUSINESS_RULES §14). The tenant scope
 * limits every query and binding to the current factory; deleted expenses
 * are gone from lists, totals and reports. `totals` sums the whole filter.
 */
class ExpenseController extends Controller
{
    public function index(ListExpensesRequest $request): JsonResponse
    {
        $period = $request->reportPeriod(defaultToday: false);
        $filtered = fn (): Builder => Expense::query()
            ->when($period, fn (Builder $q, ReportPeriod $p) => $q->where('spent_on', '>=', $p->fromDate())->where('spent_on', '<=', $p->toDate()))
            ->when($request->validated('category'), fn (Builder $q, string $category) => $q->where('category', $category));

        $page = $filtered()->with(['media', 'creator', 'editor'])->orderByDesc('spent_on')->orderByDesc('id')->paginate($request->perPage());

        $byCategory = $filtered()->toBase()
            ->selectRaw('category, SUM(amount) AS amount, COUNT(*) AS n')->groupBy('category')->get()
            ->map(fn ($row) => ['category' => $row->category, 'amount' => (int) $row->amount, 'count' => (int) $row->n])
            ->sortBy([['amount', 'desc'], ['category', 'asc']])->values();

        $response = ApiResponse::paginated($page, ExpenseResource::class);
        $body = $response->getData(true);
        $body['data']['totals'] = [
            'amount' => (int) $byCategory->sum('amount'),
            'count' => (int) $byCategory->sum('count'),
            'by_category' => $byCategory->all(),
        ];
        $body['data']['period'] = $period?->toArray();

        return $response->setData($body);
    }

    public function store(StoreExpenseRequest $request, ManageExpense $action, TenantContext $context): JsonResponse
    {
        $expense = $action->create($request->user(), $context->factoryId(), $request->safe()->except('receipt'), $request->file('receipt'));

        return ApiResponse::success(['expense' => self::present($expense)], 'Expense recorded.', 201);
    }

    public function show(Expense $expense): JsonResponse
    {
        return ApiResponse::success(['expense' => self::present($expense)]);
    }

    public function update(UpdateExpenseRequest $request, Expense $expense, ManageExpense $action): JsonResponse
    {
        $action->update($request->user(), $expense, $request->validated() + ['description' => null]);

        return ApiResponse::success(['expense' => self::present($expense)], 'Expense updated.');
    }

    public function destroy(Request $request, Expense $expense, ManageExpense $action): JsonResponse
    {
        $action->delete($request->user(), $expense);

        return ApiResponse::success(message: 'Expense deleted.');
    }

    public function uploadReceipt(UploadReceiptRequest $request, Expense $expense, ManageExpense $action): JsonResponse
    {
        $action->replaceReceipt($request->user(), $expense, $request->file('receipt'));

        return ApiResponse::success(['expense' => self::present($expense)], 'Receipt saved.');
    }

    public function removeReceipt(Request $request, Expense $expense, ManageExpense $action): JsonResponse
    {
        $action->removeReceipt($request->user(), $expense);

        return ApiResponse::success(['expense' => self::present($expense)], 'Receipt removed.');
    }

    private static function present(Expense $expense): ExpenseResource
    {
        return (new ExpenseResource($expense->fresh(['media', 'creator', 'editor'])))->detailed();
    }
}
