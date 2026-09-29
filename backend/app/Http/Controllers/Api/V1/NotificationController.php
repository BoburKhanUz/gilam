<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Notifications\ListNotificationsRequest;
use App\Http\Resources\NotificationResource;
use App\Http\Responses\ApiResponse;
use App\Models\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in user's own stored notifications (Phase 13): customers, owners
 * and employees alike. Another user's notification is a 404.
 */
class NotificationController extends Controller
{
    public function index(ListNotificationsRequest $request): JsonResponse
    {
        $page = UserNotification::query()->for($request->user())
            ->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($request->perPage());

        return new JsonResponse([
            'success' => true,
            'message' => 'OK',
            'data' => [
                'items' => NotificationResource::collection($page->getCollection()),
                'unread_count' => $this->unread($request),
            ],
            'meta' => ['pagination' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ]],
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return ApiResponse::success(['unread_count' => $this->unread($request)]);
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $row = UserNotification::query()->for($request->user())->whereKey($notification)->firstOrFail();
        if ($row->read_at === null) {
            $row->forceFill(['read_at' => now()])->save();
        }

        return ApiResponse::success(['notification' => new NotificationResource($row), 'unread_count' => $this->unread($request)]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $marked = UserNotification::query()->for($request->user())->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        return ApiResponse::success(['marked' => $marked, 'unread_count' => 0]);
    }

    private function unread(Request $request): int
    {
        return UserNotification::query()->for($request->user())->whereNull('read_at')->count();
    }
}
