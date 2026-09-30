import { NextResponse, type NextRequest } from "next/server";
import { clientAddress } from "@/lib/client-address";
import { apiBaseUrl } from "@/lib/config";
import { request } from "@/lib/http";
import type { LoginError } from "@/lib/login";
import { safeNext, sameOrigin, seeOther } from "@/lib/origin";
import { sessionCookie } from "@/lib/session";

/**
 * POST /auth/login — the only place a session is created (decision D1).
 * The browser posts credentials here; the token stays on this server,
 * sealed in an HttpOnly cookie. Non-admin accounts are refused and the
 * token the API just issued them is revoked at once.
 *
 * Answers JSON to the login form's fetch (`x-cp-fetch: 1`), otherwise a
 * 303 redirect (the form also works without JavaScript).
 */
type Me = { user: { id: number; name: string; email: string | null; role: string } };
type LoginData = Me & { token: { access_token: string; expires_at: string } };

export async function POST(req: NextRequest) {
  const asJson = req.headers.get("x-cp-fetch") === "1";
  if (!sameOrigin(req.headers)) return reply(asJson, { error: "forbidden" }, 403);

  const form = await req.formData().catch(() => null);
  const login = String(form?.get("login") ?? "").trim();
  const password = String(form?.get("password") ?? "");
  const next = safeNext(form?.get("next"));
  if (!login || !password) return reply(asJson, { error: "required", next }, 422);

  const base = apiBaseUrl();
  const forwardedFor = await clientAddress();
  const result = await request<LoginData>(base, "POST", "/auth/login", { body: { login, password, device_name: "super-admin-web" }, forwardedFor });
  if (!result.ok) {
    const error: LoginError =
      result.status === 401 ? "invalid" : result.status === 403 ? "suspended" : result.status === 422 ? "required" : result.status === 429 ? "tooMany" : result.status === 0 ? "network" : "server";
    return reply(asJson, { error, next, seconds: result.retryAfter ?? undefined }, result.status || 503);
  }

  const token = result.data.token.access_token;
  // The role comes from the token-authenticated profile, not from the form.
  const me = await request<Me>(base, "GET", "/auth/me", { token, forwardedFor });
  if (!me.ok || me.data.user.role !== "super_admin") {
    await request(base, "POST", "/auth/logout", { token, forwardedFor });
    return reply(asJson, { error: me.ok ? "notAdmin" : "server", next }, me.ok ? 403 : 502);
  }

  const user = me.data.user;
  const res = asJson
    ? NextResponse.json({ ok: true, next }, { headers: { "Cache-Control": "no-store" } })
    : new NextResponse(null, { status: 303, headers: { Location: next, "Cache-Control": "no-store" } });
  res.cookies.set(sessionCookie({ token, expiresAt: result.data.token.expires_at, user: { id: user.id, name: user.name, email: user.email } }));
  return res;
}

function reply(asJson: boolean, body: { ok?: boolean; error?: LoginError; next?: string; seconds?: number }, status: number) {
  if (asJson) return NextResponse.json(body, { status, headers: { "Cache-Control": "no-store" } });
  if (body.ok) return seeOther(body.next ?? "/");
  const params = new URLSearchParams();
  if (body.error) params.set("error", body.error);
  if (body.seconds) params.set("seconds", String(body.seconds));
  if (body.next && body.next !== "/") params.set("next", body.next);
  return seeOther(`/login?${params}`);
}
