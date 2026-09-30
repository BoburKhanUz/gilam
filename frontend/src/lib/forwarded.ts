/**
 * The browser's address, forwarded to the API as X-Forwarded-For so its
 * per-IP rate limits and security log see the administrator, not this
 * server (Phase 14, D5). The API believes it only from this container's
 * fixed address (TRUSTED_PROXIES).
 *
 * `src/proxy.ts` removes any X-Forwarded-For the browser sent (unless
 * ADMIN_WEB_TRUST_FORWARDED_FOR=true behind a proxy that appends it), so
 * Next.js fills in the socket address; this module only validates it.
 */
const ADDRESS_LIST = /^[0-9A-Fa-f.:]+(\s*,\s*[0-9A-Fa-f.:]+){0,9}$/;

/** A well-formed address (or proxy chain) to forward, or null. */
export function forwardableAddress(value: string | null | undefined): string | null {
  const trimmed = (value ?? "").trim();
  return trimmed.length > 0 && trimmed.length <= 400 && ADDRESS_LIST.test(trimmed) ? trimmed : null;
}

/** Whether the proxy keeps the X-Forwarded-For it receives (only behind a trusted proxy). */
export function trustIncomingForwardedFor(env: Record<string, string | undefined> = process.env): boolean {
  return env.ADMIN_WEB_TRUST_FORWARDED_FOR === "true";
}
