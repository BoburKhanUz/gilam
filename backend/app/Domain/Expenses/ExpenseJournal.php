<?php

declare(strict_types=1);

namespace App\Domain\Expenses;

use App\Domain\Reports\ReportPeriod;
use App\Models\Expense;
use Illuminate\Database\Eloquent\Builder;

/**
 * The factory's non-deleted expenses (Phase 10): one filter shared by the
 * paginated list and the Excel export. Scoped to the given factory explicitly.
 */
final class ExpenseJournal
{
    /** @return Builder<Expense> */
    public static function query(int $factoryId, ?ReportPeriod $period, ?string $category = null): Builder
    {
        return Expense::query()->withoutGlobalScope('factory')->where('expenses.factory_id', $factoryId)
            ->when($period, fn (Builder $q, ReportPeriod $p) => $q->where('spent_on', '>=', $p->fromDate())->where('spent_on', '<=', $p->toDate()))
            ->when($category, fn (Builder $q, string $c) => $q->where('category', $c));
    }

    /** Newest first. @param Builder<Expense> $query @return Builder<Expense> */
    public static function ordered(Builder $query): Builder
    {
        return $query->orderByDesc('spent_on')->orderByDesc('id');
    }

    /**
     * @param  Builder<Expense>  $query
     * @return array{amount: int, count: int, by_category: list<array{category: string, amount: int, count: int}>}
     */
    public static function totals(Builder $query): array
    {
        $byCategory = $query->toBase()
            ->selectRaw('category, SUM(amount) AS amount, COUNT(*) AS n')->groupBy('category')->get()
            ->map(fn ($row) => ['category' => $row->category, 'amount' => (int) $row->amount, 'count' => (int) $row->n])
            ->sortBy([['amount', 'desc'], ['category', 'asc']])->values();

        return [
            'amount' => (int) $byCategory->sum('amount'),
            'count' => (int) $byCategory->sum('count'),
            'by_category' => $byCategory->all(),
        ];
    }
}
