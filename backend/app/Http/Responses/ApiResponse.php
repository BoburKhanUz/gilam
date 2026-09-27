<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use stdClass;

/**
 * The only two response shapes the API produces (docs/api/README.md):
 *   success: {"success": true,  "message": "...", "data": {...}}
 *   error:   {"success": false, "message": "...", "errors": {...}}
 * `data` and `errors` are always JSON objects, never null or [].
 */
final class ApiResponse
{
    /** @param array<string, string> $headers */
    public static function success(mixed $data = null, string $message = 'OK', int $status = 200, array $headers = []): JsonResponse
    {
        return new JsonResponse([
            'success' => true,
            'message' => $message,
            'data' => $data ?? new stdClass,
        ], $status, $headers);
    }

    /**
     * A page of a list: {"data": {"items": [...]}, "meta": {"pagination": {...}}}.
     *
     * @param  LengthAwarePaginator<int, mixed>  $page
     * @param  class-string<JsonResource>  $resource
     */
    public static function paginated(LengthAwarePaginator $page, string $resource, string $message = 'OK'): JsonResponse
    {
        return new JsonResponse([
            'success' => true,
            'message' => $message,
            'data' => ['items' => $resource::collection($page->getCollection())],
            'meta' => ['pagination' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ]],
        ]);
    }

    /**
     * @param  array<string, mixed>  $errors
     * @param  array<string, mixed>  $extra  additional top-level keys (debug info in local development only)
     * @param  array<string, string>  $headers
     */
    public static function error(string $message, int $status, array $errors = [], array $extra = [], array $headers = []): JsonResponse
    {
        return new JsonResponse([
            'success' => false,
            'message' => $message,
            'errors' => (object) $errors,
            ...$extra,
        ], $status, $headers);
    }
}
