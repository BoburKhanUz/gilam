import type { NextRequest } from "next/server";
import { clientAddress } from "@/lib/client-address";
import { apiBaseUrl } from "@/lib/config";
import { request } from "@/lib/http";
import type { LoginError } from "@/lib/login";
import { safeNext, sameOrigin } from "@/lib/origin";
import { challengeCookie } from "@/lib/session";
import { reply, startSession, type IssuedToken } from "@/lib/sign-in";

/**
 * POST /auth/login — the only place a session is created (decision D1),
 * with /auth/two-factor for its second step (Phase 16b). The browser posts
 * credentials here; the token stays on this server, sealed in an HttpOnly
 * cookie. Non-admin accounts are refused and the token the API just issued
 * them is revoked at once.
 *
 * Answers JSON to the login form's fetch (`x-cp-fetch: 1`), otherwise a
 * 303 redirect (the form also works without JavaScript).
 */
type LoginData = { token: IssuedToken } | { two_factor: { challenge: string; expires_at: string } };

export async function POST(req: NextRequest) {
  const asJson = req.headers.get("x-cp-fetch") === "1";
  if (!sameOrigin(req.headers)) return reply(asJson, { error: "forbidden" }, 403);

  const form = await req.formData().catch(() => null);
  const login = String(form?.get("login") ?? "").trim();
  const password = String(form?.get("password") ?? "");
  const next = safeNext(form?.get("next"));
  if (!login || !password) return reply(asJson, { error: "required", next }, 422);

  const forwardedFor = await clientAddress();
  const result = await request<LoginData>(apiBaseUrl(), "POST", "/auth/login", { body: { login, password, device_name: "super-admin-web" }, forwardedFor });
  if (!result.ok) {
    const error: LoginError =
      result.status === 401 ? "invalid" : result.status === 403 ? "suspended" : result.status === 422 ? "required" : result.status === 429 ? "tooMany" : result.status === 0 ? "network" : "server";
    return reply(asJson, { error, next, seconds: result.retryAfter ?? undefined }, result.status || 503);
  }

  // Phase 16b: two-factor authentication is on — no token yet. The
  // challenge waits in a sealed cookie for the code (POST /auth/two-factor).
  if ("two_factor" in result.data) {
    const res = reply(asJson, { twoFactor: true, next }, 200);
    res.cookies.set(challengeCookie({ challenge: result.data.two_factor.challenge, expiresAt: result.data.two_factor.expires_at }));
    return res;
  }

  return startSession(result.data.token, next, asJson, forwardedFor);
}
