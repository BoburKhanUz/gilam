<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Responses\ApiResponse;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Idempotent writes (Phase 15, QF2) for order placement, order payments
 * and subscription payments. With an `Idempotency-Key` header the request
 * runs in one transaction that first claims the key (unique per user and
 * operation) and, on success, stores the response next to the write — so a
 * key is either completed with its result or was never used:
 *
 * - same key, same request, already done → the stored response, replayed
 *   (`Idempotent-Replayed: true`); nothing is written again;
 * - same key while the first request is still running → waits for it (the
 *   unique index blocks), then replays — or 409 after the lock timeout;
 * - same key, different request → 422 `idempotency_key_reused`;
 * - a refused or failed request writes nothing and releases the key.
 *
 * Without the header the endpoint behaves exactly as before. Stored
 * results are kept for KEEP_HOURS (`idempotency:prune`).
 */
final class EnsureIdempotency
{
    public const HEADER = 'Idempotency-Key';

    public const KEEP_HOURS = 24;

    public const KEY_REUSED = 'idempotency_key_reused';

    public const IN_PROGRESS = 'idempotency_request_in_progress';

    private const KEY_PATTERN = '/^[A-Za-z0-9_-]{16,100}$/';

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->headers->get(self::HEADER);

        if ($key === null) {
            return $next($request);
        }

        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            return ApiResponse::error('The given data was invalid.', 422, [
                self::HEADER => ['The Idempotency-Key must be 16 to 100 letters, digits, "-" or "_" (a UUID is recommended).'],
            ]);
        }

        $userId = (int) $request->user()->getKey();
        $operation = (string) $request->route()?->getName();
        $fingerprint = $this->fingerprint($request, $operation);

        DB::beginTransaction();

        try {
            $stored = $this->claim($userId, $operation, $key, $fingerprint);

            if ($stored !== null) {
                DB::rollBack();

                return $stored->fingerprint === $fingerprint
                    ? $this->replay($stored)
                    : ApiResponse::error('This Idempotency-Key was already used for a different request.', 422, extra: ['code' => self::KEY_REUSED]);
            }

            $response = $next($request);

            if (! $response->isSuccessful()) {
                DB::rollBack();

                return $response;
            }

            DB::table('idempotency_keys')
                ->where(['user_id' => $userId, 'operation' => $operation, 'key' => $key])
                ->update(['response_status' => $response->getStatusCode(), 'response_body' => (string) $response->getContent()]);
            DB::commit();

            return $response;
        } catch (Throwable $e) {
            DB::rollBack();

            if ($e instanceof QueryException && $e->getCode() === '55P03') {
                return ApiResponse::error('A request with this Idempotency-Key is still being processed. Please retry shortly.', 409,
                    extra: ['code' => self::IN_PROGRESS], headers: ['Retry-After' => '1']);
            }

            throw $e;
        }
    }

    /**
     * Claims the key inside the open transaction, or returns the committed
     * row that already holds it. A concurrent request with the same key
     * waits on the unique index until the first one commits or rolls back.
     */
    private function claim(int $userId, string $operation, string $key, string $fingerprint): ?object
    {
        $scope = ['user_id' => $userId, 'operation' => $operation, 'key' => $key];

        DB::statement('SET LOCAL lock_timeout = '.(int) config('platform.idempotency.lock_timeout_ms', 10_000));
        // An expired result no longer answers for its key.
        DB::table('idempotency_keys')->where($scope)->where('expires_at', '<=', now())->delete();
        $claimed = DB::table('idempotency_keys')->insertOrIgnore([
            ...$scope,
            'fingerprint' => $fingerprint,
            'response_status' => 200,
            'response_body' => '',
            'created_at' => now(),
            'expires_at' => now()->addHours(self::KEEP_HOURS),
        ]);
        DB::statement('SET LOCAL lock_timeout TO DEFAULT');

        return $claimed === 1 ? null : DB::table('idempotency_keys')->where($scope)->first();
    }

    private function replay(object $stored): JsonResponse
    {
        return JsonResponse::fromJsonString((string) $stored->response_body, (int) $stored->response_status, ['Idempotent-Replayed' => 'true']);
    }

    /** The operation, its route parameters and the request body, canonically ordered. */
    private function fingerprint(Request $request, string $operation): string
    {
        $parameters = array_map(fn ($value) => is_object($value) && method_exists($value, 'getKey') ? $value->getKey() : $value,
            $request->route()?->parameters() ?? []);

        return hash('sha256', json_encode([$operation, self::canonical($parameters), self::canonical($request->input())], JSON_THROW_ON_ERROR));
    }

    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::canonical(...), $value);
    }
}
