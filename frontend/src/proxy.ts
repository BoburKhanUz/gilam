import { NextResponse, type NextRequest } from "next/server";
import { trustIncomingForwardedFor } from "@/lib/forwarded";

/**
 * Runs before every page and route handler (Next 16 `proxy`, formerly
 * middleware):
 *  - a per-request CSP nonce (script and style), SUPER_ADMIN_WEB.md §5;
 *  - a browser-supplied X-Forwarded-For is dropped (D5, src/lib/forwarded.ts);
 *  - pages without a session cookie redirect to /login. This is only
 *    navigation convenience: the cookie is verified by the server code and
 *    every call is authorized by the API — the frontend is never the
 *    security boundary.
 */
const SESSION_COOKIE = "cp_admin_session";
// /auth/two-factor: the second step of a sign-in (Phase 16b), before any session.
const PUBLIC_PATHS = ["/login", "/auth/login", "/auth/two-factor", "/auth/logout", "/auth/expired"];

export function contentSecurityPolicy(nonce: string, dev: boolean): string {
  return [
    "default-src 'self'",
    `script-src 'self' 'nonce-${nonce}' 'strict-dynamic'${dev ? " 'unsafe-eval'" : ""}`,
    dev ? "style-src 'self' 'unsafe-inline'" : `style-src 'self' 'nonce-${nonce}'`,
    "img-src 'self' data: blob:",
    "font-src 'self'",
    `connect-src 'self'${dev ? " ws: wss:" : ""}`,
    "object-src 'none'",
    "base-uri 'self'",
    "form-action 'self'",
    "frame-ancestors 'none'",
  ].join("; ");
}

export function proxy(request: NextRequest) {
  const { pathname, search } = request.nextUrl;
  const isPublic = PUBLIC_PATHS.some((p) => pathname === p || pathname.startsWith(`${p}/`));

  if (!isPublic && !request.cookies.get(SESSION_COOKIE)?.value) {
    const login = request.nextUrl.clone();
    login.pathname = "/login";
    login.search = pathname === "/" ? "" : `?${new URLSearchParams({ next: pathname + search })}`;
    return NextResponse.redirect(login, 303);
  }

  const nonce = Buffer.from(crypto.randomUUID()).toString("base64");
  const csp = contentSecurityPolicy(nonce, process.env.NODE_ENV === "development");
  const requestHeaders = new Headers(request.headers);
  requestHeaders.set("x-nonce", nonce);
  // A browser-supplied X-Forwarded-For is never believed (Phase 14, D5):
  // without it Next.js records the socket address, which the API calls
  // forward. Behind a proxy that appends the real address, set
  // ADMIN_WEB_TRUST_FORWARDED_FOR=true to keep the chain.
  if (!trustIncomingForwardedFor()) requestHeaders.delete("x-forwarded-for");
  requestHeaders.set("Content-Security-Policy", csp);

  const response = NextResponse.next({ request: { headers: requestHeaders } });
  response.headers.set("Content-Security-Policy", csp);
  response.headers.set("Cache-Control", "no-store");
  return response;
}

export const config = {
  matcher: [
    {
      source: "/((?!_next/static|_next/image|favicon.ico).*)",
      missing: [
        { type: "header", key: "next-router-prefetch" },
        { type: "header", key: "purpose", value: "prefetch" },
      ],
    },
  ],
};
