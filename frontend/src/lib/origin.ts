/**
 * CSRF defence for the route handlers (Server Actions get the same check
 * from Next.js): a state-changing request must come from this origin.
 * Under `Referrer-Policy: no-referrer` browsers send `Origin: null` on a
 * native form POST; then the browser-set, unforgeable `Sec-Fetch-Site:
 * same-origin` is the proof. The session cookie is SameSite=Strict too.
 */
export function sameOrigin(headers: Headers): boolean {
  const origin = headers.get("origin");
  const host = headers.get("x-forwarded-host") ?? headers.get("host");
  if ((!origin || origin === "null") && headers.get("sec-fetch-site") === "same-origin") return true;
  if (!origin || !host) return false;
  try {
    return new URL(origin).host === host;
  } catch {
    return false;
  }
}

/** Only local, absolute paths may be redirected to (no open redirect). */
export function safeNext(value: unknown): string {
  if (typeof value !== "string" || !value.startsWith("/") || value.startsWith("//") || value.startsWith("/\\")) return "/";
  if (value.startsWith("/login") || value.startsWith("/auth/")) return "/";
  return value;
}

/**
 * 303 to a local path with a relative Location (RFC 9110) — never derived
 * from the request URL, which behind a proxy or in a container may carry
 * the bind address instead of the public host.
 */
export function seeOther(pathWithQuery: string): Response {
  return new Response(null, { status: 303, headers: { Location: pathWithQuery, "Cache-Control": "no-store" } });
}
