import type { NextRequest } from "next/server";
import { clientAddress } from "@/lib/client-address";
import { apiBaseUrl, sessionSecret } from "@/lib/config";
import { request } from "@/lib/http";
import type { LoginError } from "@/lib/login";
import { safeNext, sameOrigin } from "@/lib/origin";
import { unsealChallenge } from "@/lib/seal";
import { CHALLENGE_COOKIE, clearedChallengeCookie } from "@/lib/session";
import { reply, startSession, type IssuedToken } from "@/lib/sign-in";

/**
 * POST /auth/two-factor — the second step of a sign-in with two-factor
 * authentication (Phase 16b, Q10): the code from the authenticator app (or
 * a recovery code) plus the challenge /auth/login sealed into its cookie —
 * the browser never sees the challenge. `cancel` drops it (back to the
 * password). Answers like /auth/login.
 */
export async function POST(req: NextRequest) {
  const asJson = req.headers.get("x-cp-fetch") === "1";
  if (!sameOrigin(req.headers)) return reply(asJson, { error: "forbidden" }, 403);

  const form = await req.formData().catch(() => null);
  const next = safeNext(form?.get("next"));
  const pending = unsealChallenge(req.cookies.get(CHALLENGE_COOKIE)?.value, sessionSecret());
  const cancel = Boolean(form?.get("cancel"));
  if (cancel || !pending) {
    const res = cancel ? reply(asJson, { restart: true, next }, 200) : reply(asJson, { error: "expired", next }, 401);
    res.cookies.set(clearedChallengeCookie());
    return res;
  }

  // Apps show the code as "123 456".
  const code = String(form?.get("code") ?? "").replace(/[\s-]/g, "");
  const recoveryCode = String(form?.get("recovery_code") ?? "").trim();
  if (!code && !recoveryCode) return reply(asJson, { error: "codeRequired", next }, 422);

  const forwardedFor = await clientAddress();
  const proof = code ? { code } : { recovery_code: recoveryCode };
  const result = await request<{ token: IssuedToken }>(apiBaseUrl(), "POST", "/auth/two-factor/challenge", { body: { challenge: pending.challenge, ...proof }, forwardedFor });
  if (!result.ok) {
    // Expired, used up, or the account changed: sign in again.
    if (result.status === 401) {
      const res = reply(asJson, { error: "expired", next }, 401);
      res.cookies.set(clearedChallengeCookie());
      return res;
    }
    const error: LoginError =
      result.status === 422 ? (code ? "invalidCode" : "invalidRecoveryCode") : result.status === 429 ? "tooMany" : result.status === 0 ? "network" : "server";
    return reply(asJson, { error, next, seconds: result.retryAfter ?? undefined }, result.status || 503);
  }

  return startSession(result.data.token, next, asJson, forwardedFor);
}
