/**
 * Transport for the Laravel API envelope `{success, message, data, errors,
 * meta}` (docs/api/README.md). Pure — no Next.js APIs — so it is unit
 * tested directly; src/lib/api.ts adds the session.
 */
export type Pagination = { current_page: number; per_page: number; total: number; last_page: number };

export type ApiSuccess<T> = { ok: true; status: number; message: string; data: T; pagination: Pagination | null };

export type ApiFailure = {
  ok: false;
  /** HTTP status; 0 = the API could not be reached (network, timeout). */
  status: number;
  message: string;
  /** Field → messages (422 validation). */
  errors: Record<string, string[]>;
  /** Stable business-rule code (`subscription_payment_required`, …) or null. */
  code: string | null;
  /** Seconds from `Retry-After` on 429. */
  retryAfter: number | null;
};

export type ApiResult<T> = ApiSuccess<T> | ApiFailure;

export type Query = Record<string, string | number | null | undefined>;

export function withQuery(path: string, query?: Query): string {
  const params = new URLSearchParams();
  for (const [k, v] of Object.entries(query ?? {})) {
    if (v !== null && v !== undefined && v !== "") params.set(k, String(v));
  }
  const qs = params.toString();
  return qs ? `${path}${path.includes("?") ? "&" : "?"}${qs}` : path;
}

export async function request<T>(
  baseUrl: string,
  method: "GET" | "POST" | "PATCH",
  path: string,
  options: { token?: string; body?: unknown; query?: Query; fetchImpl?: typeof fetch; timeoutMs?: number; forwardedFor?: string | null; idempotencyKey?: string } = {},
): Promise<ApiResult<T>> {
  const doFetch = options.fetchImpl ?? fetch;
  let response: Response;
  try {
    response = await doFetch(baseUrl + withQuery(path, options.query), {
      method,
      headers: {
        Accept: "application/json",
        ...(options.body !== undefined ? { "Content-Type": "application/json" } : {}),
        ...(options.token ? { Authorization: `Bearer ${options.token}` } : {}),
        // The browser's address (Phase 14, D5); the API trusts it only from this server.
        ...(options.forwardedFor ? { "X-Forwarded-For": options.forwardedFor } : {}),
        // Phase 15 (QF2): a retried write replays the first result instead of writing twice.
        ...(options.idempotencyKey ? { "Idempotency-Key": options.idempotencyKey } : {}),
      },
      body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
      cache: "no-store",
      signal: AbortSignal.timeout(options.timeoutMs ?? 15_000),
    });
  } catch {
    return { ok: false, status: 0, message: "", errors: {}, code: null, retryAfter: null };
  }

  let json: Record<string, unknown> = {};
  try {
    json = (await response.json()) as Record<string, unknown>;
  } catch {
    // Non-JSON (proxy error page): keep the status, no message.
  }
  const message = typeof json.message === "string" ? json.message : "";

  if (response.ok && json.success !== false) {
    const meta = json.meta as { pagination?: Pagination } | undefined;
    return { ok: true, status: response.status, message, data: json.data as T, pagination: meta?.pagination ?? null };
  }

  const errors = json.errors && typeof json.errors === "object" && !Array.isArray(json.errors) ? (json.errors as Record<string, string[]>) : {};
  const retry = Number(response.headers.get("Retry-After"));
  return {
    ok: false,
    status: response.status,
    message,
    errors,
    code: typeof json.code === "string" ? json.code : null,
    retryAfter: Number.isFinite(retry) && retry > 0 ? retry : null,
  };
}
