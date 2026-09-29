<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Audit\AuditAction;
use App\Domain\Platform\PlatformAuditScope;
use App\Domain\Platform\PlatformDashboard;
use App\Domain\Reports\ReportPeriod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\AdminDashboardRequest;
use App\Http\Requests\Api\V1\Admin\ListPlatformAuditLogsRequest;
use App\Http\Requests\Api\V1\Admin\ListSubscriptionPaymentsRequest;
use App\Http\Resources\PlatformAuditLogResource;
use App\Http\Resources\PlatformSubscriptionPaymentResource;
use App\Http\Responses\ApiResponse;
use App\Models\AuditLog;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * Super Admin platform views (Phase 12, docs/architecture/SUPER_ADMIN_WEB.md
 * §7): dashboard figures, the subscription payments ledger, the platform
 * audit log. Read-only; the only cross-factory queries in the API.
 */
class PlatformController extends Controller
{
    public function dashboard(AdminDashboardRequest $request, PlatformDashboard $dashboard): JsonResponse
    {
        return ApiResponse::success(['dashboard' => $dashboard->build($request->dashboardPeriod())]);
    }

    public function subscriptionPayments(ListSubscriptionPaymentsRequest $request): JsonResponse
    {
        $period = $request->reportPeriod(defaultToday: false);
        $plan = $request->validated('plan_id');
        $filtered = fn (): Builder => SubscriptionPayment::query()->withoutGlobalScopes()
            ->when($period, fn (Builder $q, ReportPeriod $p) => $q->where('paid_at', '>=', $p->startUtc())->where('paid_at', '<', $p->endUtcExclusive()))
            ->when($request->validated('factory_id'), fn (Builder $q, int|string $id) => $q->where('factory_id', (int) $id))
            ->when($request->validated('method'), fn (Builder $q, string $m) => $q->where('method', $m))
            ->when($plan !== null, fn (Builder $q) => $plan === ListSubscriptionPaymentsRequest::PLAN_NOT_RECORDED
                ? $q->whereNull('subscription_plan_id')
                : $q->where('subscription_plan_id', (int) $plan));

        $page = $filtered()
            ->with(['factory' => fn ($q) => $q->withTrashed(), 'plan', 'recorder'])
            ->orderByDesc('paid_at')->orderByDesc('id')
            ->paginate($request->perPage());

        $byPlan = $filtered()->toBase()->selectRaw('subscription_plan_id, SUM(amount) AS amount, count(*) AS n')
            ->groupBy('subscription_plan_id')->get();
        $plans = SubscriptionPlan::query()->whereKey($byPlan->pluck('subscription_plan_id')->filter())->get()->keyBy('id');
        $byMethod = $filtered()->toBase()->selectRaw('method, SUM(amount) AS amount, count(*) AS n')->groupBy('method')->get();

        $response = ApiResponse::paginated($page, PlatformSubscriptionPaymentResource::class);
        $body = $response->getData(true);
        $body['data']['totals'] = [
            'amount' => (int) $byPlan->sum('amount'),
            'count' => (int) $byPlan->sum('n'),
            'by_plan' => $byPlan->map(fn ($row) => [
                'plan' => $row->subscription_plan_id === null ? null : [
                    'id' => $plans[$row->subscription_plan_id]->id,
                    'code' => $plans[$row->subscription_plan_id]->code,
                    'name' => $plans[$row->subscription_plan_id]->name,
                ],
                'amount' => (int) $row->amount,
                'count' => (int) $row->n,
            ])->sortByDesc('amount')->values()->all(),
            'by_method' => $byMethod->map(fn ($row) => ['method' => $row->method, 'amount' => (int) $row->amount, 'count' => (int) $row->n])
                ->sortByDesc('amount')->values()->all(),
        ];
        $body['data']['period'] = $period?->toArray();

        return $response->setData($body);
    }

    public function auditLogs(ListPlatformAuditLogsRequest $request): JsonResponse
    {
        $period = $request->reportPeriod(defaultToday: false);
        $page = AuditLog::query()->withoutGlobalScopes()
            ->with(['actor', 'factory' => fn ($q) => $q->withTrashed()])
            ->when($request->validated('scope'), fn (Builder $q, string $scope) => PlatformAuditScope::apply($q, $scope))
            ->when($request->validated('action'), fn (Builder $q, string $a) => $q->where('action', $a))
            ->when($request->validated('factory_id'), fn (Builder $q, int|string $id) => $q->where('factory_id', (int) $id))
            ->when($request->validated('actor_id'), fn (Builder $q, int|string $id) => $q->where('actor_id', (int) $id))
            ->when($period, fn (Builder $q, ReportPeriod $p) => $q->where('created_at', '>=', $p->startUtc())->where('created_at', '<', $p->endUtcExclusive()))
            ->orderByDesc('id')
            ->paginate($request->perPage());

        $response = ApiResponse::paginated($page, PlatformAuditLogResource::class);
        $body = $response->getData(true);
        $body['data']['actions'] = array_map(fn (AuditAction $a) => ['action' => $a->value, 'scope' => PlatformAuditScope::of($a->value)], AuditAction::cases());
        $body['data']['period'] = $period?->toArray();

        return $response->setData($body);
    }
}
