<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\ListAuditLogsRequest;
use App\Http\Resources\AuditLogResource;
use App\Http\Responses\ApiResponse;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** The current factory's audit trail, newest first (tenant-scoped). */
class AuditLogController extends Controller
{
    public function __invoke(ListAuditLogsRequest $request): JsonResponse
    {
        $page = AuditLog::query()
            ->with('actor')
            ->when($request->validated('action'), fn (Builder $q, string $a) => $q->where('action', $a))
            ->when($request->validated('actor_id'), fn (Builder $q, int|string $id) => $q->where('actor_id', (int) $id))
            ->orderByDesc('id')
            ->paginate((int) $request->validated('per_page', 20));

        return ApiResponse::paginated($page, AuditLogResource::class);
    }
}
