import "server-only";
import { NextResponse } from "next/server";
import { apiBaseUrl } from "./config";
import { request } from "./http";
import type { LoginReply } from "./login";
import { clearedChallengeCookie, sessionCookie } from "./session";

/** The token of a completed sign-in, as the API returns it. */
export type IssuedToken = { access_token: string; expires_at: string };

type Me = { user: { id: number; name: string; email: string | null; role: string } };

/**
 * JSON to the login form's fetch (`x-cp-fetch: 1`), otherwise a 303 (the
 * form also works without JavaScript): to `next` when signed in, else back
 * to the login page, which shows the step the cookies say, with the error.
 */
export function reply(asJson: boolean, body: LoginReply, status: number): NextResponse {
  if (asJson) return NextResponse.json(body, { status, headers: { "Cache-Control": "no-store" } });
  return new NextResponse(null, { status: 303, headers: { Location: location(body), "Cache-Control": "no-store" } });
}

function location(body: LoginReply): string {
  if (body.ok) return body.next ?? "/";
  const params = new URLSearchParams();
  if (body.error) params.set("error", body.error);
  if (body.seconds) params.set("seconds", String(body.seconds));
  if (body.next && body.next !== "/") params.set("next", body.next);
  const query = params.toString();
  return query ? `/login?${query}` : "/login";
}

/**
 * A new token becomes a session only for a Super Admin — the role comes
 * from the token-authenticated profile, never from the form; the token
 * the API just issued any other account is revoked at once (decision D1).
 */
export async function startSession(token: IssuedToken, next: string, asJson: boolean, forwardedFor: string | null): Promise<NextResponse> {
  const base = apiBaseUrl();
  const me = await request<Me>(base, "GET", "/auth/me", { token: token.access_token, forwardedFor });
  if (!me.ok || me.data.user.role !== "super_admin") {
    await request(base, "POST", "/auth/logout", { token: token.access_token, forwardedFor });
    return reply(asJson, { error: me.ok ? "notAdmin" : "server", next }, me.ok ? 403 : 502);
  }

  const user = me.data.user;
  const res = reply(asJson, { ok: true, next }, 200);
  res.cookies.set(sessionCookie({ token: token.access_token, expiresAt: token.expires_at, user: { id: user.id, name: user.name, email: user.email } }));
  res.cookies.set(clearedChallengeCookie());
  return res;
}
